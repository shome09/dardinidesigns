<?php
// require_once 'auth.php';
// require_once 'db.php';

// // Check if user is logged in
// requireLogin();

// // Handle logout
// handleLogout();

// $db = new CountertopsDB();
// $countertops = $db->getAllCountertops();
// // Get unique categories from countertops
// $allCountertops = $db->getAllCountertops();
// $uniqueCategories = [];
// foreach ($allCountertops as $product) {
//     if (!empty($product['category']) && !in_array($product['category'], $uniqueCategories)) {
//         $uniqueCategories[] = $product['category'];
//     }
// }
// sort($uniqueCategories);
// $message = '';
// $messageType = '';
header('Location: products.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php if (function_exists('admin_error_reporter_script')) admin_error_reporter_script(); ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Countertops Admin - Dardini Designs</title>
    <link rel="stylesheet" href="/admin/css/filters.css">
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

        .admin-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 30px 20px;
        }

        .admin-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        .admin-header h1 {
            font-size: 2rem;
            color: #b3a08e;
        }

        .admin-header a {
            display: inline-block;
            padding: 10px 20px;
            background: #b3a08e;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            transition: all 0.3s ease;
        }

        .admin-header a:hover {
            background: #a58877;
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

        .btn-edit {
            background: #28a745;
            color: white;
        }

        .btn-edit:hover {
            background: #218838;
        }

        .btn-delete {
            background: #dc3545;
            color: white;
        }

        .btn-delete:hover {
            background: #c82333;
        }

        .btn-delete-confirm {
            background: #dc3545;
            color: white;
            border: none;
            padding: 5px 10px;
            font-size: 0.85rem;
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
    </style>
</head>
<body>
    <div class="admin-container">
        <div class="admin-header">
            <h1>Countertops Management</h1>
            <div style="display: flex; gap: 15px; align-items: center; flex-wrap: wrap;">
                <a href="add.php">+ Add New Countertop</a>
                <a href="categories.php" style="background: #0c5a7a;">Manage Categories</a>
                <a href="?logout=1" style="background: #a58877;">Logout</a>
            </div>
        </div>

        <!-- Admin Tools -->
        <div style="display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap;">
            <a href="reorder-gallery.php" style="padding: 10px 15px; background: #9b59b6; color: white; text-decoration: none; border-radius: 5px; font-size: 0.9rem; transition: all 0.3s ease;" onmouseover="this.style.background='#8e44ad'" onmouseout="this.style.background='#9b59b6'">🎨 Reorder Gallery</a>
            <a href="add-specs.php" style="padding: 10px 15px; background: #17a2b8; color: white; text-decoration: none; border-radius: 5px; font-size: 0.9rem; transition: all 0.3s ease;" onmouseover="this.style.background='#138496'" onmouseout="this.style.background='#17a2b8'">📋 Add Specifications</a>
            <a href="migrate-images-videos.php" style="padding: 10px 15px; background: #6f42c1; color: white; text-decoration: none; border-radius: 5px; font-size: 0.9rem; transition: all 0.3s ease;" onmouseover="this.style.background='#5a32a3'" onmouseout="this.style.background='#6f42c1'">🎬 Migrate Images/Videos</a>
            <a href="leads.php" style="padding: 10px 15px; background: #fd7e14; color: white; text-decoration: none; border-radius: 5px; font-size: 0.9rem; transition: all 0.3s ease;" onmouseover="this.style.background='#e56a00'" onmouseout="this.style.background='#fd7e14'">👥 Leads Dashboard</a>
            <a href="pricing-matrix.php" style="padding: 10px 15px; background: #20c997; color: white; text-decoration: none; border-radius: 5px; font-size: 0.9rem; transition: all 0.3s ease;" onmouseover="this.style.background='#1aa179'" onmouseout="this.style.background='#20c997'">💰 Pricing Matrix</a>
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
                <p>No countertops found. Start by adding your first product!</p>
                <a href="add.php" class="btn" style="background: #b3a08e; color: white; display: inline-block;">Add First Countertop</a>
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
                        <th class="sortable" >Stock Status <span class="sort-indicator"></span></th>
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
                                    <a href="edit.php?id=<?php echo $product['id']; ?>" class="btn btn-edit">Edit</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <script src="/admin/js/countertop-filters.js"></script>
</body>
</html>
