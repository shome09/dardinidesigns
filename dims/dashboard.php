<?php
require_once 'config.php';
require_once 'auth.php';
require_once __DIR__ . '/includes/container_filter.php';
require_once __DIR__ . '/tracking/includes/functions.php';
require_once __DIR__ . '/tracking/includes/status-colors.php';
require_once __DIR__ . '/tracking/includes/findteu.php';
require_once __DIR__ . '/tracking/includes/findteu_ui.php';

requireLogin();
if (empty($_SESSION['findteu_csrf'])) $_SESSION['findteu_csrf'] = bin2hex(random_bytes(32));

$user = getCurrentUser();
$error = $_GET['error'] ?? '';
$success = $_GET['success'] ?? '';

// Get dashboard statistics
$stats = [];
$sql = "SELECT COUNT(*) as total FROM stock";
$result = $conn->query($sql);
$stats['total_products'] = $result->fetch_assoc()['total'];

$sql = "SELECT SUM(quantity) as total_qty FROM stock";
$result = $conn->query($sql);
$stats['total_quantity'] = $result->fetch_assoc()['total_qty'] ?? 0;

$sql = "SELECT COUNT(*) as low_stock FROM stock WHERE quantity <= reorder_level";
$result = $conn->query($sql);
$stats['low_stock'] = $result->fetch_assoc()['low_stock'];

$sql = "SELECT SUM(quantity * landed_cost) as total_value FROM stock";
$result = $conn->query($sql);
$stats['total_value'] = $result->fetch_assoc()['total_value'] ?? 0;

// Get the five latest quantity movements, product additions, and product edits.
$sql = "SELECT recent_activity.*
        FROM (
            SELECT sh.id AS event_id,
                   COALESCE(NULLIF(s.stone_name, ''), NULLIF(s.product_name, ''), 'Deleted product') AS product_name,
                   sh.action,
                   sh.old_quantity,
                   sh.new_quantity,
                   sh.reason,
                   u.username,
                   sh.created_at
            FROM stock_history sh
            LEFT JOIN stock s ON sh.stock_id = s.id
            LEFT JOIN users u ON sh.created_by = u.id

            UNION ALL

            SELECT s.id AS event_id,
                   COALESCE(NULLIF(s.stone_name, ''), NULLIF(s.product_name, ''), s.sku, 'Unnamed product') AS product_name,
                   'product_added' AS action,
                   NULL AS old_quantity,
                   NULL AS new_quantity,
                   CONCAT('Added to inventory', IF(s.sku IS NULL OR s.sku = '', '', CONCAT(' (', s.sku, ')'))) AS reason,
                   u.username,
                   s.created_at
            FROM stock s
            LEFT JOIN users u ON s.created_by = u.id

            UNION ALL

            SELECT al.id AS event_id,
                   COALESCE(NULLIF(s.stone_name, ''), NULLIF(s.product_name, ''), NULLIF(al.sku_code, ''), 'Deleted product') AS product_name,
                   'product_updated' AS action,
                   NULL AS old_quantity,
                   NULL AS new_quantity,
                   al.description AS reason,
                   u.username,
                   al.created_at
            FROM activity_logs al
            LEFT JOIN stock s ON al.entity_id = s.id
            LEFT JOIN users u ON al.user_id = u.id
            WHERE al.entity_type = 'stock' AND al.action_type = 'edit_stock'
        ) recent_activity
        ORDER BY recent_activity.created_at DESC, recent_activity.event_id DESC
        LIMIT 5";
$recent_movements = $conn->query($sql);
?>


<?php 
// Get page from query
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;

// Get filter parameters
$filters = [];
$filters['search'] = isset($_GET['search']) ? trim($_GET['search']) : '';
$containers = dimsGetContainerFilterOptions($conn);
$selected_container = dimsFindContainerFilterOption($containers, intval($_GET['container_id'] ?? 0));
$filters['container_id'] = (int) ($selected_container['id'] ?? 0);
$filters['status'] = isset($_GET['status']) ? trim($_GET['status']) : 'all';
$filters['on_time'] = isset($_GET['on_time']) ? trim($_GET['on_time']) : 'all';
$filters['origin_port'] = isset($_GET['origin_port']) ? trim($_GET['origin_port']) : '';
$filters['origin_country'] = isset($_GET['origin_country']) ? trim($_GET['origin_country']) : '';
$filters['destination_port'] = isset($_GET['destination_port']) ? trim($_GET['destination_port']) : '';
$filters['destination_country'] = isset($_GET['destination_country']) ? trim($_GET['destination_country']) : '';
$filters['eta_from'] = isset($_GET['eta_from']) ? trim($_GET['eta_from']) : '';
$filters['eta_to'] = isset($_GET['eta_to']) ? trim($_GET['eta_to']) : '';

// Get tracking records with filters
$result = getAllTrackingRecords($conn, $page, 10, $filters);
$records = $result['records'];
$total_pages = $result['total_pages'];
$total_records = $result['total'];
$active_filters = $result['active_filters'];
$findteu_synced = [];
$findteu_result = $conn->query("SELECT DISTINCT freight_id FROM freight_tracking_sync_runs WHERE status = 'success'");
while ($findteu_row = $findteu_result->fetch_assoc()) $findteu_synced[(int)$findteu_row['freight_id']] = true;

// Add status colors
foreach ($records as &$record) {
    if ($record['status']) {
        $status_info = getStatusColor($record['status']);
        $record['status_color'] = $status_info['color'];
        $record['status_label'] = $status_info['label'];
    } else {
        $record['status_color'] = '#ccc';
        $record['status_label'] = 'No Status';
    }
}
unset($record); // Break reference to last element
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="tracking/assets/tracking.css">
    <title>Dashboard - Stock Management</title>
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
            padding: 10px;
            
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
            gap: 0px;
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

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 40px;
        }

        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
            border-left: 5px solid #d4af37;
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.15);
        }

        .stat-label {
            color: #999;
            font-size: 13px;
            text-transform: uppercase;
            font-weight: 600;
            margin-bottom: 10px;
            letter-spacing: 0.5px;
        }

        .stat-value {
            font-size: 32px;
            font-weight: bold;
            color: #1a1a1a;
            margin-bottom: 10px;
        }

        .stat-icon {
            font-size: 40px;
            position: absolute;
            right: 20px;
            top: 20px;
            opacity: 0.2;
        }

        .stat-card {
            position: relative;
        }

        .stat-card.warning {
            border-left-color: #ff9800;
        }

        .stat-card.warning .stat-label {
            color: #ff9800;
        }

        .action-bar {
            display: flex;
            gap: 15px;
            margin-bottom: 30px;
            flex-wrap: wrap;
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

        .recent-section {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
            margin-top: 20px;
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
        }

        td {
            padding: 15px;
            border-bottom: 1px solid #eee;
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
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
        }

        .badge-success {
            background: #d4f1d4;
            color: #2d6e2d;
        }

        .badge-warning {
            background: #fff3cd;
            color: #856404;
        }

        .badge-info {
            background: #d1ecf1;
            color: #0c5460;
        }

        @media (max-width: 768px) {
            .nav-links {
                display: none;
            }

            .stats-grid {
                grid-template-columns: 1fr;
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
        <h1 class="page-title">Dashboard</h1>

        <?php if (!empty($success)): ?>
            <div class="success-message"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="error-message"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">📦</div>
                <div class="stat-label">Total Products</div>
                <div class="stat-value"><?php echo $stats['total_products']; ?></div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">📊</div>
                <div class="stat-label">Total Quantity</div>
                <div class="stat-value"><?php echo number_format($stats['total_quantity']); ?></div>
            </div>

            <div class="stat-card warning">
                <div class="stat-icon">⚠️</div>
                <div class="stat-label">Low Stock Items</div>
                <div class="stat-value"><?php echo $stats['low_stock']; ?></div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">💰</div>
                <div class="stat-label">Total Inventory Value</div>
                <div class="stat-value">$<?php echo number_format($stats['total_value'], 2); ?></div>
            </div>
        </div>

        <div class="action-bar">
            <a href="inventory.php" class="btn btn-primary">View All Inventory</a>
            <a href="shipping_freight.php" class="btn btn-primary">View Shipping Freight</a>
            <?php if (hasAnyRole(['admin', 'manager'])): ?>
                <a href="quick_add_inventory.php" class="btn btn-primary"><i class="fas fa-mobile-alt"></i> Quick Add Inventory</a>
                <a href="add_stock.php" class="btn btn-primary">+ Add Product</a>
                <a href="add_freight.php" class="btn btn-primary">+ Add Freight</a>
            <?php endif; ?>
        </div>

        <!-- Freight Tracking Filters -->
        <form method="GET" action="dashboard.php" class="filters-form">
            <div class="filter-row">
                <div class="filter-group">
                    <input type="text" name="search" placeholder="Search Freight #..." value="<?php echo htmlspecialchars($filters['search']); ?>">
                </div>

                <div class="filter-group">
                    <?php dimsRenderContainerFilter($containers, $selected_container, 'dashboard_tracking_container'); ?>
                </div>

                <div class="filter-group">
                    <select name="status">
                        <option value="all" <?php echo $filters['status'] === 'all' ? 'selected' : ''; ?>>All Statuses</option>
                        <?php foreach ($STATUS_COLORS as $tracking_status => $status_info): ?>
                            <option value="<?php echo $tracking_status; ?>" <?php echo $filters['status'] === $tracking_status ? 'selected' : ''; ?>><?php echo htmlspecialchars($status_info['label'], ENT_QUOTES, 'UTF-8'); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-group">
                    <select name="on_time">
                        <option value="all" <?php echo $filters['on_time'] === 'all' ? 'selected' : ''; ?>>All Shipments</option>
                        <option value="Y" <?php echo $filters['on_time'] === 'Y' ? 'selected' : ''; ?>>On Time</option>
                        <option value="N" <?php echo $filters['on_time'] === 'N' ? 'selected' : ''; ?>>Delayed</option>
                    </select>
                </div>

                <div class="filter-group">
                    <button type="submit" class="btn btn-primary">Apply Filters</button>
                    <a href="dashboard.php" class="btn btn-secondary">Clear</a>
                </div>
            </div>

            <div class="filter-row filter-row-additional">
                <div class="filter-group">
                    <input type="text" name="origin_port" placeholder="Origin Port..." value="<?php echo htmlspecialchars($filters['origin_port']); ?>">
                </div>

                <div class="filter-group">
                    <input type="text" name="origin_country" placeholder="Origin Country..." value="<?php echo htmlspecialchars($filters['origin_country']); ?>">
                </div>

                <div class="filter-group">
                    <input type="text" name="destination_port" placeholder="Destination Port..." value="<?php echo htmlspecialchars($filters['destination_port']); ?>">
                </div>

                <div class="filter-group">
                    <input type="text" name="destination_country" placeholder="Destination Country..." value="<?php echo htmlspecialchars($filters['destination_country']); ?>">
                </div>

                <div class="filter-group filter-date">
                    <label for="eta_from">ETD From:</label>
                    <input type="date" id="eta_from" name="eta_from" value="<?php echo htmlspecialchars($filters['eta_from']); ?>">
                </div>

                <div class="filter-group filter-date">
                    <label for="eta_to">ETD To:</label>
                    <input type="date" id="eta_to" name="eta_to" value="<?php echo htmlspecialchars($filters['eta_to']); ?>">
                </div>
            </div>

            <?php if ($active_filters > 0): ?>
                <div class="filter-badges">
                    Active Filters:
                    <?php if (!empty($filters['search'])): ?>
                        <span class="filter-badge">Search: <?php echo htmlspecialchars($filters['search']); ?> <a href="?<?php echo http_build_query(array_merge($_GET, ['search' => ''])); ?>">×</a></span>
                    <?php endif; ?>
                    <?php if ($selected_container !== null): ?>
                        <span class="filter-badge">Container: <?php echo htmlspecialchars($selected_container['container_number'], ENT_QUOTES, 'UTF-8'); ?> <a href="?<?php echo http_build_query(array_merge($_GET, ['container_id' => ''])); ?>">×</a></span>
                    <?php endif; ?>
                    <?php if ($filters['status'] !== 'all'): ?>
                        <span class="filter-badge">Status: <?php echo htmlspecialchars($filters['status']); ?> <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'all'])); ?>">×</a></span>
                    <?php endif; ?>
                    <?php if ($filters['on_time'] !== 'all'): ?>
                        <span class="filter-badge">On-Time: <?php echo $filters['on_time'] === 'Y' ? 'Yes' : 'No'; ?> <a href="?<?php echo http_build_query(array_merge($_GET, ['on_time' => 'all'])); ?>">×</a></span>
                    <?php endif; ?>
                    <?php if (!empty($filters['origin_port'])): ?>
                        <span class="filter-badge">Origin Port: <?php echo htmlspecialchars($filters['origin_port']); ?> <a href="?<?php echo http_build_query(array_merge($_GET, ['origin_port' => ''])); ?>">×</a></span>
                    <?php endif; ?>
                    <?php if (!empty($filters['origin_country'])): ?>
                        <span class="filter-badge">Origin Country: <?php echo htmlspecialchars($filters['origin_country']); ?> <a href="?<?php echo http_build_query(array_merge($_GET, ['origin_country' => ''])); ?>">×</a></span>
                    <?php endif; ?>
                    <?php if (!empty($filters['destination_port'])): ?>
                        <span class="filter-badge">Dest Port: <?php echo htmlspecialchars($filters['destination_port']); ?> <a href="?<?php echo http_build_query(array_merge($_GET, ['destination_port' => ''])); ?>">×</a></span>
                    <?php endif; ?>
                    <?php if (!empty($filters['destination_country'])): ?>
                        <span class="filter-badge">Dest Country: <?php echo htmlspecialchars($filters['destination_country']); ?> <a href="?<?php echo http_build_query(array_merge($_GET, ['destination_country' => ''])); ?>">×</a></span>
                    <?php endif; ?>
                    <?php if (!empty($filters['eta_from'])): ?>
                        <span class="filter-badge">ETD From: <?php echo htmlspecialchars($filters['eta_from']); ?> <a href="?<?php echo http_build_query(array_merge($_GET, ['eta_from' => ''])); ?>">×</a></span>
                    <?php endif; ?>
                    <?php if (!empty($filters['eta_to'])): ?>
                        <span class="filter-badge">ETD To: <?php echo htmlspecialchars($filters['eta_to']); ?> <a href="?<?php echo http_build_query(array_merge($_GET, ['eta_to' => ''])); ?>">×</a></span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </form>

        <!-- Results Count -->
        <div class="results-count" style="margin-bottom:20px;margin-top: 20px;color:#fafafa;">
            Showing <?php echo number_format($total_records); ?> shipment<?php echo $total_records !== 1 ? 's' : ''; ?>
            <?php if ($active_filters > 0): ?>
                (<?php echo $active_filters; ?> filter<?php echo $active_filters !== 1 ? 's' : ''; ?> active)
            <?php endif; ?>
        </div>
        <div class="board-container">
            <?php if (empty($records)): ?>
                <div class="empty-state">
                    <p>No freight tracking records found.</p>
                    <?php if (hasAnyRole(['admin', 'manager'])): ?>
                        <p><a href="tracking/update.php" style="color: #007bff;">Add the first tracking update</a></p>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <table class="tracking-table">
                    <thead>
                        <tr>
                            <th>Freight #</th>
                            <th>Origin</th>
                            <!-- <th>Destination</th>
                            <th>Current Location</th> -->
                            <th>Carrier</th>
                            <th>Status</th>
                            <th>ETD</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($records as $row_index => $record): ?>
                            <tr data-freight-id="<?php echo $record['freight_id']; ?>" data-row-index="<?php echo $row_index; ?>">
                                <td>
                                    <a href="tracking/detail.php?id=<?php echo $record['freight_id']; ?>" class="freight-link">
                                        <?php echo htmlspecialchars($record['container_number'], ENT_QUOTES, 'UTF-8'); ?>
                                    </a>
                                </td>
                                <td>
                                    <?php echo $record['origin_port'] ? htmlspecialchars($record['origin_port'], ENT_QUOTES, 'UTF-8') . ',' : '-'; ?><br>
                                    <?php echo $record['origin_country'] ? htmlspecialchars($record['origin_country'], ENT_QUOTES, 'UTF-8') : ''; ?>
                                </td>
                                <!-- <td>
                                    <?php //echo $record['destination_port'] ? htmlspecialchars($record['destination_port'], ENT_QUOTES, 'UTF-8') . ',' : '-'; ?><br>
                                    <?php //echo $record['destination_country'] ? htmlspecialchars($record['destination_country'], ENT_QUOTES, 'UTF-8') : ''; ?>
                                </td> -->
                                <!-- <td>
                                    <?php //if ($record['city'] === 'At Sea'): ?>
                                        <span class="at-sea">At Sea</span>
                                    <?php //elseif ($record['city']): ?>
                                        <?php //echo htmlspecialchars($record['city'], ENT_QUOTES, 'UTF-8'); ?>,<br>
                                        <?php //echo $record['state'] ? htmlspecialchars($record['state'], ENT_QUOTES, 'UTF-8') : ''; ?><?php //echo $record['location_country'] ? ', ' . htmlspecialchars($record['location_country'], ENT_QUOTES, 'UTF-8') : ''; ?>
                                    <?php //else: ?>
                                        -
                                    <?php //endif; ?>
                                </td> -->
                                <td>
                                    <?php echo $record['vendor'] ? htmlspecialchars($record['vendor'], ENT_QUOTES, 'UTF-8') : '-'; ?>
                                </td>
                                <td>
                                    <span class="status-badge" style="background-color: <?php echo $record['status_color']; ?>; color: white;">
                                        <?php echo $record['status_label']; ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($record['eta_date']): ?>
                                        <?php echo date($record['eta_time'] ? 'm/d/y H:i' : 'm/d/y', strtotime($record['eta_date'] . ($record['eta_time'] ? ' ' . $record['eta_time'] : ''))); ?>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <a href="tracking/detail.php?id=<?php echo $record['freight_id']; ?>" class="btn-small">View</a>
                                        <?php if (hasRole('admin') || (hasRole('manager') && !trackingStatusLocksUpdates($record['status'] ?? ''))): ?>
                                            <a href="tracking/update.php?freight_id=<?php echo $record['freight_id']; ?>" class="btn-small">Update</a>
                                        <?php endif; ?>
                                        <?php if (hasAnyRole(['admin', 'manager'])): ?>
                                            <button type="button" class="btn-small btn-findteu" data-findteu-sync="<?php echo (int)$record['freight_id']; ?>"<?php echo isFindTeuContainerNumber($record['container_number']) ? '' : ' disabled title="A valid four-letter, seven-digit container number is required"'; ?>>Sync FindTEU</button>
                                        <?php endif; ?>
                                        <button type="button" class="btn-small btn-findteu" data-findteu-details="<?php echo (int)$record['freight_id']; ?>"<?php echo isset($findteu_synced[(int)$record['freight_id']]) ? '' : ' hidden'; ?>>More Details</button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                    <?php
                    // Build query string with filters
                    $query_params = $_GET;
                    function buildPaginationUrl($page_num, $params) {
                        $params['page'] = $page_num;
                        return '?' . http_build_query($params);
                    }
                    ?>
                    <div class="pagination">
                        <?php if ($page > 1): ?>
                            <a href="<?php echo buildPaginationUrl(1, $query_params); ?>">« First</a>
                            <a href="<?php echo buildPaginationUrl($page - 1, $query_params); ?>">‹ Prev</a>
                        <?php else: ?>
                            <span class="disabled">« First</span>
                            <span class="disabled">‹ Prev</span>
                        <?php endif; ?>

                        <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                            <?php if ($i === $page): ?>
                                <span class="active"><?php echo $i; ?></span>
                            <?php else: ?>
                                <a href="<?php echo buildPaginationUrl($i, $query_params); ?>"><?php echo $i; ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>

                        <?php if ($page < $total_pages): ?>
                            <a href="<?php echo buildPaginationUrl($page + 1, $query_params); ?>">Next ›</a>
                            <a href="<?php echo buildPaginationUrl($total_pages, $query_params); ?>">Last »</a>
                        <?php else: ?>
                            <span class="disabled">Next ›</span>
                            <span class="disabled">Last »</span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <div class="last-updated">
                    Last updated: <?php echo date('m/d/y g:i A'); ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- <div class="recent-section">
            <h2 class="section-title">Recent Inventory Activity</h2>
            <?php //if ($recent_movements->num_rows > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Action</th>
                            <th>Old Qty</th>
                            <th>New Qty</th>
                            <th>Reason</th>
                            <th>By</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php //while ($row = $recent_movements->fetch_assoc()): ?>
                            <?php
                            //$action_labels = [
                            //    'product_added' => 'Product Added',
                            //    'product_updated' => 'Product Updated',
                            //    'sale_updated' => 'Sale Updated',
                            //    'add' => 'Stock Added',
                            //    'subtract' => 'Stock Removed',
                            //];
                            //$action_label = $action_labels[$row['action']] ?? ucwords(str_replace('_', ' ', $row['action']));
                            ?>
                            <tr>
                                <td><?php //echo htmlspecialchars($row['product_name'] ?? 'N/A'); ?></td>
                                <td><span class="badge badge-info"><?php //echo htmlspecialchars($action_label); ?></span></td>
                                <td><?php //echo $row['old_quantity'] ?? '—'; ?></td>
                                <td><?php //echo $row['new_quantity'] ?? '—'; ?></td>
                                <td><?php //echo htmlspecialchars($row['reason'] ?? '—'); ?></td>
                                <td><?php //echo htmlspecialchars($row['username'] ?? 'System'); ?></td>
                                <td><?php //echo date('M d, Y H:i', strtotime($row['created_at'])); ?></td>
                            </tr>
                        <?php //endwhile; ?>
                    </tbody>
                </table>
            <?php //else: ?>
                <p style="color: #999; padding: 20px; text-align: center;">No recent inventory activity</p>
            <?php //endif; ?>
        </div> -->
    </div>

    <footer>
        <p>&copy; <?php echo date('Y'); ?> Dardini Stock Manager</p>
    </footer>
    <?php renderFindTeuInterface($_SESSION['findteu_csrf'], 'tracking/api'); ?>
</body>
</html>
