<?php
require_once 'config.php';
require_once 'auth.php';
require_once 'lang.php';
require_once 'image_helpers.php';
require_once 'includes/container_filter.php';
require_once __DIR__ . '/includes/category_tree.php';

requireLogin();

$user = getCurrentUser();
if (empty($_SESSION['inventory_woo_sync_csrf'])) {
    $_SESSION['inventory_woo_sync_csrf'] = bin2hex(random_bytes(32));
}
$search = $_GET['search'] ?? '';
$category = $_GET['category'] ?? '';
$category_id = intval($_GET['category_id'] ?? 0);
$subcategory_id = intval($_GET['subcategory_id'] ?? 0);
$container_id = intval($_GET['container_id'] ?? 0);
$primary_color_filter = $_GET['primary_color'] ?? '';
$secondary_color_filter = $_GET['secondary_color'] ?? '';
$sort = $_GET['sort'] ?? 'created_at';
$order = $_GET['order'] ?? 'DESC';
$page = intval($_GET['page'] ?? 1);
$page = max(1, $page);
$sold_status = $_GET['sold_status'] ?? 'all'; // all, sold, not_sold
$low_stock_only = $order === 'LOW_STOCK';

$containers = dimsGetContainerFilterOptions($conn);
$selected_container = dimsFindContainerFilterOption($containers, $container_id);
if ($selected_container === null) $container_id = 0;
if ($selected_container !== null) {
    $missing_products_stmt = $conn->prepare("
        SELECT COUNT(*) AS total
        FROM shipping_freight_products sfp
        LEFT JOIN stock linked_stock ON linked_stock.id = sfp.stock_id
        WHERE sfp.freight_id = ?
          AND (COALESCE(sfp.inserted_to_stock, 0) = 0 OR sfp.stock_id IS NULL OR linked_stock.id IS NULL)
    ");
    $missing_products_stmt->bind_param('i', $container_id);
    $missing_products_stmt->execute();
    $selected_container['products_not_in_inventory'] = (int) $missing_products_stmt->get_result()->fetch_assoc()['total'];
    $missing_products_stmt->close();
}

// Pagination settings
$items_per_page = 10;
$offset = ($page - 1) * $items_per_page;

// Build query with param types tracking
$where = [];
$params = [];
$param_types = '';

if (!empty($search)) {
    $where[] = "(product_name LIKE ? OR sku LIKE ? OR supplier LIKE ?)";
    $search_param = '%' . $search . '%';
    $params = array_merge($params, [$search_param, $search_param, $search_param]);
    $param_types .= 'sss';
}

if ($container_id > 0) {
    $where[] = "(stock.container = ? OR EXISTS (
        SELECT 1
        FROM shipping_freight_products selected_sfp
        WHERE selected_sfp.freight_id = ?
          AND selected_sfp.stock_id = stock.id
          AND selected_sfp.inserted_to_stock = 1
    ))";
    $params[] = $selected_container['container_number'];
    $params[] = $container_id;
    $param_types .= 'si';
}

// Support both old text-based category filter and new category_id filter
if ($subcategory_id > 0) {
    $legacy = $conn->prepare('SELECT category_id FROM legacy_subcategory_category_map WHERE subcategory_id=?');
    $legacy->bind_param('i', $subcategory_id);
    $legacy->execute();
    $category_id = (int) ($legacy->get_result()->fetch_assoc()['category_id'] ?? $category_id);
    $legacy->close();
}
if ($category_id > 0) {
    $categoryIds = dimsCategoryDescendantIds($conn, $category_id);
    if (!$categoryIds) $categoryIds = [0];
    $where[] = 'stock.category_id IN (' . implode(',', array_fill(0, count($categoryIds), '?')) . ')';
    $params = array_merge($params, $categoryIds);
    $param_types .= str_repeat('i', count($categoryIds));
} elseif (!empty($category)) {
    $where[] = "stock.category = ?";
    $params[] = $category;
    $param_types .= 's';
}

if ($low_stock_only) {
    $where[] = "quantity <= reorder_level";
}

// Add color filters
if (!empty($primary_color_filter)) {
    $where[] = "stock.primary_color = ?";
    $params[] = $primary_color_filter;
    $param_types .= 's';
}

if (!empty($secondary_color_filter)) {
    $where[] = "stock.secondary_color = ?";
    $params[] = $secondary_color_filter;
    $param_types .= 's';
}

// Add sold status filter - using quantity tracking
if ($sold_status === 'sold') {
    $where[] = "(SELECT COALESCE(SUM(quantity_sold), 0) FROM sales WHERE stock_id = stock.id) > 0";
} elseif ($sold_status === 'not_sold') {
    $where[] = "(SELECT COALESCE(SUM(quantity_sold), 0) FROM sales WHERE stock_id = stock.id) = 0";
} elseif ($sold_status === 'restock') {
    $where[] = "stock.is_sold = 1 AND stock.project_name = 'RESTOCK'";
}

$where_clause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

// Validate sort parameter
$allowed_sorts = ['product_name', 'sku', 'quantity', 'price', 'category', 'created_at', 'performa_date', 'ship_date', 'eta', 'vendor', 'units_ordered', 'deposit'];
if (!in_array($sort, $allowed_sorts)) {
    $sort = 'product_name';
}

// Handle LOW_STOCK as a special order option
if ($low_stock_only) {
    // When filtering low stock, sort by quantity ascending
    $order_clause = 'stock.quantity ASC, stock.id DESC';
} else {
    $order = strtoupper($order) === 'DESC' ? 'DESC' : 'ASC';
    $order_clause = "stock.$sort $order, stock.id DESC";
}

// Get total count for pagination
$count_sql = "SELECT COUNT(*) as total FROM stock $where_clause";
$count_stmt = $conn->prepare($count_sql);
if (!empty($params)) {
    $count_stmt->bind_param($param_types, ...$params);
}
$count_stmt->execute();
$count_result = $count_stmt->get_result()->fetch_assoc();
$total_items = $count_result['total'];
$total_pages = ceil($total_items / $items_per_page);
$page = min($page, max(1, $total_pages));

// Get sold/unsold/restock stats (respecting current filters)
$stats_sql = "SELECT
        SUM(CASE WHEN is_sold = 1 AND (project_name IS NULL OR project_name != 'RESTOCK') THEN 1 ELSE 0 END) as sold_count,
        SUM(CASE WHEN is_sold = 0 THEN 1 ELSE 0 END) as unsold_count,
        SUM(CASE WHEN is_sold = 1 AND project_name = 'RESTOCK' THEN 1 ELSE 0 END) as restock_count,
        SUM(CASE WHEN is_sold = 1 AND sold_amount NOT LIKE '%Used on project%' AND (project_name IS NULL OR project_name != 'RESTOCK') THEN CAST(REPLACE(REPLACE(REPLACE(sold_amount, 'SOLD ', ''), '$', ''), ' ', '') AS DECIMAL(10, 2)) ELSE 0 END) as sold_total_amount,
        SUM(CASE WHEN is_sold = 0 THEN landed_cost ELSE 0 END) as unsold_total_amount
    FROM stock $where_clause";
$stats_stmt = $conn->prepare($stats_sql);
if (!empty($params)) {
    $stats_stmt->bind_param($param_types, ...$params);
}
$stats_stmt->execute();
$sold_unsold_stats = $stats_stmt->get_result()->fetch_assoc();
$total_sold = $sold_unsold_stats['sold_count'] ?? 0;
$total_unsold = $sold_unsold_stats['unsold_count'] ?? 0;
$total_restock = $sold_unsold_stats['restock_count'] ?? 0;
$total_sold_amount = floatval($sold_unsold_stats['sold_total_amount'] ?? 0);
$total_unsold_amount = floatval($sold_unsold_stats['unsold_total_amount'] ?? 0);

// Get paginated results with category, subcategory names, and quantity tracking
$sql = "SELECT stock.*, c.name as category_name,
        COALESCE(sale_summary.total_sold, 0) as total_sold,
        stock.quantity - COALESCE(sale_summary.total_sold, 0) as available_qty,
        sale_summary.customer_id,
        cust.customer_name,
        sale_summary.sale_amount
        FROM stock
        LEFT JOIN categories c ON stock.category_id = c.id
        LEFT JOIN (
            SELECT stock_id,
                   SUM(quantity_sold) AS total_sold,
                   CAST(SUBSTRING_INDEX(GROUP_CONCAT(customer_id ORDER BY sale_date DESC, id DESC), ',', 1) AS UNSIGNED) AS customer_id,
                   SUBSTRING_INDEX(GROUP_CONCAT(sale_amount ORDER BY sale_date DESC, id DESC), ',', 1) AS sale_amount
            FROM sales
            GROUP BY stock_id
        ) sale_summary ON sale_summary.stock_id = stock.id
        LEFT JOIN customers cust ON cust.id = sale_summary.customer_id
        $where_clause
        ORDER BY $order_clause LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $types = $param_types . 'ii';
    $bind_params = array_merge($params, [$items_per_page, $offset]);
    $stmt->bind_param($types, ...$bind_params);
} else {
    $stmt->bind_param('ii', $items_per_page, $offset);
}

$stmt->execute();
$stocks = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$custom_fields_by_stock = [];
foreach ($stocks as $displayedStock) {
    if (empty($displayedStock['category_id'])) continue;
    $valueStmt = $conn->prepare('SELECT category_custom_field_id,field_value FROM product_custom_field_values WHERE product_id=?');
    $valueStmt->bind_param('i', $displayedStock['id']);
    $valueStmt->execute();
    $values = [];
    foreach ($valueStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $value) $values[(int) $value['category_custom_field_id']] = $value['field_value'];
    $valueStmt->close();
    foreach (dimsCategoryFields($conn, (int) $displayedStock['category_id']) as $field) {
        $field['field_value'] = $values[(int) $field['id']] ?? $field['default_value'];
        if (trim((string) ($field['field_value'] ?? '')) !== '') $custom_fields_by_stock[(int) $displayedStock['id']][] = $field;
    }
}

// Get categories for filter
$categories_result = $conn->query("SELECT DISTINCT category FROM stock WHERE category IS NOT NULL ORDER BY category");
$categories = [];
while ($cat = $categories_result->fetch_assoc()) {
    $categories[] = $cat['category'];
}

// Get distinct colors for filter
$primary_colors_result = $conn->query("SELECT DISTINCT primary_color FROM stock WHERE primary_color IS NOT NULL AND primary_color != '' ORDER BY primary_color");
$primary_colors = [];
while ($color = $primary_colors_result->fetch_assoc()) {
    $primary_colors[] = $color['primary_color'];
}

$secondary_colors_result = $conn->query("SELECT DISTINCT secondary_color FROM stock WHERE secondary_color IS NOT NULL AND secondary_color != '' ORDER BY secondary_color");
$secondary_colors = [];
while ($color = $secondary_colors_result->fetch_assoc()) {
    $secondary_colors[] = $color['secondary_color'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory - Dardini Stock Management</title>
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

        .language-toggle a:hover {
            transform: translateY(-2px);
            box-shadow: 0 3px 10px rgba(212, 175, 55, 0.3);
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 30px 20px;
        }

        .page-title {
            color: white;
            margin-bottom: 30px;
            font-size: 32px;
            font-weight: 600;
        }

        .filter-section {
            background: white;
            padding: 25px;
            border-radius: 10px;
            margin-bottom: 30px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
        }

        .filter-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            align-items: flex-end;
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        label {
            color: #333;
            font-weight: 600;
            margin-bottom: 8px;
            font-size: 14px;
        }

        input[type="text"],
        select {
            padding: 10px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 6px;
            font-size: 14px;
            transition: all 0.3s ease;
            background: #fafafa;
        }

        input[type="text"]:focus,
        select:focus {
            outline: none;
            border-color: #d4af37;
            background: white;
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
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

        .btn-sm {
            padding: 10px 12px;
            font-size: 12px;
            min-width: 40px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .btn-sm i {
            font-size: 14px;
        }

        .btn-edit {
            background: #4CAF50;
            color: white;
        }

        .btn-delete {
            background: #f44336;
            color: white;
        }

        .btn-edit:hover,
        .btn-delete:hover {
            transform: translateY(-2px);
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.2);
        }

        .table-actions {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
        }

        .action-bar {
            display: flex;
            gap: 15px;
            margin-bottom: 30px;
            flex-wrap: wrap;
        }

        .inventory-section {
            max-width: 100%;
            background: white;
            border-radius: 10px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
            overflow: hidden;
            display: flex;
            flex-direction: column;
        }

        .section-header {
            background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%);
            color: #d4af37;
            padding: 20px 25px;
            font-size: 20px;
            font-weight: 600;
        }

        .table-wrapper {
            overflow-x: auto;
            flex: 1;
        }

        .stock-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1200px;
        }

        .stock-table thead {
            background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%);
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .stock-table thead th {
            color: #d4af37;
            padding: 15px 8px;
            text-align: left;
            font-weight: 600;
            font-size: 13px;
            border-bottom: 3px solid #d4af37;
            white-space: nowrap;
            cursor: pointer;
            user-select: none;
            transition: background 0.3s ease;
        }

        .stock-table thead th:hover {
            background: #1a1a1a;
        }

        .stock-table thead th a {
            color: #d4af37;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .stock-table thead th a:hover {
            text-decoration: underline;
        }

        .sort-indicator {
            font-size: 10px;
        }

        .stock-table tbody tr {
            border-bottom: 1px solid #e0e0e0;
            transition: all 0.3s ease;
        }

        .stock-table tbody tr:hover {
            background: #fafafa;
            box-shadow: inset 0 0 10px rgba(212, 175, 55, 0.05);
        }

        .stock-table td {
            padding: 10px 8px;
            color: #1a1a1a;
            font-size: 13px;
        }

        /* Optimize column widths for better fit */
        .stock-table th:nth-child(1),
        .stock-table td:nth-child(1) {
            width: 120px;
            max-width: 120px;
        }

        .stock-table th:nth-child(2),
        .stock-table td:nth-child(2) {
            width: 250px;
            max-width: 250px;
            min-width: 180px;
        }

        .stock-table th:nth-child(3),
        .stock-table th:nth-child(4),
        .stock-table th:nth-child(5),
        .stock-table td:nth-child(3),
        .stock-table td:nth-child(4),
        .stock-table td:nth-child(5) {
            width: 85px;
            text-align: center;
        }

        .stock-table th:nth-child(6),
        .stock-table td:nth-child(6) {
            width: 100px;
            max-width: 100px;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .stock-table th:nth-child(7),
        .stock-table td:nth-child(7) {
            width: 110px;
            text-align: right;
        }

        .stock-table th:nth-child(8),
        .stock-table td:nth-child(8) {
            width: 130px;
            max-width: 130px;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .stock-table th:nth-child(9),
        .stock-table td:nth-child(9) {
            width: 120px;
            min-width: 120px;
        }

        .table-sku {
            font-family: 'Courier New', monospace;
            font-weight: 600;
            color: #d4af37;
        }

        .table-date {
            font-size: 12px;
            color: #666;
        }

        .table-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
            margin-top: 30px;
            margin-bottom: 20px;
            flex-wrap: wrap;
            padding: 20px;
            background: #1a1a1a;
            border-radius: 8px;
        }

        .pagination a,
        .pagination span {
            padding: 10px 14px;
            border: 1px solid #d4af37;
            border-radius: 6px;
            text-decoration: none;
            color: #d4af37;
            background: transparent;
            transition: all 0.3s ease;
            font-weight: 500;
            font-size: 14px;
            min-width: 40px;
            text-align: center;
            cursor: pointer;
        }

        .pagination a:hover {
            background: #d4af37;
            border-color: #d4af37;
            color: #1a1a1a;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(212, 175, 55, 0.3);
        }

        .pagination .active {
            background: #d4af37;
            border-color: #d4af37;
            color: #1a1a1a;
            font-weight: 700;
        }

        .pagination .disabled {
            background: transparent;
            color: #666;
            border-color: #444;
            cursor: not-allowed;
            opacity: 0.6;
        }

        .pagination .disabled:hover {
            transform: none;
            box-shadow: none;
        }

        .pagination span.info {
            border: none;
            background: transparent;
            padding: 8px 12px;
            color: #999;
            font-size: 12px;
            font-weight: 400;
            min-width: auto;
        }

        .badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin: 3px 0;
        }

        .badge-category {
            background: #d4f1d4;
            color: #2d6e2d;
        }

        .badge-stock-ok {
            background: #d4f1d4;
            color: #2d6e2d;
        }

        .badge-stock-low {
            background: #fff3cd;
            color: #856404;
        }

        .badge-woo-instock {
            background: #d4edda;
            color: #155724;
        }

        .badge-woo-outofstock {
            background: #f8d7da;
            color: #721c24;
        }

        .badge-woo-onbackorder {
            background: #fff3cd;
            color: #856404;
        }

        .badge-woo-unknown {
            background: #e9ecef;
            color: #495057;
        }

        .badge-sold {
            background: #d4edda;
            color: #155724;
            font-weight: 600;
        }

        .accordion-row {
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .accordion-row:hover {
            background: #fafafa !important;
        }

        .accordion-icon {
            transition: transform 0.3s ease;
            display: inline-block;
        }

        .accordion-row.expanded .accordion-icon {
            transform: rotate(90deg);
        }

        .accordion-content {
            background: #f5f5f5;
            border-bottom: 3px solid #e0e0e0;
        }

        .accordion-details {
            padding: 20px;
            animation: slideDown 0.3s ease;
        }

        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .details-section {
            margin-bottom: 25px;
        }

        .details-section h4 {
            color: #1a1a1a;
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 15px;
            padding-bottom: 8px;
            border-bottom: 2px solid #d4af37;
            display: inline-block;
        }

        .details-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
        }

        .detail-item {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .detail-label {
            font-weight: 600;
            color: #333;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .detail-value {
            color: #666;
            font-size: 13px;
            word-break: break-word;
        }

        .btn-sold {
            background: #ff9800 !important;
            color: white;
            border: none;
            transition: all 0.3s ease;
        }

        .btn-sold:hover {
            background: #f57c00 !important;
            transform: scale(1.05);
        }

        .card-actions {
            display: flex;
            gap: 10px;
            margin-top: 15px;
            flex-wrap: wrap;
        }

        @media (max-width: 1200px) {
            .stock-table {
                font-size: 12px;
                min-width: 1100px;
            }

            .stock-table th,
            .stock-table td {
                padding: 10px 6px;
            }
        }

        .product-name-wrapper {
            position: relative;
            display: inline-block;
            cursor: pointer;
        }

        .product-image-tooltip {
            visibility: hidden;
            position: absolute;
            z-index: 1000;
            background-color: white;
            border: 2px solid #d4af37;
            border-radius: 8px;
            padding: 8px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            top: 50%;
            left: 100%;
            transform: translateY(-50%);
            margin-left: 10px;
            white-space: nowrap;
            min-width: 200px;
            max-width: 300px;
        }

        .product-image-tooltip img {
            max-width: 280px;
            max-height: 280px;
            border-radius: 4px;
            display: block;
        }

        .product-name-wrapper:hover .product-image-tooltip {
            visibility: visible;
        }

        .product-image-tooltip::after {
            content: '';
            position: absolute;
            top: 50%;
            right: 100%;
            margin-top: -5px;
            border-width: 5px;
            border-style: solid;
            border-color: transparent #d4af37 transparent transparent;
        }

        @media (max-width: 768px) {
            .nav-links {
                display: none;
            }

            .filter-grid {
                grid-template-columns: 1fr;
            }

            .page-title {
                font-size: 24px;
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

            .inventory-section {
                overflow-x: auto;
            }

            .stock-table {
                font-size: 12px;
            }

            .stock-table th,
            .stock-table td {
                padding: 10px 6px;
            }

            .table-actions {
                flex-direction: column;
                gap: 4px;
            }

            .btn-sm {
                padding: 6px 12px;
                font-size: 11px;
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

        /* Category Sidebar Styles */
        .category-sidebar {
            position: fixed;
            left: -350px;
            top: 0;
            width: 350px;
            height: 100vh;
            background: white;
            box-shadow: 2px 0 10px rgba(0, 0, 0, 0.2);
            z-index: 1001;
            transition: left 0.3s ease;
            overflow-y: auto;
            padding-top: 60px;
        }

        .category-sidebar.open {
            left: 0;
        }

        .sidebar-header {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            width: 100%;
            background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%);
            color: #d4af37;
            padding: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            z-index: 1002;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
        }

        .sidebar-header h3 {
            margin: 0;
            font-size: 18px;
            font-weight: 600;
        }

        .close-btn {
            background: none;
            border: none;
            color: #d4af37;
            font-size: 24px;
            cursor: pointer;
            padding: 0;
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s ease;
        }

        .close-btn:hover {
            transform: rotate(90deg);
        }

        .sidebar-content {
            padding: 20px 15px;
        }

        .category-tree {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .category-item {
            border-left: 4px solid #d4af37;
            background: #f9f9f9;
            border-radius: 4px;
            overflow: hidden;
        }

        .category-header {
            display: flex;
            align-items: center;
            padding: 12px 15px;
            cursor: pointer;
            user-select: none;
            transition: all 0.2s ease;
        }

        .category-header:hover {
            background: #efefef;
        }

        .chevron {
            color: #666;
            margin-right: 10px;
            transition: transform 0.3s ease;
            font-size: 12px;
            min-width: 12px;
        }

        .category-header.expanded .chevron {
            transform: rotate(90deg);
        }

        .category-name {
            flex: 1;
            text-decoration: none;
            color: #1a1a1a;
            font-weight: 600;
            font-size: 14px;
        }

        .category-name:hover {
            color: #d4af37;
        }

        .product-count {
            background: #d4af37;
            color: #1a1a1a;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
            margin-left: 8px;
            min-width: 24px;
            text-align: center;
        }

        .subcategories-list {
            background: #fff;
            padding: 0;
        }

        .subcategory-item {
            display: flex;
            align-items: center;
            padding: 10px 15px 10px 45px;
            border-bottom: 1px solid #f0f0f0;
            transition: all 0.2s ease;
        }

        .subcategory-item:hover {
            background: #f5f5f5;
        }

        .subcategory-item:last-child {
            border-bottom: none;
        }

        .subcategory-name {
            flex: 1;
            text-decoration: none;
            color: #333;
            font-size: 13px;
        }

        .subcategory-name:hover {
            color: #d4af37;
            font-weight: 600;
        }

        .subcategory-item .product-count {
            background: #e8e8e8;
            color: #666;
            font-size: 11px;
            padding: 2px 6px;
            margin-left: 10px;
        }

        /* Overlay for sidebar */
        .sidebar-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s ease;
        }

        .sidebar-overlay.visible {
            opacity: 1;
            visibility: visible;
        }

        @media (max-width: 768px) {
            .category-sidebar {
                width: 280px;
                left: -280px;
            }

            .sidebar-header {
                width: 280px;
            }
        }
        .sync-notice {
            display: flex;
            align-items: center;
            gap: 14px;
            margin-bottom: 22px;
            padding: 16px 18px;
            border: 1px solid;
            border-radius: 10px;
            box-shadow: 0 6px 18px rgba(0, 0, 0, 0.18);
            font-size: 15px;
            line-height: 1.45;
        }

        .sync-notice-success {
            color: #d8ffe0;
            background: linear-gradient(135deg, #153c25, #1d5331);
            border-color: #3ca863;
        }

        .sync-notice-error {
            color: #ffe1e1;
            background: linear-gradient(135deg, #4a171b, #692127);
            border-color: #dc5964;
        }

        .sync-notice-warning {
            color: #fff4cf;
            background: linear-gradient(135deg, #57420d, #765b16);
            border-color: #d4af37;
        }

        .sync-notice-action {
            color: #fff;
            font-weight: 700;
            margin-left: 8px;
        }

        .sync-notice-icon {
            display: grid;
            flex: 0 0 38px;
            width: 38px;
            height: 38px;
            place-items: center;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.12);
            font-size: 18px;
        }

        .sync-notice-content { flex: 1; }
        .sync-notice-title { display: block; margin-bottom: 2px; color: #fff; font-weight: 700; }
        .sync-notice strong { color: #fff; }
        .sync-notice-close { color: inherit; padding: 5px; text-decoration: none; opacity: 0.75; }
        .sync-notice-close:hover { opacity: 1; }
    </style>
</head>
<body>
    <!-- Sidebar Overlay -->
    <div id="sidebarOverlay" class="sidebar-overlay" onclick="toggleCategorySidebar()"></div>

    <?php require_once 'includes/navigation.php'; ?>

    <div class="container">
        <?php if (isset($_GET['woo_product_synced'])): ?>
            <div class="sync-notice sync-notice-success" role="status">
                <span class="sync-notice-icon"><i class="fas fa-check"></i></span>
                <div class="sync-notice-content">
                    <span class="sync-notice-title">WooCommerce sync completed</span>
                    DIMS product <strong>#<?php echo (int) $_GET['woo_product_synced']; ?></strong> was <?php echo ($_GET['woo_product_action'] ?? '') === 'created' ? 'created as' : 'synchronized with'; ?> WooCommerce product <strong>#<?php echo (int) ($_GET['woo_product_id'] ?? 0); ?></strong>.
                </div>
                <a class="sync-notice-close" href="inventory.php" aria-label="Dismiss message"><i class="fas fa-times"></i></a>
            </div>
        <?php elseif (isset($_GET['woo_imported'])): ?>
            <div class="sync-notice sync-notice-success" role="status">
                <span class="sync-notice-icon"><i class="fas fa-cloud-download-alt"></i></span>
                <div class="sync-notice-content">
                    <span class="sync-notice-title">Inventory synchronization completed</span>
                    Imported <strong><?php echo (int) $_GET['woo_imported']; ?></strong>, updated <strong><?php echo (int) ($_GET['woo_updated'] ?? 0); ?></strong>, restored <strong><?php echo (int) ($_GET['woo_relinked'] ?? 0); ?></strong> link(s), and found <strong><?php echo (int) ($_GET['woo_unmanaged'] ?? 0); ?></strong> product(s) without managed numeric stock.
                </div>
                <a class="sync-notice-close" href="inventory.php" aria-label="Dismiss message"><i class="fas fa-times"></i></a>
            </div>
        <?php elseif (!empty($_GET['woo_sync_error'])): ?>
            <div class="sync-notice sync-notice-error" role="alert">
                <span class="sync-notice-icon"><i class="fas fa-exclamation-triangle"></i></span>
                <div class="sync-notice-content">
                    <span class="sync-notice-title">WooCommerce sync failed</span>
                    <?php echo htmlspecialchars((string) $_GET['woo_sync_error'], ENT_QUOTES, 'UTF-8'); ?>
                </div>
                <a class="sync-notice-close" href="inventory.php" aria-label="Dismiss message"><i class="fas fa-times"></i></a>
            </div>
        <?php endif; ?>
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; flex-wrap: wrap; gap: 20px;">
            <h1 class="page-title" style="margin-bottom: 0;">Stock Items (<?php echo $total_items; ?>)</h1>
            <div style="display: flex; gap: 30px; flex-wrap: wrap;">
                <div style="text-align: center;">
                    <div style="font-size: 24px; font-weight: bold; color: #4CAF50;">⚪ <?php echo $total_unsold; ?></div>
                    <div style="font-size: 12px; color: #999; text-transform: uppercase; letter-spacing: 0.5px;">Available</div>
                    <!-- <div style="font-size: 14px; font-weight: 600; color: #4CAF50; margin-top: 5px;"><?php //echo '$' . number_format($total_unsold_amount, 2); ?></div> -->
                </div>
                <div style="text-align: center;">
                    <div style="font-size: 24px; font-weight: bold; color: #ff6b6b;">✓ <?php echo $total_sold; ?></div>
                    <div style="font-size: 12px; color: #999; text-transform: uppercase; letter-spacing: 0.5px;">Sold/Used</div>
                    <div style="font-size: 14px; font-weight: 600; color: #ff6b6b; margin-top: 5px;"><?php echo '$' . number_format($total_sold_amount, 2); ?></div>
                </div>
                <div style="text-align: center;">
                    <div style="font-size: 24px; font-weight: bold; color: #2196F3;">↻ <?php echo $total_restock; ?></div>
                    <div style="font-size: 12px; color: #999; text-transform: uppercase; letter-spacing: 0.5px;">Restock</div>
                </div>
            </div>
        </div>

        <div class="filter-section">
            <form method="GET" action="">
                <div class="filter-grid">
                    <div class="form-group">
                        <label for="search"><?php echo __('search'); ?></label>
                        <input type="text" id="search" name="search" placeholder="<?php echo getCurrentLanguage() === 'zh' ? '产品名称, SKU...' : 'Product name, SKU...'; ?>" value="<?php echo htmlspecialchars($search); ?>">
                    </div>

                    <div class="form-group">
                        <?php dimsRenderContainerFilter($containers, $selected_container, 'inventory_container'); ?>
                    </div>

                    <!-- <div class="form-group">
                        <label for="category"><?php echo __('category'); ?></label>
                        <select id="category" name="category">
                            <option value=""><?php echo __('all_categories'); ?></option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo $category === $cat ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div> -->

                    <div class="form-group">
                        <label for="sort"><?php echo __('sort_by'); ?></label>
                        <select id="sort" name="sort">
                            <option value="product_name" <?php echo $sort === 'product_name' ? 'selected' : ''; ?>><?php echo __('product_name'); ?></option>
                            <option value="sku" <?php echo $sort === 'sku' ? 'selected' : ''; ?>>SKU</option>
                            <option value="quantity" <?php echo $sort === 'quantity' ? 'selected' : ''; ?>><?php echo __('quantity'); ?></option>
                            <option value="price" <?php echo $sort === 'price' ? 'selected' : ''; ?>><?php echo __('price'); ?></option>
                            <option value="created_at" <?php echo $sort === 'created_at' ? 'selected' : ''; ?>><?php echo getCurrentLanguage() === 'zh' ? '添加日期' : 'Date Added'; ?></option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="order"><?php echo __('order'); ?></label>
                        <select id="order" name="order">
                            <option value="ASC" <?php echo $order === 'ASC' ? 'selected' : ''; ?>><?php echo __('ascending'); ?></option>
                            <option value="DESC" <?php echo $order === 'DESC' ? 'selected' : ''; ?>><?php echo __('descending'); ?></option>
                            <option value="LOW_STOCK" <?php echo $order === 'LOW_STOCK' ? 'selected' : ''; ?>><?php echo getCurrentLanguage() === 'zh' ? '仅显示库存不足' : 'Low Stock Only'; ?></option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="sold_status">Sold Status</label>
                        <select id="sold_status" name="sold_status">
                            <option value="all" <?php echo $sold_status === 'all' ? 'selected' : ''; ?>>All</option>
                            <option value="not_sold" <?php echo $sold_status === 'not_sold' ? 'selected' : ''; ?>>Not Sold</option>
                            <option value="sold" <?php echo $sold_status === 'sold' ? 'selected' : ''; ?>>Sold</option>
                            <option value="restock" <?php echo $sold_status === 'restock' ? 'selected' : ''; ?>>Restock</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="primary_color">Primary Color</label>
                        <select id="primary_color" name="primary_color">
                            <option value="">All Colors</option>
                            <?php foreach ($primary_colors as $color): ?>
                                <option value="<?php echo htmlspecialchars($color); ?>" <?php echo $primary_color_filter === $color ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($color); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="secondary_color">Secondary Color</label>
                        <select id="secondary_color" name="secondary_color">
                            <option value="">All Colors</option>
                            <?php foreach ($secondary_colors as $color): ?>
                                <option value="<?php echo htmlspecialchars($color); ?>" <?php echo $secondary_color_filter === $color ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($color); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> <?php echo __('filter'); ?></button>
                    <a href="inventory.php" class="btn btn-secondary"><i class="fas fa-redo"></i> <?php echo __('reset'); ?></a>
                </div>
            </form>
        </div>

        <?php if ($selected_container !== null && $selected_container['products_not_in_inventory'] > 0): ?>
            <div class="sync-notice sync-notice-warning" role="status">
                <span class="sync-notice-icon"><i class="fas fa-box-open"></i></span>
                <div class="sync-notice-content">
                    <strong><?php echo $selected_container['products_not_in_inventory']; ?> found.</strong>
                    Please add <strong><?php echo $selected_container['products_not_in_inventory']; ?> products</strong> to the inventory.
                    <?php if (hasAnyRole(['admin', 'manager'])): ?>
                        <a class="sync-notice-action" href="edit_freight_new.php?id=<?php echo (int) $selected_container['id']; ?>">Open container</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="action-bar">
            <button type="button" class="btn btn-secondary" onclick="toggleCategorySidebar()"><i class="fas fa-bars"></i> All Categories</button>
            <?php if (hasAnyRole(['admin', 'manager'])): ?>
                <a href="add_stock.php" class="btn btn-primary"><i class="fas fa-plus"></i> <?php echo __('add_product'); ?></a>
                <a href="bulk_upload.php" class="btn btn-secondary"><i class="fas fa-file-upload"></i> Bulk Upload (CSV)</a>
                <form method="POST" action="sync_woocommerce_products.php" style="display:inline;" onsubmit="return confirm('Synchronize WooCommerce inventory into DIMS now?');">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['inventory_woo_sync_csrf'], ENT_QUOTES, 'UTF-8'); ?>">
                    <button type="submit" class="btn btn-secondary"><i class="fas fa-sync"></i> Sync Inventory</button>
                </form>
            <?php endif; ?>
            <?php if (hasRole('admin')): ?>
                <a href="logs.php" class="btn btn-secondary"><i class="fas fa-clipboard-list"></i> Logs</a>
            <?php endif; ?>
        </div>

        <!-- Category Sidebar -->
        <div id="categorySidebar" class="category-sidebar">
            <div class="sidebar-header">
                <h3>Categories & Subcategories</h3>
                <button type="button" class="close-btn" onclick="toggleCategorySidebar()"><i class="fas fa-times"></i></button>
            </div>
            <div class="sidebar-content">
                <div class="category-tree">
                    <?php
                    $sidebarCategories = dimsCategoryTreeOptions(dimsCategoryTreeRows($conn));
                    foreach ($sidebarCategories as $cat):
                        $descendantIds = dimsCategoryDescendantIds($conn, (int) $cat['id']);
                        $countSql = 'SELECT COUNT(*) total FROM stock WHERE category_id IN (' . implode(',', array_fill(0, count($descendantIds), '?')) . ')';
                        $countStmt = $conn->prepare($countSql);
                        $countStmt->bind_param(str_repeat('i', count($descendantIds)), ...$descendantIds);
                        $countStmt->execute();
                        $productCount = (int) $countStmt->get_result()->fetch_assoc()['total'];
                        $countStmt->close();
                    ?>
                        <div class="category-item">
                            <div class="category-header" style="padding-left:<?php echo (int) $cat['depth'] * 18; ?>px">
                                <a href="?category_id=<?php echo $cat['id']; ?>" class="category-name">
                                    <?php echo htmlspecialchars($cat['name']); ?>
                                </a>
                                <span class="product-count"><?php echo $productCount; ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="inventory-section">
            <div class="section-header"><?php echo __('stock_items'); ?> (<?php echo $total_items; ?>)</div>

            <?php if ($total_items > 0): ?>
                <div class="table-wrapper">
                    <table class="stock-table">
                        <thead>
                            <tr>
                                <th><a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'sku', 'order' => ($sort === 'sku' && $order === 'ASC') ? 'DESC' : 'ASC', 'page' => 1])); ?>">SKU / Code <?php if ($sort === 'sku') echo '<span class="sort-indicator">' . ($order === 'ASC' ? '▲' : '▼') . '</span>'; ?></a></th>
                                <th><a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'product_name', 'order' => ($sort === 'product_name' && $order === 'ASC') ? 'DESC' : 'ASC', 'page' => 1])); ?>">Item Name <?php if ($sort === 'product_name') echo '<span class="sort-indicator">' . ($order === 'ASC' ? '▲' : '▼') . '</span>'; ?></a></th>
                                <th>Total Qty</th>
                                <th>Available Qty</th>
                                <th>Sold/Used Qty</th>
                                <th>Container</th>
                                <th>Landed Cost ($/sqft)</th>
                                <th>Customer</th>
                                <th>Woo Status</th>
                                <th><?php echo __('actions'); ?></th>
                            </tr>
                        </thead>
                    <tbody>
                        <?php foreach ($stocks as $stock): ?>
                            <tr class="accordion-row" data-stock-id="<?php echo $stock['id']; ?>" onclick="toggleAccordion(event, <?php echo $stock['id']; ?>)">
                                <td><span class="table-sku"><?php echo htmlspecialchars($stock['sku']); ?></span></td>
                                <td>
                                    <div class="accordion-toggle" style="display: flex; align-items: center; gap: 5px;">
                                        <i class="fas fa-chevron-right accordion-icon" style="color: #d4af37;"></i>
                                        <div class="product-name-wrapper">
                                            <strong><?php echo htmlspecialchars($stock['stone_name'] ?? $stock['product_name'] ?? 'N/A'); ?></strong>
                                            <?php if (!empty($stock['woo_batch_managed'])): ?><br><small>WooCommerce batch-managed stock</small><?php endif; ?>
                                            <?php if (!empty($stock['product_name'])) echo '<br><small style="color: #999;">' . htmlspecialchars($stock['product_name']) . '</small>'; ?>
                                            <?php if (!empty($stock['image_path'])): ?>
                                                <div class="product-image-tooltip">
                                                    <img loading="lazy" decoding="async" src="<?php echo htmlspecialchars(dimsInventoryImagePath($stock['image_path'])); ?>" alt="<?php echo htmlspecialchars($stock['stone_name']); ?>">
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td style="font-weight: 600;"><?php echo intval($stock['quantity']); ?></td>
                                <td style="font-weight: 600; color: #4CAF50;"><?php echo intval($stock['available_qty']); ?></td>
                                <td style="font-weight: 600; color: #f44336;"><?php echo intval($stock['total_sold']); ?></td>
                                <td><?php echo htmlspecialchars($stock['container'] ?? '-'); ?></td>
                                <td><?php echo $stock['landed_cost'] > 0 ? '$' . number_format($stock['landed_cost'], 2) : '-'; ?></td>
                                <td>
                                    <?php if ($stock['customer_name']): ?>
                                        <a href="view_customer.php?id=<?php echo $stock['customer_id']; ?>" title="View customer" style="color: #d4af37; text-decoration: none;">
                                            <?php echo htmlspecialchars($stock['customer_name']); ?>
                                        </a>
                                    <?php else: ?>
                                        <span style="color: #999;">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php
                                    $wooStatus = (string) ($stock['woo_stock_status'] ?? '');
                                    $wooStatusLabels = [
                                        'instock' => 'In stock',
                                        'outofstock' => 'Out of stock',
                                        'onbackorder' => 'On backorder',
                                    ];
                                    $wooStatusLabel = $wooStatusLabels[$wooStatus] ?? (!empty($stock['woocommerce_product_id']) ? 'Not synced' : 'Not linked');
                                    $wooStatusClass = isset($wooStatusLabels[$wooStatus]) ? 'badge-woo-' . $wooStatus : 'badge-woo-unknown';
                                    ?>
                                    <span class="badge <?php echo $wooStatusClass; ?>"><?php echo htmlspecialchars($wooStatusLabel); ?></span>
                                </td>
                                <td>
                                    <div class="table-actions">
                                        <?php if (hasAnyRole(['admin', 'manager'])): ?>
                                            <form method="POST" action="sync_product.php" style="display:inline;" onsubmit="return confirm('Sync this DIMS product directly to WooCommerce now?');">
                                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['inventory_woo_sync_csrf'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <input type="hidden" name="stock_id" value="<?php echo (int) $stock['id']; ?>">
                                                <button type="submit" class="btn btn-sm" title="Sync DIMS to WooCommerce" aria-label="Sync DIMS to WooCommerce" style="background:#96588a;color:white;"><i class="fas fa-arrow-right"></i> DIMS → Woo</button>
                                            </form>
                                            <a href="manage_stock_sales.php?id=<?php echo $stock['id']; ?>" class="btn btn-sm" title="Manage Sales" style="background: #2196F3; color: white;"><i class="fas fa-shopping-cart"></i></a>
                                            <a href="edit_stock.php?id=<?php echo $stock['id']; ?>" class="btn btn-sm btn-edit" title="Edit Product"><i class="fas fa-edit"></i></a>
                                            <a href="delete_stock.php?id=<?php echo $stock['id']; ?>" class="btn btn-sm btn-delete" title="Delete Product" onclick="return confirm('Are you sure?');"><i class="fas fa-trash"></i></a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>

                            <!-- Accordion Details Row -->
                            <tr class="accordion-content" id="accordion-<?php echo $stock['id']; ?>" style="display: none;">
                                <td colspan="10">
                                    <div class="accordion-details">
                                        <div class="details-section">
                                            <h4>Stone Details</h4>
                                            <div class="details-grid">
                                                <div class="detail-item">
                                                    <span class="detail-label">Category:</span>
                                                    <span class="detail-value"><?php echo htmlspecialchars(!empty($stock['category_id']) ? dimsCategoryBreadcrumb($conn, (int) $stock['category_id']) : ($stock['category'] ?? 'N/A')); ?></span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Subcategory:</span>
                                                    <span class="detail-value"><?php echo htmlspecialchars($stock['category_name'] ?? 'N/A'); ?></span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Origin:</span>
                                                    <span class="detail-value"><?php echo htmlspecialchars($stock['origin'] ?? 'N/A'); ?></span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Finish:</span>
                                                    <span class="detail-value"><?php echo htmlspecialchars($stock['finish'] ?? 'N/A'); ?></span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Thickness:</span>
                                                    <span class="detail-value"><?php echo htmlspecialchars($stock['thickness'] ?? 'N/A'); ?></span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Slab Area (sqft):</span>
                                                    <span class="detail-value"><?php echo htmlspecialchars($stock['slab_area'] ?? 'N/A'); ?></span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Color:</span>
                                                    <span class="detail-value">
                                                        <?php
                                                            $colors = [];
                                                            if (!empty($stock['primary_color'])) $colors[] = $stock['primary_color'];
                                                            if (!empty($stock['secondary_color'])) $colors[] = $stock['secondary_color'];
                                                            echo !empty($colors) ? htmlspecialchars(implode(', ', $colors)) : 'N/A';
                                                        ?>
                                                    </span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Description:</span>
                                                    <span class="detail-value"><?php echo htmlspecialchars($stock['description'] ?? 'N/A'); ?></span>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="details-section">
                                            <h4>Inventory & Pricing</h4>
                                            <div class="details-grid">
                                                <div class="detail-item">
                                                    <span class="detail-label">Total Quantity:</span>
                                                    <span class="detail-value"><?php echo $stock['quantity']; ?></span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Available Quantity:</span>
                                                    <span class="detail-value" style="font-weight: 700; color: #4CAF50;"><?php echo intval($stock['available_qty']); ?></span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Sold/Used Quantity:</span>
                                                    <span class="detail-value" style="font-weight: 700; color: #ff6b6b;"><?php echo intval($stock['total_sold']); ?></span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Reorder Level:</span>
                                                    <span class="detail-value"><?php echo $stock['reorder_level']; ?></span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Unit Price:</span>
                                                    <span class="detail-value"><?php echo $stock['price'] > 0 ? '$' . number_format($stock['price'], 2) : 'N/A'; ?></span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Approved Wholesale ($/sqft):</span>
                                                    <span class="detail-value"><?php echo $stock['approved_wholesale'] > 0 ? '$' . number_format($stock['approved_wholesale'], 2) : '-'; ?></span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Builder ($/sqft):</span>
                                                    <span class="detail-value"><?php echo $stock['builder_price'] > 0 ? '$' . number_format($stock['builder_price'], 2) : '-'; ?></span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Designer ($/sqft):</span>
                                                    <span class="detail-value"><?php echo $stock['designer_price'] > 0 ? '$' . number_format($stock['designer_price'], 2) : '-'; ?></span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Homeowner ($/sqft):</span>
                                                    <span class="detail-value"><?php echo $stock['homeowner_price'] > 0 ? '$' . number_format($stock['homeowner_price'], 2) : '-'; ?></span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Wholesale GM %:</span>
                                                    <span class="detail-value"><?php echo $stock['wholesale_gm_percent'] > 0 ? number_format($stock['wholesale_gm_percent'], 2) . '%' : '-'; ?></span>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="details-section">
                                            <h4>Shipment Tracking</h4>
                                            <div class="details-grid">
                                                <div class="detail-item">
                                                    <span class="detail-label">Performa Date:</span>
                                                    <span class="detail-value"><?php echo !empty($stock['performa_date']) ? date('M d, Y', strtotime($stock['performa_date'])) : 'N/A'; ?></span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Ship Date:</span>
                                                    <span class="detail-value"><?php echo !empty($stock['ship_date']) ? date('M d, Y', strtotime($stock['ship_date'])) : 'N/A'; ?></span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">ETA:</span>
                                                    <span class="detail-value"><?php echo !empty($stock['eta']) ? date('M d, Y', strtotime($stock['eta'])) : 'N/A'; ?></span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Vendor:</span>
                                                    <span class="detail-value"><?php echo htmlspecialchars($stock['vendor'] ?? 'N/A'); ?></span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Units Ordered:</span>
                                                    <span class="detail-value"><?php echo $stock['units_ordered'] ?: 'N/A'; ?></span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Deposit:</span>
                                                    <span class="detail-value"><?php echo $stock['deposit'] > 0 ? '$' . number_format($stock['deposit'], 2) : 'N/A'; ?></span>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="details-section">
                                            <h4>Product Information</h4>
                                            <div class="details-grid">
                                                <div class="detail-item">
                                                    <span class="detail-label">Supplier:</span>
                                                    <span class="detail-value"><?php echo htmlspecialchars($stock['supplier'] ?? 'N/A'); ?></span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Location:</span>
                                                    <span class="detail-value"><?php echo htmlspecialchars($stock['location'] ?? 'N/A'); ?></span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Created By:</span>
                                                    <span class="detail-value">
                                                        <?php
                                                        if (!empty($stock['created_by'])) {
                                                            $user_stmt = $conn->prepare("SELECT username FROM users WHERE id = ?");
                                                            $user_stmt->bind_param('i', $stock['created_by']);
                                                            $user_stmt->execute();
                                                            $user_result = $user_stmt->get_result();
                                                            if ($user_row = $user_result->fetch_assoc()) {
                                                                echo htmlspecialchars($user_row['username']);
                                                            } else {
                                                                echo 'Unknown User';
                                                            }
                                                        } else {
                                                            echo 'N/A';
                                                        }
                                                        ?>
                                                    </span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Created At:</span>
                                                    <span class="detail-value"><?php echo date('M d, Y H:i:s', strtotime($stock['created_at'])); ?></span>
                                                </div>
                                                <div class="detail-item">
                                                    <span class="detail-label">Updated At:</span>
                                                    <span class="detail-value"><?php echo date('M d, Y H:i:s', strtotime($stock['updated_at'])); ?></span>
                                                </div>
                                                <?php if ($stock['image_path']): ?>
                                                    <div class="detail-item">
                                                        <span class="detail-label">Product Image:</span>
                                                        <span class="detail-value"><a href="<?php echo htmlspecialchars($stock['image_path']); ?>" target="_blank" style="color: #d4af37; text-decoration: none;">View Image</a></span>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                        <?php if ($stock['is_sold'] && !empty($stock['sold_at'])): ?>
                                            <div class="details-section">
                                                <h4>Status Information</h4>
                                                <div class="details-grid">
                                                    <div class="detail-item">
                                                        <span class="detail-label">Status Date:</span>
                                                        <span class="detail-value"><?php echo date('M d, Y H:i:s', strtotime($stock['sold_at'])); ?></span>
                                                    </div>
                                                    <?php if (!empty($stock['sold_amount'])): ?>
                                                        <div class="detail-item">
                                                            <span class="detail-label">Sold For:</span>
                                                            <span class="detail-value"><?php echo htmlspecialchars($stock['sold_amount']); ?></span>
                                                        </div>
                                                    <?php endif; ?>
                                                    <?php if (!empty($stock['project_name'])): ?>
                                                        <div class="detail-item">
                                                            <span class="detail-label">Project Name:</span>
                                                            <span class="detail-value"><?php echo htmlspecialchars($stock['project_name']); ?></span>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endif; ?>

                                        <!-- Custom Fields Section -->
                                        <?php
                                        $stock_custom_fields = $custom_fields_by_stock[(int) $stock['id']] ?? [];
                                        if (!empty($stock_custom_fields)):
                                        ?>
                                            <div class="details-section">
                                                <h4>Additional Fields</h4>
                                                <div class="details-grid">
                                                    <?php foreach ($stock_custom_fields as $cf): ?>
                                                        <div class="detail-item">
                                                            <span class="detail-label"><?php echo htmlspecialchars($cf['field_label']); ?>:</span>
                                                            <span class="detail-value">
                                                                <?php
                                                                echo htmlspecialchars((string) $cf['field_value']);
                                                                ?>
                                                            </span>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>

                <!-- Pagination Controls -->
                <div class="pagination">
                    <span class="info"><?php echo __('page'); ?> <?php echo $page; ?> <?php echo __('of'); ?> <?php echo max(1, $total_pages); ?> (<?php echo $total_items; ?> <?php echo __('total'); ?>)</span>

                    <?php if ($page > 1): ?>
                        <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => 1])); ?>">« <?php echo __('first'); ?></a>
                        <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>">‹ <?php echo __('previous'); ?></a>
                    <?php else: ?>
                        <span class="disabled">« <?php echo __('first'); ?></span>
                        <span class="disabled">‹ <?php echo __('previous'); ?></span>
                    <?php endif; ?>

                    <?php
                    // Show page numbers
                    $start_page = max(1, $page - 2);
                    $end_page = min($total_pages, $page + 2);

                    if ($start_page > 1): ?>
                        <span>...</span>
                    <?php endif; ?>

                    <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                        <?php if ($i === $page): ?>
                            <span><?php echo $i; ?></span>
                        <?php else: ?>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>"><?php echo $i; ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>

                    <?php if ($end_page < $total_pages): ?>
                        <span>...</span>
                    <?php endif; ?>

                    <?php if ($page < $total_pages): ?>
                        <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>"><?php echo __('next'); ?> ›</a>
                        <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $total_pages])); ?>"><?php echo __('last'); ?> »</a>
                    <?php else: ?>
                        <span class="disabled"><?php echo __('next'); ?> ›</span>
                        <span class="disabled"><?php echo __('last'); ?> »</span>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div style="padding: 40px; text-align: center; color: #999;">
                    <?php if ($selected_container !== null): ?>
                        <p style="font-size: 18px;"><i class="fas fa-box"></i> No inventory products found for container <?php echo htmlspecialchars($selected_container['container_number']); ?>.</p>
                    <?php else: ?>
                        <p style="font-size: 18px; margin-bottom: 10px;"><i class="fas fa-box"></i> <?php echo __('no_products'); ?></p>
                    <?php endif; ?>
                    <?php if ($selected_container === null && hasAnyRole(['admin', 'manager'])): ?>
                        <a href="add_stock.php" class="btn btn-primary"><i class="fas fa-plus"></i> <?php echo __('add_first_product'); ?></a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <footer>
        <p>&copy; <?php echo date('Y'); ?> Dardini Stock Manager</p>
    </footer>

    <!-- Sold Status Modal -->
    <div id="soldStatusModal" style="display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0, 0, 0, 0.5); justify-content: center; align-items: center; overflow-y: auto;">
        <div style="background-color: #fff; padding: 30px; border-radius: 8px; box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1); max-width: 500px; width: 90%; margin: 20px auto; max-height: 90vh; overflow-y: auto;">
            <h3 style="margin-top: 0; color: #d4af37;">Mark Product Status</h3>

            <input type="hidden" id="currentStockId" value="">

            <div style="margin: 20px 0;">
                <label style="display: flex; align-items: center; margin-bottom: 15px; cursor: pointer;">
                    <input type="radio" id="unsoldOption" name="status" value="unsold" onchange="updateSoldModalFields()" style="margin-right: 10px; cursor: pointer;">
                    <span style="font-size: 14px; font-weight: 500;">UNSOLD</span>
                </label>

                <label style="display: flex; align-items: center; margin-bottom: 15px; cursor: pointer;">
                    <input type="radio" id="soldOption" name="status" value="sold" onchange="updateSoldModalFields()" style="margin-right: 10px; cursor: pointer;">
                    <span style="font-size: 14px; font-weight: 500;">SOLD</span>
                </label>

                <div id="soldAmountField" style="display: none; margin-bottom: 20px;">
                    <input type="text" id="soldAmount" placeholder="sold for e.g $2400" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px; box-sizing: border-box; margin-bottom: 10px;">
                </div>

                <!-- Customer Selection (for SOLD and USED IN PROJECT) -->
                <div id="customerSelectionField" style="display: none; margin-bottom: 20px; padding: 15px; background: #f9f9f9; border-radius: 4px;">
                    <label style="display: block; margin-bottom: 8px; font-size: 13px; font-weight: 600; color: #333;">Customer</label>

                    <select id="customerDropdown" onchange="handleCustomerSelection()" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px; box-sizing: border-box; margin-bottom: 10px;">
                        <option value="">-- Search/Select Customer --</option>
                    </select>

                    <!-- Quick Add Customer Section (expandable) -->
                    <div id="quickAddCustomerToggle" style="margin-top: 10px;">
                        <a href="javascript:void(0)" onclick="toggleQuickAddCustomer()" style="color: #d4af37; font-size: 13px; text-decoration: none;">+ Customer not found? Add new customer</a>
                    </div>

                    <div id="quickAddCustomerForm" style="display: none; margin-top: 15px; padding: 15px; background: #fff; border: 1px solid #ddd; border-radius: 4px;">
                        <h4 style="margin: 0 0 15px 0; font-size: 14px; color: #333;">Quick Add Customer</h4>

                        <div style="margin-bottom: 10px;">
                            <label style="display: block; margin-bottom: 5px; font-size: 12px; font-weight: 600;">Name *</label>
                            <input type="text" id="quickCustomerName" placeholder="Customer name" style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px; box-sizing: border-box; font-size: 13px;">
                        </div>

                        <div style="margin-bottom: 10px;">
                            <label style="display: block; margin-bottom: 5px; font-size: 12px; font-weight: 600;">Phone *</label>
                            <input type="tel" id="quickCustomerPhone" placeholder="Phone number" style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px; box-sizing: border-box; font-size: 13px;">
                        </div>

                        <div style="margin-bottom: 10px;">
                            <label style="display: block; margin-bottom: 5px; font-size: 12px; font-weight: 600;">Email</label>
                            <input type="email" id="quickCustomerEmail" placeholder="Email (optional)" style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px; box-sizing: border-box; font-size: 13px;">
                        </div>

                        <!-- Optional fields (collapsible) -->
                        <div id="optionalFieldsToggle" style="margin: 10px 0;">
                            <a href="javascript:void(0)" onclick="toggleOptionalFields()" style="color: #666; font-size: 12px; text-decoration: none;">+ Show optional fields</a>
                        </div>

                        <div id="optionalFieldsContainer" style="display: none;">
                            <div style="margin-bottom: 10px;">
                                <label style="display: block; margin-bottom: 5px; font-size: 12px;">Address</label>
                                <input type="text" id="quickCustomerAddress1" placeholder="Address line 1" style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px; box-sizing: border-box; font-size: 13px; margin-bottom: 5px;">
                                <input type="text" id="quickCustomerAddress2" placeholder="Address line 2" style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px; box-sizing: border-box; font-size: 13px;">
                            </div>

                            <div style="display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 5px; margin-bottom: 10px;">
                                <input type="text" id="quickCustomerCity" placeholder="City" style="padding: 6px; border: 1px solid #ddd; border-radius: 3px; font-size: 13px;">
                                <input type="text" id="quickCustomerState" placeholder="State" style="padding: 6px; border: 1px solid #ddd; border-radius: 3px; font-size: 13px;">
                                <input type="text" id="quickCustomerZip" placeholder="ZIP" style="padding: 6px; border: 1px solid #ddd; border-radius: 3px; font-size: 13px;">
                            </div>

                            <div style="margin-bottom: 10px;">
                                <label style="display: block; margin-bottom: 5px; font-size: 12px;">Country</label>
                                <input type="text" id="quickCustomerCountry" value="USA" placeholder="Country" style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px; box-sizing: border-box; font-size: 13px;">
                            </div>
                        </div>

                        <button type="button" onclick="createQuickCustomer()" style="width: 100%; padding: 8px; background: #28a745; color: white; border: none; border-radius: 3px; cursor: pointer; font-weight: 600; font-size: 13px; margin-top: 10px;">Create Customer</button>
                    </div>
                </div>

                <label style="display: flex; align-items: center; margin-bottom: 15px; cursor: pointer;">
                    <input type="radio" id="usedOption" name="status" value="used" onchange="updateSoldModalFields()" style="margin-right: 10px; cursor: pointer;">
                    <span style="font-size: 14px; font-weight: 500;">USED IN PROJECT</span>
                </label>

                <div id="projectNameField" style="display: none; margin-bottom: 20px;">
                    <input type="text" id="projectName" placeholder="project name e.g Octillo" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px; box-sizing: border-box;">
                </div>

                <label style="display: flex; align-items: center; margin-bottom: 15px; cursor: pointer;">
                    <input type="radio" id="restockOption" name="status" value="restock" onchange="updateSoldModalFields()" style="margin-right: 10px; cursor: pointer;">
                    <span style="font-size: 14px; font-weight: 500;">RESTOCK</span>
                </label>
            </div>

            <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 25px;">
                <button onclick="closeSoldStatusModal()" style="padding: 8px 20px; background-color: #e0e0e0; color: #333; border: none; border-radius: 4px; cursor: pointer; font-weight: 500;">Cancel</button>
                <button onclick="submitSoldStatusModal()" style="padding: 8px 20px; background-color: #d4af37; color: #000; border: none; border-radius: 4px; cursor: pointer; font-weight: 500;">OK</button>
            </div>
        </div>
    </div>

    <script>
        function toggleCategorySidebar() {
            const sidebar = document.getElementById('categorySidebar');
            const overlay = document.getElementById('sidebarOverlay');

            sidebar.classList.toggle('open');
            overlay.classList.toggle('visible');
        }

        function toggleSubcategories(element) {
            const categoryHeader = element;
            const subcategoriesList = element.nextElementSibling;

            // Check if there are subcategories to toggle
            if (!subcategoriesList || !subcategoriesList.classList.contains('subcategories-list')) {
                return;
            }

            // Toggle the expanded state
            categoryHeader.classList.toggle('expanded');

            // Toggle display of subcategories
            if (subcategoriesList.style.display === 'none' || subcategoriesList.style.display === '') {
                subcategoriesList.style.display = 'block';
            } else {
                subcategoriesList.style.display = 'none';
            }
        }

        // Close sidebar when clicking on a category link
        document.addEventListener('DOMContentLoaded', function() {
            const categoryLinks = document.querySelectorAll('.category-name, .subcategory-name');
            categoryLinks.forEach(link => {
                link.addEventListener('click', function(e) {
                    // Delay closing to allow the link to be processed
                    setTimeout(function() {
                        const sidebar = document.getElementById('categorySidebar');
                        const overlay = document.getElementById('sidebarOverlay');
                        sidebar.classList.remove('open');
                        overlay.classList.remove('visible');
                    }, 100);
                });
            });
        });

        // Accordion toggle function
        function toggleAccordion(event, stockId) {
            // Don't toggle if clicking on buttons or links
            if (event.target.closest('.btn') || event.target.closest('a')) {
                return;
            }

            const row = event.currentTarget;
            const accordionContent = document.getElementById('accordion-' + stockId);
            const icon = row.querySelector('.accordion-icon');

            // Toggle display
            if (accordionContent.style.display === 'none' || accordionContent.style.display === '') {
                accordionContent.style.display = 'table-row';
                row.classList.add('expanded');
            } else {
                accordionContent.style.display = 'none';
                row.classList.remove('expanded');
            }
        }

        // Mark as sold function
        function toggleSoldStatus(event, stockId, currentStatus) {
            event.stopPropagation(); // Prevent accordion toggle
            openSoldStatusModal(stockId);
        }

        function openSoldStatusModal(stockId) {
            document.getElementById('soldStatusModal').style.display = 'flex';
            document.getElementById('currentStockId').value = stockId;
            document.getElementById('soldOption').checked = true;
            updateSoldModalFields();
            loadCustomers(); // Load customer dropdown
        }

        function closeSoldStatusModal() {
            document.getElementById('soldStatusModal').style.display = 'none';
            // Reset form
            document.getElementById('quickAddCustomerForm').style.display = 'none';
            document.getElementById('customerDropdown').value = '';
        }

        function updateSoldModalFields() {
            const soldField = document.getElementById('soldAmountField');
            const projectField = document.getElementById('projectNameField');
            const customerField = document.getElementById('customerSelectionField');

            if (document.getElementById('soldOption').checked) {
                soldField.style.display = 'block';
                projectField.style.display = 'none';
                customerField.style.display = 'block';
            } else if (document.getElementById('usedOption').checked) {
                soldField.style.display = 'none';
                projectField.style.display = 'block';
                customerField.style.display = 'block'; // Optional for projects
            } else if (document.getElementById('restockOption').checked) {
                soldField.style.display = 'none';
                projectField.style.display = 'none';
                customerField.style.display = 'none';
            } else {
                // UNSOLD option selected
                soldField.style.display = 'none';
                projectField.style.display = 'none';
                customerField.style.display = 'none';
            }
        }

        function toggleQuickAddCustomer() {
            const form = document.getElementById('quickAddCustomerForm');
            form.style.display = form.style.display === 'none' ? 'block' : 'none';
        }

        function toggleOptionalFields() {
            const container = document.getElementById('optionalFieldsContainer');
            const toggle = document.getElementById('optionalFieldsToggle');
            if (container.style.display === 'none') {
                container.style.display = 'block';
                toggle.innerHTML = '<a href="javascript:void(0)" onclick="toggleOptionalFields()" style="color: #666; font-size: 12px; text-decoration: none;">- Hide optional fields</a>';
            } else {
                container.style.display = 'none';
                toggle.innerHTML = '<a href="javascript:void(0)" onclick="toggleOptionalFields()" style="color: #666; font-size: 12px; text-decoration: none;">+ Show optional fields</a>';
            }
        }

        function handleCustomerSelection() {
            const dropdown = document.getElementById('customerDropdown');
            if (dropdown.value) {
                // Hide quick add form if customer is selected
                document.getElementById('quickAddCustomerForm').style.display = 'none';
            }
        }

        function loadCustomers() {
            fetch('api/search_customers.php?limit=100')
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        const dropdown = document.getElementById('customerDropdown');
                        dropdown.innerHTML = '<option value="">-- Search/Select Customer --</option>';
                        data.customers.forEach(customer => {
                            const option = document.createElement('option');
                            option.value = customer.id;
                            option.textContent = customer.display_name;
                            dropdown.appendChild(option);
                        });
                    }
                })
                .catch(error => console.error('Error loading customers:', error));
        }

        function createQuickCustomer() {
            const name = document.getElementById('quickCustomerName').value.trim();
            const phone = document.getElementById('quickCustomerPhone').value.trim();
            const email = document.getElementById('quickCustomerEmail').value.trim();

            if (!name || !phone) {
                alert('Customer name and phone are required');
                return;
            }

            const customerData = {
                customer_name: name,
                phone: phone,
                email: email,
                address_line1: document.getElementById('quickCustomerAddress1').value.trim(),
                address_line2: document.getElementById('quickCustomerAddress2').value.trim(),
                city: document.getElementById('quickCustomerCity').value.trim(),
                state_province: document.getElementById('quickCustomerState').value.trim(),
                zip_code: document.getElementById('quickCustomerZip').value.trim(),
                country: document.getElementById('quickCustomerCountry').value.trim()
            };

            fetch('api/quick_add_customer.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(customerData)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Customer created successfully!');
                    // Add to dropdown and select
                    const dropdown = document.getElementById('customerDropdown');
                    const option = document.createElement('option');
                    option.value = data.customer.id;
                    option.textContent = data.customer.display_name;
                    option.selected = true;
                    dropdown.appendChild(option);

                    // Hide quick add form
                    document.getElementById('quickAddCustomerForm').style.display = 'none';

                    // Clear form
                    document.getElementById('quickCustomerName').value = '';
                    document.getElementById('quickCustomerPhone').value = '';
                    document.getElementById('quickCustomerEmail').value = '';
                } else {
                    alert('Error: ' + (data.message || data.errors.join(', ')));
                }
            })
            .catch(error => {
                console.error('Error creating customer:', error);
                alert('Failed to create customer');
            });
        }

        function submitSoldStatusModal() {
            const stockId = document.getElementById('currentStockId').value;
            const isUnsold = document.getElementById('unsoldOption').checked;
            const isSold = document.getElementById('soldOption').checked;
            const isUsedInProject = document.getElementById('usedOption').checked;
            const isRestock = document.getElementById('restockOption').checked;
            let additionalData = '';
            let statusType = '';

            if (isUnsold) {
                statusType = 'unsold';
                additionalData = '';
            } else if (isSold) {
                statusType = 'sold';
                additionalData = document.getElementById('soldAmount').value;
                if (!additionalData) {
                    alert('Please enter the sold amount');
                    return;
                }
            } else if (isUsedInProject) {
                statusType = 'used_in_project';
                additionalData = document.getElementById('projectName').value;
                if (!additionalData) {
                    alert('Please enter the project name');
                    return;
                }
            } else if (isRestock) {
                statusType = 'restock';
                additionalData = '';
            }

            const formData = new FormData();
            formData.append('stock_id', stockId);
            formData.append('is_sold', isUnsold ? 0 : 1);
            formData.append('status_type', statusType);
            formData.append('status_data', additionalData);

            // Add customer data if selling or using in project
            if (isSold || isUsedInProject) {
                const customerId = document.getElementById('customerDropdown').value;
                if (customerId) {
                    formData.append('customer_id', customerId);
                } else if (isSold) {
                    alert('Please select a customer for direct sale');
                    return;
                }
                // For projects, customer is optional
            }

            fetch('mark_sold_stock.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    closeSoldStatusModal();
                    // Update the row color based on status type
                    const row = document.querySelector(`tr[data-stock-id="${stockId}"]`);
                    if (row) {
                        if (data.status_type === 'unsold') {
                            row.style.backgroundColor = 'transparent'; // No color for unsold
                        } else if (data.status_type === 'sold') {
                            row.style.backgroundColor = '#ffcccc'; // Light red for sold
                        } else if (data.status_type === 'used_in_project') {
                            row.style.backgroundColor = '#ccffcc'; // Light green for used in project
                        } else if (data.status_type === 'restock') {
                            row.style.backgroundColor = '#cce5ff'; // Light blue for restock
                        }
                    }
                    // Reload after a short delay to show the color change
                    setTimeout(() => location.reload(), 1000);
                } else {
                    alert('Error: ' + (data.message || 'Failed to update status'));
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred while updating the status');
            });
        }

        // Close modal when clicking outside of it
        window.onclick = function(event) {
            const modal = document.getElementById('soldStatusModal');
            if (event.target === modal) {
                closeSoldStatusModal();
            }
        }
    </script>
</body>
</html>
