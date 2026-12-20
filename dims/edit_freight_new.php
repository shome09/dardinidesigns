<?php
require_once 'config.php';
require_once 'auth.php';
require_once 'lang.php';
require_once 'freight_product_helpers.php';
require_once 'tracking/includes/functions.php';

requireAnyRole(['admin', 'manager']);

$user = getCurrentUser();
$error = '';
$success = '';
$freight_id = intval($_GET['id'] ?? 0);

// Handle AJAX requests for documents
if (isset($_GET['action'])) {
    header('Content-Type: application/json');

    if ($_GET['action'] === 'get_documents') {
        $doc_id = intval($_GET['id'] ?? 0);
        $stmt = $conn->prepare("SELECT id, document_name, file_path, file_size, created_at FROM shipping_freight_documents WHERE freight_id = ? ORDER BY created_at DESC");
        $stmt->bind_param('i', $doc_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $documents = $result->fetch_all(MYSQLI_ASSOC);
        echo json_encode(['documents' => $documents]);
        exit;
    } elseif ($_GET['action'] === 'delete_document') {
        $doc_id = intval($_POST['id'] ?? $_GET['doc_id'] ?? 0);
        // Get file path before deleting
        $stmt = $conn->prepare("SELECT file_path FROM shipping_freight_documents WHERE id = ?");
        $stmt->bind_param('i', $doc_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $doc = $result->fetch_assoc();

        if ($doc) {
            // Delete file from server
            $file_path = __DIR__ . '/' . $doc['file_path'];
            if (file_exists($file_path)) {
                dimsDeleteAuditedFile($file_path);
            }
            // Delete from database
            $delete_stmt = $conn->prepare("DELETE FROM shipping_freight_documents WHERE id = ?");
            $delete_stmt->bind_param('i', $doc_id);
            if ($delete_stmt->execute()) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'error' => $conn->error]);
            }
        } else {
            echo json_encode(['success' => false, 'error' => 'Document not found']);
        }
        exit;
    } elseif ($_GET['action'] === 'download_zip') {
        $freight_id = intval($_GET['id'] ?? 0);
        downloadDocumentsAsZip($freight_id, $conn);
        exit;
    }
}

// Helper function to download all documents as ZIP
function downloadDocumentsAsZip($freight_id, $conn) {
    $stmt = $conn->prepare("SELECT f.container_number FROM shipping_freight f WHERE f.id = ?");
    $stmt->bind_param('i', $freight_id);
    $stmt->execute();
    $freight = $stmt->get_result()->fetch_assoc();

    if (!$freight) {
        header('HTTP/1.0 404 Not Found');
        exit;
    }

    $stmt = $conn->prepare("SELECT file_path, document_name FROM shipping_freight_documents WHERE freight_id = ?");
    $stmt->bind_param('i', $freight_id);
    $stmt->execute();
    $documents = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    if (empty($documents)) {
        header('HTTP/1.0 404 Not Found');
        exit;
    }

    require_once 'includes/classes/ZipArchive.php';
    $zip = new ZipArchive();
    $zip_path = sys_get_temp_dir() . '/' . 'documents_' . $freight_id . '_' . time() . '.zip';

    if ($zip->open($zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
        foreach ($documents as $doc) {
            $file_path = __DIR__ . '/' . $doc['file_path'];
            if (file_exists($file_path)) {
                $file_name = $doc['document_name'] ?: basename($doc['file_path']);
                $zip->addFile($file_path, $file_name);
            }
        }
        $zip->close();

        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . sanitizeFileName($freight['container_number']) . '_documents.zip"');
        header('Content-Length: ' . filesize($zip_path));
        readfile($zip_path);
        unlink($zip_path);
    }
}

// Helper function to sanitize filenames
function sanitizeFileName($filename) {
    $filename = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename);
    return $filename;
}

if ($freight_id === 0) {
    header('Location: shipping_freight.php?error=Invalid freight ID');
    exit;
}

// Fetch freight record
$stmt = $conn->prepare("SELECT * FROM shipping_freight WHERE id = ?");
$stmt->bind_param('i', $freight_id);
$stmt->execute();
$freight = $stmt->get_result()->fetch_assoc();

if (!$freight) {
    header('Location: shipping_freight.php?error=Freight record not found');
    exit;
}

// Fetch associated suppliers
$suppliers_stmt = $conn->prepare("SELECT supplier_id FROM shipping_freight_suppliers WHERE freight_id = ?");
$suppliers_stmt->bind_param('i', $freight_id);
$suppliers_stmt->execute();
$suppliers_result = $suppliers_stmt->get_result();
$associated_supplier_ids = [];
while ($row = $suppliers_result->fetch_assoc()) {
    $associated_supplier_ids[] = $row['supplier_id'];
}
$suppliers_stmt->close();

// Debug suppliers loading
error_log("[DEBUG] Freight ID: {$freight_id} | Associated suppliers: " . implode(',', $associated_supplier_ids) . " | Count: " . count($associated_supplier_ids) . "\n", 3, __DIR__ . '/logs/edit_freight_debug.log');

// Fetch associated products with SKU from stock table if inserted
$products_stmt = $conn->prepare("
    SELECT sfp.*, s.sku as stock_sku, s.woocommerce_product_id
    FROM shipping_freight_products sfp
    LEFT JOIN stock s ON sfp.stock_id = s.id
    WHERE sfp.freight_id = ?
    ORDER BY sfp.id
");
$products_stmt->bind_param('i', $freight_id);
$products_stmt->execute();
$associated_products = $products_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$products_stmt->close();

foreach ($associated_products as &$associated_product) {
    $associated_product['specifications'] = getFreightProductSpecifications(
        $conn,
        (int) ($associated_product['category_id'] ?? 0),
        (int) ($associated_product['subcategory_id'] ?? 0),
        (int) $associated_product['id'],
        (int) ($associated_product['stock_id'] ?? 0)
    );
    if (!empty($associated_product['category_id'])) {
        $path = dimsCategoryAncestors($conn, (int) $associated_product['category_id']);
        if ($path) {
            $associated_product['subcategory_id'] = (int) $associated_product['category_id'];
            $associated_product['category_id'] = (int) $path[0]['id'];
        }
    }
}
unset($associated_product);

$freight_categories = [];
$classificationRows = dimsCategoryTreeRows($conn);
foreach (dimsCategoryTreeOptions($classificationRows) as $classification) {
    $path = dimsCategoryAncestors($conn, (int) $classification['id']);
    if (!$path) continue;
    $root = $path[0];
    $rootId = (int) $root['id'];
    if (!isset($freight_categories[$rootId])) $freight_categories[$rootId] = ['id'=>$rootId,'name'=>$root['name'],'subcategories'=>[]];
    $freight_categories[$rootId]['subcategories'][] = [
        'id'=>(int) $classification['id'],
        'name'=>$classification['name'],
        'label'=>str_repeat('— ', max(0, count($path) - 1)) . $classification['name'],
    ];
}
$freight_categories = array_values($freight_categories);

// PDF functionality removed - will be redesigned from scratch

// Initialize form variables with existing data (with null coalescing, type casting, and numeric defaults)
$container_number = (string)($freight['container_number'] ?? '');
$entry_bol_number = (string)($freight['entry_bol_number'] ?? '');
$po_strategy = (string)($freight['po_strategy'] ?? '');
$container_type = (string)($freight['container_type'] ?? '');
$container_code = (string)($freight['container_code'] ?? '');
$seal_code = (string)($freight['seal_code'] ?? '');
$order_date = (string)($freight['order_date'] ?? '');
$ship_date = (string)($freight['ship_date'] ?? '');
$eta = (string)($freight['eta'] ?? '');
$legacy_origin = trim((string)($freight['country_port_origin'] ?? ''));
$legacy_origin_country = matchTrackingCountry($legacy_origin);
$origin_port = trim((string)($freight['origin_port'] ?? ''));
$origin_country = trim((string)($freight['origin_country'] ?? ''));
if ($origin_port === '' && $origin_country === '') {
    $origin_port = $legacy_origin_country ? '' : $legacy_origin;
    $origin_country = $legacy_origin_country ?? '';
}
$origin_countries = getTrackingCountries();
if ($origin_country !== '' && !in_array($origin_country, $origin_countries, true)) {
    $origin_countries[] = $origin_country;
    sort($origin_countries);
}
$vendor = (string)($freight['vendor'] ?? '');
$supplier_id = intval($freight['supplier_id'] ?? 0) ?: null;
$product_name = (string)($freight['product_name'] ?? '');
$description = (string)($freight['description'] ?? '');
$material_components = (string)($freight['material_components'] ?? '');
$color_finish = (string)($freight['color_finish'] ?? '');
$tariff_hs_code = (string)($freight['tariff_hs_code'] ?? '');
$gross_weight_unit = (string)($freight['gross_weight_unit'] ?? '0.00');
$net_weight_unit = (string)($freight['net_weight_unit'] ?? '0.00');
$units_per_carton = (string)($freight['units_per_carton'] ?? '0');
$cartons_per_container = (string)($freight['cartons_per_container'] ?? '0');
$box_dimensions = (string)($freight['box_dimensions'] ?? '');
$cbm_in_container = (string)($freight['cbm_in_container'] ?? '0.00');
$declared_customs_value = (string)($freight['declared_customs_value'] ?? '0.00');
$incoterm = (string)($freight['incoterm'] ?? '');
// Document paths handled separately (PDF management redesigned)
$units_ordered = (string)($freight['units_ordered'] ?? '0');
$unit_cost = (string)($freight['unit_cost'] ?? '0.00');
$total_product_cost = (string)($freight['total_product_cost'] ?? '0.00');
$freight_cost = (string)($freight['freight_cost'] ?? '0.00');
$duty_tariff_cost = (string)($freight['duty_tariff_cost'] ?? '0.00');
$other_fees = (string)($freight['other_fees'] ?? '0.00');
$total_landed_cost = (string)($freight['total_landed_cost'] ?? '0.00');

// Payment fields are now per-product, not container-level
$status = (string)($freight['status'] ?? 'pending');
$notes = (string)($freight['notes'] ?? '');

// Document uploads now handled via AJAX API (see api/upload_freight_documents.php)
// All data saving (container, dates, costs, products, notes, documents) uses AJAX
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo __('page_title_edit_freight'); ?> - Stock Management</title>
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
            max-width: 1200px;
            margin: 0 auto;
            padding: 30px 20px;
        }

        .page-title {
            color: white;
            margin-bottom: 30px;
            font-size: 32px;
            font-weight: 600;
        }

        .form-container {
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
        }

        .form-section {
            margin-bottom: 30px;
        }

        .section-title {
            color: #1a1a1a;
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #d4af37;
        }

        .accordion-header {
            cursor: pointer;
        }

        .section-title.accordion-toggle {
            display: flex;
            align-items: center;
            gap: 12px;
            cursor: pointer;
            user-select: none;
        }

        .section-title.accordion-header {
            justify-content: space-between;
            width: 100%;
        }

        .accordion-header:not(.section-title) .accordion-toggle {
            flex: 1;
            justify-content: space-between;
            margin-right: 16px !important;
        }

        .section-title.accordion-toggle:focus-visible {
            outline: 3px solid rgba(212, 175, 55, 0.4);
            outline-offset: 4px;
            border-radius: 2px;
        }

        .accordion-chevron {
            flex: 0 0 auto;
            font-size: 14px;
            transition: transform 0.2s ease;
        }

        .accordion-section.is-open .accordion-chevron {
            transform: rotate(180deg);
        }

        .accordion-section:not(.is-open) .accordion-header {
            margin-bottom: 0 !important;
        }

        .accordion-content[hidden] {
            display: none;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        .form-group label {
            color: #1a1a1a;
            font-weight: 600;
            margin-bottom: 8px;
            font-size: 14px;
        }

        .form-group.required label::after {
            content: ' *';
            color: #f44336;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
            font-family: inherit;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #d4af37;
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }

        .form-group textarea {
            resize: vertical;
            min-height: 100px;
        }

        .form-full {
            grid-column: 1 / -1;
        }

        .button-group {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            margin-top: 30px;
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

        .error-message {
            background: #fee;
            color: #c33;
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 20px;
            border-left: 4px solid #c33;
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

        .supplier-search-input {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
            margin-bottom: 10px;
            font-family: inherit;
        }

        .supplier-search-input:focus {
            outline: none;
            border-color: #d4af37;
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }

        /* Supplier Dropdown Styling */
        .suppliers-dropdown-container {
            border: 1px solid #ddd;
            border-radius: 4px;
            background: white;
            max-height: 300px;
            overflow-y: auto;
            margin-bottom: 10px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }

        .suppliers-list {
            padding: 0;
            margin: 0;
        }

        .supplier-dropdown-item {
            display: flex;
            align-items: center;
            padding: 12px 15px;
            border-bottom: 1px solid #f0f0f0;
            cursor: pointer;
            transition: background-color 0.2s ease;
            font-size: 14px;
            color: #333;
        }

        .supplier-dropdown-item:last-child {
            border-bottom: none;
        }

        .supplier-dropdown-item:hover {
            background-color: #f5f5f5;
        }

        .supplier-dropdown-item.hidden {
            display: none;
        }

        .supplier-checkbox {
            width: 18px;
            height: 18px;
            margin-right: 12px;
            cursor: pointer;
            accent-color: #d4af37;
            flex-shrink: 0;
        }

        .supplier-name {
            color: #333;
            font-weight: 500;
            flex: 1;
        }

        /* Selected Suppliers Display */
        .selected-suppliers-display {
            padding: 12px;
            background: #f9f9f9;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
        }

        .supplier-tags-container {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .supplier-tag {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            background: #d4af37;
            color: white;
            border-radius: 4px;
            font-size: 13px;
            font-weight: 500;
        }

        .supplier-tag .remove-tag {
            cursor: pointer;
            font-size: 18px;
            font-weight: bold;
            line-height: 1;
            opacity: 0.8;
            transition: opacity 0.2s ease;
        }

        .supplier-tag .remove-tag:hover {
            opacity: 1;
        }

        .product-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 20px;
            border-bottom: 2px solid #ddd;
            padding-bottom: 0;
        }

        .product-tab {
            padding: 12px 16px;
            background: #f5f5f5;
            border: 1px solid #ddd;
            border-bottom: none;
            border-radius: 4px 4px 0 0;
            cursor: pointer;
            font-weight: 600;
            font-size: 14px;
            color: #666;
            transition: all 0.3s ease;
            position: relative;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .product-tab:hover {
            background: #eee;
            color: #1a1a1a;
        }

        .product-tab.active {
            background: white;
            border-bottom: 2px solid white;
            color: #1a1a1a;
            border-color: #ddd;
        }

        .product-tab .tab-close {
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
            margin-left: 4px;
            opacity: 0.6;
            transition: opacity 0.2s;
        }

        .product-tab .tab-close:hover {
            opacity: 1;
        }

        .product-tabs-content {
            position: relative;
        }

        .product-content {
            display: none;
            animation: fadeIn 0.3s ease-in;
        }

        .product-content.active {
            display: block;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(5px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .supplier-tag {
            display: inline-block;
            background: #d4af37;
            color: #1a1a1a;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            margin-right: 8px;
            margin-bottom: 8px;
            position: relative;
            padding-right: 28px;
        }

        .supplier-tag .remove-tag {
            position: absolute;
            right: 8px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            font-weight: bold;
            color: #1a1a1a;
            font-size: 16px;
            line-height: 1;
        }

        .supplier-tag .remove-tag:hover {
            opacity: 0.7;
        }

        .product-wrapper {
            background: #f9f9f9;
            border: 1px solid #ddd;
            border-radius: 6px;
            padding: 20px;
            margin-bottom: 20px;
        }

        .product-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid #e0e0e0;
        }

        .product-title {
            font-size: 16px;
            font-weight: 600;
            color: #1a1a1a;
        }

        .product-subtabs {
            display: flex;
            gap: 4px;
            margin-bottom: 15px;
            border-bottom: 2px solid #ddd;
            padding-bottom: 0;
        }

        .product-subtab {
            padding: 10px 14px;
            background: #f5f5f5;
            border: 1px solid #ddd;
            border-bottom: none;
            border-radius: 4px 4px 0 0;
            cursor: pointer;
            font-weight: 600;
            font-size: 13px;
            color: #666;
            transition: all 0.3s ease;
        }

        .product-subtab.active {
            background: white;
            border-bottom: 2px solid white;
            color: #1a1a1a;
            border-color: #ddd;
        }

        .product-subtab-content {
            display: none;
            animation: fadeIn 0.3s ease-in;
            padding: 10px 0;
        }

        .product-subtab-content.active {
            display: block;
        }

        .btn-insert-inventory {
            background: #2196F3;
            color: white;
            border: none;
            padding: 6px 12px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 600;
            margin-right: 10px;
            transition: all 0.3s ease;
        }

        .btn-insert-inventory:hover {
            background: #1976D2;
            transform: translateY(-1px);
        }

        .btn-insert-inventory:disabled {
            background: #4CAF50;
            cursor: not-allowed;
            transform: none;
        }

        .btn-remove-product {
            background: #f44336;
            color: white;
            border: none;
            padding: 6px 12px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-remove-product:hover {
            background: #d32f2f;
            transform: translateY(-1px);
        }

        .product-form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
            margin-bottom: 15px;
        }

        .product-form-group {
            position: relative;
            display: flex;
            flex-direction: column;
        }

        .product-form-group label {
            color: #1a1a1a;
            font-weight: 600;
            margin-bottom: 6px;
            font-size: 13px;
        }

        .product-form-group input,
        .product-form-group select {
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 13px;
            font-family: inherit;
        }

        .product-form-group input:focus,
        .product-form-group select:focus {
            outline: none;
            border-color: #d4af37;
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }

        /* Document Upload Styling */
        .document-entry {
            background: white;
            border: 1px solid #e0e0e0;
            border-radius: 6px;
            padding: 15px;
            margin-bottom: 12px;
            display: flex;
            align-items: flex-start;
            gap: 12px;
            animation: slideIn 0.3s ease-in-out;
        }

        .document-entry-content {
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .document-file-input {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .document-file-input label {
            font-size: 12px;
            font-weight: 600;
            color: #333;
        }

        .document-file-input input[type="file"] {
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 13px;
            cursor: pointer;
        }

        .document-name-input {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .document-name-input label {
            font-size: 12px;
            font-weight: 600;
            color: #333;
        }

        .document-name-input input[type="text"] {
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 13px;
        }

        .document-name-input input[type="text"]::placeholder {
            color: #aaa;
        }

        .document-file-size {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
        }

        .document-file-size.error {
            color: #f44336;
            font-weight: 600;
        }

        .document-file-size.success {
            color: #4CAF50;
            font-weight: 600;
        }

        .btn-remove-document {
            background: #f44336;
            color: white;
            border: none;
            padding: 6px 12px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
            align-self: flex-start;
            margin-top: 10px;
        }

        .btn-remove-document:hover {
            background: #d32f2f;
            transform: translateY(-1px);
        }

        /* Existing Documents */
        .existing-document-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 15px;
            background: white;
            border: 1px solid #ddd;
            border-radius: 4px;
            margin-bottom: 10px;
        }

        .existing-document-info {
            flex: 1;
        }

        .existing-document-name {
            font-size: 14px;
            font-weight: 600;
            color: #1a1a1a;
            margin-bottom: 4px;
        }

        .existing-document-meta {
            font-size: 12px;
            color: #666;
        }

        .existing-document-actions {
            display: flex;
            gap: 8px;
        }

        .btn-view-document,
        .btn-delete-document {
            padding: 6px 12px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
        }

        .btn-view-document {
            background: #2196F3;
            color: white;
        }

        .btn-save-product{
            background: #dea427;
            color: black;
            border: none;
            padding: 6px 12px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-edit-product {
            background: #6c757d;
            color: white;
            border: none;
            padding: 6px 12px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 600;
        }

        .product-wrapper.product-locked .product-subtab-content {
            opacity: 0.72;
        }

        .stone-name-matches {
            position: absolute;
            top: calc(100% + 4px);
            left: 0;
            right: 0;
            z-index: 1000;
            background: #fff;
            border: 1px solid #ccc;
            border-radius: 4px;
            max-height: 240px;
            overflow-y: auto;
            box-shadow: 0 6px 18px rgba(0, 0, 0, 0.18);
        }

        .btn-view-document:hover {
            background: #1976D2;
            transform: translateY(-1px);
        }

        .btn-delete-document {
            background: #f44336;
            color: white;
        }

        .btn-delete-document:hover {
            background: #d32f2f;
            transform: translateY(-1px);
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @media (max-width: 768px) {
            .nav-links {
                display: none;
            }

            .page-title {
                font-size: 24px;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .form-full {
                grid-column: 1;
            }

            .button-group {
                flex-direction: column;
            }

            .btn {
                width: 100%;
                text-align: center;
            }

            .product-entry-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }

            .btn-remove-product {
                width: 100%;
            }
        }

        /* PDF Document Styling - removed, will be redesigned from scratch */
    </style>
</head>
<body>
<?php require_once 'includes/navigation.php'; ?>

    <div class="container">
        <h1 class="page-title"><?php echo __('page_title_edit_freight'); ?></h1>

        <?php if (!empty($error)): ?>
            <div class="error-message">
                <strong>Error:</strong> <?php echo htmlspecialchars($error); ?>
                <p style="font-size: 0.9em; margin-top: 8px; opacity: 0.8;">If the error persists, please check the browser console (F12) for more details.</p>
            </div>
        <?php endif; ?>

        <?php if (!empty($success)): ?>
            <div class="success-message" style="background-color: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 12px 20px; border-radius: 4px; margin-bottom: 20px;">
                <strong>✓ Success:</strong> <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>

        <div class="form-container">
            <div id="freight-form-container">
                <!-- Hidden freight_id for allocation API calls -->
                <input type="hidden" name="freight_id" value="<?php echo htmlspecialchars($freight_id); ?>">

                <!-- Container Information -->
                <div class="form-section">
                    <h2 class="section-title">Container Information</h2>
                    <div class="form-grid">
                        <div class="form-group required">
                            <label for="container_number"><?php echo __('container_number_label'); ?></label>
                            <input type="text" id="container_number" name="container_number" value="<?php echo htmlspecialchars($container_number); ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="entry_bol_number"><?php echo __('entry_bol_number'); ?></label>
                            <input type="text" id="entry_bol_number" name="entry_bol_number" value="<?php echo htmlspecialchars($entry_bol_number); ?>">
                        </div>
                       <div class="form-group">
                            <label for="container_type">Container Type<?php //echo __('po_strategy'); ?></label>
                            <input type="text" id="container_type" name="container_type" value="<?php echo htmlspecialchars($container_type); ?>">
                        </div>
                        <div class="form-group">
                            <label for="container_code">Container Code<?php //echo __('po_strategy'); ?></label>
                            <input type="text" id="container_code" name="container_code" value="<?php echo htmlspecialchars($container_code); ?>">
                        </div>
                        <div class="form-group">
                            <label for="seal_code">Seal Code<?php //echo __('po_strategy'); ?></label>
                            <input type="text" id="seal_code" name="seal_code" value="<?php echo htmlspecialchars($seal_code); ?>">
                        </div>
                        <div class="form-group">
                            <label for="vendor"><?php echo __('vendor'); ?></label>
                            <input type="text" id="vendor" name="vendor" value="<?php echo htmlspecialchars($vendor); ?>">
                        </div>
                        <div class="form-group">
                            <label for="origin_port">Origin Port</label>
                            <input type="text" id="origin_port" name="origin_port" value="<?php echo htmlspecialchars($origin_port); ?>">
                        </div>
                        <div class="form-group">
                            <label for="origin_country">Origin Country</label>
                            <select id="origin_country" name="origin_country">
                                <option value="">-- Select Country --</option>
                                <?php foreach ($origin_countries as $country): ?>
                                    <option value="<?php echo htmlspecialchars($country); ?>" <?php echo $origin_country === $country ? 'selected' : ''; ?>><?php echo htmlspecialchars($country); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="status"><?php echo __('status_freight'); ?></label>
                            <select id="status" name="status">
                                <?php foreach (array_keys(getFreightStatusOptions()) as $freight_status): ?>
                                    <option value="<?php echo $freight_status; ?>" <?php echo $status === $freight_status ? 'selected' : ''; ?>><?php echo htmlspecialchars(__('status_' . $freight_status)); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Searchable Supplier Dropdown with Checkboxes -->
                    <div class="form-group form-full">
                        <label>Select Suppliers from Directory</label>

                        <!-- Search Input -->
                        <input type="text" id="supplier_search" placeholder="Search suppliers by name or country..." class="supplier-search-input">

                        <!-- Dropdown List with Checkboxes -->
                        <div class="suppliers-dropdown-container">
                            <div class="suppliers-list">
                                <?php
                                $suppliers_result = $conn->query("SELECT id, supplier_name, country FROM suppliers WHERE is_active = 1 ORDER BY supplier_name");
                                while ($sup = $suppliers_result->fetch_assoc()):
                                    $supplier_id = intval($sup['id']);
                                    $is_checked = in_array($supplier_id, $associated_supplier_ids, true);
                                    $supplier_display = htmlspecialchars($sup['supplier_name'] . ' (' . $sup['country'] . ')');
                                ?>
                                    <label class="supplier-dropdown-item">
                                        <input type="checkbox" name="supplier_ids[]" value="<?php echo $supplier_id; ?>" class="supplier-checkbox" data-supplier-name="<?php echo htmlspecialchars(strtolower($sup['supplier_name'])); ?>" data-supplier-country="<?php echo htmlspecialchars(strtolower($sup['country'])); ?>" <?php echo $is_checked ? 'checked' : ''; ?>>
                                        <span class="supplier-name"><?php echo $supplier_display; ?></span>
                                    </label>
                                <?php endwhile; ?>
                            </div>
                        </div>

                        <!-- Selected Suppliers Display (saved in DB) -->
                        <?php if (!empty($associated_supplier_ids)): ?>
                        <div class="selected-suppliers-display" style="margin-top: 15px;">
                            <strong style="color: #1a1a1a; display: block; margin-bottom: 10px;">Selected Suppliers:</strong>
                            <div class="supplier-tags-container">
                                <?php
                                // Display saved suppliers as tags
                                $saved_suppliers_stmt = $conn->prepare("SELECT id, supplier_name, country FROM suppliers WHERE id IN (" . implode(',', array_map('intval', $associated_supplier_ids)) . ")");
                                $saved_suppliers_stmt->execute();
                                $saved_result = $saved_suppliers_stmt->get_result();
                                while ($saved_sup = $saved_result->fetch_assoc()):
                                    $saved_display = htmlspecialchars($saved_sup['supplier_name'] . ' (' . $saved_sup['country'] . ')');
                                ?>
                                    <span class="supplier-tag">
                                        <?php echo $saved_display; ?>
                                    </span>
                                <?php endwhile; $saved_suppliers_stmt->close(); ?>
                            </div>
                        </div>
                        <?php endif; ?>

                        <!-- JS display for selections during editing -->
                        <div id="selected_suppliers_display_js" class="selected-suppliers-display" style="margin-top: 15px; display: none;">
                            <strong style="color: #1a1a1a; display: block; margin-bottom: 10px;">Selected Suppliers:</strong>
                            <div id="selected_suppliers_tags_js" class="supplier-tags-container"></div>
                        </div>
                    </div>
                    <div class="form-group" style="display: flex; gap: 10px; margin-top: 15px;">
                        <button type="button" class="btn btn-primary" onclick="saveSectionData('container')">Save Container Info</button>
                        <span id="container-save-status" style="padding: 8px 0;"></span>
                    </div>
                </div>

                <!-- Dates -->
                <div class="form-section">
                    <h2 class="section-title">Dates</h2>
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="order_date"><?php echo __('order_date_label'); ?></label>
                            <input type="date" id="order_date" name="order_date" value="<?php echo htmlspecialchars($order_date); ?>">
                        </div>
                        <div class="form-group">
                            <label for="ship_date"><?php echo __('ship_date_label'); ?></label>
                            <input type="date" id="ship_date" name="ship_date" value="<?php echo htmlspecialchars($ship_date); ?>">
                        </div>
                        <div class="form-group">
                            <label for="eta"><?php echo __('eta_label'); ?></label>
                            <input type="date" id="eta" name="eta" value="<?php echo htmlspecialchars($eta); ?>">
                        </div>
                        <div class="form-group">
                            <label for="reimbursement_date"><?php echo __('reimbursement_date'); ?></label>
                            <input type="date" id="reimbursement_date" name="reimbursement_date" value="<?php echo htmlspecialchars($reimbursement_date); ?>">
                        </div>
                    </div>
                    <div class="form-group" style="display: flex; gap: 10px; margin-top: 15px;">
                        <button type="button" class="btn btn-primary" onclick="saveSectionData('dates')">Save Dates</button>
                        <span id="dates-save-status" style="padding: 8px 0;"></span>
                    </div>
                </div>

                <!-- Container Costs -->
                <div class="form-section">
                    <h2 class="section-title">Container Costs</h2>
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="fob_cost_from_supplier">FOB - Cost from Supplier ($)</label>
                            <input type="number" id="fob_cost_from_supplier" name="fob_cost_from_supplier" min="0" step="0.01" placeholder="0.00" class="container-cost-input" value="<?php echo htmlspecialchars($freight['fob_cost_from_supplier'] ?? '0.00'); ?>">
                        </div>
                        <div class="form-group">
                            <label for="entry_fee">Entry Fee ($)</label>
                            <input type="number" id="entry_fee" name="entry_fee" min="0" step="0.01" placeholder="0.00" class="container-cost-input" value="<?php echo htmlspecialchars($freight['entry_fee'] ?? '0.00'); ?>">
                        </div>
                        <div class="form-group">
                            <label for="inspection_fee">Inspection Fee ($)</label>
                            <input type="number" id="inspection_fee" name="inspection_fee" min="0" step="0.01" placeholder="0.00" class="container-cost-input" value="<?php echo htmlspecialchars($freight['inspection_fee'] ?? '0.00'); ?>">
                        </div>
                        <div class="form-group">
                            <label for="isf_fee">ISF Fee ($)</label>
                            <input type="number" id="isf_fee" name="isf_fee" min="0" step="0.01" placeholder="0.00" class="container-cost-input" value="<?php echo htmlspecialchars($freight['isf_fee'] ?? '0.00'); ?>">
                        </div>
                        <div class="form-group">
                            <label for="transportation_fee">Transportation Fee ($)</label>
                            <input type="number" id="transportation_fee" name="transportation_fee" min="0" step="0.01" placeholder="0.00" class="container-cost-input" value="<?php echo htmlspecialchars($freight['transportation_fee'] ?? '0.00'); ?>">
                        </div>
                        <div class="form-group">
                            <label for="fuel_fee">Fuel Fee ($)</label>
                            <input type="number" id="fuel_fee" name="fuel_fee" min="0" step="0.01" placeholder="0.00" class="container-cost-input" value="<?php echo htmlspecialchars($freight['fuel_fee'] ?? '0.00'); ?>">
                        </div>
                        <div class="form-group">
                            <label for="labor_fee">Labor Fee ($)</label>
                            <input type="number" id="labor_fee" name="labor_fee" min="0" step="0.01" placeholder="0.00" class="container-cost-input" value="<?php echo htmlspecialchars($freight['labor_fee'] ?? '0.00'); ?>">
                        </div>
                        <div class="form-group">
                            <label for="container_fee">Container Fee ($)</label>
                            <input type="number" id="container_fee" name="container_fee" min="0" step="0.01" placeholder="0.00" class="container-cost-input" value="<?php echo htmlspecialchars($freight['container_fee'] ?? '0.00'); ?>">
                        </div>
                        <div class="form-group">
                            <label for="other_container_cost">Other ($)</label>
                            <input type="number" id="other_container_cost" name="other_container_cost" min="0" step="0.01" placeholder="0.00" class="container-cost-input" value="<?php echo htmlspecialchars($freight['other_container_cost'] ?? '0.00'); ?>">
                        </div>
                        <div class="form-group">
                            <label for="total_container_cost">Total Container Cost ($) <span style="color: #999; font-weight: 400;">auto-calculated</span></label>
                            <input type="number" id="total_container_cost" name="total_container_cost" min="0" step="0.01" placeholder="0.00" readonly style="background-color: #f5f5f5; color: #666;" value="<?php echo htmlspecialchars($freight['total_container_cost'] ?? '0.00'); ?>">
                        </div>
                    </div>
                    <div class="form-group" style="display: flex; gap: 10px; margin-top: 15px;">
                        <button type="button" class="btn btn-primary" onclick="saveSectionData('costs')">Save Container Costs</button>
                        <span id="costs-save-status" style="padding: 8px 0;"></span>
                    </div>
                </div>

                <!-- Products Section (Dynamic with Stacked Layout) -->
                    <div class="form-section">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; padding-bottom: 10px; border-bottom: 2px solid #d4af37;">
                            <h2 class="section-title" style="margin: 0; border: none; padding: 0;">Products</h2>
                            <button type="button" id="add_product_btn" class="btn btn-primary" style="padding: 8px 16px; font-size: 14px;">+ Add Product</button>
                        </div>

                        <!-- Products Container (Stacked) -->
                        <div id="products_tabs_container" style="display: none;">
                            <div id="products_container">
                                <!-- Product wrappers will be added here stacked vertically -->
                            </div>
                        </div>

                        <!-- Empty State -->
                        <div id="products_empty_state" style="text-align: center; padding: 40px; color: #999;">
                            <p>No products added yet. Click "+ Add Product" to get started.</p>
                        </div>
                    </div>


                <!-- Payment Information has been moved to individual product tabs -->

                <!-- Additional Notes -->
                <div class="form-section">
                    <h2 class="section-title">Additional Information</h2>
                    <div class="form-grid">
                        <div class="form-group form-full">
                            <label for="notes"><?php echo __('notes_label'); ?></label>
                            <textarea id="notes" name="notes"><?php echo htmlspecialchars($notes); ?></textarea>
                        </div>
                    </div>
                    <div class="form-group" style="display: flex; gap: 10px; margin-top: 15px;">
                        <button type="button" class="btn btn-primary" onclick="saveSectionData('notes')">Save Notes</button>
                        <span id="notes-save-status" style="padding: 8px 0;"></span>
                    </div>
                </div>

                <!-- PDF Documents Section -->
                <div class="form-section">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; padding-bottom: 10px; border-bottom: 2px solid #d4af37;">
                        <h2 class="section-title" style="margin: 0; border: none; padding: 0;">Documents</h2>
                        <button type="button" id="add_document_btn" class="btn btn-primary" style="padding: 8px 16px; font-size: 14px;">+ Add docs/images</button>
                    </div>

                    <!-- Documents to be uploaded (temporary) -->
                    <div id="new_documents_container" style="margin-bottom: 20px;">
                        <!-- New document entries will be added here -->
                    </div>

                    <!-- Empty State for new documents -->
                    <div id="new_documents_empty_state" style="text-align: center; padding: 20px; color: #999; font-size: 13px;">
                        <p>No documents added yet.</p>
                    </div>

                    <!-- Upload Button -->
                    <div class="form-group" style="display: flex; gap: 10px; margin-top: 15px;">
                        <button type="button" class="btn btn-primary" onclick="uploadDocumentsAjax()">Upload Documents & Images</button>
                        <span id="upload-status" style="padding: 8px 0; color: #666; font-size: 13px;">Click to upload selected files</span>
                    </div>

                    <!-- Existing Documents Display -->
                    <div id="existing_documents_section" style="margin-top: 30px; padding-top: 20px; border-top: 1px solid #e0e0e0; display: none;">
                        <h3 style="margin: 0 0 15px 0; color: #1a1a1a; font-weight: 600;">Uploaded Documents</h3>
                        <div id="existing_documents_list" style="margin-bottom: 15px;">
                            <!-- Existing documents will be listed here -->
                        </div>
                        <button type="button" id="download_all_zip_btn" class="btn btn-primary" style="background: #FF9800; padding: 10px 20px; border: none; color: white; border-radius: 4px; cursor: pointer; font-weight: 600;">⬇ Download All as ZIP</button>
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="button-group">
                    <a href="shipping_freight.php" class="btn btn-secondary">Back to Freight List</a>
                </div>
            </div>
        </div>
    </div>

    <footer>
        <p>&copy; <?php echo date('Y'); ?> Dardini Stock Manager</p>
    </footer>

    <script>
        const freightId = <?php echo $freight_id; ?>;
        const canHardDeleteInventoryProduct = <?php echo hasRole('admin') ? 'true' : 'false'; ?>;
        let productsAreSaved = <?php echo count($associated_products) > 0 ? 'true' : 'false'; ?>;
        const urlParamDir = ''
        const freightCategories = <?php echo json_encode($freight_categories, JSON_UNESCAPED_UNICODE); ?>;
        const stoneSearchTimers = new Map();

        function setFreightSectionOpen(section, isOpen) {
            const toggle = section.querySelector('.accordion-toggle');
            const content = section.querySelector('.accordion-content');
            if (!toggle || !content) return;

            section.classList.toggle('is-open', isOpen);
            toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            content.hidden = !isOpen;
        }

        function initializeFreightSectionAccordions() {
            document.querySelectorAll('#freight-form-container > .form-section').forEach((section, index) => {
                const firstElement = section.firstElementChild;
                const title = firstElement?.matches('.section-title')
                    ? firstElement
                    : firstElement?.querySelector('.section-title');
                if (!firstElement || !title) return;

                const content = document.createElement('div');
                content.className = 'accordion-content';
                content.id = `freight-section-content-${index}`;
                while (firstElement.nextSibling) {
                    content.appendChild(firstElement.nextSibling);
                }
                section.appendChild(content);

                section.classList.add('accordion-section');
                firstElement.classList.add('accordion-header');
                title.classList.add('accordion-toggle');
                title.setAttribute('role', 'button');
                title.setAttribute('tabindex', '0');
                title.setAttribute('aria-controls', content.id);

                const chevron = document.createElement('span');
                chevron.className = 'accordion-chevron';
                chevron.setAttribute('aria-hidden', 'true');
                chevron.textContent = '▼';
                title.appendChild(chevron);

                const toggleSection = () => setFreightSectionOpen(section, !section.classList.contains('is-open'));
                title.addEventListener('click', toggleSection);
                title.addEventListener('keydown', event => {
                    if (event.key === 'Enter' || event.key === ' ') {
                        event.preventDefault();
                        toggleSection();
                    }
                });

                setFreightSectionOpen(section, index === 0);
            });

            ['add_product_btn', 'add_document_btn'].forEach(buttonId => {
                document.getElementById(buttonId)?.addEventListener('click', event => {
                    const section = event.currentTarget.closest('.accordion-section');
                    if (section) setFreightSectionOpen(section, true);
                });
            });
        }

        initializeFreightSectionAccordions();

        // Section-specific save function
        function updateFormInputs(section, data) {
            console.log('Updating form inputs for section:', section, 'with data:', data);

            // Helper to safely update element value
            const setElementValue = (id, value) => {
                const el = document.getElementById(id);
                if (el) {
                    el.value = value || '';
                } else {
                    console.warn(`Element not found: ${id}`);
                }
            };

            switch(section) {
                case 'container':
                    if (data.container_number !== undefined)
                        setElementValue('container_number', data.container_number);
                    if (data.container_type !== undefined)
                        setElementValue('container_type', data.container_type);
                    if (data.container_code !== undefined)
                        setElementValue('container_code', data.container_code);
                    if (data.seal_code !== undefined)
                        setElementValue('seal_code', data.seal_code);
                    if (data.entry_bol_number !== undefined)
                        setElementValue('entry_bol_number', data.entry_bol_number);
                    if (data.vendor !== undefined)
                        setElementValue('vendor', data.vendor);
                    if (data.origin_port !== undefined)
                        setElementValue('origin_port', data.origin_port);
                    if (data.origin_country !== undefined)
                        setElementValue('origin_country', data.origin_country);
                    if (data.status !== undefined)
                        setElementValue('status', data.status);
                    break;

                case 'dates':
                    if (data.order_date !== undefined)
                        setElementValue('order_date', data.order_date);
                    if (data.ship_date !== undefined)
                        setElementValue('ship_date', data.ship_date);
                    if (data.eta !== undefined)
                        setElementValue('eta', data.eta);
                    if (data.reimbursement_date !== undefined)
                        setElementValue('reimbursement_date', data.reimbursement_date);
                    break;

                case 'costs':
                    if (data.fob_cost_from_supplier !== undefined)
                        setElementValue('fob_cost_from_supplier', data.fob_cost_from_supplier || '0.00');
                    if (data.entry_fee !== undefined)
                        setElementValue('entry_fee', data.entry_fee || '0.00');
                    if (data.inspection_fee !== undefined)
                        setElementValue('inspection_fee', data.inspection_fee || '0.00');
                    if (data.isf_fee !== undefined)
                        setElementValue('isf_fee', data.isf_fee || '0.00');
                    if (data.transportation_fee !== undefined)
                        setElementValue('transportation_fee', data.transportation_fee || '0.00');
                    if (data.fuel_fee !== undefined)
                        setElementValue('fuel_fee', data.fuel_fee || '0.00');
                    if (data.labor_fee !== undefined)
                        setElementValue('labor_fee', data.labor_fee || '0.00');
                    if (data.container_fee !== undefined)
                        setElementValue('container_fee', data.container_fee || '0.00');
                    if (data.other_container_cost !== undefined)
                        setElementValue('other_container_cost', data.other_container_cost || '0.00');
                    if (data.total_container_cost !== undefined)
                        setElementValue('total_container_cost', data.total_container_cost || '0.00');
                    break;

                case 'notes':
                    if (data.notes !== undefined)
                        setElementValue('notes', data.notes);
                    break;

                case 'products':
                    // Products are more complex - handled separately
                    console.log('Products updated in database, count:', data.products?.length || 0);
                    break;

                default:
                    console.log('Unknown section for form update:', section);
            }
        }

        function saveSectionData(section) {
            const statusElementId = section + '-save-status';
            const statusEl = document.getElementById(statusElementId);

            if (!statusEl) {
                alert('Status element not found for section: ' + section);
                return;
            }

            statusEl.textContent = 'Saving...';
            statusEl.style.color = '#007bff';

            let endpoint = '';
            let data = {};
            

            try {
                switch(section) {
                    case 'container':
                        endpoint = urlParamDir+'/api/save_freight_container.php';
                        data = {
                            freight_id: freightId,
                            container_number: document.getElementById('container_number')?.value || '',
                            container_type: document.getElementById('container_type')?.value || '',
                            container_code: document.getElementById('container_code')?.value || '',
                            seal_code: document.getElementById('seal_code')?.value || '',
                            entry_bol_number: document.getElementById('entry_bol_number')?.value || '',
                            vendor: document.getElementById('vendor')?.value || '',
                            origin_port: document.getElementById('origin_port')?.value || '',
                            origin_country: document.getElementById('origin_country')?.value || '',
                            status: document.getElementById('status')?.value || '',
                            suppliers: Array.from(document.querySelectorAll('.supplier-checkbox:checked')).map(cb => cb.value)
                        };
                        break;

                    case 'dates':
                        endpoint = urlParamDir+'/api/save_freight_dates.php';
                        data = {
                            freight_id: freightId,
                            order_date: document.getElementById('order_date')?.value || '',
                            ship_date: document.getElementById('ship_date')?.value || '',
                            eta: document.getElementById('eta')?.value || '',
                            reimbursement_date: document.getElementById('reimbursement_date')?.value || ''
                        };
                        break;

                    case 'costs':
                        endpoint = urlParamDir+'/api/save_freight_costs.php';
                        data = {
                            freight_id: freightId,
                            fob_cost_from_supplier: parseFloat(document.getElementById('fob_cost_from_supplier')?.value || 0),
                            entry_fee: parseFloat(document.getElementById('entry_fee')?.value || 0),
                            inspection_fee: parseFloat(document.getElementById('inspection_fee')?.value || 0),
                            isf_fee: parseFloat(document.getElementById('isf_fee')?.value || 0),
                            transportation_fee: parseFloat(document.getElementById('transportation_fee')?.value || 0),
                            fuel_fee: parseFloat(document.getElementById('fuel_fee')?.value || 0),
                            labor_fee: parseFloat(document.getElementById('labor_fee')?.value || 0),
                            container_fee: parseFloat(document.getElementById('container_fee')?.value || 0),
                            other_container_cost: parseFloat(document.getElementById('other_container_cost')?.value || 0),
                            total_container_cost: parseFloat(document.getElementById('total_container_cost')?.value || 0)
                        };
                        break;

                    case 'products':
                        endpoint = urlParamDir+'/api/save_freight_products.php';
                        const products = [];
                        document.querySelectorAll('.product-wrapper[data-product-id]').forEach(wrapper => {
                            if (wrapper.dataset.locked === '1') return;
                            const productId = wrapper.dataset.productId;
                            const product = collectProductData(productId);
                            if (product) products.push(product);
                        });
                        if (products.length === 0) {
                            statusEl.textContent = 'All inventory products are locked. Use Edit Product to unlock one.';
                            statusEl.style.color = '#6c757d';
                            return;
                        }
                        data = {
                            freight_id: freightId,
                            products: products
                        };
                        break;

                    case 'notes':
                        endpoint = urlParamDir+'/api/save_freight_notes.php';
                        data = {
                            freight_id: freightId,
                            notes: document.getElementById('notes')?.value || ''
                        };
                        break;

                    default:
                        alert('Unknown section: ' + section);
                        return;
                }

                // Make AJAX request
                console.log('=== SAVE DEBUG ===');
                console.log('Section:', section);
                console.log('Endpoint:', endpoint);
                console.log('Payload:', JSON.stringify(data, null, 2));

                fetch(endpoint, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify(data)
                })
                .then(response => {
                    console.log('Response status:', response.status);
                    console.log('Response headers:', response.headers.get('content-type'));
                    return response.text(); // Get raw text first
                })
                .then(text => {
                    console.log('Raw response:', text);
                    try {
                        const result = JSON.parse(text); // Parse manually to see exact error
                        console.log('Parsed result:', result);

                        if (result.success) {
                            statusEl.textContent = '✓ Saved successfully';
                            statusEl.style.color = '#28a745';

                            // Update form inputs with saved values
                            if (result.data) {
                                updateFormInputs(section, result.data);
                            }

                            // Auto-refresh page after products save to load new IDs
                            if (section === 'products') {
                                statusEl.textContent = '✓ Saved successfully - Refreshing...';
                                setTimeout(() => {
                                    window.location.reload();
                                }, 1000);
                                return; // Exit early, page will reload
                            }

                            // Clear success message after 3 seconds
                            setTimeout(() => {
                                statusEl.textContent = '';
                            }, 3000);
                        } else {
                            statusEl.textContent = '✗ Error: ' + (result.error || 'Unknown error');
                            statusEl.style.color = '#dc3545';
                        }
                    } catch (parseError) {
                        console.error('JSON parse error:', parseError);
                        console.error('Attempted to parse:', text);
                        statusEl.textContent = '✗ Error: ' + parseError.message;
                        statusEl.style.color = '#dc3545';
                    }
                })
                .catch(error => {
                    console.error('Fetch error:', error);
                    statusEl.textContent = '✗ Error: ' + error.message;
                    statusEl.style.color = '#dc3545';
                });

            } catch (e) {
                statusEl.textContent = '✗ Error: ' + e.message;
                statusEl.style.color = '#dc3545';
                console.error('Error preparing save data:', e);
            }
        }

        // Helper function to collect product data
        function collectProductData(productId) {
            // This function collects all form fields for a specific product
            // Fields use naming pattern: products[productId][fieldname]
            const productWrapper = document.querySelector(`.product-wrapper[data-product-id="${productId}"]`);
            if (!productWrapper) return null;

            const getData = (selector) => {
                const el = productWrapper.querySelector(selector);
                return el ? el.value : '';
            };

            return {
                stone_name: getData(`input[name*="[stone_name]"]`),
                product_name: getData(`input[name*="[stone_name]"]`),
                category_id: getData(`select[name*="[category_id]"]`),
                category_node_id: getData(`select[name*="[subcategory_id]"]`) || getData(`select[name*="[category_id]"]`),
                subcategory_id: getData(`select[name*="[subcategory_id]"]`),
                declared_customs_value: getData(`input[name*="[customs_value]"]`),
                incoterm: getData(`select[name*="[incoterm]"]`),
                units_ordered: getData(`input[name*="[units_ordered]"]`),
                unit_cost: getData(`input[name*="[unit_cost]"]`),
                total_product_cost: getData(`input[name*="[total_product_cost]"]`),
                freight_cost: getData(`input[name*="[freight_cost]"]`),
                duty_tariff_cost: getData(`input[name*="[duty_cost]"]`),
                other_fees: getData(`input[name*="[other_fees]"]`),
                total_landed_cost: getData(`input[name*="[total_landed_cost]"]`),
                fob_cost_from_supplier: getData(`input[name*="[fob_cost_from_supplier]"]`),
                entry_fee: getData(`input[name*="[entry_fee]"]`),
                inspection_fee: getData(`input[name*="[inspection_fee]"]`),
                isf_fee: getData(`input[name*="[isf_fee]"]`),
                transportation_fee: getData(`input[name*="[transportation_fee]"]`),
                fuel_fee: getData(`input[name*="[fuel_fee]"]`),
                labor_fee: getData(`input[name*="[labor_fee]"]`),
                container_fee: getData(`input[name*="[container_fee]"]`),
                other_container_cost: getData(`input[name*="[other_container_cost]"]`),
                total_container_cost: getData(`input[name*="[total_container_cost]"]`),
                paid_to_vendor: getData(`select[name*="[paid_to_vendor]"]`),
                paid_by_whom: getData(`input[name*="[paid_by_whom]"]`),
                owed_to: getData(`input[name*="[owed_to]"]`),
                reimbursed: getData(`select[name*="[reimbursed]"]`),
                reimbursement_date: getData(`input[name*="[reimbursement_date]"]`),
                invoice_number: getData(`input[name*="[invoice_number]"]`),
                invoice_link: getData(`input[name*="[invoice_link]"]`),
                final_payment_status: getData(`input[name*="[final_payment_status]"]`),
                proforma_invoice_link: getData(`input[name*="[proforma_invoice_link]"]`),
                // Final landed cost per unit (calculated client-side)
                final_landed_cost_per_unit: getData(`input[name*="[final_landed_cost_per_unit]"]`),
                specifications: Array.from(productWrapper.querySelectorAll('.product-specification-input')).map(input => ({
                    category_custom_field_id: input.dataset.definitionId || null,
                    field_name: input.dataset.fieldName,
                    field_label: input.dataset.fieldLabel,
                    field_type: input.dataset.fieldType,
                    field_value: input.value
                })),
                // Inventory tracking fields
                inserted_to_stock: getData(`input[name*="[inserted_to_stock]"]`) || '0',
                stock_id: getData(`input[name*="[stock_id]"]`) || null,
                inventory_edit_confirmed: getData('input.inventory-edit-confirmed') === '1',
                // Product database ID (critical for updates and notes)
                id: getData('input.product-db-id') || null
            };
        }

        // Debug form submission
        console.log('=== FORM DEBUGGING INITIALIZED ===');
        // Form now only used for document uploads - all other data saved via AJAX

        // Supplier checkboxes functionality with dynamic tags display
        // Checkboxes automatically send data in supplier_ids[] array on form submission
        // PHP displays saved suppliers as tags, JS shows selections during editing

        function updateSupplierTagsDisplay() {
            const supplierCheckboxes = document.querySelectorAll('.supplier-checkbox');
            const selectedSuppliers = [];

            supplierCheckboxes.forEach(checkbox => {
                if (checkbox.checked) {
                    const supplierName = checkbox.nextElementSibling.textContent.trim();
                    selectedSuppliers.push(supplierName);
                }
            });

            const displayDiv = document.getElementById('selected_suppliers_display_js');
            const tagsContainer = document.getElementById('selected_suppliers_tags_js');

            if (selectedSuppliers.length > 0) {
                displayDiv.style.display = 'block';
                tagsContainer.innerHTML = selectedSuppliers.map(name => `
                    <span class="supplier-tag">${name}</span>
                `).join('');
            } else {
                displayDiv.style.display = 'none';
                tagsContainer.innerHTML = '';
            }
        }

        // Add event listeners to supplier checkboxes for real-time display
        const supplierCheckboxes = document.querySelectorAll('.supplier-checkbox');
        supplierCheckboxes.forEach(checkbox => {
            checkbox.addEventListener('change', updateSupplierTagsDisplay);
        });

        console.log('Supplier checkboxes ready - dynamic display and automatic form submission handling enabled');

        // Supplier Search Functionality
        const supplierSearchInput = document.getElementById('supplier_search');
        if (supplierSearchInput) {
            supplierSearchInput.addEventListener('input', function() {
                const searchText = this.value.toLowerCase().trim();
                const supplierItems = document.querySelectorAll('.supplier-dropdown-item');

                supplierItems.forEach(item => {
                    const checkbox = item.querySelector('.supplier-checkbox');
                    const supplierName = checkbox.getAttribute('data-supplier-name') || '';
                    const supplierCountry = checkbox.getAttribute('data-supplier-country') || '';

                    const matches = supplierName.includes(searchText) || supplierCountry.includes(searchText);

                    if (matches || searchText === '') {
                        item.classList.remove('hidden');
                    } else {
                        item.classList.add('hidden');
                    }
                });
            });
        }

        // Document Upload Management
        let documentCount = 0;
        const newDocumentsContainer = document.getElementById('new_documents_container');
        const newDocumentsEmptyState = document.getElementById('new_documents_empty_state');
        const existingDocumentsSection = document.getElementById('existing_documents_section');
        const existingDocumentsList = document.getElementById('existing_documents_list');
        const addDocumentBtn = document.getElementById('add_document_btn');
        const downloadAllZipBtn = document.getElementById('download_all_zip_btn');

        // Add new document entry
        if (addDocumentBtn) {
            addDocumentBtn.addEventListener('click', function(e) {
                e.preventDefault();
                addDocumentEntry();
            });
        }

        function addDocumentEntry() {
            documentCount++;
            const entryId = 'document_' + documentCount;

            const entry = document.createElement('div');
            entry.className = 'document-entry';
            entry.id = entryId;
            entry.innerHTML = `
                <div class="document-entry-content">
                    <div style="display: flex; gap: 12px;">
                        <div class="document-file-input" style="flex: 1;">
                            <label for="${entryId}_file">Select File (PDF or Image)</label>
                            <input type="file" id="${entryId}_file" name="document_files[]" accept=".pdf,.jpg,.jpeg,.png,.gif,.webp" class="document-file-input-field" data-entry-id="${entryId}">
                            <div class="document-file-size" id="${entryId}_size"></div>
                        </div>
                        <div class="document-name-input" style="flex: 1;">
                            <label for="${entryId}_name">Document Name (Optional)</label>
                            <input type="text" id="${entryId}_name" name="document_names[]" placeholder="e.g., Invoice, Receipt" class="document-name-input-field" data-entry-id="${entryId}">
                        </div>
                    </div>
                    <button type="button" class="btn-remove-document" onclick="removeDocumentEntry('${entryId}')">Remove</button>
                </div>
            `;

            newDocumentsContainer.appendChild(entry);
            newDocumentsEmptyState.style.display = 'none';

            // Add file change listener
            const fileInput = document.getElementById(entryId + '_file');
            fileInput.addEventListener('change', function() {
                validateDocumentFile(this, entryId);
            });
        }

        function validateDocumentFile(fileInput, entryId) {
            const MAX_FILE_SIZE = 3 * 1024 * 1024; // 3MB
            const sizeDisplay = document.getElementById(entryId + '_size');

            if (fileInput.files && fileInput.files.length > 0) {
                const file = fileInput.files[0];
                const fileSizeMB = (file.size / 1024 / 1024).toFixed(2);
                const fileSizeKB = (file.size / 1024).toFixed(2);

                if (file.size > MAX_FILE_SIZE) {
                    sizeDisplay.textContent = `✗ ${file.name} (${fileSizeMB}MB exceeds 3MB limit)`;
                    sizeDisplay.classList.remove('success');
                    sizeDisplay.classList.add('error');
                    fileInput.value = ''; // Clear the input
                } else {
                    sizeDisplay.textContent = `✓ ${file.name} (${fileSizeKB}KB)`;
                    sizeDisplay.classList.remove('error');
                    sizeDisplay.classList.add('success');
                }
            }
        }

        window.removeDocumentEntry = function(entryId) {
            const entry = document.getElementById(entryId);
            if (entry) {
                entry.style.animation = 'slideIn 0.3s ease-in-out reverse';
                setTimeout(() => {
                    entry.remove();
                    if (newDocumentsContainer.children.length === 0) {
                        newDocumentsEmptyState.style.display = 'block';
                    }
                }, 300);
            }
        };

        // Upload documents via AJAX
        window.uploadDocumentsAjax = async function() {
            const statusEl = document.getElementById('upload-status');

            // Collect all files from document entries
            const fileInputs = document.querySelectorAll('.document-file-input-field');
            const formData = new FormData();
            let fileCount = 0;

            fileInputs.forEach(input => {
                if (input.files && input.files.length > 0) {
                    formData.append('files[]', input.files[0]);
                    fileCount++;
                }
            });

            if (fileCount === 0) {
                statusEl.textContent = 'Please select at least one file to upload';
                statusEl.style.color = '#f44336';
                return;
            }

            // Add freight_id
            formData.append('freight_id', freightId);

            // Show loading state
            statusEl.textContent = `Uploading ${fileCount} file(s)...`;
            statusEl.style.color = '#2196F3';

            try {
                const response = await fetch(urlParamDir + '/api/upload_freight_documents.php', {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();

                if (result.success) {
                    statusEl.textContent = result.message;
                    statusEl.style.color = '#4CAF50';

                    // Clear document entries
                    newDocumentsContainer.innerHTML = '';
                    newDocumentsEmptyState.style.display = 'block';

                    // Reload existing documents
                    loadExistingDocuments();

                    // Show any errors if partial upload
                    if (result.errors && result.errors.length > 0) {
                        console.warn('Upload errors:', result.errors);
                    }
                } else {
                    statusEl.textContent = 'Upload failed: ' + result.error;
                    statusEl.style.color = '#f44336';

                    if (result.errors && result.errors.length > 0) {
                        console.error('Upload errors:', result.errors);
                    }
                }
            } catch (error) {
                console.error('Upload error:', error);
                statusEl.textContent = 'Upload failed: ' + error.message;
                statusEl.style.color = '#f44336';
            }
        };

        // Load existing documents on page load
        window.addEventListener('load', function() {
            loadExistingDocuments();
        });

        function loadExistingDocuments() {
            const freightId = new URLSearchParams(window.location.search).get('id');
            if (freightId) {
                // Fetch existing documents from database
                fetch(`edit_freight_new.php?action=get_documents&id=${freightId}`)
                    .then(response => response.json())
                    .then(data => {
                        if (data.documents && data.documents.length > 0) {
                            existingDocumentsSection.style.display = 'block';
                            displayExistingDocuments(data.documents);
                        } else {
                            existingDocumentsSection.style.display = 'none';
                        }
                    })
                    .catch(error => console.log('No existing documents or error loading:', error));
            }
        }

        function displayExistingDocuments(documents) {
            existingDocumentsList.innerHTML = '';
            documents.forEach(doc => {
                const item = document.createElement('div');
                item.className = 'existing-document-item';
                item.innerHTML = `
                    <div class="existing-document-info">
                        <div class="existing-document-name">${doc.document_name}</div>
                        <div class="existing-document-meta">
                            Size: ${(doc.file_size / 1024).toFixed(2)} KB | Uploaded: ${new Date(doc.created_at).toLocaleDateString()}
                        </div>
                    </div>
                    <div class="existing-document-actions">
                        <a href="${doc.file_path}" target="_blank" class="btn-view-document">View</a>
                        <button type="button" class="btn-delete-document" onclick="deleteDocument(${doc.id}, '${doc.document_name}')">Delete</button>
                    </div>
                `;
                existingDocumentsList.appendChild(item);
            });
        }

        window.deleteDocument = function(docId, docName) {
            if (confirm(`Are you sure you want to delete "${docName}"?`)) {
                const freightId = new URLSearchParams(window.location.search).get('id');
                fetch(`edit_freight_new.php?action=delete_document`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `id=${docId}&freight_id=${freightId}`
                })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            loadExistingDocuments();
                        } else {
                            alert('Failed to delete document: ' + data.error);
                        }
                    })
                    .catch(error => {
                        console.error('Delete error:', error);
                        alert('Error deleting document');
                    });
            }
        };

        // Download all as ZIP
        if (downloadAllZipBtn) {
            downloadAllZipBtn.addEventListener('click', function(e) {
                e.preventDefault();
                const freightId = new URLSearchParams(window.location.search).get('id');
                window.location.href = `edit_freight_new.php?action=download_zip&id=${freightId}`;
            });
        }

        // Dynamic Products Handler with Stacked Layout and Sub-Tabs
        let productCount = 0;
        const contentContainer = document.getElementById('products_container');
        const tabsWrapper = document.getElementById('products_tabs_container');
        const emptyState = document.getElementById('products_empty_state');

        document.getElementById('add_product_btn').addEventListener('click', function(e) {
            e.preventDefault();
            addProductEntry();
        });

        function addProductEntry(productData = null) {
            productCount++;
            const productId = productCount;
            const isInInventory = Number(productData?.inserted_to_stock || 0) === 1;
            const categoryId = productData?.category_id || freightCategories.find(category => category.name.trim().toLowerCase() === 'uncategorized')?.id || '';

            console.log('addProductEntry - productId:', productId, 'productData.id:', productData?.id, 'productData:', productData);

            const productWrapper = document.createElement('div');
            productWrapper.className = 'product-wrapper';
            productWrapper.dataset.productId = productId;

            const html = `
                <div class="product-header">
                    <span class="product-title">
                        Product #${productId}
                        ${isInInventory && productData?.stock_id ? `<br><small style="font-weight: normal;"><a href="inventory.php?search=${encodeURIComponent(productData.stock_sku || '')}" target="_blank">DIMS Inventory</a>${productData?.woocommerce_product_id ? ` · <a href="../admin/edit-product.php?id=${productData.woocommerce_product_id}" target="_blank">Admin Product</a>` : ''}</small>` : ''}
                    </span>
                    <button type="button" class="btn-save-product" data-product-id="${productId}" onclick="saveIndividualProduct(${productId})" ${isInInventory ? 'style="display:none;"' : ''}>
                        Save Product
                    </button>
                    <button type="button" class="btn-edit-product" onclick="unlockInventoryProduct(${productId})" ${isInInventory ? '' : 'style="display:none;"'}>
                        Edit Product
                    </button>
                    <button type="button" class="btn-insert-inventory"
                            data-product-id="${productId}"
                            data-product-db-id="${productData?.id || 0}"
                            onclick="insertToInventory(${productId}, this)"
                            ${!productData?.id || isInInventory || !productData?.units_ordered || productData?.units_ordered == 0 ? 'disabled' : ''}>
                        ${isInInventory ? '✓ In Inventory' : (!productData?.id ? 'Save First' : (!productData?.units_ordered || productData?.units_ordered == 0 ? 'No Units' : 'Add to Inventory'))}
                    </button>
                    <button type="button" class="btn-remove-product" onclick="removeProduct(${productId})">Remove Product</button>
                </div>

                <div class="product-subtabs" data-product-id="${productId}">
                    <div class="product-subtab active" onclick="switchSubTab(${productId}, 'info')">Product Info</div>
                    <div class="product-subtab" onclick="switchSubTab(${productId}, 'specs')">Specifications</div>
                    <div class="product-subtab" onclick="switchSubTab(${productId}, 'costs')">Costs & Pricing</div>
                    <div class="product-subtab" onclick="switchSubTab(${productId}, 'payment')">Payment Info</div>
                </div>

                <!-- Hidden database product ID for allocation matching -->
                <input type="hidden" class="product-db-id" value="${productData?.id || ''}">
                <input type="hidden" class="linked-stock-id" value="${productData?.stock_id || ''}">
                <input type="hidden" name="products[${productId}][inserted_to_stock]" value="${productData?.inserted_to_stock || 0}">
                <input type="hidden" name="products[${productId}][stock_id]" value="${productData?.stock_id || ''}">
                <input type="hidden" class="inventory-edit-confirmed" value="0">

                <!-- Product Info Content (active by default) -->
                <div class="product-subtab-content active" data-subtab="info" data-product-id="${productId}">
                    <div class="product-form-grid">
                        <div class="product-form-group">
                            <label>Stone Name</label>
                            <input type="text" class="stone-name-input" name="products[${productId}][stone_name]" autocomplete="off" placeholder="Start typing a Stone Name" value="${escapeHtml(productData?.stone_name || productData?.name || productData?.product_name || '')}" oninput="searchStoneNames(${productId}, this.value)">
                            <div class="stone-name-matches" data-product-id="${productId}" style="display:none;"></div>
                        </div>
                        <div class="product-form-group">
                            <label>Category</label>
                            <select class="product-category" name="products[${productId}][category_id]" onchange="productCategoryChanged(${productId})">
                                <option value="">Select a category</option>
                                ${freightCategories.map(category => `<option value="${category.id}" ${Number(categoryId) === Number(category.id) ? 'selected' : ''}>${escapeHtml(category.name)}</option>`).join('')}
                            </select>
                        </div>
                        <div class="product-form-group">
                            <label>Subcategory</label>
                            <select class="product-subcategory" name="products[${productId}][subcategory_id]" onchange="productSubcategoryChanged(${productId})">
                                <option value="">Select a subcategory</option>
                            </select>
                            <button type="button" class="btn btn-secondary create-subcategory-btn" onclick="createSubcategoryFromStone(${productId})" style="display:none; margin-top:8px;">Add as New Subcategory</button>
                        </div>
                    </div>
                </div>

                <!-- Physical Specifications Content -->
                <div class="product-subtab-content" data-subtab="specs" data-product-id="${productId}">
                    <div class="product-form-grid product-specifications" data-product-id="${productId}"></div>
                </div>

                <!-- Costs & Pricing Content -->
                <div class="product-subtab-content" data-subtab="costs" data-product-id="${productId}">
                    <div class="product-form-grid">
                        <div class="product-form-group">
                            <label>Declared Customs Value ($)</label>
                            <input type="number" min="0" name="products[${productId}][customs_value]" step="0.01" placeholder="0.00" value="${productData?.customs_value || productData?.declared_customs_value || ''}">
                        </div>
                        <div class="product-form-group">
                            <label>Incoterm</label>
                            <select name="products[${productId}][incoterm]">
                                <option value="">Select...</option>
                                <option value="FOB" ${productData?.incoterm === 'FOB' ? 'selected' : ''}>FOB</option>
                                <option value="EXW" ${productData?.incoterm === 'EXW' ? 'selected' : ''}>EXW</option>
                                <option value="CIF" ${productData?.incoterm === 'CIF' ? 'selected' : ''}>CIF</option>
                            </select>
                        </div>
                        <div class="product-form-group">
                            <label>Units Ordered</label>
                            <input type="number" min="0" name="products[${productId}][units_ordered]" step="1" placeholder="0" class="product-input" data-product-id="${productId}" data-field="units_ordered" value="${productData?.units_ordered || ''}">
                        </div>
                        <div class="product-form-group">
                            <label>Unit Cost ($)</label>
                            <input type="number" min="0" name="products[${productId}][unit_cost]" step="0.01" placeholder="0.00" class="product-input" data-product-id="${productId}" data-field="unit_cost" value="${productData?.unit_cost || ''}">
                        </div>
                        <div class="product-form-group">
                            <label>Total Product Cost ($) <span style="color: #999; font-weight: 400;">auto-calculated</span></label>
                            <input type="number" name="products[${productId}][total_product_cost]" step="0.01" placeholder="0.00" readonly style="background-color: #f5f5f5; color: #666;" class="product-total-cost" data-product-id="${productId}" value="${productData?.total_cost || productData?.total_product_cost || ''}">
                        </div>
                        <div class="product-form-group">
                            <label>Freight Cost ($)</label>
                            <input type="number" min="0" name="products[${productId}][freight_cost]" step="0.01" placeholder="0.00" class="product-input" data-product-id="${productId}" data-field="freight_cost" value="${productData?.freight_cost || ''}">
                        </div>
                        <div class="product-form-group">
                            <label>Duty/Tariff Cost <span style="color: #999; font-weight: 400;">(enter % e.g. 5% or $ e.g. 250)</span></label>
                            <input type="text" name="products[${productId}][duty_cost]" placeholder="e.g., 5% or 250" class="product-input" data-product-id="${productId}" data-field="duty_cost" value="${productData?.duty_cost || productData?.duty_tariff_cost || ''}">
                        </div>
                        <div class="product-form-group">
                            <label>Other Fees ($)</label>
                            <input type="number" min="0" name="products[${productId}][other_fees]" step="0.01" placeholder="0.00" class="product-input" data-product-id="${productId}" data-field="other_fees" value="${productData?.other_fees || ''}">
                        </div>
                        <div class="product-form-group">
                            <label>Total Landed Cost ($) <span style="color: #999; font-weight: 400;">auto-calculated</span></label>
                            <input type="number" name="products[${productId}][total_landed_cost]" step="0.01" placeholder="0.00" readonly style="background-color: #f5f5f5; color: #666;" class="product-landed-cost" data-product-id="${productId}" value="${productData?.landed_cost || productData?.total_landed_cost || ''}">
                        </div>
                        <div class="product-form-group">
                            <label>Final Landed Cost per Unit ($) <span style="color: #999; font-weight: 400;">auto-calculated</span></label>
                            <input type="number" name="products[${productId}][final_landed_cost_per_unit]" step="0.01" placeholder="0.00" readonly style="background-color: #f0f8ff; color: #333; border: 2px solid #d4af37;" class="product-final-landed-cost-per-unit" data-product-id="${productId}" value="${productData?.final_landed_cost_per_unit || ''}">
                        </div>
                    </div>
                </div>

                <!-- Payment Info Tab -->
                <div class="product-subtab-content" data-subtab="payment" data-product-id="${productId}">
                    <div class="product-form-grid">
                        <div class="product-form-group">
                            <label>Paid to Vendor?</label>
                            <select name="products[${productId}][paid_to_vendor]" class="product-field" data-product-id="${productId}">
                                <option value="">Select...</option>
                                <option value="Yes" ${productData?.paid_to_vendor === 'Yes' ? 'selected' : ''}>Yes</option>
                                <option value="No" ${productData?.paid_to_vendor === 'No' ? 'selected' : ''}>No</option>
                            </select>
                        </div>
                        <div class="product-form-group">
                            <label>Paid By Whom</label>
                            <input type="text" name="products[${productId}][paid_by_whom]" class="product-field" data-product-id="${productId}" placeholder="e.g., John Doe" value="${productData?.paid_by_whom || ''}">
                        </div>
                        <div class="product-form-group">
                            <label>Owed To</label>
                            <input type="text" name="products[${productId}][owed_to]" class="product-field" data-product-id="${productId}" placeholder="e.g., Supplier Name" value="${productData?.owed_to || ''}">
                        </div>
                        <div class="product-form-group">
                            <label>Reimbursed?</label>
                            <select name="products[${productId}][reimbursed]" class="product-field" data-product-id="${productId}">
                                <option value="">Select...</option>
                                <option value="Yes" ${productData?.reimbursed === 'Yes' ? 'selected' : ''}>Yes</option>
                                <option value="No" ${productData?.reimbursed === 'No' ? 'selected' : ''}>No</option>
                            </select>
                        </div>
                        <div class="product-form-group">
                            <label>Reimbursement Date</label>
                            <input type="date" name="products[${productId}][reimbursement_date]" class="product-field" data-product-id="${productId}" value="${productData?.reimbursement_date || ''}">
                        </div>
                        <div class="product-form-group">
                            <label>Invoice Number</label>
                            <input type="text" name="products[${productId}][invoice_number]" class="product-field" data-product-id="${productId}" placeholder="e.g., INV-001" value="${productData?.invoice_number || ''}">
                        </div>
                        <div class="product-form-group form-full">
                            <label>Invoice Link</label>
                            <input type="url" name="products[${productId}][invoice_link]" class="product-field" data-product-id="${productId}" placeholder="https://..." value="${productData?.invoice_link || ''}">
                        </div>
                        <div class="product-form-group">
                            <label>Final Payment Status</label>
                            <input type="text" name="products[${productId}][final_payment_status]" class="product-field" data-product-id="${productId}" placeholder="e.g., Paid, Pending" value="${productData?.final_payment_status || ''}">
                        </div>
                        <div class="product-form-group form-full">
                            <label>Proforma Invoice Link</label>
                            <input type="url" name="products[${productId}][proforma_invoice_link]" class="product-field" data-product-id="${productId}" placeholder="https://..." value="${productData?.proforma_invoice_link || ''}">
                        </div>
                    </div>
                </div>

                </div>
            `;

            productWrapper.innerHTML = html;
            contentContainer.appendChild(productWrapper);

            tabsWrapper.style.display = '';
            emptyState.style.display = 'none';

            // Attach calculation listeners to newly added product inputs
            attachProductCalculationListeners();

            populateProductSubcategories(productId, categoryId, productData?.subcategory_id || (categoryById(categoryId)?.name.trim().toLowerCase() === 'uncategorized' ? categoryId : ''));
            renderProductSpecifications(productId, productData?.specifications || []);

            // Trigger initial calculation for loaded products
            if (productData) {
                calculateProductCosts(productId);
            }
            setProductLockState(productId, isInInventory);
        }

        function categoryById(categoryId) {
            return freightCategories.find(category => Number(category.id) === Number(categoryId));
        }

        function setProductLockState(productId, locked) {
            const wrapper = document.querySelector(`.product-wrapper[data-product-id="${productId}"]`);
            if (!wrapper) return;
            wrapper.dataset.locked = locked ? '1' : '0';
            wrapper.classList.toggle('product-locked', locked);
            wrapper.querySelectorAll('.product-subtab-content input:not([type="hidden"]), .product-subtab-content select, .product-subtab-content textarea, .product-subtab-content button').forEach(control => {
                control.disabled = locked;
            });
            const saveButton = wrapper.querySelector('.btn-save-product');
            const editButton = wrapper.querySelector('.btn-edit-product');
            if (saveButton) saveButton.style.display = locked ? 'none' : '';
            if (editButton) editButton.style.display = locked ? '' : 'none';
            if (locked) wrapper.querySelector('.inventory-edit-confirmed').value = '0';
        }

        function unlockInventoryProduct(productId) {
            const wrapper = document.querySelector(`.product-wrapper[data-product-id="${productId}"]`);
            if (!wrapper) return;
            const productName = wrapper.querySelector('.stone-name-input')?.value || 'this product';
            if (!confirm(`"${productName}" is already in DIMS inventory. Saving edits here will also update the linked DIMS inventory product, but will not change its quantity, stock status, or WooCommerce product. Continue?`)) return;
            wrapper.querySelector('.inventory-edit-confirmed').value = '1';
            setProductLockState(productId, false);
        }

        function populateProductSubcategories(productId, categoryId, selectedId = '') {
            const wrapper = document.querySelector(`.product-wrapper[data-product-id="${productId}"]`);
            const select = wrapper?.querySelector('.product-subcategory');
            if (!select) return;
            const category = categoryById(categoryId);
            select.innerHTML = '<option value="">Select a subcategory</option>';
            (category?.subcategories || []).forEach(subcategory => {
                const option = document.createElement('option');
                option.value = subcategory.id;
                option.textContent = subcategory.label || subcategory.name;
                option.selected = Number(subcategory.id) === Number(selectedId);
                select.appendChild(option);
            });
        }

        function renderProductSpecifications(productId, specifications) {
            const container = document.querySelector(`.product-specifications[data-product-id="${productId}"]`);
            if (!container) return;
            if (!specifications?.length) {
                container.innerHTML = '<p style="color:#777;">Select a category or Stone Name to load specifications.</p>';
                return;
            }
            container.innerHTML = specifications.map(spec => {
                const type = spec.field_type === 'number' ? 'number' : (spec.field_type === 'date' ? 'date' : 'text');
                const required = Number(spec.is_required) ? 'required' : '';
                const min = type === 'number' ? 'min="0"' : '';
                const value = escapeHtml(String(spec.field_value ?? spec.default_value ?? ''));
                let control;
                if (spec.field_type === 'textarea') {
                    control = `<textarea class="product-specification-input" data-definition-id="${spec.id || ''}" data-field-name="${escapeHtml(spec.field_name)}" data-field-label="${escapeHtml(spec.field_label)}" data-field-type="${escapeHtml(spec.field_type)}" ${required}>${value}</textarea>`;
                } else if (['select', 'radio', 'checkbox'].includes(spec.field_type) && spec.field_options?.length) {
                    control = `<select class="product-specification-input" data-definition-id="${spec.id || ''}" data-field-name="${escapeHtml(spec.field_name)}" data-field-label="${escapeHtml(spec.field_label)}" data-field-type="${escapeHtml(spec.field_type)}" ${required}><option value="">Select...</option>${spec.field_options.map(option => `<option value="${escapeHtml(String(option))}" ${String(option) === String(spec.field_value) ? 'selected' : ''}>${escapeHtml(String(option))}</option>`).join('')}</select>`;
                } else {
                    control = `<input type="${type}" ${min} class="product-specification-input" data-definition-id="${spec.id || ''}" data-field-name="${escapeHtml(spec.field_name)}" data-field-label="${escapeHtml(spec.field_label)}" data-field-type="${escapeHtml(spec.field_type)}" value="${value}" ${required}>`;
                }
                return `<div class="product-form-group"><label>${escapeHtml(spec.field_label)}${Number(spec.is_required) ? ' *' : ''}</label>${control}</div>`;
            }).join('');
        }

        async function loadProductSpecifications(productId) {
            const wrapper = document.querySelector(`.product-wrapper[data-product-id="${productId}"]`);
            const categoryId = wrapper?.querySelector('.product-category')?.value;
            const subcategoryId = wrapper?.querySelector('.product-subcategory')?.value || '';
            const freightProductId = wrapper?.querySelector('.product-db-id')?.value || '';
            if (!categoryId) {
                renderProductSpecifications(productId, []);
                return;
            }
            const response = await fetch(`get_category_fields.php?category_id=${encodeURIComponent(subcategoryId || categoryId)}&freight_product_id=${encodeURIComponent(freightProductId)}`);
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.message || 'Unable to load specifications.');
            renderProductSpecifications(productId, result.fields);
        }

        function productCategoryChanged(productId) {
            const wrapper = document.querySelector(`.product-wrapper[data-product-id="${productId}"]`);
            const categoryId = wrapper?.querySelector('.product-category')?.value || '';
            populateProductSubcategories(productId, categoryId);
            if (Number(wrapper.querySelector('input[name*="[inserted_to_stock]"]')?.value || 0) !== 1) {
                wrapper.querySelector('.linked-stock-id').value = '';
                wrapper.querySelector('input[name*="[stock_id]"]').value = '';
            }
            wrapper.querySelector('.create-subcategory-btn').style.display = wrapper.querySelector('.stone-name-input').value.trim() ? '' : 'none';
            loadProductSpecifications(productId).catch(error => alert(error.message));
        }

        function productSubcategoryChanged(productId) {
            const wrapper = document.querySelector(`.product-wrapper[data-product-id="${productId}"]`);
            const category = categoryById(wrapper?.querySelector('.product-category')?.value);
            const subcategoryId = wrapper?.querySelector('.product-subcategory')?.value;
            const subcategory = category?.subcategories.find(item => Number(item.id) === Number(subcategoryId));
            if (subcategory && !wrapper.querySelector('.stone-name-input').value.trim()) wrapper.querySelector('.stone-name-input').value = subcategory.name;
            wrapper.querySelector('.create-subcategory-btn').style.display = 'none';
            loadProductSpecifications(productId).catch(error => alert(error.message));
        }

        function searchStoneNames(productId, value) {
            clearTimeout(stoneSearchTimers.get(productId));
            const wrapper = document.querySelector(`.product-wrapper[data-product-id="${productId}"]`);
            const matches = wrapper?.querySelector('.stone-name-matches');
            const createButton = wrapper?.querySelector('.create-subcategory-btn');
            if (!matches || value.trim().length < 2) {
                if (matches) matches.style.display = 'none';
                if (createButton) createButton.style.display = 'none';
                return;
            }
            stoneSearchTimers.set(productId, setTimeout(async () => {
                try {
                    const requestedName = value.trim().replace(/\s+/g, ' ').toLocaleLowerCase();
                    const response = await fetch(`api/search_freight_products.php?q=${encodeURIComponent(value.trim())}`);
                    const result = await response.json();
                    const rows = result.matches || [];
                    const currentName = wrapper.querySelector('.stone-name-input').value.trim().replace(/\s+/g, ' ').toLocaleLowerCase();
                    if (currentName !== requestedName) return;
                    const exactMatch = rows.find(row => Number(row.match_rank) === 0);
                    if (exactMatch) {
                        selectStoneMatch(productId, exactMatch);
                        return;
                    }
                    matches.innerHTML = rows.map((match, index) => `<button type="button" data-match-index="${index}" style="display:block;width:100%;padding:10px;text-align:left;border:0;border-bottom:1px solid #eee;background:#fff;cursor:pointer;"><strong>${escapeHtml(match.stone_name)}</strong> — ${escapeHtml(match.category_name)}</button>`).join('');
                    matches.querySelectorAll('[data-match-index]').forEach(button => button.addEventListener('click', () => selectStoneMatch(productId, rows[Number(button.dataset.matchIndex)])));
                    matches.style.display = rows.length ? 'block' : 'none';
                    createButton.style.display = rows.some(row => row.match_rank === 0) ? 'none' : '';
                } catch (error) {
                    matches.style.display = 'none';
                    console.error('Stone Name search failed', error);
                }
            }, 250));
        }

        function selectStoneMatch(productId, match) {
            const wrapper = document.querySelector(`.product-wrapper[data-product-id="${productId}"]`);
            wrapper.querySelector('.stone-name-input').value = match.stone_name;
            wrapper.querySelector('.product-category').value = match.category_id;
            populateProductSubcategories(productId, match.category_id, match.subcategory_id);
            wrapper.querySelector('.linked-stock-id').value = match.stock_id || '';
            wrapper.querySelector('input[name*="[stock_id]"]').value = match.stock_id || '';
            wrapper.querySelector('.stone-name-matches').style.display = 'none';
            wrapper.querySelector('.create-subcategory-btn').style.display = 'none';
            renderProductSpecifications(productId, match.specifications || []);
        }

        async function createSubcategoryFromStone(productId) {
            const wrapper = document.querySelector(`.product-wrapper[data-product-id="${productId}"]`);
            const stoneName = wrapper?.querySelector('.stone-name-input')?.value.trim();
            const categoryId = wrapper?.querySelector('.product-category')?.value;
            const category = categoryById(categoryId);
            if (!stoneName || !category) {
                alert('Enter a Stone Name and select an existing category first.');
                return;
            }
            if (!confirm(`Create subcategory "${stoneName}" under "${category.name}"? It will inherit the category specifications.`)) return;
            const response = await fetch('api/create_freight_subcategory.php', {
                method: 'POST', headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({category_id: Number(categoryId), stone_name: stoneName})
            });
            const result = await response.json();
            if (!response.ok || !result.success) {
                alert(result.error || 'Unable to create subcategory.');
                return;
            }
            category.subcategories.push({id: result.subcategory_id, name: result.stone_name});
            selectStoneMatch(productId, {...result, stock_id: null});
        }

        function switchSubTab(productId, subtab) {
            document.querySelectorAll(`.product-subtab-content[data-product-id="${productId}"]`).forEach(el => {
                el.classList.remove('active');
            });

            document.querySelectorAll(`.product-wrapper[data-product-id="${productId}"] .product-subtab`).forEach(tab => {
                tab.classList.remove('active');
            });

            document.querySelector(`.product-subtab-content[data-subtab="${subtab}"][data-product-id="${productId}"]`).classList.add('active');

            const tabs = document.querySelectorAll(`.product-wrapper[data-product-id="${productId}"] .product-subtab`);
            tabs.forEach((tab, index) => {
                const subtabs = ['info', 'specs', 'costs', 'payment'];
                if (subtabs[index] === subtab) {
                    tab.classList.add('active');
                }
            });

        }

        async function removeProduct(productId) {
            const wrapper = document.querySelector(`.product-wrapper[data-product-id="${productId}"]`);
            const productDbId = wrapper?.querySelector('.product-db-id')?.value;
            const productName = wrapper?.querySelector('.stone-name-input')?.value || 'this product';

            const isInInventory = Number(wrapper?.querySelector('input[name*="[inserted_to_stock]"]')?.value || 0) === 1;
            let deletionMode = 'soft';
            let destructiveConfirmation = '';
            if (isInInventory) {
                const hardDeleteOption = canHardDeleteInventoryProduct
                    ? `\nType the exact product name to remove it from this freight and DIMS inventory and move the WooCommerce product to Trash.\n\nHard delete is blocked when sales exist.`
                    : '';
                const choice = prompt(`"${productName}" has already been added to DIMS inventory and synchronized with WooCommerce.\n\nType SOFT to remove it from this freight only.${hardDeleteOption}`);
                if (choice === null) return;
                if (choice === 'SOFT') {
                    deletionMode = 'soft';
                } else if (canHardDeleteInventoryProduct && choice === productName) {
                    deletionMode = 'hard';
                    destructiveConfirmation = productName;
                } else {
                    alert('Deletion cancelled because the confirmation did not match SOFT or the exact product name.');
                    return;
                }
            } else if (!confirm(`Remove ${productName} from this freight?`)) {
                return;
            }

            // If product exists in DB, delete it
            if (productDbId) {
                try {
                    const response = await fetch(urlParamDir + '/api/delete_freight_product.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            product_id: parseInt(productDbId),
                            freight_id: freightId,
                            mode: deletionMode,
                            confirmation: destructiveConfirmation
                        })
                    });

                    const result = await response.json();
                    if (!result.success) {
                        alert('Failed to delete product: ' + (result.error || 'Unknown error'));
                        return;
                    }
                } catch (error) {
                    console.error('Error deleting product:', error);
                    alert('Failed to delete product. Please try again.');
                    return;
                }
            }

            // Remove from UI
            if (wrapper) {
                wrapper.remove();
            }

            if (document.querySelectorAll('.product-wrapper').length === 0) {
                tabsWrapper.style.display = 'none';
                emptyState.style.display = '';
            }
        }

        // CSS animation for notifications
        const style = document.createElement('style');
        style.textContent = `
            @keyframes slideIn {
                from { transform: translateX(400px); opacity: 0; }
                to { transform: translateX(0); opacity: 1; }
            }
            @keyframes slideOut {
                from { transform: translateX(0); opacity: 1; }
                to { transform: translateX(400px); opacity: 0; }
            }
        `;
        document.head.appendChild(style);

        // Form Submission - Supplier IDs now handled automatically by checkboxes
        // No need to create hidden inputs as checkboxes send data directly

        // Load existing products on page load - restore from POST on validation error or load from DB
        window.addEventListener('load', function() {
            // First, check if we have saved products from a POST validation error
            const savedProducts = <?php echo json_encode($_POST['products'] ?? []); ?>;
            // Then fall back to existing products from the database
            const existingProducts = <?php echo json_encode($associated_products); ?>;

            if (Object.keys(savedProducts).length > 0) {
                // Restore products from POST data (form validation error case)
                for (const [productId, productData] of Object.entries(savedProducts)) {
                    addProductEntry(productData);
                }
            } else if (existingProducts && existingProducts.length > 0) {
                // Load products from database (normal edit case)
                console.log('Loading products from DB:', existingProducts);
                existingProducts.forEach((product) => {
                    console.log('Product DB ID:', product.id, 'Name:', product.product_name);
                    addProductEntry(product);
                });
            }

            // PDF management removed - will be redesigned from scratch

            // Attach container cost listeners
            const containerCostInputs = document.querySelectorAll('.container-cost-input');
            containerCostInputs.forEach(input => {
                input.addEventListener('input', function() {
                    if (this.value !== '' && Number(this.value) < 0) this.value = '0';
                    calculateContainerCosts();
                });
            });

            // Initial calculation
            calculateContainerCosts();
        });

        // Product Cost Calculation Functions
        function parseValueAsNumber(value) {
            if (!value) return 0;
            return parseFloat(value) || 0;
        }

        function parseDutyCost(value) {
            if (!value) return { amount: 0, isPercentage: false };
            value = value.trim();
            if (value.endsWith('%')) {
                const percent = parseFloat(value.slice(0, -1).trim());
                return { amount: isNaN(percent) ? 0 : percent, isPercentage: true };
            }
            const amount = parseFloat(value);
            return { amount: isNaN(amount) ? 0 : amount, isPercentage: false };
        }

        function calculateProductCosts(productId) {
            // Get all product inputs
            const unitCostInput = document.querySelector(`input[data-product-id="${productId}"][data-field="unit_cost"]`);
            const unitsOrderedInput = document.querySelector(`input[data-product-id="${productId}"][data-field="units_ordered"]`);
            const freightCostInput = document.querySelector(`input[data-product-id="${productId}"][data-field="freight_cost"]`);
            const dutyCostInput = document.querySelector(`input[data-product-id="${productId}"][data-field="duty_cost"]`);
            const otherFeesInput = document.querySelector(`input[data-product-id="${productId}"][data-field="other_fees"]`);
            const totalProductCostOutput = document.querySelector(`.product-total-cost[data-product-id="${productId}"]`);
            const totalLandedCostOutput = document.querySelector(`.product-landed-cost[data-product-id="${productId}"]`);

            if (!unitCostInput || !unitsOrderedInput || !totalProductCostOutput || !totalLandedCostOutput) {
                return;
            }

            // Calculate Total Product Cost = Unit Cost × Units Ordered
            const unitCost = parseValueAsNumber(unitCostInput.value);
            const unitsOrdered = parseValueAsNumber(unitsOrderedInput.value);
            const totalProductCost = unitCost * unitsOrdered;

            // Update Total Product Cost field
            totalProductCostOutput.value = totalProductCost.toFixed(2);

            // Calculate Duty Cost (handles % or $)
            const dutyCostParsed = parseDutyCost(dutyCostInput.value);
            let dutyCost = dutyCostParsed.amount;
            if (dutyCostParsed.isPercentage) {
                dutyCost = (totalProductCost * dutyCostParsed.amount) / 100;
            }

            // Get other costs
            const freightCost = parseValueAsNumber(freightCostInput.value);
            const otherFees = parseValueAsNumber(otherFeesInput.value);

            // Calculate Total Landed Cost = Product + Freight + Duty + Other Fees
            const totalLandedCost = totalProductCost + freightCost + dutyCost + otherFees;

            // Update Total Landed Cost field
            totalLandedCostOutput.value = totalLandedCost.toFixed(2);

            document.querySelectorAll('.product-wrapper').forEach(wrapper => {
                calculateFinalLandedCostPerUnit(wrapper.dataset.productId);
            });
        }

        // Attach calculation listeners to all product inputs
        function attachProductCalculationListeners() {
            const productInputs = document.querySelectorAll('.product-input');
            productInputs.forEach(input => {
                if (input.dataset.calculationListener === '1') return;
                input.dataset.calculationListener = '1';
                input.addEventListener('input', function() {
                    const productId = this.dataset.productId;
                    calculateProductCosts(productId);
                });
            });

            // Attach listeners for product container costs
            const productContainerCostInputs = document.querySelectorAll('.product-container-cost-input');
            productContainerCostInputs.forEach(input => {
                if (input.dataset.calculationListener === '1') return;
                input.dataset.calculationListener = '1';
                input.addEventListener('input', function() {
                    const productId = this.dataset.productId;
                    calculateProductContainerCosts(productId);
                });
            });
        }

        // Calculate product container costs
        function calculateProductContainerCosts(productId) {
            const fobInput = document.querySelector(`input[name="products[${productId}][fob_cost_from_supplier]"]`);
            const entryInput = document.querySelector(`input[name="products[${productId}][entry_fee]"]`);
            const inspectionInput = document.querySelector(`input[name="products[${productId}][inspection_fee]"]`);
            const isfInput = document.querySelector(`input[name="products[${productId}][isf_fee]"]`);
            const transportInput = document.querySelector(`input[name="products[${productId}][transportation_fee]"]`);
            const fuelInput = document.querySelector(`input[name="products[${productId}][fuel_fee]"]`);
            const laborInput = document.querySelector(`input[name="products[${productId}][labor_fee]"]`);
            const containerInput = document.querySelector(`input[name="products[${productId}][container_fee]"]`);
            const otherInput = document.querySelector(`input[name="products[${productId}][other_container_cost]"]`);
            const totalOutput = document.querySelector(`.product-total-container-cost[data-product-id="${productId}"]`);

            if (!totalOutput) return;

            const total = parseValueAsNumber(fobInput?.value) +
                         parseValueAsNumber(entryInput?.value) +
                         parseValueAsNumber(inspectionInput?.value) +
                         parseValueAsNumber(isfInput?.value) +
                         parseValueAsNumber(transportInput?.value) +
                         parseValueAsNumber(fuelInput?.value) +
                         parseValueAsNumber(laborInput?.value) +
                         parseValueAsNumber(containerInput?.value) +
                         parseValueAsNumber(otherInput?.value);

            totalOutput.value = total.toFixed(2);
        }

        // Calculate container-level costs
        function calculateContainerCosts() {
            const fobInput = document.getElementById('fob_cost_from_supplier');
            const entryInput = document.getElementById('entry_fee');
            const inspectionInput = document.getElementById('inspection_fee');
            const isfInput = document.getElementById('isf_fee');
            const transportInput = document.getElementById('transportation_fee');
            const fuelInput = document.getElementById('fuel_fee');
            const laborInput = document.getElementById('labor_fee');
            const containerInput = document.getElementById('container_fee');
            const otherInput = document.getElementById('other_container_cost');
            const totalOutput = document.getElementById('total_container_cost');

            if (!totalOutput) return;

            const total = parseValueAsNumber(fobInput?.value) +
                         parseValueAsNumber(entryInput?.value) +
                         parseValueAsNumber(inspectionInput?.value) +
                         parseValueAsNumber(isfInput?.value) +
                         parseValueAsNumber(transportInput?.value) +
                         parseValueAsNumber(fuelInput?.value) +
                         parseValueAsNumber(laborInput?.value) +
                         parseValueAsNumber(containerInput?.value) +
                         parseValueAsNumber(otherInput?.value);

            totalOutput.value = total.toFixed(2);

            // Recalculate final landed cost per unit for all products
            document.querySelectorAll('.product-wrapper').forEach(wrapper => {
                calculateFinalLandedCostPerUnit(wrapper.dataset.productId);
            });
        }

        // Calculate final landed cost per unit (product + container costs)
        function calculateFinalLandedCostPerUnit(productId) {
            // Get product total landed cost
            const productLandedCostInput = document.querySelector(`.product-landed-cost[data-product-id="${productId}"]`);
            const productLandedCost = parseValueAsNumber(productLandedCostInput?.value) || 0;

            // Get units ordered
            const unitsOrderedInput = document.querySelector(`input[data-product-id="${productId}"][data-field="units_ordered"]`);
            const unitsOrdered = parseInt(unitsOrderedInput?.value) || 0;

            // Get container cost from container-level total
            const totalContainerCostInput = document.getElementById('total_container_cost');
            const containerCost = parseValueAsNumber(totalContainerCostInput?.value) || 0;

            const allUnits = Array.from(document.querySelectorAll('input[data-field="units_ordered"]'))
                .reduce((total, input) => total + Math.max(0, parseInt(input.value) || 0), 0);
            const productCostPerUnit = unitsOrdered > 0 ? productLandedCost / unitsOrdered : 0;
            const containerCostPerUnit = allUnits > 0 ? containerCost / allUnits : 0;
            const finalLandedCostPerUnit = unitsOrdered > 0 ? productCostPerUnit + containerCostPerUnit : 0;

            // Update the output field
            const finalCostOutput = document.querySelector(`.product-final-landed-cost-per-unit[data-product-id="${productId}"]`);
            if (finalCostOutput) {
                finalCostOutput.value = finalLandedCostPerUnit.toFixed(2);
            }
        }

        // PDF functionality removed - will be redesigned from scratch

        /**
         * Load production notes for a product
         */
        async function loadProductionNotes(productId, productDbId) {
            try {
                const response = await fetch(`${urlParamDir}/api/get_product_notes.php?product_id=${productDbId}`);
                const result = await response.json();

                if (result.success) {
                    renderProductionNotes(productId, result.notes);
                } else {
                    console.error('Error loading notes:', result.error);
                }
            } catch (error) {
                console.error('Error loading production notes:', error);
            }
        }

        /**
         * Render production notes in the UI
         */
        function renderProductionNotes(productId, notes) {
            const notesContainer = document.getElementById(`production_notes_${productId}`);

            if (!notesContainer) return;

            if (!notes || notes.length === 0) {
                notesContainer.innerHTML = '<em style="color: #999;">No production history.</em>';
                return;
            }

            let html = '';
            notes.forEach((note, index) => {
                const timestamp = new Date(note.created_at).toLocaleString('en-US', {
                    year: 'numeric',
                    month: 'short',
                    day: 'numeric',
                    hour: '2-digit',
                    minute: '2-digit'
                });

                html += `
                    <div style="margin-bottom: ${index < notes.length - 1 ? '15px' : '0'}; padding-bottom: ${index < notes.length - 1 ? '15px' : '0'}; border-bottom: ${index < notes.length - 1 ? '1px solid #ddd' : 'none'};">
                        <div style="font-size: 12px; color: #666; margin-bottom: 5px;">
                            <strong>${note.full_name || note.username}</strong> - ${timestamp}
                        </div>
                        <div style="color: #333; white-space: pre-wrap;">${escapeHtml(note.note)}</div>
                    </div>
                `;
            });

            notesContainer.innerHTML = html;
        }

        /**
         * Escape HTML to prevent XSS
         */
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

        // ==================== INDIVIDUAL PRODUCT SAVE FUNCTION ====================

        /**
         * Save a single product (not all products)
         */
        async function saveIndividualProduct(productId) {
            const freightId = <?php echo json_encode($freight_id); ?>;
            const productData = collectProductData(productId);

            if (!productData) {
                alert('Failed to collect product data');
                return;
            }

            const button = document.querySelector(`.product-wrapper[data-product-id="${productId}"] .btn-save-product`);
            const originalText = button.textContent;
            button.disabled = true;
            button.textContent = 'Saving...';

            try {
                const response = await fetch(urlParamDir + '/api/save_freight_products.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        freight_id: freightId,
                        products: [productData]
                    })
                });

                const result = await response.json();

                if (result.success && result.data && result.data.products && result.data.products[0]) {
                    const savedProduct = result.data.products[0];
                    const savedWrapper = document.querySelector(`.product-wrapper[data-product-id="${productId}"]`);
                    savedWrapper.querySelector('.product-category').value = savedProduct.category_id;
                    populateProductSubcategories(productId, savedProduct.category_id, savedProduct.subcategory_id);

                    // Update hidden product ID input
                    const hiddenIdInput = document.querySelector(`.product-wrapper[data-product-id="${productId}"] .product-db-id`);
                    if (hiddenIdInput) {
                        hiddenIdInput.value = savedProduct.id;
                    }

                    // Update inventory button state
                    const invBtn = document.querySelector(`.product-wrapper[data-product-id="${productId}"] .btn-insert-inventory`);
                    if (invBtn) {
                        invBtn.dataset.productDbId = savedProduct.id;
                        invBtn.setAttribute('data-product-db-id', savedProduct.id);
                        const unitsOrdered = savedProduct.units_ordered || 0;
                        if (unitsOrdered > 0 && !savedProduct.inserted_to_stock) {
                            invBtn.disabled = false;
                            invBtn.textContent = 'Add to Inventory';
                        } else if (unitsOrdered == 0) {
                            invBtn.disabled = true;
                            invBtn.textContent = 'No Units';
                        }
                    }

                    button.textContent = '✓ Saved';
                    if (Number(savedProduct.inserted_to_stock || 0) === 1) {
                        button.disabled = false;
                        button.textContent = originalText;
                        setProductLockState(productId, true);
                    } else {
                        setTimeout(() => {
                            button.textContent = originalText;
                            button.disabled = false;
                        }, 2000);
                    }
                } else {
                    throw new Error(result.error || 'Unknown error');
                }
            } catch (error) {
                console.error('Save error:', error);
                alert('Failed to save product: ' + error.message);
                button.textContent = originalText;
                button.disabled = false;
            }
        }

        // ==================== INSERT TO INVENTORY FUNCTION ====================

        /**
         * Insert freight product to inventory
         */
        async function insertToInventory(productId, button, confirmed = false) {
            const productDbId = Number(button.dataset.productDbId || 0);
            const wrapper = button.closest('.product-wrapper');
            const productName = wrapper?.querySelector('.stone-name-input')?.value || 'this product';
            // Product must be saved first (button should be disabled if not)
            if (!productDbId || productDbId === 0) {
                alert('Product must be saved first. Click "Save Product" button.');
                return;
            }

            const originalText = button.textContent;
            button.disabled = true;
            button.textContent = 'Inserting...';

            try {
                const response = await fetch(urlParamDir + '/api/insert_freight_to_inventory.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        product_id: productDbId,
                        confirm_existing_increment: confirmed
                    })
                });

                const data = await response.json();

                if (data.requires_confirmation) {
                    button.disabled = false;
                    button.textContent = originalText;
                    const confirmation = `Update existing inventory for "${data.stone_name}"?\n\nCurrent quantity: ${data.current_quantity}\nIncoming quantity: ${data.incoming_quantity}\nResulting quantity: ${data.resulting_quantity}`;
                    if (confirm(confirmation)) await insertToInventory(productId, button, true);
                } else if (data.success) {
                    // Update button
                    button.textContent = '✓ In Inventory';
                    button.style.background = '#4CAF50';

                    // Add SKU link to product header
                    const productWrapper = button.closest('.product-wrapper');
                    productWrapper.querySelector('.linked-stock-id').value = data.stock_id;
                    productWrapper.querySelector('input[name*="[stock_id]"]').value = data.stock_id;
                    productWrapper.querySelector('input[name*="[inserted_to_stock]"]').value = '1';
                    const productTitle = productWrapper.querySelector('.product-title');
                    const skuLink = `<br><small style="font-weight: normal;"><a href="inventory.php?search=${encodeURIComponent(data.sku)}" target="_blank">DIMS Inventory</a>${data.woocommerce_product_id ? ` · <a href="../admin/edit-product.php?id=${data.woocommerce_product_id}" target="_blank">Admin Product</a>` : ''}</small>`;

                    if (!productTitle.innerHTML.includes('SKU:')) {
                        productTitle.innerHTML += skuLink;
                    }

                    // Show success message
                    const syncWarning = data.woo_sync_error ? `\n\nWooCommerce sync warning: ${data.woo_sync_error}` : '';
                    const message = `✓ Added to inventory!\n\nSKU: ${data.sku}\nQuantity: ${data.quantity}${syncWarning}\n\nClick OK to view in inventory.`;
                    if (confirm(message)) {
                        window.open(`inventory.php?search=${encodeURIComponent(data.sku)}`, '_blank');
                    }
                    setProductLockState(productId, true);
                } else {
                    alert('Error: ' + data.error);
                    button.disabled = false;
                    button.textContent = originalText;
                }
            } catch (err) {
                console.error('Insert to inventory error:', err);
                alert('Failed to insert: ' + err.message);
                button.disabled = false;
                button.textContent = originalText;
            }
        }

    </script>
</body>
</html>
