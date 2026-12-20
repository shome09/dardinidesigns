<?php
require_once 'config.php';
require_once 'auth.php';

requireAnyRole(['admin', 'manager']);

$user = getCurrentUser();

// Get various statistics
$sql = "SELECT
    COUNT(*) as total_products,
    SUM(quantity) as total_quantity,
    SUM(quantity * price) as total_value,
    COUNT(CASE WHEN quantity <= reorder_level THEN 1 END) as low_stock_count
FROM stock";

$result = $conn->query($sql);
$stats = $result->fetch_assoc();

// Pagination settings
$items_per_page = 10;

// Get low stock items with pagination
$low_stock_page = isset($_GET['low_stock_page']) ? intval($_GET['low_stock_page']) : 1;
$low_stock_offset = ($low_stock_page - 1) * $items_per_page;
$low_stock_total = $conn->query("SELECT COUNT(*) as count FROM stock WHERE quantity <= reorder_level")->fetch_assoc()['count'];
$low_stock_pages = ceil($low_stock_total / $items_per_page);
$low_stock_result = $conn->query("
    SELECT id, product_name, sku, quantity, reorder_level, category
    FROM stock
    WHERE quantity <= reorder_level
    ORDER BY quantity ASC
    LIMIT $low_stock_offset, $items_per_page
");

// Get stock value by category with pagination
$category_page = isset($_GET['category_page']) ? intval($_GET['category_page']) : 1;
$category_offset = ($category_page - 1) * $items_per_page;
$category_total = $conn->query("SELECT COUNT(DISTINCT category) as count FROM stock")->fetch_assoc()['count'];
$category_pages = ceil($category_total / $items_per_page);
$category_result = $conn->query("
    SELECT category, COUNT(*) as product_count, SUM(quantity) as total_qty, SUM(quantity * price) as total_value
    FROM stock
    GROUP BY category
    ORDER BY total_value DESC
    LIMIT $category_offset, $items_per_page
");

// Get recent movements with pagination
$movements_page = isset($_GET['movements_page']) ? intval($_GET['movements_page']) : 1;
$movements_offset = ($movements_page - 1) * $items_per_page;
$movements_total = $conn->query("SELECT COUNT(*) as count FROM stock_history")->fetch_assoc()['count'];
$movements_pages = ceil($movements_total / $items_per_page);
$movements_result = $conn->query("
    SELECT sh.*, s.product_name, u.username
    FROM stock_history sh
    LEFT JOIN stock s ON sh.stock_id = s.id
    LEFT JOIN users u ON sh.created_by = u.id
    ORDER BY sh.created_at DESC
    LIMIT $movements_offset, $items_per_page
");

// Get sold/unsold items by category for bar chart with pagination
$categories_per_page = 5;
$chart_page = isset($_GET['chart_page']) ? intval($_GET['chart_page']) : 1;
$chart_offset = ($chart_page - 1) * $categories_per_page;

// Get total count of categories
$total_categories_result = $conn->query("
    SELECT COUNT(DISTINCT COALESCE(s.category_id, s.category)) as count
    FROM stock s
    LEFT JOIN categories c ON s.category_id = c.id
");
$total_categories = $total_categories_result->fetch_assoc()['count'] ?? 0;
$total_chart_pages = ceil($total_categories / $categories_per_page);

// Get sold/unsold items by category for the current page
$category_status = $conn->query("
    SELECT
        COALESCE(c.name, s.category, 'Uncategorized') as category_name,
        SUM(CASE WHEN s.is_sold = 0 THEN 1 ELSE 0 END) as unsold_count,
        SUM(CASE WHEN s.is_sold = 1 THEN 1 ELSE 0 END) as sold_count
    FROM stock s
    LEFT JOIN categories c ON s.category_id = c.id
    GROUP BY s.category_id, s.category
    ORDER BY category_name ASC
    LIMIT $chart_offset, $categories_per_page
");

$chart_data = [];
while ($row = $category_status->fetch_assoc()) {
    $chart_data[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - Stock Management</title>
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
        }

        .report-section {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
            margin-bottom: 30px;
            overflow: hidden;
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
            padding: 12px 15px;
            border-bottom: 1px solid #eee;
        }

        tr:hover {
            background: #fafafa;
        }

        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
        }

        .badge-warning {
            background: #fff3cd;
            color: #856404;
        }

        .badge-info {
            background: #d1ecf1;
            color: #0c5460;
        }

        .badge-success {
            background: #d4f1d4;
            color: #2d6e2d;
        }

        .two-column {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
        }

        @media (max-width: 768px) {
            .nav-links {
                display: none;
            }

            .stats-grid {
                grid-template-columns: 1fr;
            }

            .two-column {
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

        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 10px;
            margin-top: 20px;
            padding: 15px;
            flex-wrap: wrap;
        }

        .pagination a,
        .pagination span {
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 4px;
            text-decoration: none;
            color: #d4af37;
            background: white;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .pagination a:hover {
            background: #d4af37;
            color: white;
            border-color: #d4af37;
        }

        .pagination span {
            color: #999;
            border-color: #eee;
        }

        .pagination span.active {
            background: #d4af37;
            color: white;
            border-color: #d4af37;
        }

        .pagination .disabled {
            color: #ccc;
            cursor: not-allowed;
            border-color: #eee;
        }

        .pagination .info {
            color: #999;
            font-size: 13px;
            margin: 0 10px;
        }
    </style>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <?php require_once 'includes/navigation.php'; ?>

    <div class="container">
        <h1 class="page-title">Reports & Analytics</h1>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-label">Total Products</div>
                <div class="stat-value"><?php echo $stats['total_products']; ?></div>
            </div>

            <div class="stat-card">
                <div class="stat-label">Total Quantity</div>
                <div class="stat-value"><?php echo number_format($stats['total_quantity'] ?? 0); ?></div>
            </div>

            <div class="stat-card">
                <div class="stat-label">Inventory Value</div>
                <div class="stat-value">$<?php echo number_format($stats['total_value'] ?? 0, 2); ?></div>
            </div>

            <div class="stat-card">
                <div class="stat-label">Low Stock Items</div>
                <div class="stat-value"><?php echo $stats['low_stock_count']; ?></div>
            </div>
        </div>

        <div class="two-column">
            <div class="report-section">
                <h2 class="section-title">Low Stock Alert</h2>
                <?php if ($low_stock_result->num_rows > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Current</th>
                                <th>Reorder</th>
                                <th>Category</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($item = $low_stock_result->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($item['product_name']); ?></td>
                                    <td><span class="badge badge-warning"><?php echo $item['quantity']; ?></span></td>
                                    <td><?php echo $item['reorder_level']; ?></td>
                                    <td><?php echo htmlspecialchars($item['category'] ?? '-'); ?></td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                    <?php if ($low_stock_pages > 1): ?>
                        <div class="pagination">
                            <span class="info">Page <?php echo $low_stock_page; ?> of <?php echo $low_stock_pages; ?> (<?php echo $low_stock_total; ?> total)</span>
                            <?php if ($low_stock_page > 1): ?>
                                <a href="?low_stock_page=1">« First</a>
                                <a href="?low_stock_page=<?php echo $low_stock_page - 1; ?>">‹ Previous</a>
                            <?php else: ?>
                                <span class="disabled">« First</span>
                                <span class="disabled">‹ Previous</span>
                            <?php endif; ?>
                            <?php for ($i = 1; $i <= $low_stock_pages; $i++): ?>
                                <?php if ($i === $low_stock_page): ?>
                                    <span class="active"><?php echo $i; ?></span>
                                <?php else: ?>
                                    <a href="?low_stock_page=<?php echo $i; ?>"><?php echo $i; ?></a>
                                <?php endif; ?>
                            <?php endfor; ?>
                            <?php if ($low_stock_page < $low_stock_pages): ?>
                                <a href="?low_stock_page=<?php echo $low_stock_page + 1; ?>">Next ›</a>
                                <a href="?low_stock_page=<?php echo $low_stock_pages; ?>">Last »</a>
                            <?php else: ?>
                                <span class="disabled">Next ›</span>
                                <span class="disabled">Last »</span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <p style="color: #999; padding: 20px; text-align: center;">✓ All items are above reorder level</p>
                <?php endif; ?>
            </div>

            <div class="report-section">
                <h2 class="section-title">Items by Category - Sold vs Unsold</h2>
                <div style="width: 100%; height: 400px; margin-top: 20px;">
                    <canvas id="categoryChart"></canvas>
                </div>

                <?php if ($total_chart_pages > 1): ?>
                    <div class="pagination" style="margin-top: 20px;">
                        <span class="info">Page <?php echo $chart_page; ?> of <?php echo $total_chart_pages; ?> (<?php echo $total_categories; ?> total categories)</span>
                        <?php if ($chart_page > 1): ?>
                            <a href="?chart_page=1">« First</a>
                            <a href="?chart_page=<?php echo $chart_page - 1; ?>">‹ Previous</a>
                        <?php else: ?>
                            <span class="disabled">« First</span>
                            <span class="disabled">‹ Previous</span>
                        <?php endif; ?>
                        <?php for ($i = 1; $i <= $total_chart_pages; $i++): ?>
                            <?php if ($i === $chart_page): ?>
                                <span class="active"><?php echo $i; ?></span>
                            <?php else: ?>
                                <a href="?chart_page=<?php echo $i; ?>"><?php echo $i; ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>
                        <?php if ($chart_page < $total_chart_pages): ?>
                            <a href="?chart_page=<?php echo $chart_page + 1; ?>">Next ›</a>
                            <a href="?chart_page=<?php echo $total_chart_pages; ?>">Last »</a>
                        <?php else: ?>
                            <span class="disabled">Next ›</span>
                            <span class="disabled">Last »</span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="report-section">
            <h2 class="section-title">Recent Stock Movements</h2>
            <?php if ($movements_result->num_rows > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Action</th>
                            <th>Change</th>
                            <th>Reason</th>
                            <th>By</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($move = $movements_result->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($move['product_name'] ?? 'N/A'); ?></td>
                                <td><span class="badge badge-info"><?php echo htmlspecialchars($move['action']); ?></span></td>
                                <td><?php echo $move['old_quantity']; ?> → <?php echo $move['new_quantity']; ?></td>
                                <td><?php echo htmlspecialchars($move['reason'] ?? '-'); ?></td>
                                <td><?php echo htmlspecialchars($move['username'] ?? 'System'); ?></td>
                                <td><?php echo date('M d, Y H:i', strtotime($move['created_at'])); ?></td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
                <?php if ($movements_pages > 1): ?>
                    <div class="pagination">
                        <span class="info">Page <?php echo $movements_page; ?> of <?php echo $movements_pages; ?> (<?php echo $movements_total; ?> total)</span>
                        <?php if ($movements_page > 1): ?>
                            <a href="?movements_page=1">« First</a>
                            <a href="?movements_page=<?php echo $movements_page - 1; ?>">‹ Previous</a>
                        <?php else: ?>
                            <span class="disabled">« First</span>
                            <span class="disabled">‹ Previous</span>
                        <?php endif; ?>
                        <?php for ($i = 1; $i <= $movements_pages; $i++): ?>
                            <?php if ($i === $movements_page): ?>
                                <span class="active"><?php echo $i; ?></span>
                            <?php else: ?>
                                <a href="?movements_page=<?php echo $i; ?>"><?php echo $i; ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>
                        <?php if ($movements_page < $movements_pages): ?>
                            <a href="?movements_page=<?php echo $movements_page + 1; ?>">Next ›</a>
                            <a href="?movements_page=<?php echo $movements_pages; ?>">Last »</a>
                        <?php else: ?>
                            <span class="disabled">Next ›</span>
                            <span class="disabled">Last »</span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <p style="color: #999; padding: 20px; text-align: center;">No stock movements</p>
            <?php endif; ?>
        </div>
    </div>

    <footer>
        <p>&copy; <?php echo date('Y'); ?> Dardini Stock Manager</p>
    </footer>

    <script>
        // Bar chart for sold/unsold items by category
        const chartData = <?php echo json_encode($chart_data); ?>;

        const labels = chartData.map(item => item.category_name);
        const unsoldData = chartData.map(item => parseInt(item.unsold_count) || 0);
        const soldData = chartData.map(item => parseInt(item.sold_count) || 0);

        const ctx = document.getElementById('categoryChart').getContext('2d');
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: 'Unsold',
                        data: unsoldData,
                        backgroundColor: '#4CAF50',
                        borderColor: '#45a049',
                        borderWidth: 1
                    },
                    {
                        label: 'Sold',
                        data: soldData,
                        backgroundColor: '#FF6B6B',
                        borderColor: '#ff5252',
                        borderWidth: 1
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: true,
                        position: 'top',
                        labels: {
                            color: '#666',
                            font: {
                                size: 13,
                                weight: 'normal'
                            },
                            padding: 20
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            color: '#666',
                            stepSize: 1
                        },
                        grid: {
                            color: '#e0e0e0'
                        }
                    },
                    x: {
                        ticks: {
                            color: '#666'
                        },
                        grid: {
                            display: false
                        }
                    }
                }
            }
        });
    </script>
</body>
</html>
