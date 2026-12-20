<?php
require_once 'config.php';
require_once 'auth.php';
require_once 'lang.php';
require_once 'pricing_helpers.php';
require_once 'image_helpers.php';
require_once 'woocommerce_sync.php';
require_once __DIR__ . '/includes/category_tree.php';

requireAnyRole(['admin', 'manager']);

$user = getCurrentUser();
$error = '';
$success = '';
$stock_id = intval($_GET['id'] ?? 0);

// Handle image upload
function handleImageUpload($file) {
    return dimsHandleImageUpload($file);
}

if ($stock_id === 0) {
    header("Location: inventory.php");
    exit;
}

// Fetch stock details
$stmt = $conn->prepare("SELECT * FROM stock WHERE id = ?");
$stmt->bind_param('i', $stock_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header("Location: inventory.php?error=Product not found");
    exit;
}

$stock = $result->fetch_assoc();

// Initialize variables from stock data for form display
$primary_color = $stock['primary_color'] ?? '';
$secondary_color = $stock['secondary_color'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sku = $_POST['sku'] ?? '';
    $stone_name = $_POST['stone_name'] ?? '';
    $origin = $_POST['origin'] ?? '';
    $container = $_POST['container'] ?? '';
    $finish = $_POST['finish'] ?? '';
    $thickness = $_POST['thickness'] ?? '';
    $slab_area = $_POST['slab_area'] ?? '';
    $product_name = $_POST['product_name'] ?? '';
    $category = $_POST['category'] ?? '';
    $category_id = !empty($_POST['category_id']) ? intval($_POST['category_id']) : null;
    $subcategory_id = null;
    if ($category_id) $category = dimsCategoryBreadcrumb($conn, $category_id);
    $landed_cost = floatval($_POST['landed_cost'] ?? 0);
    $approved_wholesale = floatval($_POST['approved_wholesale'] ?? 0);
    $builder_price = floatval($_POST['builder_price'] ?? 0);
    $designer_price = floatval($_POST['designer_price'] ?? 0);
    $homeowner_price = floatval($_POST['homeowner_price'] ?? 0);
    $wholesale_gm_percent = floatval($_POST['wholesale_gm_percent'] ?? 0);
    $quantity = intval($_POST['quantity'] ?? 0);
    $reorder_level = intval($_POST['reorder_level'] ?? 1);
    $price = floatval($_POST['price'] ?? 0);
    $supplier = $_POST['supplier'] ?? '';
    $supplier_id = !empty($_POST['supplier_id']) ? intval($_POST['supplier_id']) : null;
    $location = $_POST['location'] ?? '';
    $description = $_POST['description'] ?? '';
    $primary_color = $_POST['primary_color'] ?? '';
    $secondary_color = $_POST['secondary_color'] ?? '';
    $image_path = $stock['image_path'] ?? null;

    // Custom margin fields for simulating prices
    $custom_wholesale_margin_percent = !empty($_POST['custom_wholesale_margin_percent']) ? floatval($_POST['custom_wholesale_margin_percent']) : null;
    $custom_builder_markup_percent = !empty($_POST['custom_builder_markup_percent']) ? floatval($_POST['custom_builder_markup_percent']) : null;
    $custom_designer_markup_percent = !empty($_POST['custom_designer_markup_percent']) ? floatval($_POST['custom_designer_markup_percent']) : null;
    $custom_homeowner_markup_percent = !empty($_POST['custom_homeowner_markup_percent']) ? floatval($_POST['custom_homeowner_markup_percent']) : null;

    // Margin lock fields
    $margins_locked_for_item = isset($_POST['margins_locked_for_item']) ? 1 : 0;
    $margins_locked_for_category = isset($_POST['margins_locked_for_category']) ? 1 : 0;
    $margin_lock_type = $_POST['margin_lock_type'] ?? 'none';
    $margin_lock_applied_by = null;
    $margin_lock_applied_at = null;

    if (empty($stone_name) || empty($sku)) {
        $error = __('error_required');
    } else {
        try {
            $category_id = dimsCategoryRequestId($conn, $_POST);
            if ($quantity !== (int) $stock['quantity']) dimsAssertLocalStockOwnership($stock_id);
            if ($category_id) $category = dimsCategoryBreadcrumb($conn, $category_id);
            // Handle image upload only if a new file is provided
            if (!empty($_FILES['product_image']['name']) && $_FILES['product_image']['size'] > 0) {
                $image_path = handleImageUpload($_FILES['product_image']);
            }

            $update_stmt = $conn->prepare("
                UPDATE stock
                SET sku = ?, stone_name = ?, origin = ?, container = ?, finish = ?, thickness = ?, slab_area = ?, product_name = ?, category = ?, category_id = ?, subcategory_id = ?, landed_cost = ?, approved_wholesale = ?, builder_price = ?, designer_price = ?, homeowner_price = ?, wholesale_gm_percent = ?, quantity = ?, reorder_level = ?, price = ?, supplier = ?, supplier_id = ?, location = ?, description = ?, primary_color = ?, secondary_color = ?, image_path = ?, custom_wholesale_margin_percent = ?, custom_builder_markup_percent = ?, custom_designer_markup_percent = ?, custom_homeowner_markup_percent = ?, margins_locked_for_item = ?, margins_locked_for_category = ?, margin_lock_type = ?
                WHERE id = ?
            ");
            $update_stmt->bind_param('sssssssssiiddddddiidsisssssddddiisi', $sku, $stone_name, $origin, $container, $finish, $thickness, $slab_area, $product_name, $category, $category_id, $subcategory_id, $landed_cost, $approved_wholesale, $builder_price, $designer_price, $homeowner_price, $wholesale_gm_percent, $quantity, $reorder_level, $price, $supplier, $supplier_id, $location, $description, $primary_color, $secondary_color, $image_path, $custom_wholesale_margin_percent, $custom_builder_markup_percent, $custom_designer_markup_percent, $custom_homeowner_markup_percent, $margins_locked_for_item, $margins_locked_for_category, $margin_lock_type, $stock_id);

            if ($update_stmt->execute()) {

                // Update custom field values
                if (!empty($category_id)) {
                    // Get all custom fields for this category
                    foreach (dimsCategoryFields($conn, $category_id) as $field) {
                        $field_id = $field['id'];
                        $field_value = $_POST['custom_field_' . $field_id] ?? '';

                        // Check if value exists
                        $check_stmt = $conn->prepare("
                            SELECT id FROM product_custom_field_values
                            WHERE product_id = ? AND category_custom_field_id = ?
                        ");
                        $check_stmt->bind_param('ii', $stock_id, $field_id);
                        $check_stmt->execute();
                        $check_result = $check_stmt->get_result();

                        if ($check_result->num_rows > 0) {
                            // Update existing value
                            $value_stmt = $conn->prepare("
                                UPDATE product_custom_field_values
                                SET field_value = ?
                                WHERE product_id = ? AND category_custom_field_id = ?
                            ");
                            $value_stmt->bind_param('sii', $field_value, $stock_id, $field_id);
                            $value_stmt->execute();
                        } else {
                            // Insert new value
                            if (!empty($field_value)) {
                                $value_stmt = $conn->prepare("
                                    INSERT INTO product_custom_field_values
                                    (product_id, category_custom_field_id, field_value)
                                    VALUES (?, ?, ?)
                                ");
                                $value_stmt->bind_param('iis', $stock_id, $field_id, $field_value);
                                $value_stmt->execute();
                            }
                        }
                    }
                }

                logActivity(
                    'edit_stock',
                    'stock',
                    $stock_id,
                    $sku,
                    "Product updated: $stone_name",
                    [
                        'sku' => $stock['sku'] ?? '',
                        'stone_name' => $stock['stone_name'] ?? '',
                        'product_name' => $stock['product_name'] ?? '',
                        'category_id' => $stock['category_id'] ?? null,
                        'quantity' => $stock['quantity'] ?? 0,
                        'landed_cost' => $stock['landed_cost'] ?? 0,
                    ],
                    [
                        'sku' => $sku,
                        'stone_name' => $stone_name,
                        'product_name' => $product_name,
                        'category_id' => $category_id,
                        'quantity' => $quantity,
                        'landed_cost' => $landed_cost,
                    ]
                );

                $success = __('success_update');
                try {
                    dimsSyncSingleWooProduct($stock_id);
                    $success .= ' WooCommerce was synchronized.';
                } catch (Throwable $wooError) {
                    $syncError = $conn->prepare("UPDATE stock SET woo_sync_status='error', woo_sync_error=? WHERE id=?");
                    $syncMessage = $wooError->getMessage();
                    $syncError->bind_param('si', $syncMessage, $stock_id);
                    $syncError->execute();
                    $success .= ' DIMS was saved, but WooCommerce sync failed: ' . $syncMessage;
                }
                $stock = array_merge($stock, [
                    'product_name' => $product_name,
                    'sku' => $sku,
                    'category' => $category,
                    'category_id' => $category_id,
                    'subcategory_id' => $subcategory_id,
                    'quantity' => $quantity,
                    'reorder_level' => $reorder_level,
                    'price' => $price,
                    'supplier' => $supplier,
                    'location' => $location,
                    'description' => $description,
                    'primary_color' => $primary_color,
                    'secondary_color' => $secondary_color,
                    'image_path' => $image_path
                ]);
            } else {
                $error = 'Error: ' . $conn->error;
            }
        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="<?php echo getCurrentLanguage(); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo __('page_title_edit'); ?> - Stock Management</title>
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

        .form-card {
            background: white;
            padding: 35px;
            border-radius: 10px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
            border-left: 5px solid #d4af37;
        }

        .form-group {
            margin-bottom: 25px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            color: #333;
            font-weight: 600;
            font-size: 14px;
        }

        input[type="text"],
        input[type="number"],
        input[type="email"],
        textarea,
        select {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 6px;
            font-size: 14px;
            transition: all 0.3s ease;
            background: #fafafa;
            font-family: inherit;
        }

        input[type="text"]:focus,
        input[type="number"]:focus,
        input[type="email"]:focus,
        textarea:focus,
        select:focus {
            outline: none;
            border-color: #d4af37;
            background: white;
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }

        textarea {
            resize: vertical;
            min-height: 100px;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .form-row-full {
            grid-column: 1 / -1;
        }

        .button-group {
            display: flex;
            gap: 15px;
            margin-top: 30px;
        }

        .btn {
            padding: 12px 30px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
        }

        .btn-primary {
            background: linear-gradient(135deg, #d4af37 0%, #b8941e 100%);
            color: #1a1a1a;
            flex: 1;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(212, 175, 55, 0.3);
        }

        .btn-secondary {
            background: #444;
            color: #d4af37;
            border: 2px solid #d4af37;
            flex: 1;
        }

        .btn-secondary:hover {
            background: #d4af37;
            color: #1a1a1a;
        }

        .success-message {
            background: #d4f1d4;
            color: #2d6e2d;
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 20px;
            border-left: 4px solid #4caf50;
        }

        .error-message {
            background: #fee;
            color: #c33;
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 20px;
            border-left: 4px solid #c33;
        }

        .breadcrumb {
            color: #ddd;
            font-size: 14px;
            margin-bottom: 20px;
        }

        .breadcrumb a {
            color: #d4af37;
            text-decoration: none;
        }

        .breadcrumb a:hover {
            text-decoration: underline;
        }

        .language-toggle {
            display: flex;
            gap: 5px;
        }

        .language-toggle button {
            background: transparent;
            border: 2px solid #d4af37;
            color: #d4af37;
            padding: 6px 12px;
            border-radius: 4px;
            cursor: pointer;
            font-weight: 600;
            font-size: 12px;
            transition: all 0.3s ease;
        }

        .language-toggle button.active {
            background: #d4af37;
            color: #1a1a1a;
        }

        .language-toggle button:hover {
            background: #d4af37;
            color: #1a1a1a;
        }

        @media (max-width: 768px) {
            .nav-links {
                display: none;
            }

            .form-row {
                grid-template-columns: 1fr;
            }

            .button-group {
                flex-direction: column;
            }

            .page-title {
                font-size: 24px;
            }

            .form-card {
                padding: 20px;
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

        footer p {
            margin: 0;
        }
    </style>
</head>
<body>
<?php require_once 'includes/navigation.php'; ?>

    <div class="container">
        <div class="breadcrumb">
            <a href="dashboard.php"><?php echo __('dashboard'); ?></a> / <a href="inventory.php"><?php echo __('inventory'); ?></a> / <?php echo __('edit'); ?>
        </div>

        <h1 class="page-title"><?php echo __('page_title_edit'); ?>: <?php echo htmlspecialchars($stock['product_name']); ?></h1>
        <?php if (!empty($stock['woo_batch_managed'])): ?><p role="status">WooCommerce owns this product's batch stock and selling prices. Use Admin Quick Add or Sales for stock movements; DIMS cost fields are bookkeeping references.</p><?php endif; ?>

        <div class="form-card">
            <?php if (!empty($success)): ?>
                <div class="success-message"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>

            <?php if (!empty($error)): ?>
                <div class="error-message"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <form method="POST" action="" enctype="multipart/form-data">

                <!-- Category Selection -->
                <hr style="margin: 30px 0; border: none; border-top: 2px solid #e0e0e0;">
                <div style="color: #d4af37; font-size: 16px; font-weight: 600; margin-bottom: 20px;">Classification</div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="category_id">Category</label>
                        <select id="category_id" name="category_id" onchange="loadCustomFields()">
                            <option value="">-- Select a Category --</option>
                            <?php
                            $categoryRows = dimsCategoryTreeOptions(dimsCategoryTreeRows($conn));
                            foreach ($categoryRows as $cat):
                            ?>
                                <option value="<?php echo $cat['id']; ?>" <?php echo ($stock['category_id'] == $cat['id']) ? 'selected' : ''; ?>>
                                    <?php echo str_repeat('&nbsp;&nbsp;', (int) $cat['depth']) . htmlspecialchars($cat['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <input type="hidden" id="subcategory_id" name="subcategory_id" value="">
                </div>

                <!-- Color Section -->
                <hr style="margin: 30px 0; border: none; border-top: 2px solid #e0e0e0;">
                <div style="color: #d4af37; font-size: 16px; font-weight: 600; margin-bottom: 20px;">Color</div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="primary_color">Primary Color</label>
                        <select id="primary_color" name="primary_color">
                            <option value="">-- Select Primary Color --</option>
                            <option value="White" <?php echo ($stock['primary_color'] === 'White') ? 'selected' : ''; ?>>White</option>
                            <option value="Black" <?php echo ($stock['primary_color'] === 'Black') ? 'selected' : ''; ?>>Black</option>
                            <option value="Gray" <?php echo ($stock['primary_color'] === 'Gray') ? 'selected' : ''; ?>>Gray</option>
                            <option value="Beige" <?php echo ($stock['primary_color'] === 'Beige') ? 'selected' : ''; ?>>Beige</option>
                            <option value="Brown" <?php echo ($stock['primary_color'] === 'Brown') ? 'selected' : ''; ?>>Brown</option>
                            <option value="Cream" <?php echo ($stock['primary_color'] === 'Cream') ? 'selected' : ''; ?>>Cream</option>
                            <option value="Gold" <?php echo ($stock['primary_color'] === 'Gold') ? 'selected' : ''; ?>>Gold</option>
                            <option value="Silver" <?php echo ($stock['primary_color'] === 'Silver') ? 'selected' : ''; ?>>Silver</option>
                            <option value="Green" <?php echo ($stock['primary_color'] === 'Green') ? 'selected' : ''; ?>>Green</option>
                            <option value="Blue" <?php echo ($stock['primary_color'] === 'Blue') ? 'selected' : ''; ?>>Blue</option>
                            <option value="Red" <?php echo ($stock['primary_color'] === 'Red') ? 'selected' : ''; ?>>Red</option>
                            <option value="Rose" <?php echo ($stock['primary_color'] === 'Rose') ? 'selected' : ''; ?>>Rose</option>
                            <option value="Multicolor" <?php echo ($stock['primary_color'] === 'Multicolor') ? 'selected' : ''; ?>>Multicolor</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="secondary_color">Secondary Color</label>
                        <select id="secondary_color" name="secondary_color">
                            <option value="">-- Select Secondary Color --</option>
                            <option value="White" <?php echo ($stock['secondary_color'] === 'White') ? 'selected' : ''; ?>>White</option>
                            <option value="Black" <?php echo ($stock['secondary_color'] === 'Black') ? 'selected' : ''; ?>>Black</option>
                            <option value="Gray" <?php echo ($stock['secondary_color'] === 'Gray') ? 'selected' : ''; ?>>Gray</option>
                            <option value="Beige" <?php echo ($stock['secondary_color'] === 'Beige') ? 'selected' : ''; ?>>Beige</option>
                            <option value="Brown" <?php echo ($stock['secondary_color'] === 'Brown') ? 'selected' : ''; ?>>Brown</option>
                            <option value="Cream" <?php echo ($stock['secondary_color'] === 'Cream') ? 'selected' : ''; ?>>Cream</option>
                            <option value="Gold" <?php echo ($stock['secondary_color'] === 'Gold') ? 'selected' : ''; ?>>Gold</option>
                            <option value="Silver" <?php echo ($stock['secondary_color'] === 'Silver') ? 'selected' : ''; ?>>Silver</option>
                            <option value="Green" <?php echo ($stock['secondary_color'] === 'Green') ? 'selected' : ''; ?>>Green</option>
                            <option value="Blue" <?php echo ($stock['secondary_color'] === 'Blue') ? 'selected' : ''; ?>>Blue</option>
                            <option value="Red" <?php echo ($stock['secondary_color'] === 'Red') ? 'selected' : ''; ?>>Red</option>
                            <option value="Rose" <?php echo ($stock['secondary_color'] === 'Rose') ? 'selected' : ''; ?>>Rose</option>
                            <option value="Multicolor" <?php echo ($stock['secondary_color'] === 'Multicolor') ? 'selected' : ''; ?>>Multicolor</option>
                        </select>
                    </div>
                </div>

                <!-- Stone/Marble Information Section -->
                <hr style="margin: 30px 0; border: none; border-top: 2px solid #e0e0e0;">
                <div style="color: #d4af37; font-size: 16px; font-weight: 600; margin-bottom: 20px;">Stone Information</div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="sku">SKU / Code *</label>
                        <input type="text" id="sku" name="sku" value="<?php echo htmlspecialchars($stock['sku']); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="stone_name">Stone Name *</label>
                        <input type="text" id="stone_name" name="stone_name" value="<?php echo htmlspecialchars($stock['stone_name'] ?? ''); ?>" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="origin">Origin</label>
                        <input type="text" id="origin" name="origin" value="<?php echo htmlspecialchars($stock['origin'] ?? ''); ?>" placeholder="e.g., Brazil">
                    </div>

                    <div class="form-group">
                        <label for="container">Container</label>
                        <input type="text" id="container" name="container" value="<?php echo htmlspecialchars($stock['container'] ?? ''); ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="finish">Finish</label>
                        <input type="text" id="finish" name="finish" value="<?php echo htmlspecialchars($stock['finish'] ?? ''); ?>" placeholder="e.g., Polished">
                    </div>

                    <div class="form-group">
                        <label for="thickness">Thickness</label>
                        <input type="text" id="thickness" name="thickness" value="<?php echo htmlspecialchars($stock['thickness'] ?? ''); ?>" placeholder="e.g., 2cm">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="slab_area">Slab Area (sqft)</label>
                        <input type="text" id="slab_area" name="slab_area" value="<?php echo htmlspecialchars($stock['slab_area'] ?? ''); ?>" placeholder="e.g., 118*74">
                    </div>

                    <div class="form-group">
                        <label for="product_name">Full Description (Optional)</label>
                        <input type="text" id="product_name" name="product_name" value="<?php echo htmlspecialchars($stock['product_name'] ?? ''); ?>">
                    </div>
                </div>

                <!-- Pricing Section -->
                <hr style="margin: 30px 0; border: none; border-top: 2px solid #e0e0e0;">
                <div style="color: #d4af37; font-size: 16px; font-weight: 600; margin-bottom: 20px;">Pricing</div>

                <div style="background: #e8f5e9; padding: 15px; border-radius: 6px; margin-bottom: 20px; font-size: 13px; color: #2e7d32;">
                    <strong>Auto-Calculation:</strong> Enter the Landing Cost and select a Category. Other prices will calculate automatically based on category assumptions. <strong>Note:</strong> Once Landing Cost is set, it cannot be edited.
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="landed_cost">Landed Cost ($/sqft) *</label>
                        <input type="number" id="landed_cost" name="landed_cost" value="<?php echo htmlspecialchars($stock['landed_cost'] ?? 0); ?>" min="0" step="0.01" onchange="calculatePrices()" <?php echo (!empty($stock['landed_cost']) ? 'readonly' : ''); ?> style="<?php echo (!empty($stock['landed_cost']) ? 'background: #f5f5f5; cursor: not-allowed;' : ''); ?>">
                    </div>

                    <div class="form-group">
                        <label for="approved_wholesale">Approved Wholesale ($/sqft)
                            <span style="font-size: 12px; color: #666;">(auto)</span>
                        </label>
                        <input type="number" id="approved_wholesale" name="approved_wholesale" value="<?php echo htmlspecialchars($stock['approved_wholesale'] ?? 0); ?>" min="0" step="0.01" readonly style="background: #f5f5f5; cursor: not-allowed;">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="builder_price">Builder ($/sqft)
                            <span style="font-size: 12px; color: #666;">(auto)</span>
                        </label>
                        <input type="number" id="builder_price" name="builder_price" value="<?php echo htmlspecialchars($stock['builder_price'] ?? 0); ?>" min="0" step="0.01" readonly style="background: #f5f5f5; cursor: not-allowed;">
                    </div>

                    <div class="form-group">
                        <label for="designer_price">Designer ($/sqft)
                            <span style="font-size: 12px; color: #666;">(auto)</span>
                        </label>
                        <input type="number" id="designer_price" name="designer_price" value="<?php echo htmlspecialchars($stock['designer_price'] ?? 0); ?>" min="0" step="0.01" readonly style="background: #f5f5f5; cursor: not-allowed;">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="homeowner_price">Homeowner ($/sqft)
                            <span style="font-size: 12px; color: #666;">(auto)</span>
                        </label>
                        <input type="number" id="homeowner_price" name="homeowner_price" value="<?php echo htmlspecialchars($stock['homeowner_price'] ?? 0); ?>" min="0" step="0.01" readonly style="background: #f5f5f5; cursor: not-allowed;">
                    </div>

                    <div class="form-group">
                        <label for="wholesale_gm_percent">Wholesale GM %</label>
                        <input type="number" id="wholesale_gm_percent" name="wholesale_gm_percent" value="<?php echo htmlspecialchars($stock['wholesale_gm_percent'] ?? 0); ?>" min="0" step="0.01">
                    </div>
                </div>

                <div id="pricing-formula" style="background: #f9f9f9; padding: 12px; border-radius: 6px; margin-bottom: 20px; font-size: 12px; color: #666; display: none;">
                    <strong>Calculation:</strong><br>
                    <div id="formula-text"></div>
                </div>

                <!-- Margin Override Section -->
                <div style="background: #fff3cd; padding: 15px; border-radius: 6px; margin-bottom: 20px; border-left: 4px solid #ffc107;">
                    <strong style="color: #856404;">Margin Adjustments:</strong> Adjust these percentages to simulate different price scenarios (0-999%). Click "Simulate Prices" to preview results without saving.
                </div>

                <!-- Category Defaults Display -->
                <div id="category-defaults-display" style="background: #f0f7ff; padding: 15px; border-radius: 6px; margin-bottom: 20px; border-left: 4px solid #2196F3; display: none;">
                    <strong style="color: #1565c0;">Category Defaults:</strong>
                    <div style="display: grid; grid-template-columns: 1fr 1fr 1fr 1fr; gap: 10px; margin-top: 10px;">
                        <div style="background: white; padding: 10px; border-radius: 4px; border: 1px solid #e3f2fd;">
                            <div style="font-size: 11px; color: #666;">Wholesale Margin</div>
                            <div style="font-size: 16px; font-weight: 600; color: #2196F3;" id="default-wholesale-margin">-</div>
                        </div>
                        <div style="background: white; padding: 10px; border-radius: 4px; border: 1px solid #e3f2fd;">
                            <div style="font-size: 11px; color: #666;">Builder Markup</div>
                            <div style="font-size: 16px; font-weight: 600; color: #2196F3;" id="default-builder-markup">-</div>
                        </div>
                        <div style="background: white; padding: 10px; border-radius: 4px; border: 1px solid #e3f2fd;">
                            <div style="font-size: 11px; color: #666;">Designer Markup</div>
                            <div style="font-size: 16px; font-weight: 600; color: #2196F3;" id="default-designer-markup">-</div>
                        </div>
                        <div style="background: white; padding: 10px; border-radius: 4px; border: 1px solid #e3f2fd;">
                            <div style="font-size: 11px; color: #666;">Homeowner Markup</div>
                            <div style="font-size: 16px; font-weight: 600; color: #2196F3;" id="default-homeowner-markup">-</div>
                        </div>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="custom_wholesale_margin_percent">Wholesale Margin %
                            <span style="font-size: 11px; color: #999;" id="custom-wholesale-indicator"></span>
                        </label>
                        <input type="number" id="custom_wholesale_margin_percent" name="custom_wholesale_margin_percent" value="<?php echo htmlspecialchars($stock['custom_wholesale_margin_percent'] ?? ''); ?>" min="0" max="999" step="0.01" placeholder="Leave empty to use category default">
                    </div>

                    <div class="form-group">
                        <label for="custom_builder_markup_percent">Builder Markup %
                            <span style="font-size: 11px; color: #999;" id="custom-builder-indicator"></span>
                        </label>
                        <input type="number" id="custom_builder_markup_percent" name="custom_builder_markup_percent" value="<?php echo htmlspecialchars($stock['custom_builder_markup_percent'] ?? ''); ?>" min="0" max="999" step="0.01" placeholder="Leave empty to use category default">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="custom_designer_markup_percent">Designer Markup %
                            <span style="font-size: 11px; color: #999;" id="custom-designer-indicator"></span>
                        </label>
                        <input type="number" id="custom_designer_markup_percent" name="custom_designer_markup_percent" value="<?php echo htmlspecialchars($stock['custom_designer_markup_percent'] ?? ''); ?>" min="0" max="999" step="0.01" placeholder="Leave empty to use category default">
                    </div>

                    <div class="form-group">
                        <label for="custom_homeowner_markup_percent">Homeowner Markup %
                            <span style="font-size: 11px; color: #999;" id="custom-homeowner-indicator"></span>
                        </label>
                        <input type="number" id="custom_homeowner_markup_percent" name="custom_homeowner_markup_percent" value="<?php echo htmlspecialchars($stock['custom_homeowner_markup_percent'] ?? ''); ?>" min="0" max="999" step="0.01" placeholder="Leave empty to use category default">
                    </div>
                </div>

                <!-- Margin Action Buttons -->
                <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px; margin-bottom: 20px;">
                    <button type="button" class="btn" style="background: #2196F3; color: white; padding: 10px; border-radius: 6px; cursor: pointer; border: none; font-weight: 600;" onclick="simulatePrices()">
                        <i class="fas fa-calculator"></i> Simulate Prices
                    </button>
                    <button type="button" class="btn" style="background: #4CAF50; color: white; padding: 10px; border-radius: 6px; cursor: pointer; border: none; font-weight: 600;" onclick="lockMarginsForItem()">
                        <i class="fas fa-lock"></i> Lock Margins for Item
                    </button>
                    <button type="button" class="btn" style="background: #FF9800; color: white; padding: 10px; border-radius: 6px; cursor: pointer; border: none; font-weight: 600;" onclick="lockMarginsForCategory()">
                        <i class="fas fa-lock"></i> Lock for Category
                    </button>
                </div>

                <!-- Margin Lock Status Display -->
                <div id="margin-lock-status" style="background: #e3f2fd; padding: 12px; border-radius: 6px; margin-bottom: 20px; font-size: 12px; color: #1565c0; display: none;">
                    <strong>Margin Lock Status:</strong><br>
                    <span id="margin-lock-status-text"></span>
                </div>

                <!-- Hidden fields for margin lock -->
                <input type="hidden" id="margin_lock_type" name="margin_lock_type" value="<?php echo htmlspecialchars($stock['margin_lock_type'] ?? 'none'); ?>">
                <input type="hidden" id="margins_locked_for_item" name="margins_locked_for_item" value="<?php echo htmlspecialchars($stock['margins_locked_for_item'] ?? 0); ?>">
                <input type="hidden" id="margins_locked_for_category" name="margins_locked_for_category" value="<?php echo htmlspecialchars($stock['margins_locked_for_category'] ?? 0); ?>">

                <!-- Supplier & Location -->
                <hr style="margin: 30px 0; border: none; border-top: 2px solid #e0e0e0;">
                <div style="color: #d4af37; font-size: 16px; font-weight: 600; margin-bottom: 20px;">Warehouse</div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="supplier">Supplier (Legacy)</label>
                        <input type="text" id="supplier" name="supplier" value="<?php echo htmlspecialchars($stock['supplier'] ?? ''); ?>">
                    </div>

                    <div class="form-group">
                        <label for="supplier_id">Select Supplier from Directory</label>
                        <select id="supplier_id" name="supplier_id">
                            <option value="">-- Choose a Supplier --</option>
                            <?php
                            $suppliers_result = $conn->query("SELECT id, supplier_name, country FROM suppliers WHERE is_active = 1 ORDER BY supplier_name");
                            while ($sup = $suppliers_result->fetch_assoc()):
                                $selected = (isset($stock['supplier_id']) && $stock['supplier_id'] == $sup['id']) ? 'selected' : '';
                            ?>
                                <option value="<?php echo $sup['id']; ?>" <?php echo $selected; ?>>
                                    <?php echo htmlspecialchars($sup['supplier_name'] . ' (' . $sup['country'] . ')'); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="location">Storage Location</label>
                        <input type="text" id="location" name="location" value="<?php echo htmlspecialchars($stock['location'] ?? ''); ?>" placeholder="e.g., Warehouse A, Shelf 3">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="quantity">Current Quantity</label>
                        <input type="number" id="quantity" name="quantity" value="<?php echo htmlspecialchars($stock['quantity']); ?>" min="0" <?php echo !empty($stock['woo_batch_managed']) ? 'readonly' : ''; ?>>
                    </div>

                    <div class="form-group">
                        <label for="reorder_level">Reorder Level</label>
                        <input type="number" id="reorder_level" name="reorder_level" value="<?php echo htmlspecialchars($stock['reorder_level']); ?>" min="0">
                    </div>

                    <div class="form-group">
                        <label for="price">Unit Price</label>
                        <input type="number" id="price" name="price" value="<?php echo htmlspecialchars($stock['price']); ?>" min="0" step="0.01">
                    </div>
                </div>

                <div class="form-group form-row-full">
                    <label for="description"><?php echo __('description'); ?></label>
                    <textarea id="description" name="description"><?php echo htmlspecialchars($stock['description'] ?? ''); ?></textarea>
                </div>

                <div class="form-group form-row-full">
                    <label for="product_image">Product Image (Optional)</label>
                    <?php if (!empty($stock['image_path'])): ?>
                        <div style="margin-bottom: 10px;">
                            <img src="<?php echo htmlspecialchars($stock['image_path']); ?>" alt="Current product image" style="max-width: 150px; max-height: 150px; border-radius: 4px;">
                            <p style="color: #999; font-size: 12px; margin-top: 5px;">Current image</p>
                        </div>
                    <?php endif; ?>
                    <input type="file" id="product_image" name="product_image" accept="image/jpeg,image/jpg,image/png,image/gif">
                    <small style="color: #999; display: block; margin-top: 5px;">Maximum file size: 2MB. Allowed formats: JPG, PNG, GIF. Upload a new image to replace the current one.</small>
                </div>

                <!-- Additional Fields Section (from custom category fields) -->
                <div id="custom-fields-container" style="display: none; margin-top: 20px;">
                    <hr style="margin: 30px 0; border: none; border-top: 2px solid #e0e0e0;">
                    <div style="color: #d4af37; font-size: 16px; font-weight: 600; margin-bottom: 20px;">Additional Fields</div>
                    <div id="custom-fields-content"></div>
                </div>

                <div class="button-group">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> <?php echo __('update'); ?></button>
                    <a href="inventory.php" class="btn btn-secondary"><i class="fas fa-times"></i> <?php echo __('cancel'); ?></a>
                </div>
            </form>
        </div>
    </div>

    <footer>
        <p>&copy; <?php echo date('Y'); ?> Dardini Stock Manager</p>
    </footer>

    <script>
        const stockId = <?php echo $stock_id; ?>;

        function loadSubcategories() {
            const categoryId = document.getElementById('category_id').value;
            const subcategorySelect = document.getElementById('subcategory_id');
            subcategorySelect.innerHTML = '<option value="">-- Select a Subcategory --</option>';
            if (!categoryId) {
                loadCustomFields();
                calculatePrices();
                return;
            }
            fetch(`get_subcategories.php?category_id=${categoryId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.subcategories.length > 0) {
                        data.subcategories.forEach(subcat => {
                            const option = document.createElement('option');
                            option.value = subcat.id;
                            option.textContent = subcat.name;
                            subcategorySelect.appendChild(option);
                        });
                    }
                    loadCustomFields();
                    calculatePrices();
                })
                .catch(error => console.error('Error loading subcategories:', error));
        }

        function loadCustomFields() {
            const categoryId = document.getElementById('category_id').value;
            const subcategoryId = document.getElementById('subcategory_id').value;
            const container = document.getElementById('custom-fields-container');
            const content = document.getElementById('custom-fields-content');

            // Clear custom fields
            content.innerHTML = '';

            if (!categoryId) {
                container.style.display = 'none';
                return;
            }

            // Fetch custom fields via AJAX with current product values
            fetch(`get_category_fields.php?category_id=${categoryId}&subcategory_id=${subcategoryId}&product_id=${stockId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.fields.length > 0) {
                        container.style.display = 'block';
                        data.fields.forEach(field => {
                            const fieldHtml = createFieldHtml(field);
                            content.innerHTML += fieldHtml;
                        });
                    } else {
                        container.style.display = 'none';
                    }
                })
                .catch(error => {
                    console.error('Error loading custom fields:', error);
                    container.style.display = 'none';
                });
        }

        function createFieldHtml(field) {
            const fieldId = field.id;
            const fieldName = `custom_field_${fieldId}`;
            const required = field.is_required ? ' required' : '';
            const requiredText = field.is_required ? ' *' : '';
            let fieldHtml = `<div class="form-group form-row-full">
                                <label for="${fieldName}">${escapeHtml(field.field_label)}${requiredText}</label>`;

            const fieldValue = field.field_value || '';

            switch(field.field_type) {
                case 'textarea':
                    fieldHtml += `<textarea id="${fieldName}" name="${fieldName}"${required}>${escapeHtml(fieldValue)}</textarea>`;
                    break;
                case 'number':
                    fieldHtml += `<input type="number" id="${fieldName}" name="${fieldName}" value="${escapeHtml(fieldValue)}"${required}>`;
                    break;
                case 'date':
                    fieldHtml += `<input type="date" id="${fieldName}" name="${fieldName}" value="${escapeHtml(fieldValue)}"${required}>`;
                    break;
                case 'select':
                    fieldHtml += `<select id="${fieldName}" name="${fieldName}"${required}>
                                    <option value="">-- Select an option --</option>`;
                    if (field.field_options && field.field_options.length > 0) {
                        field.field_options.forEach(opt => {
                            const selected = fieldValue === opt ? ' selected' : '';
                            fieldHtml += `<option value="${escapeHtml(opt)}"${selected}>${escapeHtml(opt)}</option>`;
                        });
                    }
                    fieldHtml += `</select>`;
                    break;
                case 'radio':
                    if (field.field_options && field.field_options.length > 0) {
                        field.field_options.forEach(opt => {
                            const checked = fieldValue === opt ? ' checked' : '';
                            fieldHtml += `<label style="display: block; margin-bottom: 8px;">
                                            <input type="radio" name="${fieldName}" value="${escapeHtml(opt)}"${required}${checked}>
                                            ${escapeHtml(opt)}
                                        </label>`;
                        });
                    }
                    break;
                case 'checkbox':
                    if (field.field_options && field.field_options.length > 0) {
                        field.field_options.forEach(opt => {
                            const checked = fieldValue === opt ? ' checked' : '';
                            fieldHtml += `<label style="display: block; margin-bottom: 8px;">
                                            <input type="checkbox" name="${fieldName}[]" value="${escapeHtml(opt)}"${checked}>
                                            ${escapeHtml(opt)}
                                        </label>`;
                        });
                    }
                    break;
                case 'text':
                default:
                    fieldHtml += `<input type="text" id="${fieldName}" name="${fieldName}" value="${escapeHtml(fieldValue)}"${required}>`;
            }

            fieldHtml += `</div>`;
            return fieldHtml;
        }

        function escapeHtml(text) {
            const map = {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            };
            return text.replace(/[&<>"']/g, m => map[m]);
        }

        // Store current category defaults for display
        let currentCategoryDefaults = {
            wholesale_margin_percent: null,
            builder_markup_percent: null,
            designer_markup_percent: null,
            homeowner_markup_percent: null
        };

        function displayCategoryDefaults() {
            const display = document.getElementById('category-defaults-display');

            if (!currentCategoryDefaults.wholesale_margin_percent) {
                display.style.display = 'none';
                return;
            }

            // Update default display boxes
            document.getElementById('default-wholesale-margin').textContent = currentCategoryDefaults.wholesale_margin_percent + '%';
            document.getElementById('default-builder-markup').textContent = currentCategoryDefaults.builder_markup_percent + '%';
            document.getElementById('default-designer-markup').textContent = currentCategoryDefaults.designer_markup_percent + '%';
            document.getElementById('default-homeowner-markup').textContent = currentCategoryDefaults.homeowner_markup_percent + '%';

            // Update indicators showing if custom value is set
            updateMarginIndicators();

            display.style.display = 'block';
        }

        function updateMarginIndicators() {
            const wholesaleValue = document.getElementById('custom_wholesale_margin_percent').value;
            const builderValue = document.getElementById('custom_builder_markup_percent').value;
            const designerValue = document.getElementById('custom_designer_markup_percent').value;
            const homeownerValue = document.getElementById('custom_homeowner_markup_percent').value;

            // Update indicators
            document.getElementById('custom-wholesale-indicator').textContent =
                wholesaleValue ? `(Custom: ${wholesaleValue}%)` : `(Default: ${currentCategoryDefaults.wholesale_margin_percent}%)`;
            document.getElementById('custom-builder-indicator').textContent =
                builderValue ? `(Custom: ${builderValue}%)` : `(Default: ${currentCategoryDefaults.builder_markup_percent}%)`;
            document.getElementById('custom-designer-indicator').textContent =
                designerValue ? `(Custom: ${designerValue}%)` : `(Default: ${currentCategoryDefaults.designer_markup_percent}%)`;
            document.getElementById('custom-homeowner-indicator').textContent =
                homeownerValue ? `(Custom: ${homeownerValue}%)` : `(Default: ${currentCategoryDefaults.homeowner_markup_percent}%)`;
        }

        function calculatePrices() {
            const categoryId = document.getElementById('category_id').value;
            const landingCost = parseFloat(document.getElementById('landed_cost').value) || 0;

            // Clear prices if category or landing cost not provided
            if (!categoryId || landingCost <= 0) {
                document.getElementById('approved_wholesale').value = '';
                document.getElementById('builder_price').value = '';
                document.getElementById('designer_price').value = '';
                document.getElementById('homeowner_price').value = '';
                document.getElementById('pricing-formula').innerHTML = '';
                document.getElementById('category-defaults-display').style.display = 'none';
                updateMarginLockStatus();
                return;
            }

            // Check if there are stored custom margins (for locked items)
            const storedWholesaleMargin = document.getElementById('custom_wholesale_margin_percent').value.trim();
            const storedBuilderMarkup = document.getElementById('custom_builder_markup_percent').value.trim();
            const storedDesignerMarkup = document.getElementById('custom_designer_markup_percent').value.trim();
            const storedHomeownerMarkup = document.getElementById('custom_homeowner_markup_percent').value.trim();

            // Build API URL with custom margins if they exist (for locked items)
            let url = `api_calculate_prices.php?category_id=${categoryId}&landing_cost=${landingCost}`;
            if (storedWholesaleMargin) url += `&custom_wholesale_margin=${parseFloat(storedWholesaleMargin)}`;
            if (storedBuilderMarkup) url += `&custom_builder_markup=${parseFloat(storedBuilderMarkup)}`;
            if (storedDesignerMarkup) url += `&custom_designer_markup=${parseFloat(storedDesignerMarkup)}`;
            if (storedHomeownerMarkup) url += `&custom_homeowner_markup=${parseFloat(storedHomeownerMarkup)}`;

            // Fetch calculated prices from API
            fetch(url)
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.calculated_prices) {
                        const prices = data.calculated_prices;
                        document.getElementById('approved_wholesale').value = prices.approved_wholesale.toFixed(2);
                        document.getElementById('builder_price').value = prices.builder_price.toFixed(2);
                        document.getElementById('designer_price').value = prices.designer_price.toFixed(2);
                        document.getElementById('homeowner_price').value = prices.homeowner_price.toFixed(2);

                        // Store category defaults
                        currentCategoryDefaults = data.assumptions;

                        // Display formula
                        const formula = `
                            <strong>Pricing Formula:</strong><br>
                            Approved Wholesale = $${landingCost.toFixed(2)} × (1 + ${data.assumptions.wholesale_margin_percent}%) = $${prices.approved_wholesale.toFixed(2)}<br>
                            Builder Price = $${prices.approved_wholesale.toFixed(2)} × (1 + ${data.assumptions.builder_markup_percent}%) = $${prices.builder_price.toFixed(2)}<br>
                            Designer Price = $${prices.approved_wholesale.toFixed(2)} × (1 + ${data.assumptions.designer_markup_percent}%) = $${prices.designer_price.toFixed(2)}<br>
                            Homeowner Price = $${prices.approved_wholesale.toFixed(2)} × (1 + ${data.assumptions.homeowner_markup_percent}%) = $${prices.homeowner_price.toFixed(2)}
                        `;
                        document.getElementById('pricing-formula').innerHTML = formula;
                        document.getElementById('pricing-formula').style.display = 'block';

                        // Display category defaults
                        displayCategoryDefaults();
                    }
                })
                .catch(error => {
                    console.error('Error calculating prices:', error);
                    document.getElementById('pricing-formula').innerHTML = '<span style="color: red;">Error calculating prices. Please try again.</span>';
                    document.getElementById('pricing-formula').style.display = 'block';
                });
        }

        function simulatePrices() {
            const categoryId = document.getElementById('category_id').value;
            const landingCost = parseFloat(document.getElementById('landed_cost').value) || 0;

            const wholesaleVal = document.getElementById('custom_wholesale_margin_percent').value.trim();
            const builderVal = document.getElementById('custom_builder_markup_percent').value.trim();
            const designerVal = document.getElementById('custom_designer_markup_percent').value.trim();
            const homeownerVal = document.getElementById('custom_homeowner_markup_percent').value.trim();

            const customWholesaleMargin = wholesaleVal ? parseFloat(wholesaleVal) : null;
            const customBuilderMarkup = builderVal ? parseFloat(builderVal) : null;
            const customDesignerMarkup = designerVal ? parseFloat(designerVal) : null;
            const customHomeownerMarkup = homeownerVal ? parseFloat(homeownerVal) : null;

            if (!categoryId || landingCost <= 0) {
                alert('Please enter a Landing Cost and select a Category first.');
                return;
            }

            // Build query parameters
            let url = `api_calculate_prices.php?category_id=${categoryId}&landing_cost=${landingCost}`;
            if (customWholesaleMargin !== null) url += `&custom_wholesale_margin=${customWholesaleMargin}`;
            if (customBuilderMarkup !== null) url += `&custom_builder_markup=${customBuilderMarkup}`;
            if (customDesignerMarkup !== null) url += `&custom_designer_markup=${customDesignerMarkup}`;
            if (customHomeownerMarkup !== null) url += `&custom_homeowner_markup=${customHomeownerMarkup}`;

            fetch(url)
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.calculated_prices) {
                        const prices = data.calculated_prices;
                        const assumptions = data.assumptions;

                        // Build simulation display
                        const simDisplay = `
                            <strong style="color: #1565c0;">Simulated Prices with Custom Margins:</strong><br>
                            Wholesale Margin: ${customWholesaleMargin !== null ? customWholesaleMargin : assumptions.wholesale_margin_percent}%<br>
                            Builder Markup: ${customBuilderMarkup !== null ? customBuilderMarkup : assumptions.builder_markup_percent}%<br>
                            Designer Markup: ${customDesignerMarkup !== null ? customDesignerMarkup : assumptions.designer_markup_percent}%<br>
                            Homeowner Markup: ${customHomeownerMarkup !== null ? customHomeownerMarkup : assumptions.homeowner_markup_percent}%<br><br>
                            <strong>Resulting Prices:</strong><br>
                            Approved Wholesale: $${prices.approved_wholesale.toFixed(2)}<br>
                            Builder Price: $${prices.builder_price.toFixed(2)}<br>
                            Designer Price: $${prices.designer_price.toFixed(2)}<br>
                            Homeowner Price: $${prices.homeowner_price.toFixed(2)}
                        `;

                        // Show in formula area
                        const formulaDiv = document.getElementById('pricing-formula');
                        formulaDiv.innerHTML = simDisplay;
                        formulaDiv.style.display = 'block';
                        formulaDiv.style.background = '#e3f2fd';
                    }
                })
                .catch(error => {
                    console.error('Error simulating prices:', error);
                    alert('Error simulating prices. Please try again.');
                });
        }

        function lockMarginsForItem() {
            if (!confirm('Are you sure you want to lock the margins for this item only? These custom margins will not change when the category margins are updated.')) {
                return;
            }

            const categoryId = document.getElementById('category_id').value;
            const landingCost = parseFloat(document.getElementById('landed_cost').value) || 0;

            if (!categoryId || landingCost <= 0) {
                alert('Please enter a Landing Cost and select a Category first.');
                return;
            }

            // Set the custom margins to current values if they're empty
            const customWholesaleMargin = document.getElementById('custom_wholesale_margin_percent').value || null;
            const customBuilderMarkup = document.getElementById('custom_builder_markup_percent').value || null;
            const customDesignerMarkup = document.getElementById('custom_designer_markup_percent').value || null;
            const customHomeownerMarkup = document.getElementById('custom_homeowner_markup_percent').value || null;

            // If any custom margin is empty, we need to fetch the defaults first
            if (!customWholesaleMargin || !customBuilderMarkup || !customDesignerMarkup || !customHomeownerMarkup) {
                fetch(`api_calculate_prices.php?category_id=${categoryId}&landing_cost=${landingCost}`)
                    .then(response => response.json())
                    .then(data => {
                        if (data.success && data.assumptions) {
                            const assumptions = data.assumptions;
                            if (!customWholesaleMargin) document.getElementById('custom_wholesale_margin_percent').value = assumptions.wholesale_margin_percent;
                            if (!customBuilderMarkup) document.getElementById('custom_builder_markup_percent').value = assumptions.builder_markup_percent;
                            if (!customDesignerMarkup) document.getElementById('custom_designer_markup_percent').value = assumptions.designer_markup_percent;
                            if (!customHomeownerMarkup) document.getElementById('custom_homeowner_markup_percent').value = assumptions.homeowner_markup_percent;

                            // Now apply the lock
                            applyItemLock();
                        }
                    })
                    .catch(error => console.error('Error fetching assumptions:', error));
            } else {
                applyItemLock();
            }
        }

        function applyItemLock() {
            const categoryId = document.getElementById('category_id').value;
            const landingCost = parseFloat(document.getElementById('landed_cost').value) || 0;

            const wholesaleVal = document.getElementById('custom_wholesale_margin_percent').value.trim();
            const builderVal = document.getElementById('custom_builder_markup_percent').value.trim();
            const designerVal = document.getElementById('custom_designer_markup_percent').value.trim();
            const homeownerVal = document.getElementById('custom_homeowner_markup_percent').value.trim();

            const customWholesaleMargin = wholesaleVal ? parseFloat(wholesaleVal) : null;
            const customBuilderMarkup = builderVal ? parseFloat(builderVal) : null;
            const customDesignerMarkup = designerVal ? parseFloat(designerVal) : null;
            const customHomeownerMarkup = homeownerVal ? parseFloat(homeownerVal) : null;

            // Calculate prices with the locked margins
            let url = `api_calculate_prices.php?category_id=${categoryId}&landing_cost=${landingCost}`;
            if (customWholesaleMargin !== null) url += `&custom_wholesale_margin=${customWholesaleMargin}`;
            if (customBuilderMarkup !== null) url += `&custom_builder_markup=${customBuilderMarkup}`;
            if (customDesignerMarkup !== null) url += `&custom_designer_markup=${customDesignerMarkup}`;
            if (customHomeownerMarkup !== null) url += `&custom_homeowner_markup=${customHomeownerMarkup}`;

            fetch(url)
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.calculated_prices) {
                        const prices = data.calculated_prices;
                        // Update price fields with calculated prices
                        document.getElementById('approved_wholesale').value = prices.approved_wholesale.toFixed(2);
                        document.getElementById('builder_price').value = prices.builder_price.toFixed(2);
                        document.getElementById('designer_price').value = prices.designer_price.toFixed(2);
                        document.getElementById('homeowner_price').value = prices.homeowner_price.toFixed(2);

                        // Set lock status
                        document.getElementById('margin_lock_type').value = 'item';
                        document.getElementById('margins_locked_for_item').value = '1';
                        document.getElementById('margins_locked_for_category').value = '0';
                        updateMarginLockStatus();
                        alert('Margins locked for this item and prices updated. These margins will be preserved even if category defaults change.');
                    }
                })
                .catch(error => {
                    console.error('Error calculating locked prices:', error);
                    alert('Error calculating prices. Please try again.');
                });
        }

        function lockMarginsForCategory() {
            const categoryId = document.getElementById('category_id').value;
            const landingCost = parseFloat(document.getElementById('landed_cost').value) || 0;

            if (!categoryId) {
                alert('Please select a Category first.');
                return;
            }

            // Get custom margins
            const wholesaleVal = document.getElementById('custom_wholesale_margin_percent').value.trim();
            const builderVal = document.getElementById('custom_builder_markup_percent').value.trim();
            const designerVal = document.getElementById('custom_designer_markup_percent').value.trim();
            const homeownerVal = document.getElementById('custom_homeowner_markup_percent').value.trim();

            const customWholesaleMargin = wholesaleVal ? parseFloat(wholesaleVal) : null;
            const customBuilderMarkup = builderVal ? parseFloat(builderVal) : null;
            const customDesignerMarkup = designerVal ? parseFloat(designerVal) : null;
            const customHomeownerMarkup = homeownerVal ? parseFloat(homeownerVal) : null;

            if (!customWholesaleMargin || !customBuilderMarkup || !customDesignerMarkup || !customHomeownerMarkup) {
                alert('Please set all custom margin values before locking for the category.');
                return;
            }

            // First calculate what the prices will be with these margins
            let url = `api_calculate_prices.php?category_id=${categoryId}&landing_cost=${landingCost}`;
            url += `&custom_wholesale_margin=${customWholesaleMargin}`;
            url += `&custom_builder_markup=${customBuilderMarkup}`;
            url += `&custom_designer_markup=${customDesignerMarkup}`;
            url += `&custom_homeowner_markup=${customHomeownerMarkup}`;

            fetch(url)
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.calculated_prices) {
                        const prices = data.calculated_prices;
                        const confirmMsg = `Are you sure you want to lock the margins for the ENTIRE CATEGORY?\n\n` +
                            `All items in this category will use these margins and prices:\n\n` +
                            `Wholesale Margin: ${customWholesaleMargin}%\n` +
                            `Builder Markup: ${customBuilderMarkup}%\n` +
                            `Designer Markup: ${customDesignerMarkup}%\n` +
                            `Homeowner Markup: ${customHomeownerMarkup}%\n\n` +
                            `Resulting prices (based on current item's landing cost of $${landingCost}):\n` +
                            `Approved Wholesale: $${prices.approved_wholesale.toFixed(2)}\n` +
                            `Builder Price: $${prices.builder_price.toFixed(2)}\n` +
                            `Designer Price: $${prices.designer_price.toFixed(2)}\n` +
                            `Homeowner Price: $${prices.homeowner_price.toFixed(2)}\n\n` +
                            `This action affects multiple products.`;

                        if (!confirm(confirmMsg)) {
                            return;
                        }

                        // Send to API to lock category margins
                        fetch('api_lock_category_margins.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                            },
                            body: JSON.stringify({
                                category_id: categoryId,
                                wholesale_margin_percent: customWholesaleMargin,
                                builder_markup_percent: customBuilderMarkup,
                                designer_markup_percent: customDesignerMarkup,
                                homeowner_markup_percent: customHomeownerMarkup
                            })
                        })
                            .then(response => response.json())
                            .then(data => {
                                if (data.success) {
                                    // Update current item's prices
                                    document.getElementById('approved_wholesale').value = prices.approved_wholesale.toFixed(2);
                                    document.getElementById('builder_price').value = prices.builder_price.toFixed(2);
                                    document.getElementById('designer_price').value = prices.designer_price.toFixed(2);
                                    document.getElementById('homeowner_price').value = prices.homeowner_price.toFixed(2);

                                    document.getElementById('margin_lock_type').value = 'category';
                                    document.getElementById('margins_locked_for_item').value = '0';
                                    document.getElementById('margins_locked_for_category').value = '1';
                                    updateMarginLockStatus();
                                    alert('Margins locked for the entire category (' + data.affected_rows + ' items affected).\nAll products in this category will now use these margins.');
                                } else {
                                    alert('Error: ' + (data.message || 'Failed to lock category margins'));
                                }
                            })
                            .catch(error => {
                                console.error('Error locking category margins:', error);
                                alert('Error locking category margins. Please try again.');
                            });
                    }
                })
                .catch(error => {
                    console.error('Error calculating category prices:', error);
                    alert('Error calculating prices. Please try again.');
                });
        }

        function updateMarginLockStatus() {
            const lockType = document.getElementById('margin_lock_type').value;
            const statusDiv = document.getElementById('margin-lock-status');
            const statusText = document.getElementById('margin-lock-status-text');

            if (lockType === 'none') {
                statusDiv.style.display = 'none';
            } else if (lockType === 'item') {
                statusText.innerHTML = '✓ Margins are locked for this item only.';
                statusDiv.style.display = 'block';
            } else if (lockType === 'category') {
                statusText.innerHTML = '✓ Margins are locked for the entire category.';
                statusDiv.style.display = 'block';
            }
        }

        // Load custom fields on page load
        document.addEventListener('DOMContentLoaded', function() {
            const categoryId = document.getElementById('category_id').value;
            if (categoryId) {
                loadCustomFields();
                calculatePrices();
            }
            updateMarginLockStatus();

            // Add event listeners to margin input fields for real-time indicator updates
            document.getElementById('custom_wholesale_margin_percent').addEventListener('input', updateMarginIndicators);
            document.getElementById('custom_builder_markup_percent').addEventListener('input', updateMarginIndicators);
            document.getElementById('custom_designer_markup_percent').addEventListener('input', updateMarginIndicators);
            document.getElementById('custom_homeowner_markup_percent').addEventListener('input', updateMarginIndicators);
        });
    </script>
</body>
</html>
