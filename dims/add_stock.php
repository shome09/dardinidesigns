<?php
require_once 'config.php';
require_once 'auth.php';
require_once 'lang.php';
require_once 'pricing_helpers.php';
require_once 'image_helpers.php';
require_once __DIR__ . '/includes/category_tree.php';

requireAnyRole(['admin', 'manager']);

$user = getCurrentUser();
$error = '';
$success = '';

// Initialize form variables (before POST check)
$sku = '';
$stone_name = '';
$origin = '';
$container = '';
$finish = '';
$thickness = '';
$slab_area = '';
$product_name = '';
$category = '';
$category_id = null;
$subcategory_id = null;
$landed_cost = 0;
$approved_wholesale = 0;
$builder_price = 0;
$designer_price = 0;
$homeowner_price = 0;
$wholesale_gm_percent = 0;
$quantity = 0;
$reorder_level = 10;
$price = 0;
$supplier = '';
$supplier_id = null;
$location = '';
$description = '';
$primary_color = '';
$secondary_color = '';

// Handle image upload
function handleImageUpload($file) {
    return dimsHandleImageUpload($file);
}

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
    $reorder_level = intval($_POST['reorder_level'] ?? 10);
    $price = floatval($_POST['price'] ?? 0);
    $supplier = $_POST['supplier'] ?? '';
    $supplier_id = !empty($_POST['supplier_id']) ? intval($_POST['supplier_id']) : null;
    $location = $_POST['location'] ?? '';
    $description = $_POST['description'] ?? '';
    $primary_color = $_POST['primary_color'] ?? '';
    $secondary_color = $_POST['secondary_color'] ?? '';
    $image_path = null;

    if (empty($stone_name) || empty($sku)) {
        $error = __('error_required');
    } else {
        try {
            $category_id = dimsCategoryRequestId($conn, $_POST);
            if ($category_id) $category = dimsCategoryBreadcrumb($conn, $category_id);
            // Handle image upload if provided
            if (!empty($_FILES['product_image']['name'])) {
                $image_path = handleImageUpload($_FILES['product_image']);
            }

            $stmt = $conn->prepare("
                INSERT INTO stock (sku, stone_name, origin, container, finish, thickness, slab_area, product_name, category, category_id, subcategory_id, landed_cost, approved_wholesale, builder_price, designer_price, homeowner_price, wholesale_gm_percent, quantity, reorder_level, price, supplier, supplier_id, location, description, primary_color, secondary_color, image_path, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param('sssssssssiiddddddiidsisssssi', $sku, $stone_name, $origin, $container, $finish, $thickness, $slab_area, $product_name, $category, $category_id, $subcategory_id, $landed_cost, $approved_wholesale, $builder_price, $designer_price, $homeowner_price, $wholesale_gm_percent, $quantity, $reorder_level, $price, $supplier, $supplier_id, $location, $description, $primary_color, $secondary_color, $image_path, $user['user_id']);

            if ($stmt->execute()) {
                $product_id = $conn->insert_id;

                // Log the activity
                logActivity(
                    'add_stock',
                    'stock',
                    $product_id,
                    $sku,
                    "New product added: $stone_name from $origin",
                    null,
                    [
                        'sku' => $sku,
                        'product_name' => $product_name,
                        'stone_name' => $stone_name,
                        'category' => $category,
                        'landed_cost' => $landed_cost,
                        'quantity' => $quantity,
                        'primary_color' => $primary_color,
                        'secondary_color' => $secondary_color
                    ]
                );

                // Save custom field values
                if (!empty($category_id)) {
                    // Get all custom fields for this category
                    foreach (dimsCategoryFields($conn, $category_id) as $field) {
                        $field_id = $field['id'];
                        $field_value = $_POST['custom_field_' . $field_id] ?? '';

                        if (!empty($field_value)) {
                            $value_stmt = $conn->prepare("
                                INSERT INTO product_custom_field_values
                                (product_id, category_custom_field_id, field_value)
                                VALUES (?, ?, ?)
                            ");
                            $value_stmt->bind_param('iis', $product_id, $field_id, $field_value);
                            $value_stmt->execute();
                        }
                    }
                }

                $success = __('success_add');
                // Reset form
                $sku = $stone_name = $origin = $container = $finish = $thickness = $product_name = $category = $supplier = $location = $description = $primary_color = $secondary_color = '';
                $category_id = $subcategory_id = null;
                $slab_area = '';
                $landed_cost = $approved_wholesale = $builder_price = $designer_price = $homeowner_price = $wholesale_gm_percent = 0;
                $quantity = $reorder_level = 0;
                $price = 0;
            } else {
                $error = 'Error: ' . $conn->error;
            }
        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }
}

// Initialize variables for display in form (when not POST request)
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $sku = '';
    $stone_name = '';
    $origin = '';
    $container = '';
    $finish = '';
    $thickness = '';
    $slab_area = '';
    $product_name = '';
    $category = '';
    $category_id = null;
    $subcategory_id = null;
    $landed_cost = 0;
    $approved_wholesale = 0;
    $builder_price = 0;
    $designer_price = 0;
    $homeowner_price = 0;
    $wholesale_gm_percent = 0;
    $quantity = 0;
    $reorder_level = 10;
    $price = 0;
    $supplier = '';
    $location = '';
    $description = '';
}
?>
<!DOCTYPE html>
<html lang="<?php echo getCurrentLanguage(); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo __('page_title_add'); ?> - Stock Management</title>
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
            <a href="dashboard.php"><?php echo __('dashboard'); ?></a> / <a href="inventory.php"><?php echo __('inventory'); ?></a> / <?php echo __('add_product'); ?>
        </div>

        <h1 class="page-title"><?php echo __('page_title_add'); ?></h1>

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
                                <option value="<?php echo $cat['id']; ?>" <?php echo ($category_id == $cat['id']) ? 'selected' : ''; ?>>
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
                            <option value="White" <?php echo ($primary_color === 'White') ? 'selected' : ''; ?>>White</option>
                            <option value="Black" <?php echo ($primary_color === 'Black') ? 'selected' : ''; ?>>Black</option>
                            <option value="Gray" <?php echo ($primary_color === 'Gray') ? 'selected' : ''; ?>>Gray</option>
                            <option value="Beige" <?php echo ($primary_color === 'Beige') ? 'selected' : ''; ?>>Beige</option>
                            <option value="Brown" <?php echo ($primary_color === 'Brown') ? 'selected' : ''; ?>>Brown</option>
                            <option value="Cream" <?php echo ($primary_color === 'Cream') ? 'selected' : ''; ?>>Cream</option>
                            <option value="Gold" <?php echo ($primary_color === 'Gold') ? 'selected' : ''; ?>>Gold</option>
                            <option value="Silver" <?php echo ($primary_color === 'Silver') ? 'selected' : ''; ?>>Silver</option>
                            <option value="Green" <?php echo ($primary_color === 'Green') ? 'selected' : ''; ?>>Green</option>
                            <option value="Blue" <?php echo ($primary_color === 'Blue') ? 'selected' : ''; ?>>Blue</option>
                            <option value="Red" <?php echo ($primary_color === 'Red') ? 'selected' : ''; ?>>Red</option>
                            <option value="Rose" <?php echo ($primary_color === 'Rose') ? 'selected' : ''; ?>>Rose</option>
                            <option value="Multicolor" <?php echo ($primary_color === 'Multicolor') ? 'selected' : ''; ?>>Multicolor</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="secondary_color">Secondary Color</label>
                        <select id="secondary_color" name="secondary_color">
                            <option value="">-- Select Secondary Color --</option>
                            <option value="White" <?php echo ($secondary_color === 'White') ? 'selected' : ''; ?>>White</option>
                            <option value="Black" <?php echo ($secondary_color === 'Black') ? 'selected' : ''; ?>>Black</option>
                            <option value="Gray" <?php echo ($secondary_color === 'Gray') ? 'selected' : ''; ?>>Gray</option>
                            <option value="Beige" <?php echo ($secondary_color === 'Beige') ? 'selected' : ''; ?>>Beige</option>
                            <option value="Brown" <?php echo ($secondary_color === 'Brown') ? 'selected' : ''; ?>>Brown</option>
                            <option value="Cream" <?php echo ($secondary_color === 'Cream') ? 'selected' : ''; ?>>Cream</option>
                            <option value="Gold" <?php echo ($secondary_color === 'Gold') ? 'selected' : ''; ?>>Gold</option>
                            <option value="Silver" <?php echo ($secondary_color === 'Silver') ? 'selected' : ''; ?>>Silver</option>
                            <option value="Green" <?php echo ($secondary_color === 'Green') ? 'selected' : ''; ?>>Green</option>
                            <option value="Blue" <?php echo ($secondary_color === 'Blue') ? 'selected' : ''; ?>>Blue</option>
                            <option value="Red" <?php echo ($secondary_color === 'Red') ? 'selected' : ''; ?>>Red</option>
                            <option value="Rose" <?php echo ($secondary_color === 'Rose') ? 'selected' : ''; ?>>Rose</option>
                            <option value="Multicolor" <?php echo ($secondary_color === 'Multicolor') ? 'selected' : ''; ?>>Multicolor</option>
                        </select>
                    </div>
                </div>

                <!-- Stone/Marble Information Section -->
                <hr style="margin: 30px 0; border: none; border-top: 2px solid #e0e0e0;">
                <div style="color: #d4af37; font-size: 16px; font-weight: 600; margin-bottom: 20px;">Stone Information</div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="sku">SKU / Code *</label>
                        <input type="text" id="sku" name="sku" value="<?php echo htmlspecialchars($sku ?? ''); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="stone_name">Stone Name *</label>
                        <input type="text" id="stone_name" name="stone_name" value="<?php echo htmlspecialchars($stone_name ?? ''); ?>" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="origin">Origin</label>
                        <input type="text" id="origin" name="origin" value="<?php echo htmlspecialchars($origin ?? ''); ?>" placeholder="e.g., Brazil">
                    </div>

                    <div class="form-group">
                        <label for="container">Container</label>
                        <input type="text" id="container" name="container" value="<?php echo htmlspecialchars($container ?? ''); ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="finish">Finish</label>
                        <input type="text" id="finish" name="finish" value="<?php echo htmlspecialchars($finish ?? ''); ?>" placeholder="e.g., Polished">
                    </div>

                    <div class="form-group">
                        <label for="thickness">Thickness</label>
                        <input type="text" id="thickness" name="thickness" value="<?php echo htmlspecialchars($thickness ?? ''); ?>" placeholder="e.g., 2cm">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="slab_area">Slab Area (sqft)</label>
                        <input type="text" id="slab_area" name="slab_area" value="<?php echo htmlspecialchars($slab_area ?? ''); ?>" placeholder="e.g., 118*74">
                    </div>

                    <div class="form-group">
                        <label for="product_name">Full Description (Optional)</label>
                        <input type="text" id="product_name" name="product_name" value="<?php echo htmlspecialchars($product_name ?? ''); ?>">
                    </div>
                </div>

                <!-- Pricing Section -->
                <hr style="margin: 30px 0; border: none; border-top: 2px solid #e0e0e0;">
                <div style="color: #d4af37; font-size: 16px; font-weight: 600; margin-bottom: 20px;">Pricing</div>

                <div style="background: #e8f5e9; padding: 15px; border-radius: 6px; margin-bottom: 20px; font-size: 13px; color: #2e7d32;">
                    <strong>Auto-Calculation:</strong> Enter the Landing Cost and select a Category above. Other prices will calculate automatically based on category assumptions.
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="landed_cost">Landed Cost ($/sqft) *</label>
                        <input type="number" id="landed_cost" name="landed_cost" value="<?php echo htmlspecialchars($landed_cost ?? 0); ?>" min="0" step="0.01" onchange="calculatePrices()">
                    </div>

                    <div class="form-group">
                        <label for="approved_wholesale">Approved Wholesale ($/sqft)
                            <span style="font-size: 12px; color: #666;">(auto)</span>
                        </label>
                        <input type="number" id="approved_wholesale" name="approved_wholesale" value="<?php echo htmlspecialchars($approved_wholesale ?? 0); ?>" min="0" step="0.01" readonly style="background: #f5f5f5; cursor: not-allowed;">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="builder_price">Builder ($/sqft)
                            <span style="font-size: 12px; color: #666;">(auto)</span>
                        </label>
                        <input type="number" id="builder_price" name="builder_price" value="<?php echo htmlspecialchars($builder_price ?? 0); ?>" min="0" step="0.01" readonly style="background: #f5f5f5; cursor: not-allowed;">
                    </div>

                    <div class="form-group">
                        <label for="designer_price">Designer ($/sqft)
                            <span style="font-size: 12px; color: #666;">(auto)</span>
                        </label>
                        <input type="number" id="designer_price" name="designer_price" value="<?php echo htmlspecialchars($designer_price ?? 0); ?>" min="0" step="0.01" readonly style="background: #f5f5f5; cursor: not-allowed;">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="homeowner_price">Homeowner ($/sqft)
                            <span style="font-size: 12px; color: #666;">(auto)</span>
                        </label>
                        <input type="number" id="homeowner_price" name="homeowner_price" value="<?php echo htmlspecialchars($homeowner_price ?? 0); ?>" min="0" step="0.01" readonly style="background: #f5f5f5; cursor: not-allowed;">
                    </div>

                    <div class="form-group">
                        <label for="wholesale_gm_percent">Wholesale GM %</label>
                        <input type="number" id="wholesale_gm_percent" name="wholesale_gm_percent" value="<?php echo htmlspecialchars($wholesale_gm_percent ?? 0); ?>" min="0" step="0.01">
                    </div>
                </div>

                <div id="pricing-formula" style="background: #f9f9f9; padding: 12px; border-radius: 6px; margin-bottom: 20px; font-size: 12px; color: #666; display: none;">
                    <strong>Calculation:</strong><br>
                    <div id="formula-text"></div>
                </div>

                <!-- Supplier & Location -->
                <hr style="margin: 30px 0; border: none; border-top: 2px solid #e0e0e0;">
                <div style="color: #d4af37; font-size: 16px; font-weight: 600; margin-bottom: 20px;">Warehouse</div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="supplier">Supplier (Legacy)</label>
                        <input type="text" id="supplier" name="supplier" value="<?php echo htmlspecialchars($supplier ?? ''); ?>">
                    </div>

                    <div class="form-group">
                        <label for="supplier_id">Select Supplier from Directory</label>
                        <select id="supplier_id" name="supplier_id">
                            <option value="">-- Choose a Supplier --</option>
                            <?php
                            $suppliers_result = $conn->query("SELECT id, supplier_name, country FROM suppliers WHERE is_active = 1 ORDER BY supplier_name");
                            while ($sup = $suppliers_result->fetch_assoc()):
                            ?>
                                <option value="<?php echo $sup['id']; ?>" <?php echo $supplier_id === $sup['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($sup['supplier_name'] . ' (' . $sup['country'] . ')'); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="location">Storage Location</label>
                        <input type="text" id="location" name="location" value="<?php echo htmlspecialchars($location ?? ''); ?>" placeholder="e.g., Warehouse A, Shelf 3">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="quantity">Quantity</label>
                        <input type="number" id="quantity" name="quantity" value="<?php echo htmlspecialchars($quantity ?? 0); ?>" min="0">
                    </div>

                    <div class="form-group">
                        <label for="reorder_level">Reorder Level</label>
                        <input type="number" id="reorder_level" name="reorder_level" value="<?php echo htmlspecialchars($reorder_level ?? 10); ?>" min="0">
                    </div>

                    <div class="form-group">
                        <label for="price">Unit Price</label>
                        <input type="number" id="price" name="price" value="<?php echo htmlspecialchars($price ?? 0); ?>" min="0" step="0.01">
                    </div>
                </div>

                <div class="form-group form-row-full">
                    <label for="description"><?php echo __('description'); ?></label>
                    <textarea id="description" name="description"><?php echo htmlspecialchars($description ?? ''); ?></textarea>
                </div>

                <div class="form-group form-row-full">
                    <label for="product_image">Product Image (Optional)</label>
                    <input type="file" id="product_image" name="product_image" accept="image/jpeg,image/jpg,image/png,image/gif">
                    <small style="color: #999; display: block; margin-top: 5px;">Maximum file size: 2MB. Allowed formats: JPG, PNG, GIF</small>
                </div>

                <!-- Additional Fields Section (from custom category fields) -->
                <div id="custom-fields-container" style="display: none; margin-top: 20px;">
                    <hr style="margin: 30px 0; border: none; border-top: 2px solid #e0e0e0;">
                    <div style="color: #d4af37; font-size: 16px; font-weight: 600; margin-bottom: 20px;">Additional Fields</div>
                    <div id="custom-fields-content"></div>
                </div>

                <div class="button-group">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-plus"></i> <?php echo __('add'); ?></button>
                    <a href="inventory.php" class="btn btn-secondary"><i class="fas fa-times"></i> <?php echo __('cancel'); ?></a>
                </div>
            </form>
        </div>
    </div>

    <footer>
        <p>&copy; <?php echo date('Y'); ?> Dardini Stock Manager</p>
    </footer>

    <script>
        function loadSubcategories() {
            const categoryId = document.getElementById('category_id').value;
            const subcategorySelect = document.getElementById('subcategory_id');

            // Clear current options
            subcategorySelect.innerHTML = '<option value="">-- Select a Subcategory --</option>';

            if (!categoryId) {
                loadCustomFields();
                calculatePrices(); // Recalculate prices when category changes
                return;
            }

            // Fetch subcategories via AJAX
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
                    calculatePrices(); // Recalculate prices with new category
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

            // Fetch custom fields via AJAX
            fetch(`get_category_fields.php?category_id=${categoryId}&subcategory_id=${subcategoryId}`)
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

            switch(field.field_type) {
                case 'textarea':
                    fieldHtml += `<textarea id="${fieldName}" name="${fieldName}"${required}></textarea>`;
                    break;
                case 'number':
                    fieldHtml += `<input type="number" id="${fieldName}" name="${fieldName}"${required}>`;
                    break;
                case 'date':
                    fieldHtml += `<input type="date" id="${fieldName}" name="${fieldName}"${required}>`;
                    break;
                case 'select':
                    fieldHtml += `<select id="${fieldName}" name="${fieldName}"${required}>
                                    <option value="">-- Select an option --</option>`;
                    if (field.field_options && field.field_options.length > 0) {
                        field.field_options.forEach(opt => {
                            fieldHtml += `<option value="${escapeHtml(opt)}">${escapeHtml(opt)}</option>`;
                        });
                    }
                    fieldHtml += `</select>`;
                    break;
                case 'radio':
                    if (field.field_options && field.field_options.length > 0) {
                        field.field_options.forEach(opt => {
                            fieldHtml += `<label style="display: block; margin-bottom: 8px;">
                                            <input type="radio" name="${fieldName}" value="${escapeHtml(opt)}"${required}>
                                            ${escapeHtml(opt)}
                                        </label>`;
                        });
                    }
                    break;
                case 'checkbox':
                    if (field.field_options && field.field_options.length > 0) {
                        field.field_options.forEach(opt => {
                            fieldHtml += `<label style="display: block; margin-bottom: 8px;">
                                            <input type="checkbox" name="${fieldName}[]" value="${escapeHtml(opt)}">
                                            ${escapeHtml(opt)}
                                        </label>`;
                        });
                    }
                    break;
                case 'text':
                default:
                    fieldHtml += `<input type="text" id="${fieldName}" name="${fieldName}"${required}>`;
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

        // Calculate prices based on landing cost and category assumptions
        function calculatePrices() {
            const categoryId = document.getElementById('category_id').value;
            const landingCost = parseFloat(document.getElementById('landed_cost').value) || 0;

            // If no category or landing cost, clear calculated fields
            if (!categoryId || landingCost <= 0) {
                document.getElementById('approved_wholesale').value = '';
                document.getElementById('builder_price').value = '';
                document.getElementById('designer_price').value = '';
                document.getElementById('homeowner_price').value = '';
                document.getElementById('pricing-formula').style.display = 'none';
                return;
            }

            // Fetch calculated prices from API
            fetch(`api_calculate_prices.php?category_id=${categoryId}&landing_cost=${landingCost}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.calculated_prices) {
                        // Update price fields
                        document.getElementById('approved_wholesale').value = data.calculated_prices.approved_wholesale || 0;
                        document.getElementById('builder_price').value = data.calculated_prices.builder_price || 0;
                        document.getElementById('designer_price').value = data.calculated_prices.designer_price || 0;
                        document.getElementById('homeowner_price').value = data.calculated_prices.homeowner_price || 0;

                        // Show formula
                        const formula = `<strong>${data.category_name}</strong><br>
                            Approved Wholesale = $${landingCost} × (1 + ${data.assumptions.wholesale_margin_percent}%) = $${data.calculated_prices.approved_wholesale}<br>
                            Builder = $${data.calculated_prices.approved_wholesale} × (1 + ${data.assumptions.builder_markup_percent}%) = $${data.calculated_prices.builder_price}<br>
                            Designer = $${data.calculated_prices.approved_wholesale} × (1 + ${data.assumptions.designer_markup_percent}%) = $${data.calculated_prices.designer_price}<br>
                            Homeowner = $${data.calculated_prices.approved_wholesale} × (1 + ${data.assumptions.homeowner_markup_percent}%) = $${data.calculated_prices.homeowner_price}`;
                        document.getElementById('formula-text').innerHTML = formula;
                        document.getElementById('pricing-formula').style.display = 'block';
                    }
                })
                .catch(error => {
                    console.error('Error calculating prices:', error);
                });
        }

        // Load custom fields on page load if category is pre-selected
        document.addEventListener('DOMContentLoaded', function() {
            const categoryId = document.getElementById('category_id').value;
            if (categoryId) {
                loadCustomFields();
            }
            // Also trigger price calculation if landing cost is present
            if (categoryId && parseFloat(document.getElementById('landed_cost').value)) {
                calculatePrices();
            }
        });
    </script>
</body>
</html>
