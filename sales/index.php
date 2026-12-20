<?php


ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once '../admin/auth.php';
require_once '../admin/db.php';

// Check if user is logged in
requireSalesLogin();

// Handle logout
handleSalesLogout();

$db = new CountertopsDB();
$countertops = $db->getAllCountertops();
// Get unique categories from countertops
$allCountertops = $db->getAllCountertops();
$uniqueCategories = [];
foreach ($allCountertops as $product) {
    if (!empty($product['category']) && !in_array($product['category'], $uniqueCategories)) {
        $uniqueCategories[] = $product['category'];
    }
}
sort($uniqueCategories);
$message = '';
$messageType = '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sales Dashboard - Dardini Designs</title>
    <link rel="stylesheet" href="/admin/css/filters.css">
    <link rel="stylesheet" href="/sales/css/sales.css">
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
            max-width: 1200px;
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
            display: inline-block;
            padding: 10px 20px;
            background: #a58877;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            transition: all 0.3s ease;
        }

        .sales-header a:hover {
            background: #96776a;
        }

        .message {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 5px;
            font-weight: 500;
        }

        .message.success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .message.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .table-wrapper {
            overflow-x: auto;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        table {
            width: 100%;
            background: white;
            border-collapse: collapse;
            min-width: 1000px;
        }

        table thead {
            background: #b3a08e;
            color: white;
        }

        table th {
            padding: 15px;
            text-align: left;
            font-weight: 600;
        }

        table td {
            padding: 15px;
            border-bottom: 1px solid #eee;
        }

        table tbody tr:hover {
            background: #f9f9f9;
        }

        .actions {
            display: flex;
            gap: 10px;
        }

        .btn {
            padding: 8px 15px;
            text-decoration: none;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 0.9rem;
            transition: all 0.3s ease;
            text-align: center;
        }

        .btn-view {
            background: #0c5a7a;
            color: white;
        }

        .btn-view:hover {
            background: #093f52;
        }

        .empty-state {
            text-align: center;
            padding: 40px;
            background: white;
            border-radius: 8px;
        }

        .empty-state p {
            color: #666;
            margin-bottom: 20px;
        }

        .image-thumb {
            width: 50px;
            height: 50px;
            object-fit: cover;
            border-radius: 4px;
        }

        .category-badge {
            display: inline-block;
            padding: 5px 10px;
            background: #b3a08e;
            color: white;
            border-radius: 20px;
            font-size: 0.85rem;
        }

        .stock-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 4px;
            font-size: 0.85rem;
            font-weight: 500;
        }

        .stock-badge.in-stock {
            background: #d4edda;
            color: #155724;
        }

        .stock-badge.out-of-stock {
            background: #f8d7da;
            color: #721c24;
        }

        .hidden-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 4px;
            font-size: 0.85rem;
            font-weight: 500;
        }

        .hidden-badge.visible {
            background: #d4edda;
            color: #155724;
        }

        .hidden-badge.hidden {
            background: #cfe2ff;
            color: #084298;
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
    </style>
</head>
<body>
    <div class="sales-container">
        <div class="sales-header">
            <h1>Sales Dashboard</h1>
            <a href="?logout=1">Logout</a>
        </div>

        <?php if ($message): ?>
            <div class="message <?php echo $messageType; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <!-- Filter Bar -->
        <?php if (!empty($countertops)): ?>
        <div class="filters-container" id="filtersContainer">
            <div class="filters-header" onclick="toggleFilters(event)">
                <h3>Filters</h3>
                <div class="toggle-filters">
                    <button class="btn-clear-filters" onclick="event.stopPropagation();">Clear All</button>
                    <span class="toggle-icon">▼</span>
                </div>
            </div>
            <div class="filters-row">
                <div class="filter-group filter-search">
                    <label for="searchName">Search</label>
                    <input type="text" id="searchName" placeholder="Search by name...">
                </div>
                <div class="filter-group">
                    <label for="filterCategory">Category</label>
                    <select id="filterCategory">
                        <option value="">All Categories</option>
                        <?php foreach ($uniqueCategories as $cat): ?>
                            <option value="<?php echo htmlspecialchars($cat); ?>">
                                <?php echo htmlspecialchars($cat); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label for="filterStock">Stock Status</label>
                    <select id="filterStock">
                        <option value="">All</option>
                        <option value="in-stock">In Stock</option>
                        <option value="out-of-stock">Out of Stock</option>
                    </select>
                </div>
                <div class="filter-group filter-price">
                    <label>Price Range</label>
                    <input type="number" id="priceMin" placeholder="Min" min="0">
                    <span>to</span>
                    <input type="number" id="priceMax" placeholder="Max" min="0">
                </div>
            </div>
            <div class="filter-results">
                <span id="recordCount">Showing all records</span>
            </div>
        </div>
        <?php endif; ?>

        <?php if (empty($countertops)): ?>
            <div class="empty-state">
                <p>No countertops available.</p>
            </div>
        <?php else: ?>
            <div class="table-wrapper">
                <table>
                    <thead>
                    <tr>
                        <th>Image</th>
                        <th class="sortable" data-sort-column="name">Name <span class="sort-indicator"></span></th>
                        <th class="sortable" data-sort-column="category">Category <span class="sort-indicator"></span></th>
                        <th class="sortable" data-sort-column="price">Price <span class="sort-indicator"></span></th>
                        <th class="sortable" data-sort-column="in_stock">Stock Status <span class="sort-indicator"></span></th>
                        <th class="sortable" data-sort-column="is_hidden">Hidden <span class="sort-indicator"></span></th>
                        <th class="sortable" data-sort-column="created_at">Added <span class="sort-indicator"></span></th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($countertops as $product): ?>
                        <tr>
                            <td>
                                <?php if ($product['main_image']): ?>
                                    <?php
                                        $imagePath = $product['main_image'];
                                        // Fix old admin/assets paths to new /assets paths
                                        $imagePath = str_replace('admin/assets', 'assets', $imagePath);
                                        // Ensure path is absolute (starts with /)
                                        if (!str_starts_with($imagePath, '/')) {
                                            $imagePath = '/' . $imagePath;
                                        }
                                    ?>
                                    <img src="<?php echo htmlspecialchars($imagePath); ?>"
                                         alt="<?php echo htmlspecialchars($product['name']); ?>"
                                         class="image-thumb">
                                <?php else: ?>
                                    <span>No image</span>
                                <?php endif; ?>
                            </td>
                            <td><strong><?php echo htmlspecialchars($product['name']); ?></strong></td>
                            <td><span class="category-badge"><?php echo htmlspecialchars($product['category']); ?></span></td>
                            <td>
                                <?php if ($product['price']): ?>
                                    $<?php echo number_format($product['price'], 2); ?>
                                <?php else: ?>
                                    <em>Not set</em>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="stock-badge <?php echo $product['in_stock'] ? 'in-stock' : 'out-of-stock'; ?>">
                                    <?php echo $product['in_stock'] ? 'In Stock' : 'Out of Stock'; ?>
                                </span>
                            </td>
                            <td>
                                <span class="hidden-badge <?php echo ($product['is_hidden'] ?? 0) ? 'hidden' : 'visible'; ?>">
                                    <?php echo ($product['is_hidden'] ?? 0) ? 'Hidden' : 'Visible'; ?>
                                </span>
                            </td>
                            <td><?php echo date('M d, Y', strtotime($product['created_at'])); ?></td>
                            <td>
                                <div class="actions">
                                    <a href="view.php?id=<?php echo $product['id']; ?>" class="btn btn-view">View More</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <script src="/sales/js/sales-filters.js"></script>
</body>
</html>
