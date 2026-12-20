<?php
require_once 'config.php';
require_once 'auth.php';
require_once 'lang.php';

requireLogin();

$user = getCurrentUser();
$search = $_GET['search'] ?? '';
$country = $_GET['country'] ?? '';
$sort = $_GET['sort'] ?? 'supplier_name';
$order = $_GET['order'] ?? 'ASC';
$page = intval($_GET['page'] ?? 1);
$page = max(1, $page);
$status_filter = $_GET['status'] ?? 'active'; // active, inactive, all

// Pagination settings
$items_per_page = 10;
$offset = ($page - 1) * $items_per_page;

// Build query with param types tracking
$where = [];
$params = [];
$param_types = '';

if (!empty($search)) {
    $where[] = "(supplier_name LIKE ? OR best_point_of_contact LIKE ? OR email LIKE ? OR products_materials_supplied LIKE ?)";
    $search_param = '%' . $search . '%';
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param]);
    $param_types .= 'ssss';
}

if (!empty($country)) {
    $where[] = "country = ?";
    $params[] = $country;
    $param_types .= 's';
}

if ($status_filter === 'active') {
    $where[] = "is_active = 1";
} elseif ($status_filter === 'inactive') {
    $where[] = "is_active = 0";
}

$where_clause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

// Validate sort parameter
$allowed_sorts = ['supplier_name', 'country', 'best_point_of_contact', 'last_contact_date', 'created_at', 'rating'];
if (!in_array($sort, $allowed_sorts)) {
    $sort = 'supplier_name';
}

$order = strtoupper($order) === 'DESC' ? 'DESC' : 'ASC';
$order_clause = "$sort $order";

// Get total count for pagination
$count_sql = "SELECT COUNT(*) as total FROM suppliers $where_clause";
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
$sql = "SELECT * FROM suppliers $where_clause ORDER BY $order_clause LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $types = $param_types . 'ii';
    $bind_params = array_merge($params, [$items_per_page, $offset]);
    $stmt->bind_param($types, ...$bind_params);
} else {
    $stmt->bind_param('ii', $items_per_page, $offset);
}

$stmt->execute();
$suppliers = $stmt->get_result();

// Get unique countries for filter
$countries_result = $conn->query("SELECT DISTINCT country FROM suppliers WHERE country IS NOT NULL AND country != '' ORDER BY country");
$countries = [];
while ($c = $countries_result->fetch_assoc()) {
    $countries[] = $c['country'];
}

// Get stats
$stats_sql = "SELECT
    COUNT(*) as total_suppliers,
    SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active_suppliers,
    SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) as inactive_suppliers
FROM suppliers";
$stats_result = $conn->query($stats_sql);
$stats = $stats_result->fetch_assoc();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Suppliers - DIMS</title>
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
            color: #333;
            min-height: 100vh;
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

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            flex-wrap: wrap;
            gap: 20px;
        }

        .header h1 {
            color: white;
            font-size: 32px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 600;
        }

        .header-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn {
            padding: 12px 25px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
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

        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            border-left: 4px solid #d4af37;
            text-align: center;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
        }

        .stat-card h3 {
            color: #d4af37;
            font-size: 28px;
            margin-bottom: 5px;
        }

        .stat-card p {
            color: #666;
            font-size: 12px;
            text-transform: uppercase;
            font-weight: 600;
        }

        .filters {
            background: white;
            padding: 25px;
            border-radius: 10px;
            margin-bottom: 30px;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            align-items: flex-end;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
        }

        .filter-group {
            display: flex;
            flex-direction: column;
        }

        .filter-group label {
            color: #333;
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .filter-group input,
        .filter-group select {
            padding: 10px 15px;
            background: #fafafa;
            border: 2px solid #e0e0e0;
            color: #333;
            border-radius: 6px;
            font-size: 14px;
            transition: all 0.3s ease;
        }

        .filter-group input:focus,
        .filter-group select:focus {
            outline: none;
            border-color: #d4af37;
            background: white;
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }

        .filter-actions {
            display: flex;
            gap: 10px;
            align-items: flex-end;
        }

        .filter-actions button {
            padding: 10px 15px;
            font-size: 14px;
        }

        .table-container {
            background: white;
            border-radius: 10px;
            overflow: hidden;
            margin-bottom: 20px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        thead {
            background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%);
        }

        th {
            padding: 18px 12px;
            text-align: left;
            color: #d4af37;
            font-weight: 600;
            font-size: 12px;
            text-transform: uppercase;
            cursor: pointer;
            user-select: none;
        }

        th a {
            color: #d4af37;
            text-decoration: none;
            transition: all 0.3s ease;
        }

        th a:hover {
            color: #f0d47a;
        }

        th:hover {
            background: #2d2d2d;
        }

        td {
            padding: 12px 15px;
            border-bottom: 1px solid #e0e0e0;
            color: #333;
        }

        tbody tr:hover {
            background: #f5f5f5;
        }

        tbody tr:last-child td {
            border-bottom: none;
        }

        .supplier-name {
            color: #d4af37;
            font-weight: 600;
        }

        .contact-info {
            font-size: 12px;
            color: #666;
        }

        .badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 500;
            text-transform: uppercase;
        }

        .badge-active {
            background: rgba(76, 175, 80, 0.1);
            color: #4caf50;
            border: 1px solid #4caf50;
        }

        .badge-inactive {
            background: rgba(244, 67, 54, 0.1);
            color: #f44336;
            border: 1px solid #f44336;
        }

        .rating {
            color: #ffc107;
        }

        .actions {
            display: flex;
            gap: 8px;
            justify-content: center;
        }

        .action-btn {
            padding: 6px 10px;
            font-size: 12px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            color: white;
            font-weight: 600;
        }

        .action-btn-edit {
            background: #4CAF50;
        }

        .action-btn-edit:hover {
            transform: translateY(-2px);
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.2);
        }

        .action-btn-delete {
            background: #f44336;
        }

        .action-btn-delete:hover {
            transform: translateY(-2px);
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.2);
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

        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #666;
        }

        .empty-state i {
            font-size: 48px;
            color: #d4af37;
            margin-bottom: 20px;
        }

        .empty-state h2 {
            color: #333;
            margin-bottom: 10px;
        }

        .breadcrumb {
            margin-bottom: 20px;
            color: #999;
        }

        .breadcrumb a {
            color: #d4af37;
            text-decoration: none;
        }

        .breadcrumb a:hover {
            text-decoration: underline;
        }

        .last-contact {
            font-size: 12px;
            color: #666;
        }

        .sort-indicator {
            margin-left: 5px;
        }

        @media (max-width: 768px) {
            .header {
                flex-direction: column;
                align-items: flex-start;
            }

            .filters {
                grid-template-columns: 1fr;
            }

            table {
                font-size: 12px;
            }

            th, td {
                padding: 8px;
            }

            .actions {
                flex-direction: column;
            }

            .action-btn {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <?php require_once 'includes/navigation.php'; ?>

    <div class="container">
        <div class="breadcrumb">
            <a href="dashboard.php"><i class="fas fa-home"></i> Home</a> /
            <span>Suppliers</span>
        </div>

        <div class="header">
            <h1>
                <i class="fas fa-building"></i> Suppliers Management
            </h1>
            <div class="header-actions">
                <a href="add_supplier.php" class="btn btn-primary">
                    <i class="fas fa-plus"></i> Add New Supplier
                </a>
                <a href="suppliers.php" class="btn btn-secondary">
                    <i class="fas fa-refresh"></i> Reset Filters
                </a>
            </div>
        </div>

        <div class="stats">
            <div class="stat-card">
                <h3><?php echo $stats['total_suppliers']; ?></h3>
                <p>Total Suppliers</p>
            </div>
            <div class="stat-card">
                <h3><?php echo $stats['active_suppliers']; ?></h3>
                <p>Active Suppliers</p>
            </div>
            <div class="stat-card">
                <h3><?php echo $stats['inactive_suppliers']; ?></h3>
                <p>Inactive Suppliers</p>
            </div>
        </div>

        <form method="GET" action="suppliers.php" class="filters">
            <div class="filter-group">
                <label for="search">Search Supplier</label>
                <input type="text" id="search" name="search" placeholder="Name, contact, email..." value="<?php echo htmlspecialchars($search); ?>">
            </div>

            <div class="filter-group">
                <label for="country">Country</label>
                <select id="country" name="country">
                    <option value="">All Countries</option>
                    <?php foreach ($countries as $c): ?>
                        <option value="<?php echo htmlspecialchars($c); ?>" <?php echo $country === $c ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($c); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-group">
                <label for="status">Status</label>
                <select id="status" name="status">
                    <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>Active</option>
                    <option value="inactive" <?php echo $status_filter === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                    <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All</option>
                </select>
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-search"></i> Filter
                </button>
            </div>
        </form>

        <?php if ($suppliers->num_rows > 0): ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>
                                <a href="suppliers.php?search=<?php echo urlencode($search); ?>&country=<?php echo urlencode($country); ?>&status=<?php echo urlencode($status_filter); ?>&sort=supplier_name&order=<?php echo ($sort === 'supplier_name' && $order === 'ASC') ? 'DESC' : 'ASC'; ?>">
                                    Supplier Name
                                    <?php if ($sort === 'supplier_name'): ?>
                                        <span class="sort-indicator"><?php echo $order === 'ASC' ? '↑' : '↓'; ?></span>
                                    <?php endif; ?>
                                </a>
                            </th>
                            <th>
                                <a href="suppliers.php?search=<?php echo urlencode($search); ?>&country=<?php echo urlencode($country); ?>&status=<?php echo urlencode($status_filter); ?>&sort=best_point_of_contact&order=<?php echo ($sort === 'best_point_of_contact' && $order === 'ASC') ? 'DESC' : 'ASC'; ?>">
                                    Contact
                                    <?php if ($sort === 'best_point_of_contact'): ?>
                                        <span class="sort-indicator"><?php echo $order === 'ASC' ? '↑' : '↓'; ?></span>
                                    <?php endif; ?>
                                </a>
                            </th>
                            <th>
                                <a href="suppliers.php?search=<?php echo urlencode($search); ?>&country=<?php echo urlencode($country); ?>&status=<?php echo urlencode($status_filter); ?>&sort=country&order=<?php echo ($sort === 'country' && $order === 'ASC') ? 'DESC' : 'ASC'; ?>">
                                    Country
                                    <?php if ($sort === 'country'): ?>
                                        <span class="sort-indicator"><?php echo $order === 'ASC' ? '↑' : '↓'; ?></span>
                                    <?php endif; ?>
                                </a>
                            </th>
                            <th>Products</th>
                            <th>
                                <a href="suppliers.php?search=<?php echo urlencode($search); ?>&country=<?php echo urlencode($country); ?>&status=<?php echo urlencode($status_filter); ?>&sort=last_contact_date&order=<?php echo ($sort === 'last_contact_date' && $order === 'ASC') ? 'DESC' : 'ASC'; ?>">
                                    Last Contact
                                    <?php if ($sort === 'last_contact_date'): ?>
                                        <span class="sort-indicator"><?php echo $order === 'ASC' ? '↑' : '↓'; ?></span>
                                    <?php endif; ?>
                                </a>
                            </th>
                            <th>
                                <a href="suppliers.php?search=<?php echo urlencode($search); ?>&country=<?php echo urlencode($country); ?>&status=<?php echo urlencode($status_filter); ?>&sort=rating&order=<?php echo ($sort === 'rating' && $order === 'ASC') ? 'DESC' : 'ASC'; ?>">
                                    Rating
                                    <?php if ($sort === 'rating'): ?>
                                        <span class="sort-indicator"><?php echo $order === 'ASC' ? '↑' : '↓'; ?></span>
                                    <?php endif; ?>
                                </a>
                            </th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($supplier = $suppliers->fetch_assoc()): ?>
                            <tr>
                                <td class="supplier-name"><?php echo htmlspecialchars($supplier['supplier_name']); ?></td>
                                <td>
                                    <div><?php echo htmlspecialchars($supplier['best_point_of_contact'] ?? 'N/A'); ?></div>
                                    <div class="contact-info">
                                        <?php if (!empty($supplier['email'])): ?>
                                            <i class="fas fa-envelope"></i> <?php echo htmlspecialchars($supplier['email']); ?><br>
                                        <?php endif; ?>
                                        <?php if (!empty($supplier['phone'])): ?>
                                            <i class="fas fa-phone"></i> <?php echo htmlspecialchars($supplier['phone']); ?>
                                        <?php endif; ?>
                                        <?php if (!empty($supplier['wechat'])): ?>
                                            <br><i class="fab fa-weixin"></i> <?php echo htmlspecialchars($supplier['wechat']); ?>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td><?php echo htmlspecialchars($supplier['country'] ?? 'N/A'); ?></td>
                                <td>
                                    <div style="max-width: 200px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                        <?php echo htmlspecialchars(substr($supplier['products_materials_supplied'] ?? '', 0, 50)); ?>
                                    </div>
                                </td>
                                <td class="last-contact">
                                    <?php if (!empty($supplier['last_contact_date'])): ?>
                                        <?php echo date('Y-m-d', strtotime($supplier['last_contact_date'])); ?>
                                    <?php else: ?>
                                        <span style="color: #666;">N/A</span>
                                    <?php endif; ?>
                                </td>
                                <td class="rating">
                                    <?php if (!empty($supplier['rating'])): ?>
                                        <?php for ($i = 0; $i < $supplier['rating']; $i++): ?>
                                            <i class="fas fa-star"></i>
                                        <?php endfor; ?>
                                        <span style="color: #a0a0a0;">(<?php echo $supplier['rating']; ?>/5)</span>
                                    <?php else: ?>
                                        <span style="color: #666;">N/A</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?php echo $supplier['is_active'] ? 'badge-active' : 'badge-inactive'; ?>">
                                        <?php echo $supplier['is_active'] ? 'Active' : 'Inactive'; ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="actions">
                                        <a href="edit_supplier.php?id=<?php echo $supplier['id']; ?>" class="action-btn action-btn-edit">
                                            <i class="fas fa-edit"></i> Edit
                                        </a>
                                        <a href="delete_supplier.php?id=<?php echo $supplier['id']; ?>" class="action-btn action-btn-delete" onclick="return confirm('Are you sure you want to delete this supplier? This will only deactivate them.');">
                                            <i class="fas fa-trash"></i> Delete
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($total_pages > 1): ?>
                <div class="pagination">
                    <?php if ($page > 1): ?>
                        <a href="suppliers.php?search=<?php echo urlencode($search); ?>&country=<?php echo urlencode($country); ?>&status=<?php echo urlencode($status_filter); ?>&sort=<?php echo urlencode($sort); ?>&order=<?php echo urlencode($order); ?>&page=1">First</a>
                        <a href="suppliers.php?search=<?php echo urlencode($search); ?>&country=<?php echo urlencode($country); ?>&status=<?php echo urlencode($status_filter); ?>&sort=<?php echo urlencode($sort); ?>&order=<?php echo urlencode($order); ?>&page=<?php echo $page - 1; ?>">Previous</a>
                    <?php else: ?>
                        <span class="disabled">First</span>
                        <span class="disabled">Previous</span>
                    <?php endif; ?>

                    <?php
                    $start = max(1, $page - 2);
                    $end = min($total_pages, $page + 2);
                    for ($i = $start; $i <= $end; $i++):
                    ?>
                        <?php if ($i === $page): ?>
                            <span class="active"><?php echo $i; ?></span>
                        <?php else: ?>
                            <a href="suppliers.php?search=<?php echo urlencode($search); ?>&country=<?php echo urlencode($country); ?>&status=<?php echo urlencode($status_filter); ?>&sort=<?php echo urlencode($sort); ?>&order=<?php echo urlencode($order); ?>&page=<?php echo $i; ?>"><?php echo $i; ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>

                    <?php if ($page < $total_pages): ?>
                        <a href="suppliers.php?search=<?php echo urlencode($search); ?>&country=<?php echo urlencode($country); ?>&status=<?php echo urlencode($status_filter); ?>&sort=<?php echo urlencode($sort); ?>&order=<?php echo urlencode($order); ?>&page=<?php echo $page + 1; ?>">Next</a>
                        <a href="suppliers.php?search=<?php echo urlencode($search); ?>&country=<?php echo urlencode($country); ?>&status=<?php echo urlencode($status_filter); ?>&sort=<?php echo urlencode($sort); ?>&order=<?php echo urlencode($order); ?>&page=<?php echo $total_pages; ?>">Last</a>
                    <?php else: ?>
                        <span class="disabled">Next</span>
                        <span class="disabled">Last</span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-inbox"></i>
                <h2>No Suppliers Found</h2>
                <p>Get started by adding your first supplier.</p>
                <a href="add_supplier.php" class="btn btn-primary" style="margin-top: 20px;">
                    <i class="fas fa-plus"></i> Add New Supplier
                </a>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
