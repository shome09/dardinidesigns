<?php
require_once 'config.php';
require_once 'auth.php';
require_once 'lang.php';
require_once 'pricing_helpers.php';

requireAnyRole(['admin', 'manager']);

$user = getCurrentUser();
$message = '';
$message_type = '';
$upload_results = null;

// Handle CSV upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['csv_file'])) {
    $file = $_FILES['csv_file'];

    // Validate file
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $message = 'File upload error: ' . getUploadErrorMessage($file['error']);
        $message_type = 'error';
    } else if ($file['size'] > 5 * 1024 * 1024) {
        $message = 'File size exceeds 5MB limit';
        $message_type = 'error';
    } else {
        // Check file type
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        $allowedTypes = ['text/csv', 'text/plain', 'application/vnd.ms-excel'];
        if (!in_array($mimeType, $allowedTypes)) {
            $message = 'Invalid file type. Only CSV files are allowed';
            $message_type = 'error';
        } else {
            // Parse and process CSV
            $userId = $user['user_id'] ?? $user['id'] ?? null; // Get user ID from session
            if (!$userId) {
                $message = 'User not properly authenticated';
                $message_type = 'error';
            } else {
                $upload_results = processCsvFile($file['tmp_name'], $userId);

                if ($upload_results['total'] > 0) {
                    if ($upload_results['failed'] === 0) {
                        $message = "Success! All {$upload_results['uploaded']} products were imported.";
                        $message_type = 'success';
                    } else {
                        $message = "Partial success: {$upload_results['uploaded']} products imported, {$upload_results['failed']} failed.";
                        $message_type = 'warning';
                    }
                } else {
                    $message = 'CSV file is empty';
                    $message_type = 'error';
                }
            }
        }
    }
}

function processCsvFile($filePath, $userId) {
    global $conn;

    $csvData = [];
    if (($handle = fopen($filePath, 'r')) !== false) {
        $headers = null;
        $rowNum = 0;

        while (($row = fgetcsv($handle, 0, ',')) !== false) {
            $rowNum++;

            if ($rowNum === 1) {
                $headers = array_map('strtolower', array_map('trim', $row));
                continue;
            }

            // Trim all values
            $trimmedRow = array_map('trim', $row);
            $csvData[] = array_combine($headers, $trimmedRow);
        }
        fclose($handle);
    }

    $uploaded = 0;
    $failed = 0;
    $errors = [];

    foreach ($csvData as $idx => $product) {
        $lineNum = $idx + 2;

        // Map CSV columns to database fields (supports both formats)
        // Stone Name / Product Name
        $stoneName = trim($product['stone name'] ?? $product['product_name'] ?? '');

        // SKU / Code (normalize column name) - use "NA" as default if empty
        $skuValue = trim($product['sku / code'] ?? $product['sku'] ?? $product['code'] ?? '');
        if (empty($skuValue)) {
            $skuValue = 'NA';
        }

        // Validate required fields (only stone name is required now)
        if (empty($stoneName)) {
            $failed++;
            $errors[] = "Line $lineNum: Missing stone name";
            continue;
        }

        // Check for duplicate SKU/Code
        $skuCheckStmt = $conn->prepare("SELECT id FROM stock WHERE sku = ?");
        if ($skuCheckStmt) {
            $skuCheckStmt->bind_param('s', $skuValue);
            $skuCheckStmt->execute();
            $skuCheckResult = $skuCheckStmt->get_result();

            if ($skuCheckResult->num_rows > 0) {
                $failed++;
                $errors[] = "Line $lineNum: Item with SKU/Code '$skuValue' already exists in the system";
                $skuCheckStmt->close();
                continue;
            }
            $skuCheckStmt->close();
        }

        // Look up subcategory and category by stone name
        $subcategory_id = getSubcategoryIdByName($conn, $stoneName);
        $category_id = getCategoryIdBySubcategoryName($conn, $stoneName);

        // If stone name not found in subcategories, throw error
        if ($subcategory_id === null) {
            $failed++;
            $errors[] = "Line $lineNum: Stone name '$stoneName' not found in subcategories. Please add it to the system first.";
            continue;
        }

        if ($category_id === null) {
            $failed++;
            $errors[] = "Line $lineNum: Category not found for stone '$stoneName'. Database integrity issue.";
            continue;
        }

        // Parse pricing data (handle currency formats with $, commas, spaces, quotes, and non-breaking spaces)
        $subcategory_id = null;
        $parsePrice = function($value) {
            if (empty($value)) return null;
            $cleaned = trim($value);

            // Remove quotes first (from CSV export)
            $cleaned = trim($cleaned, '"\'');

            // Remove all types of whitespace including non-breaking spaces (U+00A0)
            // \p{Z} matches all Unicode space separators, \s matches standard whitespace
            $cleaned = preg_replace('/[\s\p{Z}]+/u', '', $cleaned, -1, $count);

            // If the preg_replace didn't work, fall back to removing common whitespace manually
            if ($count === 0) {
                $cleaned = str_replace([' ', "\t", "\n", "\r", "\xc2\xa0"], '', $cleaned);
            }

            // Remove currency symbols (just remove all $ signs)
            $cleaned = str_replace('$', '', $cleaned);

            // Remove commas
            $cleaned = str_replace(',', '', $cleaned);

            // Final trim
            $cleaned = trim($cleaned);

            if (!is_numeric($cleaned) || strlen($cleaned) === 0) return null;
            $numeric = (float)$cleaned;
            return $numeric >= 0 ? $numeric : null;
        };

        // Prepare data
        $sku = $skuValue;
        $stone_name = $stoneName;
        $product_name = $stoneName; // Keep for backward compatibility
        $origin = trim($product['origin'] ?? '');
        $container = trim($product['container'] ?? '');
        $finish = trim($product['finish'] ?? '');
        $thickness = trim($product['thickness'] ?? '');
        $slab_area = trim($product['slab area (sqft)'] ?? '');

        // Get prices from CSV if provided, otherwise they'll be auto-calculated
        $landed_cost = $parsePrice($product['landed cost ($/sqft)'] ?? null);
        $approved_wholesale = $parsePrice($product['approved wholesale ($/sqft)'] ?? null);
        $builder_price = $parsePrice($product['builder ($/sqft)'] ?? null);
        $designer_price = $parsePrice($product['designer ($/sqft)'] ?? null);
        $homeowner_price = $parsePrice($product['homeowner ($/sqft)'] ?? null);

        // Auto-calculate prices from landing cost if not provided in CSV
        if ($landed_cost && (!$approved_wholesale || !$builder_price || !$designer_price || !$homeowner_price)) {
            // Strategy 1: Look up category by stone_name (subcategory name)
            $category = getCategoryPricingBySubcategoryName($conn, $stone_name);

            // Strategy 2: Try to find category by origin if it matches a category name
            if (empty($category['id']) && !empty($origin)) {
                $cat_stmt = $conn->prepare("SELECT id, name, wholesale_margin_percent, builder_markup_percent, designer_markup_percent, homeowner_markup_percent FROM categories WHERE name LIKE ? LIMIT 1");
                $cat_search = '%' . $origin . '%';
                $cat_stmt->bind_param('s', $cat_search);
                $cat_stmt->execute();
                $cat_result = $cat_stmt->get_result()->fetch_assoc();
                if ($cat_result) {
                    $category = $cat_result;
                }
            }

            $calculated = calculatePricesFromLandingCost($landed_cost, $category);
            // Only use calculated values if CSV didn't provide them
            if (!$approved_wholesale) $approved_wholesale = $calculated['approved_wholesale'];
            if (!$builder_price) $builder_price = $calculated['builder_price'];
            if (!$designer_price) $designer_price = $calculated['designer_price'];
            if (!$homeowner_price) $homeowner_price = $calculated['homeowner_price'];
        }

        // Parse wholesale GM percentage (handle formats like "60.0%", "60 %", "60%", etc.)
        $wholesale_gm_percent = null;
        $sold_amount = null;
        $gmValue = trim($product['wholesale gm %'] ?? '');
        if (!empty($gmValue)) {
            // Remove percentage sign and extra spaces, keeping decimal points
            $gmCleaned = preg_replace('/\s*%\s*/', '', trim($gmValue));
            if (is_numeric($gmCleaned)) {
                $wholesale_gm_percent = (float)$gmCleaned;
            }
        }

        // Check if sold
        $is_sold = false;
        $soldValue = trim($product['sold'] ?? '');
        if (!empty($soldValue)) {
            $is_sold = true;
            $sold_amount = $soldValue; // Store the sold value/status
        }

        $created_by = $userId;

        // Validate numeric prices are not negative (only if they have a value)
        if (($landed_cost !== null && $landed_cost < 0) ||
            ($approved_wholesale !== null && $approved_wholesale < 0) ||
            ($builder_price !== null && $builder_price < 0) ||
            ($designer_price !== null && $designer_price < 0) ||
            ($homeowner_price !== null && $homeowner_price < 0)) {
            $failed++;
            $errors[] = "Line $lineNum: Prices cannot be negative";
            continue;
        }

        // Prepare insert statement - match add_stock.php structure
        // Use stone_name as product_name if not explicitly provided
        $stmt = $conn->prepare("
            INSERT INTO stock (
                sku, stone_name, product_name, origin, container, finish, thickness, slab_area,
                category_id, subcategory_id,
                landed_cost, approved_wholesale, builder_price, designer_price, homeowner_price,
                wholesale_gm_percent, is_sold, sold_amount, created_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        if (!$stmt) {
            // Fallback: basic insert with minimal fields
            $stmt = $conn->prepare("
                INSERT INTO stock (sku, stone_name, product_name, created_by)
                VALUES (?, ?, ?, ?)
            ");

            if (!$stmt) {
                $failed++;
                $errors[] = "Line $lineNum: Database error - cannot prepare statement";
                continue;
            }

            $stmt->bind_param('sssi', $sku, $stone_name, $product_name, $created_by);
        } else {
            // Full insert: 8 strings, 2 ints (category_id, subcategory_id), 6 doubles, 1 int, 1 string, 1 int
            // sku, stone_name, product_name, origin, container, finish, thickness, slab_area (8 strings)
            // category_id, subcategory_id (2 ints)
            // landed_cost, approved_wholesale, builder_price, designer_price, homeowner_price, wholesale_gm_percent (6 doubles)
            // is_sold (int), sold_amount (string), created_by (int)
            $stmt->bind_param(
                'ssssssssiiidddddisi',
                $sku, $stone_name, $product_name, $origin, $container, $finish, $thickness, $slab_area,
                $category_id, $subcategory_id,
                $landed_cost, $approved_wholesale, $builder_price, $designer_price, $homeowner_price,
                $wholesale_gm_percent, $is_sold, $sold_amount, $created_by
            );
        }

        if (!$stmt->execute()) {
            $failed++;
            $errors[] = "Line $lineNum: " . $stmt->error;
            continue;
        }

        // Log the bulk upload
        $product_id = $conn->insert_id;
        logActivity(
            'bulk_upload',
            'stock',
            $product_id,
            $sku,
            "Product uploaded via bulk import: $stone_name",
            null,
            [
                'sku' => $sku,
                'stone_name' => $stone_name,
                'product_name' => $product_name,
                'landed_cost' => $landed_cost,
                'line_number' => $lineNum
            ]
        );

        $uploaded++;
    }

    return [
        'total' => count($csvData),
        'uploaded' => $uploaded,
        'failed' => $failed,
        'errors' => $errors
    ];
}

function getUploadErrorMessage($errorCode) {
    $errors = [
        UPLOAD_ERR_INI_SIZE => 'File exceeds upload_max_filesize',
        UPLOAD_ERR_FORM_SIZE => 'File exceeds max_file_size',
        UPLOAD_ERR_PARTIAL => 'File was partially uploaded',
        UPLOAD_ERR_NO_FILE => 'No file was uploaded',
        UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder',
        UPLOAD_ERR_CANT_WRITE => 'Failed to write file',
        UPLOAD_ERR_EXTENSION => 'Upload blocked by extension'
    ];
    return $errors[$errorCode] ?? 'Unknown error';
}

function isValidDate($date) {
    $d = \DateTime::createFromFormat('Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bulk Upload - Dardini Stock Management</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%);
            min-height: 100vh;
            color: #333;
        }

        header {
            background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%);
            color: #d4af37;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.3);
        }

        header nav {
            max-width: 1400px;
            margin: 0 auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .nav-left {
            display: flex;
            align-items: center;
            gap: 30px;
        }

        .logo {
            font-size: 24px;
            font-weight: bold;
            color: #d4af37;
            text-decoration: none;
        }

        .nav-links {
            display: flex;
            gap: 20px;
            list-style: none;
        }

        .nav-links a {
            color: #ddd;
            text-decoration: none;
            padding: 8px 15px;
            border-radius: 4px;
            transition: all 0.3s ease;
            font-weight: 500;
        }

        .nav-links a:hover,
        .nav-links a.active {
            background: #d4af37;
            color: #1a1a1a;
        }

        .nav-right {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 10px;
            color: #ddd;
            font-size: 14px;
        }

        .role-badge {
            background: #d4af37;
            color: #1a1a1a;
            padding: 4px 12px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 12px;
            text-transform: uppercase;
        }

        .btn-logout {
            background: #d4af37;
            color: #1a1a1a;
            border: none;
            padding: 10px 20px;
            border-radius: 4px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-logout:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(212, 175, 55, 0.3);
        }

        .language-toggle {
            display: flex;
            gap: 8px;
            align-items: center;
            margin: 0 15px;
        }

        .language-toggle a {
            padding: 8px 12px;
            border-radius: 4px;
            text-decoration: none;
            font-weight: 600;
            font-size: 12px;
            transition: all 0.3s ease;
            border: 2px solid #d4af37;
        }

        .language-toggle a.active {
            background: #d4af37;
            color: #1a1a1a;
        }

        .language-toggle a:not(.active) {
            color: #d4af37;
            background: transparent;
        }

        .container {
            max-width: 900px;
            margin: 0 auto;
            padding: 30px 20px;
        }

        .page-title {
            color: white;
            margin-bottom: 30px;
            font-size: 32px;
            font-weight: 600;
        }

        .card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
            padding: 30px;
            margin-bottom: 30px;
        }

        .card-title {
            font-size: 20px;
            font-weight: 600;
            color: #1a1a1a;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .alert {
            padding: 15px 20px;
            border-radius: 6px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .alert-warning {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeeba;
        }

        .alert-info {
            background: #d1ecf1;
            color: #0c5460;
            border: 1px solid #bee5eb;
        }

        .form-group {
            margin-bottom: 20px;
        }

        label {
            display: block;
            color: #1a1a1a;
            font-weight: 600;
            margin-bottom: 8px;
            font-size: 14px;
        }

        input[type="file"],
        textarea {
            width: 100%;
            padding: 12px;
            border: 2px dashed #d4af37;
            border-radius: 6px;
            font-size: 14px;
            background: #fafafa;
            cursor: pointer;
        }

        input[type="file"]:focus {
            outline: none;
            background: white;
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }

        .file-input-wrapper {
            position: relative;
            overflow: hidden;
        }

        .file-input-label {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 40px 20px;
            background: linear-gradient(135deg, #f9f9f9 0%, #fafafa 100%);
            border: 2px dashed #d4af37;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-align: center;
        }

        .file-input-label:hover {
            background: linear-gradient(135deg, #f0f0f0 0%, #f5f5f5 100%);
            border-color: #b8860b;
        }

        input[type="file"] {
            position: absolute;
            opacity: 0;
            width: 0;
            height: 0;
        }

        .file-name {
            color: #666;
            font-size: 14px;
            margin-top: 8px;
        }

        .btn {
            padding: 12px 25px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
            font-size: 14px;
        }

        .btn-primary {
            background: #d4af37;
            color: #1a1a1a;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(212, 175, 55, 0.3);
        }

        .btn-secondary {
            background: #444;
            color: #d4af37;
            border: 2px solid #d4af37;
        }

        .btn-secondary:hover {
            background: #d4af37;
            color: #1a1a1a;
        }

        .button-group {
            display: flex;
            gap: 10px;
            margin-top: 25px;
        }

        .section-info {
            background: #f0f0f0;
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 20px;
            font-size: 14px;
            color: #666;
            line-height: 1.6;
        }

        .section-info strong {
            color: #1a1a1a;
        }

        .csv-template {
            background: #f9f9f9;
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 20px;
            font-family: 'Courier New', monospace;
            font-size: 12px;
            overflow-x: auto;
            white-space: pre-wrap;
            word-wrap: break-word;
            border: 1px solid #e0e0e0;
        }

        .results-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        .results-table thead {
            background: #f0f0f0;
        }

        .results-table th,
        .results-table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #e0e0e0;
        }

        .results-table th {
            font-weight: 600;
            color: #1a1a1a;
        }

        .error-list {
            background: #fff3cd;
            border: 1px solid #ffeeba;
            border-radius: 6px;
            padding: 15px;
            margin-top: 20px;
        }

        .error-list h4 {
            color: #856404;
            margin-bottom: 10px;
            font-size: 14px;
        }

        .error-list ul {
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .error-list li {
            color: #856404;
            font-size: 13px;
            padding: 5px 0;
            border-bottom: 1px solid #ffeeba;
        }

        .error-list li:last-child {
            border-bottom: none;
        }

        .back-link {
            display: inline-block;
            margin-bottom: 20px;
            color: #d4af37;
            text-decoration: none;
            font-weight: 600;
        }

        .back-link:hover {
            text-decoration: underline;
        }

        footer {
            background: #1a1a1a;
            border-top: 1px solid #333;
            padding: 20px;
            text-align: center;
            color: #999;
            font-size: 12px;
            margin-top: 40px;
        }

        @media (max-width: 768px) {
            .nav-links {
                display: none;
            }

            header nav {
                flex-wrap: wrap;
            }

            .nav-left {
                width: 100%;
                gap: 10px;
            }

            .nav-right {
                width: 100%;
                margin-top: 15px;
            }

            .page-title {
                font-size: 24px;
            }

            .button-group {
                flex-direction: column;
            }

            .btn {
                width: 100%;
                text-align: center;
            }
        }
    </style>
</head>
<body>
<?php require_once 'includes/navigation.php'; ?>

    <div class="container">
        <a href="inventory.php" class="back-link"><i class="fas fa-arrow-left"></i> Back to Inventory</a>

        <h1 class="page-title"><i class="fas fa-file-upload"></i> Bulk Upload Products</h1>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : ($message_type === 'error' ? 'exclamation-circle' : 'info-circle'); ?>"></i>
                <span><?php echo htmlspecialchars($message); ?></span>
            </div>
        <?php endif; ?>

        <div class="card">
            <h2 class="card-title"><i class="fas fa-upload"></i> Upload CSV File</h2>

            <div class="section-info">
                <strong>📋 Instructions:</strong><br>
                Upload a CSV file with stone/product information. The file must contain headers in the first row. Required columns are: <strong>SKU / Code</strong> and <strong>Stone Name</strong>. Pricing columns support formats like $1,210.00 or 1210.00.
            </div>

            <form method="POST" enctype="multipart/form-data">
                <div class="form-group">
                    <label>CSV File</label>
                    <div class="file-input-wrapper">
                        <label class="file-input-label" for="csv_file">
                            <div>
                                <i class="fas fa-cloud-upload-alt" style="font-size: 24px; color: #d4af37;"></i>
                                <div style="font-weight: 600; color: #1a1a1a;">Click to select CSV file or drag and drop</div>
                                <div style="font-size: 12px; color: #666; margin-top: 5px;">Maximum file size: 5MB</div>
                            </div>
                        </label>
                        <input type="file" id="csv_file" name="csv_file" accept=".csv" required>
                        <div class="file-name" id="file-name"></div>
                    </div>
                </div>

                <div class="button-group">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-upload"></i> Upload</button>
                    <a href="inventory.php" class="btn btn-secondary"><i class="fas fa-times"></i> Cancel</a>
                </div>
            </form>
        </div>

        <div class="card">
            <h2 class="card-title"><i class="fas fa-file-csv"></i> CSV Format Example</h2>

            <div class="section-info">
                <strong>Required Columns:</strong> SKU / Code, Stone Name<br>
                <strong>Optional Columns:</strong> Origin, Container, Finish, Thickness, Slab Area (sqft), Landed Cost ($/sqft), Approved Wholesale ($/sqft), Builder ($/sqft), Designer ($/sqft), Homeowner ($/sqft), Wholesale GM %, SOLD
            </div>

            <div class="csv-template">SKU / Code,Stone Name,Origin,Container,Finish,Thickness,Slab Area (sqft),Landed Cost ($/sqft),Approved Wholesale ($/sqft),Builder ($/sqft),Designer ($/sqft),Homeowner ($/sqft),Wholesale GM %,SOLD
30953/001,Taj Mahal,Brazil,Brazil,Polished,2cm,118"x74",$1210.00,$3025.00,$4537.50,$5445.00,$10587.50,60.0%,
30953/002,Taj Mahal,Brazil,Brazil,Polished,2cm,118"x74",$1210.00,$3025.00,$4537.50,$5445.00,$10587.50,60.0%,
029615/001,Blue Moon/Shadow,Brazil,Brazil,Polished,2cm,118"x73",$925.00,$2312.50,$3468.75,$4162.50,$8093.75,60.0%,
019300/001,Green Canyon,Brazil,Brazil,Polished,2cm,122"x73",$1175.00,$2937.50,$4406.25,$5287.50,$10281.25,60.0%,Used on project</div>

            <div style="margin-top: 15px;">
                <a href="#" onclick="downloadTemplate()" class="btn btn-secondary"><i class="fas fa-download"></i> Download Template</a>
            </div>
        </div>

        <?php if ($upload_results): ?>
            <div class="card">
                <h2 class="card-title"><i class="fas fa-chart-bar"></i> Upload Results</h2>

                <table class="results-table">
                    <tbody>
                        <tr>
                            <td style="font-weight: 600;">Total Records</td>
                            <td><?php echo $upload_results['total']; ?></td>
                        </tr>
                        <tr style="background: #d4edda;">
                            <td style="font-weight: 600;">Successfully Imported</td>
                            <td><?php echo $upload_results['uploaded']; ?></td>
                        </tr>
                        <tr style="background: #f8d7da;">
                            <td style="font-weight: 600;">Failed</td>
                            <td><?php echo $upload_results['failed']; ?></td>
                        </tr>
                    </tbody>
                </table>

                <?php if (!empty($upload_results['errors'])): ?>
                    <div class="error-list">
                        <h4><i class="fas fa-exclamation-triangle"></i> Errors (<?php echo count($upload_results['errors']); ?>)</h4>
                        <ul>
                            <?php foreach ($upload_results['errors'] as $error): ?>
                                <li><?php echo htmlspecialchars($error); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <footer>
        <p>&copy; <?php echo date('Y'); ?> Dardini Stock Manager</p>
    </footer>

    <script>
        // File input display name
        const fileInput = document.getElementById('csv_file');
        const fileName = document.getElementById('file-name');

        fileInput.addEventListener('change', function() {
            if (this.files && this.files[0]) {
                fileName.textContent = 'Selected: ' + this.files[0].name;
            }
        });

        // Download CSV template
        function downloadTemplate() {
            const csv = `SKU / Code,Stone Name,Origin,Container,Finish,Thickness,Slab Area (sqft),Landed Cost ($/sqft),Approved Wholesale ($/sqft),Builder ($/sqft),Designer ($/sqft),Homeowner ($/sqft),Wholesale GM %,SOLD
30953/001,Taj Mahal,Brazil,Brazil,Polished,2cm,118"x74",$1210.00,$3025.00,$4537.50,$5445.00,$10587.50,60.0%,
30953/002,Taj Mahal,Brazil,Brazil,Polished,2cm,118"x74",$1210.00,$3025.00,$4537.50,$5445.00,$10587.50,60.0%,
029615/001,Blue Moon/Shadow,Brazil,Brazil,Polished,2cm,118"x73",$925.00,$2312.50,$3468.75,$4162.50,$8093.75,60.0%,
019300/001,Green Canyon,Brazil,Brazil,Polished,2cm,122"x73",$1175.00,$2937.50,$4406.25,$5287.50,$10281.25,60.0%,Used on project`;

            const blob = new Blob([csv], { type: 'text/csv' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'stone_products_template.csv';
            document.body.appendChild(a);
            a.click();
            window.URL.revokeObjectURL(url);
            document.body.removeChild(a);
        }

        // Drag and drop
        const fileLabel = document.querySelector('.file-input-label');
        fileLabel.addEventListener('dragover', (e) => {
            e.preventDefault();
            fileLabel.style.background = 'linear-gradient(135deg, #e8e8e8 0%, #f0f0f0 100%)';
            fileLabel.style.borderColor = '#b8860b';
        });

        fileLabel.addEventListener('dragleave', () => {
            fileLabel.style.background = 'linear-gradient(135deg, #f9f9f9 0%, #fafafa 100%)';
            fileLabel.style.borderColor = '#d4af37';
        });

        fileLabel.addEventListener('drop', (e) => {
            e.preventDefault();
            fileLabel.style.background = 'linear-gradient(135deg, #f9f9f9 0%, #fafafa 100%)';
            fileLabel.style.borderColor = '#d4af37';
            if (e.dataTransfer.files.length) {
                fileInput.files = e.dataTransfer.files;
                const event = new Event('change', { bubbles: true });
                fileInput.dispatchEvent(event);
            }
        });
    </script>
</body>
</html>
