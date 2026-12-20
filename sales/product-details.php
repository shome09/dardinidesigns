<?php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once '../admin/auth.php';
requireSalesLogin();
handleSalesLogout();

require_once 'wc_sales_config.php';
require_once 'wc_sales_api.php';
require_once 'wc_sales_helpers.php';
require_once 'record-sale.php';
require_once __DIR__ . '/includes/product-batches.php';

if (!isset($_GET['id']) || empty($_GET['id'])) {
    header('Location: products.php');
    exit;
}

$product_id = (int) $_GET['id']; 

$product = get_product($product_id);

if (empty($product) || isset($product['code'])) {
    die('Product not found.');
}

$role_prices = $product['role_prices'] ?? [];


$slab_label        = get_meta_value($product, 'slab_label');
$slab_category     = get_meta_value($product, 'slab_category');
$stock_status      = get_meta_value($product, 'slab_stock_status');

$product_material  = get_meta_value($product, 'product_material');
$product_finish    = get_meta_value($product, 'product_finish');
$product_thickness = get_meta_value($product, 'product_thickness');
$product_size      = get_meta_value($product, 'product_size');
$product_weight    = get_meta_value($product, 'product_weight');

$product_durability  = get_meta_value($product, 'product_durability');
$product_maintenance = get_meta_value($product, 'product_maintenance');

$promo_banner = get_meta_value($product, 'promotional_banner_text');

$batch_state = sales_batch_state($product);
handle_record_sale($product, $role_prices, $batch_state);

$sale_flash = record_sale_flash($product_id);
$sale_values = $sale_flash['values'] ?? [];
$sale_price_options = record_sale_price_options($role_prices);
$commission_price = isset($role_prices['trade']['price']) && is_numeric($role_prices['trade']['price'])
    ? (float) $role_prices['trade']['price']
    : null;
$sale_form_open = ($sale_flash['type'] ?? '') === 'error';

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($product['name']); ?> - Sales View</title>
    <link rel="stylesheet" href="/sales/css/sales.css">
    <link rel="stylesheet" href="/styles/pricing-calculator.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Athena Light', Arial, sans-serif;
            background: #f2f0eb;
            color: #333;
        }

        .sales-container {
            max-width: 900px;
            margin: 0 auto;
            padding: 30px 20px;
        }

        .sales-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        .sales-header h1 {
            font-size: 2rem;
            color: #b3a08e;
        }

        .sales-badge {
            display: inline-block;
            background: #0c5a7a;
            color: white;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            margin-left: 10px;
        }

        .sales-header a {
            padding: 10px 20px;
            background: #6c757d;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            transition: all 0.3s ease;
        }

        .sales-header a:hover {
            background: #5a6268;
        }

        .view-container {
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        .read-only-info {
            background: #e7f3ff;
            color: #004085;
            padding: 12px;
            border-radius: 5px;
            margin-bottom: 20px;
            border-left: 4px solid #0c5a7a;
            font-size: 0.95rem;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #333;
        }

        .read-only-value {
            padding: 12px;
            background: #f9f9f9;
            border: 1px solid #ddd;
            border-radius: 5px;
            color: #666;
            min-height: 40px;
            display: flex;
            align-items: center;
            word-break: break-word;
        }

        .read-only-value.textarea {
            min-height: 100px;
            white-space: pre-wrap;
            align-items: flex-start;
            padding-top: 12px;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .section-title {
            font-size: 1.3rem;
            font-weight: 600;
            color: #b3a08e;
            margin-top: 30px;
            margin-bottom: 15px;
            border-bottom: 2px solid #b3a08e;
            padding-bottom: 10px;
        }

        .specs-table {
            width: 100%;
            border-collapse: collapse;
            background: #f9f9f9;
            border-radius: 5px;
            overflow: hidden;
        }

        .specs-table th {
            background: #b3a08e;
            color: white;
            padding: 12px;
            text-align: left;
            font-weight: 600;
        }

        .specs-table td {
            padding: 12px;
            border-bottom: 1px solid #ddd;
        }

        .specs-table tbody tr:last-child td {
            border-bottom: none;
        }

        .gallery-container {
            background: #f9f9f9;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 15px;
        }

        .gallery-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: 15px;
            margin-top: 15px;
        }

        .gallery-item {
            background: white;
            border-radius: 4px;
            overflow: hidden;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }

        .gallery-image {
            width: 100%;
            height: 150px;
            object-fit: cover;
            display: block;
        }

        .gallery-caption {
            padding: 8px;
            font-size: 0.85rem;
            color: #666;
            word-break: break-all;
        }

        .badge-group {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            align-items: center;
        }

        .status-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 4px;
            font-size: 0.85rem;
            font-weight: 500;
        }

        .badge-success {
            background: #d4edda;
            color: #155724;
        }

        .badge-warning {
            background: #f8d7da;
            color: #721c24;
        }

        .badge-info {
            background: #cfe2ff;
            color: #084298;
        }

        .button-group {
            display: flex;
            gap: 10px;
            margin-top: 30px;
        }

        .btn {
            flex: 1;
            padding: 12px;
            border: none;
            border-radius: 5px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            text-align: center;
        }

        .btn-back {
            background: #6c757d;
            color: white;
        }

        .btn-back:hover {
            background: #5a6268;
        }

        .btn-sale {
            background: #28a745;
            color: white;
        }

        .btn-sale:hover {
            background: #218838;
        }

        .sale-message {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 5px;
        }

        .sale-message.success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .sale-message.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .record-sale-form {
            margin-top: 30px;
            padding-top: 10px;
            border-top: 2px solid #b3a08e;
        }

        .record-sale-form[hidden] {
            display: none;
        }
        .price-option[hidden] { display: none; }
        #saleBatch { width: 100%; padding: 12px; border: 1px solid #ccc; border-radius: 5px; font: inherit; }

        .record-sale-form input[type="text"],
        .record-sale-form input[type="email"],
        .record-sale-form input[type="tel"],
        .record-sale-form input[type="number"],
        .record-sale-form textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 5px;
            font: inherit;
        }

        .record-sale-form textarea {
            min-height: 100px;
            resize: vertical;
        }

        .price-options {
            display: grid;
            gap: 10px;
            margin-bottom: 20px;
        }

        .price-option {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 5px;
            cursor: pointer;
        }

        .price-option input[type="number"] {
            max-width: 180px;
            margin-left: auto;
        }

        .commission-note, .sale-total {
            padding: 12px;
            margin-bottom: 20px;
            border-radius: 5px;
            background: #f9f9f9;
        }

        .sale-total {
            font-size: 1.1rem;
            font-weight: 600;
            text-align: right;
        }

        .checkbox-value {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.9rem;
            font-weight: 600;
        }

        .checkbox-value.checked {
            background: #d4edda;
            color: #155724;
        }

        .checkbox-value.unchecked {
            background: #e2e3e5;
            color: #383d41;
        }

        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
            }

            .gallery-grid {
                grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
            }
        }
    </style>
</head>
<body>
    <div class="sales-container">
        <div class="sales-header">
            <div>
                <h1>View: <?php echo htmlspecialchars($product['name']); ?><span class="sales-badge">READ-ONLY</span></h1>
            </div>
            <a href="products.php">← Back to Dashboard</a>
        </div>

        <div class="read-only-info">
            <strong>ℹ️ Read-Only View:</strong> All data is displayed for reference only. No editing is available. Contact admin for modifications.
        </div>

        <?php if (($sale_flash['type'] ?? '') === 'success'): ?>
            <div class="sale-message success" role="status">
                <strong>Sale recorded successfully.</strong>
                Order #<?php echo (int) $sale_flash['order_id']; ?> —
                <?php echo (int) $sale_flash['quantity']; ?> ×
                $<?php echo number_format((float) $sale_flash['unit_price'], 2); ?> =
                $<?php echo number_format((float) $sale_flash['total'], 2); ?>
                <?php if (!empty($sale_flash['warning'])): ?><br><?php echo htmlspecialchars($sale_flash['warning'], ENT_QUOTES, 'UTF-8'); ?><?php endif; ?>
            </div>
        <?php elseif (($sale_flash['type'] ?? '') === 'error'): ?>
            <div class="sale-message error" role="alert">
                <?php echo htmlspecialchars($sale_flash['message'], ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <div class="view-container">
            <!-- Basic Information -->
            <div class="form-row">
                <div class="form-group">
                    <label>Product Name</label>
                    <div class="read-only-value"><?php echo htmlspecialchars($product['name']); ?></div>
                </div>

                <div class="form-group">
                    <label>Category</label>
                    <div class="read-only-value"><?php
                        if (!empty($product['categories'])) {

                            $categories = array_column($product['categories'], 'name');

                            echo htmlspecialchars(implode(', ', $categories));

                        } else {

                            echo '<em>No Category</em>';
                        }
                        ?>
                            
                    </div>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>Price ($)</label>
                    <div class="read-only-value">
                        <?php if ($product['price']): ?>
                            $<?php echo number_format($product['price'], 2); ?>
                        <?php else: ?>
                            <em>Not set</em>
                        <?php endif; ?>
                    </div>
                    <!-- Pricing Display Container (Sales View) -->
                    <div class="pricing-display-container" id="pricingDisplay"></div>
                </div>

                <div class="form-group">
                    <label>Badge</label>
                    <div class="read-only-value">
                    <?php echo !empty($slab_label) ? htmlspecialchars($slab_label)  : '<em>None</em>';
                    ?>
                    </div>
                </div>
            </div>

            <div class="form-group">
                <label>Product Category Label</label>
                <div class="read-only-value">
                <?php
                echo !empty($slab_category)
                    ? htmlspecialchars($slab_category)
                    : '<em>Not set</em>';
                ?>
                </div>
            </div>

            <div class="form-group">
                <label>Promotional Banner</label>
                <div class="read-only-value">
                <?php
                echo !empty($promo_banner)
                    ? htmlspecialchars($promo_banner)
                    : '<em>None</em>';
                ?>
                </div>
            </div>

            <div class="form-group">
                <label>Short Description</label>
                <div class="read-only-value textarea"><?php echo !empty($product['short_description']) ? htmlspecialchars($product['short_description']) : '<em>Not set</em>'; ?></div>
            </div>

            <div class="form-group">
                <label>Full Description</label>
                <div class="read-only-value textarea"><?php echo !empty($product['description']) ? htmlspecialchars($product['description']) : '<em>Not set</em>'; ?></div>
            </div>

            <!-- Status Badges -->
            <div class="form-group">
                <label>Status</label>
                <div class="badge-group">
                    <?php $is_in_stock = (($product['stock_status'] ?? '') === 'instock'); ?>

                    <span class="status-badge <?php echo $is_in_stock ? 'badge-success' : 'badge-warning'; ?>">
                        <?php echo $is_in_stock ? '✓ In Stock' : '✗ Out of Stock'; ?>
                    </span>

                    <!-- <span class="status-badge <?php echo $product['in_stock'] ? 'badge-success' : 'badge-warning'; ?>">
                        <?php echo $product['in_stock'] ? '✓ In Stock' : '✗ Out of Stock'; ?>
                    </span> -->
                    <span class="status-badge <?php echo ($product['is_hidden'] ?? 0) ? 'badge-info' : 'badge-success'; ?>">
                        <?php echo ($product['is_hidden'] ?? 0) ? '👁️ Hidden' : '👁️ Visible'; ?>
                    </span>
                </div>
            </div>

            <!-- Images Section -->
            <div class="section-title">Images</div>
            <?php if (!empty($product['images'])): ?>
                <div class="gallery-container">
                    <p style="margin-bottom:10px;">
                        <strong>
                            Product Gallery (<?php echo count($product['images']); ?>
                            image<?php echo count($product['images']) != 1 ? 's' : ''; ?>)
                        </strong>
                    </p>

                    <div class="gallery-grid">

                        <?php foreach ($product['images'] as $image): ?>

                            <div class="gallery-item">

                                <img
                                    src="<?php echo htmlspecialchars($image['src']); ?>"
                                    alt="<?php echo htmlspecialchars($image['alt'] ?: $product['name']); ?>"
                                    class="gallery-image">

                                <div class="gallery-caption">
                                    <?php echo htmlspecialchars($image['name']); ?>
                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>
                </div>

            <?php else: ?>

                <div class="read-only-value">No images available</div>

            <?php endif; ?>

            <!-- Specifications Section -->
            <div class="section-title">Specifications</div>
            <?php
            $specifications = [
                'Material'     => $product_material,
                'Finish'       => $product_finish,
                'Thickness'    => $product_thickness,
                'Size'         => $product_size,
                'Weight'       => $product_weight,
                'Durability'   => $product_durability,
                'Maintenance'  => $product_maintenance,
            ];

            $has_specs = false;
            foreach ($specifications as $value) {
                if (!empty($value)) {
                    $has_specs = true;
                    break;
                }
            }
            ?>

            <?php if ($has_specs): ?>

                <table class="specs-table">
                    <thead>
                        <tr>
                            <th>Specification</th>
                            <th>Value</th>
                        </tr>
                    </thead>
                    <tbody>

                        <?php foreach ($specifications as $label => $value): ?>

                            <?php if (empty($value)) continue; ?>

                            <tr>
                                <td><strong><?php echo htmlspecialchars($label); ?></strong></td>
                                <td><?php echo htmlspecialchars($value); ?></td>
                            </tr>

                        <?php endforeach; ?>
                    </tbody>
                </table>

            <?php else: ?>

                <div class="read-only-value">No specifications available</div>

            <?php endif; ?>

            <!-- Additional Details -->
            <div class="section-title">Additional Details</div>
            <div class="form-row">
                <div class="form-group">
                    <label>Product ID</label>
                    <div class="read-only-value"><?php echo htmlspecialchars($product['id']); ?></div>
                </div>

                <div class="form-group">
                    <label>Added Date</label>

                    <div class="read-only-value">
                        <?php
                        if (!empty($product['date_created'])) {

                            echo date('M d, Y H:i:s', strtotime($product['date_created']));

                        } else {

                            echo '<em>Unknown</em>';
                        }
                        ?>
                    </div>
                </div>
            </div>

            <div class="button-group">
                <a href="products.php" class="btn btn-back">← Back to Dashboard</a>
                <button type="button" class="btn btn-sale" id="recordSaleToggle" aria-expanded="<?php echo $sale_form_open ? 'true' : 'false'; ?>" aria-controls="record-sale">
                    Record Sale
                </button>
            </div>

            <section class="record-sale-form" id="record-sale" <?php echo $sale_form_open ? '' : 'hidden'; ?>>
                <div class="section-title">Record Sale</div>
                <form method="POST" id="recordSaleForm" data-retry-batch="<?php echo (int) ($sale_values['batch_id'] ?? 0); ?>">
                    <input type="hidden" name="action" value="record_sale">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(record_sale_csrf_token(), ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="operation_id" value="<?php echo htmlspecialchars($sale_values['operation_id'] ?? bin2hex(random_bytes(16)), ENT_QUOTES, 'UTF-8'); ?>">

                    <?php if ($batch_state['tracked']): ?>
                        <?php if (!$batch_state['available']): ?><p role="alert">The batch service is unavailable. Sales for this product are paused.</p><?php endif; ?>
                        <div class="form-group"><label for="saleBatch">Choose batch</label>
                            <select id="saleBatch" name="batch_id" required>
                                <option value="">Select a batch</option>
                                <?php foreach ($batch_state['batches'] as $batch): ?>
                                    <option value="<?php echo (int) $batch['id']; ?>" data-kind="<?php echo htmlspecialchars($batch['kind'], ENT_QUOTES, 'UTF-8'); ?>" data-price="<?php echo htmlspecialchars($batch['unit_price'], ENT_QUOTES, 'UTF-8'); ?>" data-available="<?php echo (int) $batch['available']; ?>" <?php echo (string) ($sale_values['batch_id'] ?? '') === (string) $batch['id'] ? 'selected' : ''; ?> <?php echo $batch['available'] <= 0 && (string) ($sale_values['batch_id'] ?? '') !== (string) $batch['id'] ? 'disabled' : ''; ?>><?php echo htmlspecialchars('#' . $batch['id'] . ' / ' . ($batch['kind'] === 'standard' ? 'Standard stock' : $batch['added_date'] . ' / ' . ($batch['container'] ?: 'No container')) . ' / Available: ' . $batch['available'] . ($batch['kind'] === 'fixed' ? ' / $' . $batch['unit_price'] : ''), ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p>Each sale uses one batch. Override batches use their saved selling price.</p>
                        </div>
                    <?php endif; ?>

                    <div class="form-group">
                        <label>Selling Price</label>
                        <div class="price-options">
                            <?php if ($batch_state['tracked']): ?><label class="price-option" id="batchPriceOption" hidden><input type="radio" name="price_source" value="batch" id="batchPriceRadio" disabled><span>Batch selling price</span><strong id="batchPriceLabel"></strong></label><?php endif; ?>
                            <?php foreach ($sale_price_options as $role => $pricing): ?>
                                <label class="price-option">
                                    <input type="radio" name="price_source" value="<?php echo htmlspecialchars($role, ENT_QUOTES, 'UTF-8'); ?>" data-price="<?php echo number_format($pricing['price'], 2, '.', ''); ?>" <?php echo ($sale_values['price_source'] ?? '') === $role ? 'checked' : ''; ?> required>
                                    <span><?php echo htmlspecialchars($pricing['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    <strong>$<?php echo number_format($pricing['price'], 2); ?></strong>
                                </label>
                            <?php endforeach; ?>

                            <label class="price-option">
                                <input type="radio" name="price_source" value="custom" <?php echo ($sale_values['price_source'] ?? '') === 'custom' ? 'checked' : ''; ?> required>
                                <span>Custom price</span>
                                <input type="number" name="custom_price" id="customPrice" min="0.01" step="0.01" placeholder="0.00" value="<?php echo htmlspecialchars($sale_values['custom_price'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" aria-label="Custom unit price">
                            </label>
                        </div>
                    </div>

                    <?php if ($commission_price !== null): ?>
                        <div class="commission-note">
                            Sales commission reference: <strong>$<?php echo number_format($commission_price, 2); ?></strong>
                        </div>
                    <?php endif; ?>

                    <div class="form-group">
                        <label for="saleQuantity">Quantity</label>
                        <input type="number" id="saleQuantity" name="quantity" min="1" step="1" value="<?php echo htmlspecialchars($sale_values['quantity'] ?? '1', ENT_QUOTES, 'UTF-8'); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="sale_rep">Sale Rep</label>
                        <input type="text" id="sale_rep" name="sale_rep" value="<?php echo htmlspecialchars($sale_values['sale_rep'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="order_note">Private Order Note</label>
                        <textarea id="order_note" name="order_note" placeholder="Optional note for WooCommerce staff only"><?php echo htmlspecialchars($sale_values['order_note'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                    </div>

                    <div class="sale-total">Order total: <span id="saleTotal">—</span></div>

                    <div class="section-title">Customer Billing Information</div>
                    <?php
                    $sale_fields = [
                        'first_name' => ['First Name', 'text'],
                        'last_name'  => ['Last Name', 'text'],
                        'email'      => ['Email', 'email'],
                        'phone'      => ['Phone', 'tel'],
                        'address_1'  => ['Street Address', 'text'],
                        'city'       => ['City', 'text'],
                        'state'      => ['Province / State', 'text'],
                        'postcode'   => ['Postal Code', 'text'],
                        'country'    => ['Country Code', 'text'],
                    ];
                    ?>
                    <?php foreach (array_chunk($sale_fields, 2, true) as $row): ?>
                        <div class="form-row">
                            <?php foreach ($row as $name => $definition): ?>
                                <div class="form-group">
                                    <label for="sale_<?php echo $name; ?>"><?php echo $definition[0]; ?></label>
                                    <input type="<?php echo $definition[1]; ?>" id="sale_<?php echo $name; ?>" name="<?php echo $name; ?>" value="<?php echo htmlspecialchars($sale_values[$name] ?? ($name === 'country' ? 'US' : ''), ENT_QUOTES, 'UTF-8'); ?>" <?php echo $name === 'country' ? 'maxlength="2"' : ''; ?> required>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>

                    <div class="button-group">
                        <button type="submit" class="btn btn-sale" id="recordSaleSubmit">Create Paid Order</button>
                        <button type="button" class="btn btn-back" id="recordSaleCancel">Cancel</button>
                    </div>
                </form>
            </section>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {

            const rolePrices = <?php echo json_encode($role_prices); ?>;

            if (Object.keys(rolePrices).length > 0) {

                let html = '<div class="pricing-breakdown">';
                html += '<h4>User-Type Pricing Breakdown</h4>';
                html += '<div class="pricing-rows">';

                Object.keys(rolePrices).forEach(function(role) {

                    const pricing = rolePrices[role];

                    let badgeText = '-' + parseFloat(pricing.discount).toFixed(0) + '%';
                    let displayPrice = parseFloat(pricing.price).toFixed(2);

                    if (role === 'trade') {
                        badgeText = 'x' + parseFloat(pricing.discount).toFixed(0) + '%';
                    }

                    html += `
                        <div class="pricing-row">
                            <div class="pricing-left">
                                <span class="user-type">${pricing.label}</span>
                            </div>

                            <div class="pricing-center">
                                <span class="discount-badge">${badgeText}</span>
                            </div>

                            <div class="pricing-right">
                                <span class="final-price">$${displayPrice}</span>
                            </div>
                        </div>
                    `;
                });

                html += '</div></div>';

                document.getElementById('pricingDisplay').innerHTML = html;
            }

            const toggle = document.getElementById('recordSaleToggle');
            const cancel = document.getElementById('recordSaleCancel');
            const section = document.getElementById('record-sale');
            const form = document.getElementById('recordSaleForm');
            const customPrice = document.getElementById('customPrice');
            const quantity = document.getElementById('saleQuantity');
            const total = document.getElementById('saleTotal');
            const submit = document.getElementById('recordSaleSubmit');
            const saleBatch = document.getElementById('saleBatch');
            const batchPriceRadio = document.getElementById('batchPriceRadio');

            function updateBatchPrice() {
                if (!saleBatch) return;
                const selected = saleBatch.selectedOptions[0];
                const fixed = Boolean(saleBatch.value && selected.dataset.kind === 'fixed');
                form.querySelectorAll('input[name="price_source"]').forEach(radio => {
                    radio.disabled = !saleBatch.value || (fixed ? radio.value !== 'batch' : radio.value === 'batch');
                    radio.closest('.price-option').hidden = fixed ? radio.value !== 'batch' : radio.value === 'batch';
                    if (radio.disabled) radio.checked = false;
                });
                if (fixed) {
                    batchPriceRadio.checked = true;
                    batchPriceRadio.dataset.price = selected.dataset.price;
                    document.getElementById('batchPriceLabel').textContent = '$' + Number(selected.dataset.price).toFixed(2);
                }
                quantity.max = saleBatch.value && saleBatch.value !== form.dataset.retryBatch ? selected.dataset.available : '';
                updateSaleTotal();
            }

            function setFormOpen(open) {
                section.hidden = !open;
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                if (open) {
                    section.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            }

            function updateSaleTotal() {
                const selected = form.querySelector('input[name="price_source"]:checked:not(:disabled)');
                const unitPrice = selected && selected.value === 'custom'
                    ? parseFloat(customPrice.value)
                    : parseFloat(selected ? selected.dataset.price : '');
                const units = parseInt(quantity.value, 10);
                const customSelected = selected && selected.value === 'custom';

                customPrice.required = Boolean(customSelected);
                customPrice.disabled = !customSelected;
                total.textContent = unitPrice > 0 && units > 0
                    ? '$' + (unitPrice * units).toFixed(2)
                    : '—';
            }

            toggle.addEventListener('click', function () {
                setFormOpen(section.hidden);
            });
            cancel.addEventListener('click', function () {
                setFormOpen(false);
            });
            form.querySelectorAll('input[name="price_source"]').forEach(function (radio) {
                radio.addEventListener('change', updateSaleTotal);
            });
            customPrice.addEventListener('input', updateSaleTotal);
            quantity.addEventListener('input', updateSaleTotal);
            if (saleBatch) {
                saleBatch.addEventListener('change', updateBatchPrice);
                updateBatchPrice();
            }
            form.addEventListener('submit', function () {
                submit.disabled = true;
                submit.textContent = 'Creating Order…';
            });
            updateSaleTotal();

        });
    </script>
</body>
</html>
