<?php
require_once 'config.php';
require_once 'auth.php';
require_once 'lang.php';
require_once 'tracking/includes/status-colors.php';
require_once 'includes/container_filter.php';

requireLogin();

$user = getCurrentUser();
$search = $_GET['search'] ?? '';
$container_id = intval($_GET['container_id'] ?? 0);
$containers = dimsGetContainerFilterOptions($conn);
$selected_container = dimsFindContainerFilterOption($containers, $container_id);
if ($selected_container === null) $container_id = 0;
$supplier_ids = $_GET['supplier_ids'] ?? [];
if (!is_array($supplier_ids)) {
    $supplier_ids = !empty($supplier_ids) ? [$supplier_ids] : [];
}
$supplier_ids = array_filter(array_map('intval', $supplier_ids));
$category_options = [
    'transit' => 'category_transit',
    'delivered' => 'category_delivered',
    'completed' => 'category_completed',
    'at_sea' => 'category_at_sea',
    'all' => 'category_all',
];
$category = $_GET['category'] ?? 'transit';
if (!isset($category_options[$category])) {
    $category = 'transit';
}
$sort = $_GET['sort'] ?? 'ship_date';
$order = $_GET['order'] ?? 'DESC';
$page = intval($_GET['page'] ?? 1);
$page = max(1, $page);

// Pagination settings
$items_per_page = 25;
$offset = ($page - 1) * $items_per_page;

// Build query with param types tracking
$where = [];
$params = [];
$param_types = '';

if (!empty($search)) {
    $where[] = "(sf.container_number LIKE ? OR sf.entry_bol_number LIKE ?
        OR EXISTS (
            SELECT 1 FROM shipping_freight_suppliers search_sfs
            JOIN suppliers search_supplier ON search_supplier.id = search_sfs.supplier_id
            WHERE search_sfs.freight_id = sf.id AND search_supplier.supplier_name LIKE ?
        )
        OR EXISTS (
            SELECT 1 FROM shipping_freight_products search_product
            WHERE search_product.freight_id = sf.id AND search_product.product_name LIKE ?
        ))";
    $search_param = '%' . $search . '%';
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param]);
    $param_types .= 'ssss';
}

if ($container_id > 0) {
    $where[] = 'sf.id = ?';
    $params[] = $container_id;
    $param_types .= 'i';
}

if (!empty($supplier_ids)) {
    $placeholders = implode(',', array_fill(0, count($supplier_ids), '?'));
    $where[] = "EXISTS (
        SELECT 1 FROM shipping_freight_suppliers filter_sfs
        WHERE filter_sfs.freight_id = sf.id AND filter_sfs.supplier_id IN ($placeholders)
    )";
    foreach ($supplier_ids as $sid) {
        $params[] = $sid;
        $param_types .= 'i';
    }
}

switch ($category) {
    case 'transit':
        $where[] = "sf.status NOT IN ('arrived', 'delivered', 'cancelled')";
        break;
    case 'delivered':
        $where[] = "sf.status = 'delivered'";
        break;
    case 'completed':
        $where[] = "sf.status IN ('arrived', 'delivered')";
        break;
    case 'at_sea':
        $where[] = "EXISTS (
            SELECT 1 FROM freight_tracking_latest category_ftl
            WHERE category_ftl.freight_id = sf.id AND category_ftl.city = 'At Sea'
        )";
        break;
}

$where_clause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

// Validate sort parameter
$allowed_sorts = ['container_number', 'country_port_origin', 'ship_date', 'vendor', 'eta', 'status', 'created_at'];
if (!in_array($sort, $allowed_sorts)) {
    $sort = 'ship_date';
}

$order = strtoupper($order) === 'ASC' ? 'ASC' : 'DESC';
$order_clause = "$sort $order";

// Get total count for pagination
$count_sql = "SELECT COUNT(*) as total FROM shipping_freight sf $where_clause";
$count_stmt = $conn->prepare($count_sql);
if (!empty($params)) {
    $count_stmt->bind_param($param_types, ...$params);
}
$count_stmt->execute();
$count_result = $count_stmt->get_result()->fetch_assoc();
$total_items = $count_result['total'];
$total_pages = ceil($total_items / $items_per_page);
$page = min($page, max(1, $total_pages));

// Get paginated results
//$sql = "SELECT * FROM shipping_freight $where_clause ORDER BY $order_clause LIMIT ? OFFSET ?";

//new query including suppliers list

// $sql = "
//     SELECT
//         sf.*,
//         GROUP_CONCAT(
//         DISTINCT s.supplier_name
//         ORDER BY s.supplier_name
//         SEPARATOR '|||'
//     ) AS suppliers
//     FROM shipping_freight sf
//     LEFT JOIN shipping_freight_suppliers sfs
//         ON sf.id = sfs.freight_id
//     LEFT JOIN suppliers s
//         ON sfs.supplier_id = s.id
//     $where_clause
//     GROUP BY sf.id
//     ORDER BY $order_clause
//     LIMIT ? OFFSET ?
// ";


// old query commented
// $sql ="SELECT sf.*, supplier_list.suppliers, product_list.products,
//               COALESCE(document_list.document_count, 0) AS document_count
// FROM shipping_freight sf
// LEFT JOIN (
//     SELECT sfs.freight_id,
//            GROUP_CONCAT(DISTINCT s.supplier_name SEPARATOR '|||') AS suppliers
//     FROM shipping_freight_suppliers sfs
//     JOIN suppliers s ON s.id = sfs.supplier_id
//     GROUP BY sfs.freight_id
// ) supplier_list ON supplier_list.freight_id = sf.id
// LEFT JOIN (
//     SELECT freight_id,
//            GROUP_CONCAT(DISTINCT product_name SEPARATOR '|||') AS products
//     FROM shipping_freight_products
//     GROUP BY freight_id
// ) product_list ON product_list.freight_id = sf.id
// LEFT JOIN (
//     SELECT freight_id, COUNT(*) AS document_count
//     FROM shipping_freight_documents
//     GROUP BY freight_id
// ) document_list ON document_list.freight_id = sf.id
// $where_clause
// ORDER BY $order_clause
// LIMIT ? OFFSET ?";
// old code commented

// new query by sonia Oct 2,2026
$sql = "SELECT sf.*, 
               supplier_list.suppliers, 
               product_list.products, 
               COALESCE(document_list.document_count, 0) AS document_count,
               COALESCE(document_list.document_names, '') AS document_names,
               COALESCE(document_list.document_paths, '') AS document_paths

        FROM shipping_freight sf

        LEFT JOIN (
            SELECT sfs.freight_id, 
                   GROUP_CONCAT(DISTINCT s.supplier_name SEPARATOR '|||') AS suppliers
            FROM shipping_freight_suppliers sfs
            JOIN suppliers s ON s.id = sfs.supplier_id
            GROUP BY sfs.freight_id
        ) supplier_list 
            ON supplier_list.freight_id = sf.id

        LEFT JOIN (
            SELECT freight_id, 
                   GROUP_CONCAT(DISTINCT product_name SEPARATOR '|||') AS products
            FROM shipping_freight_products
            GROUP BY freight_id
        ) product_list 
            ON product_list.freight_id = sf.id

        LEFT JOIN (
            SELECT freight_id,
                   COUNT(*) AS document_count,
                   GROUP_CONCAT(DISTINCT document_name SEPARATOR '|||') AS document_names,
                   GROUP_CONCAT(DISTINCT file_path SEPARATOR '|||') AS document_paths
            FROM shipping_freight_documents
            GROUP BY freight_id
        ) document_list 
            ON document_list.freight_id = sf.id

        $where_clause 
        ORDER BY $order_clause 
        LIMIT ? OFFSET ?";
// new query by sonia Oct 2,2026


$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $types = $param_types . 'ii';
    $bind_params = array_merge($params, [$items_per_page, $offset]);
    $stmt->bind_param($types, ...$bind_params);
} else {
    $stmt->bind_param('ii', $items_per_page, $offset);
}

$stmt->execute();
$freights = $stmt->get_result();

// Get suppliers for filter dropdown
$suppliers_result = $conn->query("
    SELECT id, supplier_name, country
    FROM suppliers
    WHERE is_active = 1
    ORDER BY supplier_name
");
$suppliers_list = [];
while ($sup = $suppliers_result->fetch_assoc()) {
    $suppliers_list[] = $sup;
}

$error = $_GET['error'] ?? '';
$success = $_GET['success'] ?? '';

// Helper function to generate sort links
function getSortLink($column, $label, $currentSort, $currentOrder, $search, $container_id, $supplier_ids, $category, $page) {
    $newOrder = ($currentSort === $column && $currentOrder === 'ASC') ? 'DESC' : 'ASC';
    $isActive = ($currentSort === $column);
    $orderClass = ($currentSort === $column) ? ($currentOrder === 'ASC' ? 'asc' : 'desc') : '';

    $supplier_params = '';
    foreach ($supplier_ids as $sid) {
        $supplier_params .= "&supplier_ids[]=" . urlencode($sid);
    }

    $url = "?search=" . urlencode($search) . "&container_id=" . $container_id . $supplier_params . "&category=" . urlencode($category) .
           "&sort=" . urlencode($column) . "&order=" . urlencode($newOrder) . "&page=" . $page;

    $activeClass = $isActive ? ' active' : '';
    return '<a href="' . $url . '" class="sort-header' . $activeClass . '">' .
           $label . '<span class="sort-icon ' . $orderClass . '"></span></a>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo __('page_title_freight'); ?> - Stock Management</title>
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
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 30px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
        }

        .filter-group {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
            margin-bottom: 15px;
        }

        .filter-item {
            display: flex;
            flex-direction: column;
        }

        .filter-item label {
            color: #333;
            font-weight: 600;
            margin-bottom: 5px;
            font-size: 14px;
        }

        .filter-item input,
        .filter-item select {
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
        }

        .filter-buttons {
            display: flex;
            gap: 10px;
        }

        .btn {
            padding: 10px 20px;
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

        .btn-small {
            padding: 6px 12px;
            font-size: 12px;
        }

        .btn-edit {
            background: #4CAF50;
            color: white;
            margin-right: 5px;
        }

        .btn-edit:hover {
            background: #45a049;
        }

        .btn-delete {
            background: #f44336;
            color: white;
        }

        .btn-delete:hover {
            background: #da190b;
        }

        .action-bar {
            display: flex;
            gap: 15px;
            margin-bottom: 30px;
            flex-wrap: wrap;
        }

        .data-section {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
        }

        .section-title {
            color: #1a1a1a;
            margin-bottom: 20px;
            font-size: 20px;
            font-weight: 600;
            border-bottom: 3px solid #d4af37;
            padding-bottom: 15px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            background: #f5f5f5;
            color: #1a1a1a;
            padding: 15px;
            text-align: left;
            font-weight: 600;
            border-bottom: 2px solid #d4af37;
            font-size: 14px;
        }

        .sort-header {
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: color 0.3s ease;
            color: #1a1a1a;
            text-decoration: none;
        }

        .sort-header:hover {
            color: #d4af37;
        }

        .sort-header.active {
            color: #d4af37;
            font-weight: 700;
        }

        .sort-icon {
            display: inline-block;
            font-size: 12px;
            vertical-align: middle;
        }

        .sort-icon.asc::after {
            content: ' ▲';
        }

        .sort-icon.desc::after {
            content: ' ▼';
        }

        td {
            padding: 12px 15px;
            border-bottom: 1px solid #eee;
            font-size: 14px;
        }

        tr:hover {
            background: #fafafa;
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

        .badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
        }

        .status-badge {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            white-space: nowrap;
        }

        .badge-pending {
            background: #fff3cd;
            color: #856404;
        }

        .badge-in-transit {
            background: #d1ecf1;
            color: #0c5460;
        }

        .badge-arrived {
            background: #d4edda;
            color: #155724;
        }

        .badge-customs-cleared {
            background: #d1ecf1;
            color: #0c5460;
        }

        .badge-delivered {
            background: #d4edda;
            color: #155724;
        }

        .badge-cancelled {
            background: #f8d7da;
            color: #721c24;
        }

        .document-badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 600;
            margin: 2px;
            text-decoration: none;
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .document-badge-bol {
            background: #e3f2fd;
            color: #1976d2;
            border: 1px solid #1976d2;
        }

        .document-badge-bol:hover {
            background: #1976d2;
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(25, 118, 210, 0.3);
        }

        .document-badge-invoice {
            background: #f3e5f5;
            color: #7b1fa2;
            border: 1px solid #7b1fa2;
        }

        .document-badge-invoice:hover {
            background: #7b1fa2;
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(123, 31, 162, 0.3);
        }

        .document-badge:disabled,
        .document-badge.disabled {
            opacity: 0.5;
            cursor: not-allowed;
            background: #f5f5f5;
            color: #999;
            border-color: #ddd;
        }

        .document-badge.disabled:hover {
            transform: none;
            box-shadow: none;
        }

        .documents-cell {
            display: flex;
            flex-wrap: wrap;
            gap: 4px;
            align-items: center;
        }

        /* Accordion Styles */
        .accordion-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 0;
        }

        .accordion-row-header {
            background: white;
            border-bottom: 1px solid #eee;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .accordion-row-header.expanded {
            background: white;
            border-bottom: none;
        }

        .accordion-row-header td {
            padding: 15px;
            font-size: 14px;
            border-bottom: 1px solid #eee;
        }

        .accordion-toggle {
            display: inline-block;
            width: 20px;
            text-align: center;
            font-weight: bold;
            color: #d4af37;
            transition: transform 0.3s ease;
        }

        .accordion-toggle.open {
            transform: rotate(180deg);
        }

        .accordion-details-row {
            display: none;
            background: #2d2d2d;
            border-bottom: 2px solid #d4af37;
        }

        .accordion-details-row.show {
            display: table-row;
            background: #2d2d2d !important;
        }

        .accordion-details-row:hover {
            background: #2d2d2d !important;
        }

        .accordion-details-row td {
            background: #2d2d2d !important;
        }

        .accordion-details-row:hover td {
            background: #2d2d2d !important;
        }

        .accordion-details {
            padding: 25px;
        }

        .details-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }

        .detail-item {
            display: flex;
            flex-direction: column;
        }

        .detail-item label {
            font-weight: 600;
            margin-bottom: 5px;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #999;
        }

        .detail-item value {
            color: #e0e0e0;
            font-size: 14px;
            word-break: break-word;
        }
        .product-pill {
            display: inline-block;
            background: #d4af37;
            color: #333;
            padding: 4px 10px;
            margin: 2px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        .supplier-pill {
            display: inline-block;
            background: #333;
            color: #d4af37;
            border: 1px solid #d4af37;
            padding: 4px 10px;
            margin: 2px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        .document-pill {
            display: inline-block;
            background: #d4af37;
            color: #333;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-decoration:none;
        }
        .detail-section-title {
            grid-column: 1 / -1;
            font-weight: 700;
            color: #d4af37;
            font-size: 16px;
            margin-top: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid #d4af37;
        }

        .detail-section-title:first-child {
            margin-top: 0;
        }

        .pagination {
            display: flex;
            justify-content: center;
            gap: 8px;
            margin-top: 40px;
            margin-bottom: 20px;
            flex-wrap: wrap;
            padding: 20px;
            background: #1a1a1a;
            border-radius: 8px;
            align-items: center;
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

        .no-data {
            text-align: center;
            padding: 40px;
            color: #999;
        }

        .no-data h3 {
            color: #666;
            margin-bottom: 10px;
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

        .sort-header {
            cursor: pointer;
            user-select: none;
        }

        .sort-header:hover {
            color: #d4af37;
        }

        /* Multi-select Supplier Dropdown Styles */
        .suppliers-dropdown-container {
            border: 1px solid #ddd;
            border-radius: 6px;
            background: white;
            max-height: 150px;
            overflow-y: auto;
            margin-top: 8px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }

        .supplier-dropdown-item {
            display: flex;
            align-items: center;
            padding: 10px 12px;
            border-bottom: 1px solid #f0f0f0;
            cursor: pointer;
            transition: background-color 0.2s ease;
            font-size: 13px;
            color: #333;
        }

        .supplier-dropdown-item:hover {
            background-color: #f5f5f5;
        }

        .supplier-dropdown-item:last-child {
            border-bottom: none;
        }

        .supplier-dropdown-item.hidden {
            display: none;
        }

        .supplier-checkbox {
            width: 16px;
            height: 16px;
            margin-right: 10px;
            cursor: pointer;
            accent-color: #d4af37;
            flex-shrink: 0;
        }

        .supplier-search-input {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #ddd;
            border-radius: 6px;
            background: white;
            color: #333;
            font-size: 14px;
            margin-bottom: 8px;
        }

        .supplier-search-input::placeholder {
            color: #999;
        }

        .supplier-search-input:focus {
            outline: none;
            border-color: #d4af37;
            box-shadow: 0 0 0 2px rgba(212, 175, 55, 0.2);
        }

        .supplier-tags-container {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-top: 8px;
            min-height: 30px;
        }

        .supplier-tag {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 10px;
            background: #d4af37;
            color: #1a1a1a;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 500;
        }

        .supplier-tag .remove-tag {
            cursor: pointer;
            font-weight: bold;
            margin-left: 4px;
        }

        .supplier-tag .remove-tag:hover {
            color: #c62828;
        }

        .selected-suppliers-display {
            margin-top: 10px;
        }

        .selected-suppliers-display strong {
            color: #d4af37;
            font-size: 13px;
        }
                .document-list {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .document-item {
            display: block;
        }

        .view-document-link {
            color: #fafafa !important;
            cursor: pointer;
            text-decoration: none !important;
        }

        .view-document-link:hover {
            text-decoration: underline;
        }

        @media (max-width: 768px) {
            .nav-links {
                display: none;
            }

            .page-title {
                font-size: 24px;
            }

            .action-bar {
                flex-direction: column;
            }

            .btn {
                width: 100%;
                text-align: center;
            }

            table {
                font-size: 12px;
            }

            th, td {
                padding: 8px;
            }

            .filter-group {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <?php require_once 'includes/navigation.php'; ?>

    <div class="container">
        <h1 class="page-title"><?php echo __('page_title_freight'); ?></h1>

        <?php if (!empty($success)): ?>
            <div class="success-message"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="error-message"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <div class="action-bar">
            <a href="add_freight.php" class="btn btn-primary">+ <?php echo __('add_freight'); ?></a>
        </div>

        <div class="filter-section">
            <form method="GET" action="shipping_freight.php">
                <div class="filter-group">
                    <div class="filter-item">
                        <label for="search"><?php echo __('search'); ?></label>
                        <input type="text" id="search" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Search container, product, vendor...">
                    </div>
                    <div class="filter-item">
                        <?php dimsRenderContainerFilter($containers, $selected_container, 'freight_container'); ?>
                    </div>
                    <div class="filter-item">
                        <label for="supplier_search"><?php echo __('vendor'); ?></label>

                        <!-- Search Input -->
                        <input type="text" id="supplier_search" placeholder="Search suppliers..." class="supplier-search-input">

                        <!-- Dropdown List with Checkboxes -->
                        <div class="suppliers-dropdown-container">
                            <div class="suppliers-list">
                                <?php foreach ($suppliers_list as $sup):
                                    $supplier_id = intval($sup['id']);
                                    $is_checked = in_array($supplier_id, $supplier_ids, true);
                                    $supplier_display = htmlspecialchars($sup['supplier_name'] . ' (' . $sup['country'] . ')');
                                ?>
                                    <label class="supplier-dropdown-item">
                                        <input type="checkbox"
                                               name="supplier_ids[]"
                                               value="<?php echo $supplier_id; ?>"
                                               class="supplier-checkbox"
                                               data-supplier-name="<?php echo htmlspecialchars(strtolower($sup['supplier_name'])); ?>"
                                               data-supplier-country="<?php echo htmlspecialchars(strtolower($sup['country'])); ?>"
                                               <?php echo $is_checked ? 'checked' : ''; ?>>
                                        <span class="supplier-name"><?php echo $supplier_display; ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Selected Suppliers Display -->
                        <div class="selected-suppliers-display">
                            <div class="supplier-tags-container" id="supplier-tags">
                                <?php foreach ($suppliers_list as $sup):
                                    if (in_array(intval($sup['id']), $supplier_ids, true)): ?>
                                        <span class="supplier-tag" data-supplier-id="<?php echo intval($sup['id']); ?>">
                                            <?php echo htmlspecialchars($sup['supplier_name']); ?>
                                            <span class="remove-tag" onclick="removeSupplierTag(<?php echo intval($sup['id']); ?>)">×</span>
                                        </span>
                                    <?php endif;
                                endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <div class="filter-item">
                        <label for="category"><?php echo __('container_category'); ?></label>
                        <select id="category" name="category">
                            <?php foreach ($category_options as $category_value => $category_label): ?>
                                <option value="<?php echo $category_value; ?>" <?php echo $category === $category_value ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars(__($category_label)); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="filter-buttons">
                    <button type="submit" class="btn btn-primary">Filter</button>
                    <a href="shipping_freight.php" class="btn btn-secondary">Reset</a>
                </div>
            </form>
        </div>

        <div class="data-section">
            <h2 class="section-title"><?php echo __('freight_management'); ?></h2>
            <?php if ($freights->num_rows > 0): ?>
                <table class="accordion-table">
                    <thead>
                        <tr>
                            <th style="width: 30px;"></th>
                            <th><?php echo getSortLink('container_number', 'Container #', $sort, $order, $search, $container_id, $supplier_ids, $category, $page); ?></th>
                            <th><?php echo getSortLink('country_port_origin', 'Country/Port of Origin', $sort, $order, $search, $container_id, $supplier_ids, $category, $page); ?></th>
                            <th><?php echo getSortLink('vendor', 'Carrier', $sort, $order, $search, $container_id, $supplier_ids, $category, $page); ?></th>
                            <th><?php echo getSortLink('status', 'Status', $sort, $order, $search, $container_id, $supplier_ids, $category, $page); ?></th>
                            <th><?php echo getSortLink('eta', 'ETD', $sort, $order, $search, $container_id, $supplier_ids, $category, $page); ?></th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = $freights->fetch_assoc()): ?>
                            <!-- Accordion Header Row -->
                            <tr class="accordion-row-header" onclick="toggleAccordion(this)">
                                <td><span class="accordion-toggle">▼</span></td>
                                <td><strong><?php echo htmlspecialchars($row['container_number']); ?></strong></td>
                                <td>
                                    <?php if ($row['origin_port']): ?>
                                        <?php echo htmlspecialchars($row['origin_port']); ?><?php echo $row['origin_country'] ? ',' : ''; ?><br>
                                        <?php echo $row['origin_country'] ? htmlspecialchars($row['origin_country']) : ''; ?>
                                    <?php elseif ($row['origin_country']): ?>
                                        <?php echo htmlspecialchars($row['origin_country']); ?>
                                    <?php else: ?>
                                        <?php echo htmlspecialchars($row['country_port_origin'] ?? '-'); ?>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $row['vendor'] ? htmlspecialchars($row['vendor']) : '-'; ?></td>
                                <td>
                                    <?php
                                        $status_info = getStatusColor(normalizeFreightStatusForTracking($row['status']) ?? 'PENDING');
                                    ?>
                                    <span class="status-badge" style="background-color: <?php echo $status_info['color']; ?>; color: <?php echo $status_info['text_color']; ?>;">
                                        <?php echo htmlspecialchars($status_info['label']); ?>
                                    </span>
                                </td>
                                <td><?php echo $row['eta'] ? date('M d, Y', strtotime($row['eta'])) : '-'; ?></td>
                                <td>
                                    <a href="edit_freight_new.php?id=<?php echo $row['id']; ?>" class="btn btn-small btn-edit" onclick="event.stopPropagation();">Edit</a>
                                    <a href="delete_freight.php?id=<?php echo $row['id']; ?>" class="btn btn-small btn-delete" onclick="event.stopPropagation(); return confirm('Are you sure you want to delete this freight record?');">Delete</a>
                                </td>
                            </tr>

                            <!-- Accordion Details Row -->
                            <tr class="accordion-details-row">
                                <td colspan="7">
                                    <div class="accordion-details">
                                        <div class="details-grid">
                                            <!-- Container Information Section -->
                                            <div class="detail-section-title">📦 Container Information</div>
                                            <div class="detail-item">
                                                <label>Entry/BOL Number</label>
                                                <value><?php echo htmlspecialchars($row['entry_bol_number'] ?? '-'); ?></value>
                                            </div>
                                            <div class="detail-item">
                                                <label>Country/Port of Origin</label>
                                                <value><?php echo htmlspecialchars($row['country_port_origin'] ?? '-'); ?></value>
                                            </div>
                                            <div class="detail-item">
                                                <label>Carrier</label>
                                                <value><?php echo htmlspecialchars($row['vendor'] ?? '-'); ?></value>
                                            </div>

                                            <!-- Dates Section -->
                                            <div class="detail-section-title">📅 Dates</div>
                                            <div class="detail-item">
                                                <label>Order Date</label>
                                                <value><?php echo $row['order_date'] ? date('M d, Y', strtotime($row['order_date'])) : '-'; ?></value>
                                            </div>
                                            <div class="detail-item">
                                                <label>ETD</label>
                                                <value><?php echo $row['eta'] ? date('M d, Y', strtotime($row['eta'])) : '-'; ?></value>
                                            </div>
                                            <div class="detail-item">
                                                <label>Reimbursement Date</label>
                                                <value><?php echo $row['reimbursement_date'] ? date('M d, Y', strtotime($row['reimbursement_date'])) : '-'; ?></value>
                                            </div>

                                            <!-- Product Details Section -->
                                            <div class="detail-section-title">📋 Products</div>
                                            <div class="detail-item">
                                                <?php
                                                    if (!empty($row['products'])) {

                                                        $products = explode('|||', $row['products']);

                                                        foreach ($products as $product) {
                                                            echo '<span class="product-pill">' .
                                                                 htmlspecialchars(trim($product)) .
                                                                 '</span>';
                                                        }

                                                    } else {
                                                        echo '-';
                                                    }
                                                    ?>
                                            </div>
                                            <!-- <div class="detail-item">
                                                <label>Material Components</label>
                                                <value><?php //echo htmlspecialchars($row['material_components'] ?? '-'); ?></value>
                                            </div>
                                            <div class="detail-item">
                                                <label>Color/Finish</label>
                                                <value><?php //echo htmlspecialchars($row['color_finish'] ?? '-'); ?></value>
                                            </div>
                                            <div class="detail-item">
                                                <label>HS Code</label>
                                                <value><?php //echo htmlspecialchars($row['tariff_hs_code'] ?? '-'); ?></value>
                                            </div> -->

                                            <!-- Physical Specifications Section -->
                                            <!-- <div class="detail-section-title">⚖️ Physical Specifications</div>
                                            <div class="detail-item">
                                                <label>Gross Weight (kg)</label>
                                                <value><?php //echo $row['gross_weight_unit'] ?? '0.00'; ?></value>
                                            </div>
                                            <div class="detail-item">
                                                <label>Net Weight (kg)</label>
                                                <value><?php //echo $row['net_weight_unit'] ?? '0.00'; ?></value>
                                            </div>
                                            <div class="detail-item">
                                                <label>Units per Carton</label>
                                                <value><?php //echo $row['units_per_carton'] ?? '0'; ?></value>
                                            </div>
                                            <div class="detail-item">
                                                <label>Cartons per Container</label>
                                                <value><?php //echo $row['cartons_per_container'] ?? '0'; ?></value>
                                            </div>
                                            <div class="detail-item">
                                                <label>Box Dimensions</label>
                                                <value><?php //echo htmlspecialchars($row['box_dimensions'] ?? '-'); ?></value>
                                            </div>
                                            <div class="detail-item">
                                                <label>CBM in Container</label>
                                                <value><?php //echo $row['cbm_in_container'] ?? '0.00'; ?></value>
                                            </div> -->

                                            <!-- Costs & Pricing Section -->
                                            <!-- <div class="detail-section-title">💰 Costs & Pricing</div>
                                            <div class="detail-item">
                                                <label>Declared Customs Value</label>
                                                <value>$<?php //echo number_format($row['declared_customs_value'] ?? 0, 2); ?></value>
                                            </div>
                                            <div class="detail-item">
                                                <label>Incoterm</label>
                                                <value><?php //echo htmlspecialchars($row['incoterm'] ?? '-'); ?></value>
                                            </div>
                                            <div class="detail-item">
                                                <label>Units Ordered</label>
                                                <value><?php //echo $row['units_ordered'] ?? '0'; ?></value>
                                            </div>
                                            <div class="detail-item">
                                                <label>Unit Cost</label>
                                                <value>$<?php //echo number_format($row['unit_cost'] ?? 0, 2); ?></value>
                                            </div>
                                            <div class="detail-item">
                                                <label>Total Product Cost</label>
                                                <value>$<?php //echo number_format($row['total_product_cost'] ?? 0, 2); ?></value>
                                            </div>
                                            <div class="detail-item">
                                                <label>Freight Cost</label>
                                                <value>$<?php //echo number_format($row['freight_cost'] ?? 0, 2); ?></value>
                                            </div>
                                            <div class="detail-item">
                                                <label>Duty/Tariff Cost</label>
                                                <value>$<?php //echo number_format($row['duty_tariff_cost'] ?? 0, 2); ?></value>
                                            </div>
                                            <div class="detail-item">
                                                <label>Other Fees</label>
                                                <value>$<?php //echo number_format($row['other_fees'] ?? 0, 2); ?></value>
                                            </div> -->

                                            <!-- Payment Information Section -->
                                            <!-- <div class="detail-section-title">💳 Payment Information</div>
                                            <div class="detail-item">
                                                <label>Paid to Vendor?</label>
                                                <value><?php //echo htmlspecialchars($row['paid_to_vendor'] ?? '-'); ?></value>
                                            </div>
                                            <div class="detail-item">
                                                <label>Paid By Whom</label>
                                                <value><?php //echo htmlspecialchars($row['paid_by_whom'] ?? '-'); ?></value>
                                            </div>
                                            <div class="detail-item">
                                                <label>Owed To</label>
                                                <value><?php //echo htmlspecialchars($row['owed_to'] ?? '-'); ?></value>
                                            </div>
                                            <div class="detail-item">
                                                <label>Reimbursed?</label>
                                                <value><?php //echo htmlspecialchars($row['reimbursed'] ?? '-'); ?></value>
                                            </div>
                                            <div class="detail-item">
                                                <label>Invoice Number</label>
                                                <value><?php //echo htmlspecialchars($row['invoice_number'] ?? '-'); ?></value>
                                            </div>
                                            <div class="detail-item">
                                                <label>Final Payment Status</label>
                                                <value><?php //echo htmlspecialchars($row['final_payment_status'] ?? '-'); ?></value>
                                            </div> -->
                                            <!-- Suppliers List -->
                                            <div class="detail-section-title">Suppliers</div>
                                            <div class="detail-item">
                                                <label>Supplier Names</label>
                                                <value><?php
                                                        if (!empty($row['suppliers'])) {

                                                            $suppliers = explode('|||', $row['suppliers']);

                                                            foreach ($suppliers as $supplier) {
                                                                echo '<span class="supplier-pill">' .
                                                                     htmlspecialchars(trim($supplier)) .
                                                                     '</span>';
                                                            }

                                                        } else {
                                                            echo '-';
                                                        }
                                                        ?>
                                                </value>
                                            </div>
                                            <!-- Suppliers List -->
                                            <!-- Links Section -->
                                            <!-- <div class="detail-section-title">🔗 Links</div>
                                            <div class="detail-item">
                                                <label>Invoice Link</label>
                                                <value><?php //if ($row['invoice_link']): ?><a href="<?php //echo htmlspecialchars($row['invoice_link']); ?>" target="_blank" style="color: #d4af37;">View Invoice</a><?php //else: ?>-<?php //endif; ?></value>
                                            </div>
                                            <div class="detail-item">
                                                <label>Proforma Invoice Link</label>
                                                <value><?php //if ($row['proforma_invoice_link']): ?><a href="<?php //echo htmlspecialchars($row['proforma_invoice_link']); ?>" target="_blank" style="color: #d4af37;">View Proforma</a><?php //else: ?>-<?php //endif; ?></value>
                                            </div> -->

                                            <!-- Documents Section -->
                                            <div class="detail-section-title">📄 Documents</div>
                                            <div class="detail-item" style="grid-column: 1 / -1;">
                                                <label>Available Documents</label>
                                                <div>
                                                    <a class="document-pill" href="edit_freight_new.php?id=<?php echo $row['id']; ?>">
                                                        <?php echo (int)$row['document_count']; ?> Documents
                                                    </a>
                                                </div>
                                                                                                <div>
                                                <?php

                                                $document_names = !empty($row['document_names'])
                                                    ? explode('|||', $row['document_names'])
                                                    : [];

                                                $document_paths = !empty($row['document_paths'])
                                                    ? explode('|||', $row['document_paths'])
                                                    : [];

                                                ?>

                                                <?php if (!empty($document_names)): ?>

                                                    <div class="document-list">

                                                        <?php foreach ($document_names as $index => $name): ?>

                                                        <?php
                                                        $file_path = trim($document_paths[$index] ?? '');

                                                        if (empty($file_path)) {
                                                            continue;
                                                        }

                                                        $file_url = $file_path;

                                                        if (
                                                            strpos($file_url, 'http://') !== 0 &&
                                                            strpos($file_url, 'https://') !== 0
                                                        ) {
                                                            $file_url = 'https://dardinidesigns.com/dims/' . ltrim($file_url, '/');
                                                        }
                                                        ?>

                                                        <div class="document-item">

                                                            <a class="view-document-link" href="<?php echo htmlspecialchars($file_url, ENT_QUOTES, 'UTF-8'); ?>"
                                                               target="_blank"
                                                               rel="noopener noreferrer">

                                                                📄 <?php echo htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); ?>

                                                            </a>

                                                        </div>

                                                    <?php endforeach; ?>

                                                    </div>

                                                <?php else: ?>

                                                    <span style="color:#fafafa;">No documents</span>

                                                <?php endif; ?>

                                                </div>
                                                <!-- <div class="documents-cell">
                                                    <?php //if ($row['bol_document_path']): ?>
                                                        <a href="<?php //echo htmlspecialchars($row['bol_document_path']); ?>" target="_blank" class="document-badge document-badge-bol" title="View Bill of Lading">📄 BOL</a>
                                                    <?php //else: ?>
                                                        <span class="document-badge disabled" title="No BOL document">📄 BOL</span>
                                                    <?php //endif; ?>

                                                    <?php //if ($row['invoice_document_path']): ?>
                                                        <a href="<?php //echo htmlspecialchars($row['invoice_document_path']); ?>" target="_blank" class="document-badge document-badge-invoice" title="View Invoice">📋 Invoice</a>
                                                    <?php //else: ?>
                                                        <span class="document-badge disabled" title="No Invoice document">📋 Invoice</span>
                                                    <?php //endif; ?>
                                                </div> -->
                                            </div>

                                            <!-- Notes Section -->
                                            <?php if (!empty($row['notes'])): ?>
                                            <div class="detail-section-title">📝 Notes</div>
                                            <div class="detail-item" style="grid-column: 1 / -1;">
                                                <value><?php echo htmlspecialchars($row['notes']); ?></value>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>

                <?php if ($total_pages > 1):
                    $supplier_params = '';
                    foreach ($supplier_ids as $sid) {
                        $supplier_params .= "&supplier_ids[]=" . urlencode($sid);
                    }
                    $base_url = "?search=" . urlencode($search) . "&container_id=" . $container_id . $supplier_params .
                                "&category=" . urlencode($category) . "&sort=" . urlencode($sort) .
                                "&order=" . urlencode($order);
                ?>
                    <div class="pagination">
                        <?php if ($page > 1): ?>
                            <a href="<?php echo $base_url; ?>&page=1"><?php echo __('first'); ?></a>
                            <a href="<?php echo $base_url; ?>&page=<?php echo $page - 1; ?>"><?php echo __('previous'); ?></a>
                        <?php else: ?>
                            <span class="disabled"><?php echo __('first'); ?></span>
                            <span class="disabled"><?php echo __('previous'); ?></span>
                        <?php endif; ?>

                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <?php if ($i === $page): ?>
                                <span class="active"><?php echo $i; ?></span>
                            <?php else: ?>
                                <a href="<?php echo $base_url; ?>&page=<?php echo $i; ?>"><?php echo $i; ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>

                        <?php if ($page < $total_pages): ?>
                            <a href="<?php echo $base_url; ?>&page=<?php echo $page + 1; ?>"><?php echo __('next'); ?></a>
                            <a href="<?php echo $base_url; ?>&page=<?php echo $total_pages; ?>"><?php echo __('last'); ?></a>
                        <?php else: ?>
                            <span class="disabled"><?php echo __('next'); ?></span>
                            <span class="disabled"><?php echo __('last'); ?></span>
                        <?php endif; ?>
                    </div>

                    <div style="text-align: center; color: #666; margin-top: 15px; font-size: 14px; font-weight: 500;">
                        Showing <strong><?php echo ($page - 1) * $items_per_page + 1; ?></strong> to <strong><?php echo min($page * $items_per_page, $total_items); ?></strong> of <strong><?php echo $total_items; ?></strong> freight records
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <div class="no-data">
                    <h3><?php echo __('no_freight'); ?></h3>
                    <p><?php echo __('add_first_freight'); ?></p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <footer>
        <p>&copy; <?php echo date('Y'); ?> Dardini Stock Manager</p>
    </footer>

    <script>
        function toggleAccordion(headerRow) {
            // Get the next row (accordion details row)
            const detailsRow = headerRow.nextElementSibling;

            if (!detailsRow || !detailsRow.classList.contains('accordion-details-row')) {
                return;
            }

            // Toggle the show class on the details row
            detailsRow.classList.toggle('show');

            // Toggle the expanded class on the header row
            headerRow.classList.toggle('expanded');

            // Toggle the open class on the toggle icon
            const toggle = headerRow.querySelector('.accordion-toggle');
            if (toggle) {
                toggle.classList.toggle('open');
            }

            // Close other open accordions (optional - for single accordion open at a time)
            // Uncomment the code below if you want only one accordion open at a time
            /*
            document.querySelectorAll('.accordion-row-header.expanded').forEach(row => {
                if (row !== headerRow) {
                    row.classList.remove('expanded');
                    row.nextElementSibling.classList.remove('show');
                    row.querySelector('.accordion-toggle').classList.remove('open');
                }
            });
            */
        }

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

        // Update supplier tags when checkboxes change
        const supplierCheckboxes = document.querySelectorAll('.supplier-checkbox');
        supplierCheckboxes.forEach(checkbox => {
            checkbox.addEventListener('change', function() {
                updateSupplierTags();
            });
        });

        function updateSupplierTags() {
            const tagsContainer = document.getElementById('supplier-tags');
            tagsContainer.innerHTML = '';

            const checkedBoxes = document.querySelectorAll('.supplier-checkbox:checked');
            checkedBoxes.forEach(checkbox => {
                const supplierId = checkbox.value;
                const supplierName = checkbox.closest('.supplier-dropdown-item').querySelector('.supplier-name').textContent;
                const supplierNameOnly = supplierName.split('(')[0].trim();

                const tag = document.createElement('span');
                tag.className = 'supplier-tag';
                tag.setAttribute('data-supplier-id', supplierId);
                tag.innerHTML = `${supplierNameOnly} <span class="remove-tag" onclick="removeSupplierTag(${supplierId})">×</span>`;

                tagsContainer.appendChild(tag);
            });
        }

        function removeSupplierTag(supplierId) {
            // Uncheck the checkbox
            const checkbox = document.querySelector(`.supplier-checkbox[value="${supplierId}"]`);
            if (checkbox) {
                checkbox.checked = false;
                updateSupplierTags();
            }
        }
    </script>
</body>
</html>
