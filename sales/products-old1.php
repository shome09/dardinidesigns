<?php

require_once '../admin/auth.php';
// requireSalesLogin();
// handleSalesLogout();

require_once 'wc_sales_config.php';
require_once 'wc_sales_api.php';
require_once 'wc_sales_helpers.php';


/*
|--------------------------------------------------------------------------
| Fetch Categories
|--------------------------------------------------------------------------
*/

$categories = get_categories();

if (!is_array($categories)) {
    $categories = [];
}


/*
|--------------------------------------------------------------------------
| Parent Category Tabs
|--------------------------------------------------------------------------
|
| Slabs       = slab-products
| Bath        = bath-plumbing
|
*/

$current_tab = isset($_GET['product_group'])
    ? (string) $_GET['product_group']
    : 'slab-products';

if (!in_array($current_tab, ['slab-products', 'bath-plumbing'], true)) {
    $current_tab = 'slab-products';
}


/*
|--------------------------------------------------------------------------
| Find Selected Parent Category
|--------------------------------------------------------------------------
*/

$parent_slug = ($current_tab === 'bath-plumbing')
    ? 'bath-plumbing'
    : 'slab-products';

$parent_category = null;

foreach ($categories as $category) {

    if (
        isset($category['slug']) &&
        $category['slug'] === $parent_slug
    ) {
        $parent_category = $category;
        break;
    }
}


/*
|--------------------------------------------------------------------------
| Build Parent + Child Category IDs
|--------------------------------------------------------------------------
*/

$category_ids = [];
$visible_categories = [];
$category_setup_error = false;

if ($parent_category && isset($parent_category['id'])) {

    $parent_id = (int) $parent_category['id'];

    /*
     * Start with parent category
     */
    $category_ids = [$parent_id];


    /*
     * Find all descendants recursively
     */
    $found_new_category = true;

    while ($found_new_category) {

        $found_new_category = false;

        foreach ($categories as $category) {

            if (
                !isset($category['id'], $category['parent'])
            ) {
                continue;
            }

            $category_id = (int) $category['id'];
            $category_parent_id = (int) $category['parent'];

            if (
                in_array($category_parent_id, $category_ids, true) &&
                !in_array($category_id, $category_ids, true)
            ) {

                $category_ids[] = $category_id;

                $found_new_category = true;
            }
        }
    }


    /*
     * Build category dropdown.
     *
     * Do not show the parent itself in the dropdown.
     * Only show child/sub-child categories.
     */
    foreach ($categories as $category) {

        if (!isset($category['id'])) {
            continue;
        }

        $category_id = (int) $category['id'];

        if (
            $category_id !== $parent_id &&
            in_array($category_id, $category_ids, true)
        ) {

            $visible_categories[] = $category;
        }
    }


    /*
     * Fetch only products belonging to:
     *
     * Parent category
     * +
     * All child categories
     */
    $filters = [
        'category' => implode(',', $category_ids)
    ];

    $products = get_products($filters);

} else {

    /*
     * Parent category could not be found.
     */
    $products = [];

    $filters = [];

    $category_setup_error = true;
}


/*
|--------------------------------------------------------------------------
| Page Title
|--------------------------------------------------------------------------
*/

$page_title = ($current_tab === 'bath-plumbing')
    ? 'Bath Plumbing'
    : 'Slabs';

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        Sales Dashboard - Dardini Designs
    </title>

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


        /*
        |--------------------------------------------------------------------------
        | Parent Category Tabs
        |--------------------------------------------------------------------------
        */

        .product-category-tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            background: white;
            padding: 10px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }

        .product-category-tabs a {
            display: inline-block;
            padding: 12px 25px;
            background: #f2f0eb;
            color: #555;
            text-decoration: none;
            border-radius: 5px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .product-category-tabs a:hover {
            background: #e4dfd7;
            color: #333;
        }

        .product-category-tabs a.active {
            background: #b3a08e;
            color: white;
        }


        /*
        |--------------------------------------------------------------------------
        | Category Setup Error
        |--------------------------------------------------------------------------
        */

        .category-setup-error {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 5px;
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }


        /*
        |--------------------------------------------------------------------------
        | Messages
        |--------------------------------------------------------------------------
        */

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


        /*
        |--------------------------------------------------------------------------
        | Table
        |--------------------------------------------------------------------------
        */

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


        /*
        |--------------------------------------------------------------------------
        | Actions
        |--------------------------------------------------------------------------
        */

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


        /*
        |--------------------------------------------------------------------------
        | Empty State
        |--------------------------------------------------------------------------
        */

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


        /*
        |--------------------------------------------------------------------------
        | Product Image
        |--------------------------------------------------------------------------
        */

        .image-thumb {
            width: 50px;
            height: 50px;
            object-fit: cover;
            border-radius: 4px;
        }


        /*
        |--------------------------------------------------------------------------
        | Category Badge
        |--------------------------------------------------------------------------
        */

        .category-badge {
            display: inline-block;
            padding: 5px 10px;
            background: #b3a08e;
            color: white;
            border-radius: 20px;
            font-size: 0.85rem;
        }


        /*
        |--------------------------------------------------------------------------
        | Stock Badge
        |--------------------------------------------------------------------------
        */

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


        /*
        |--------------------------------------------------------------------------
        | Hidden Badge
        |--------------------------------------------------------------------------
        */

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


        /*
        |--------------------------------------------------------------------------
        | Read Only Notice
        |--------------------------------------------------------------------------
        */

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


    <!-- Header -->

    <div class="sales-header">

        <h1>
            Sales Dashboard

            <span class="sales-badge">
                Read Only
            </span>
        </h1>

        <a href="?logout=1">
            Logout
        </a>

    </div>


    <!-- Read Only Notice -->

    <div class="read-only-info">
        Product information is read-only in the Sales Dashboard.
    </div>


    <!-- Parent Category Tabs -->

    <div class="product-category-tabs"
         role="tablist"
         aria-label="Product categories">

        <a
            href="?product_group=slab-products"
            class="<?= $current_tab === 'slab-products' ? 'active' : ''; ?>"
            aria-current="<?= $current_tab === 'slab-products' ? 'page' : 'false'; ?>"
        >
            Slabs
        </a>

        <a
            href="?product_group=bath-plumbing"
            class="<?= $current_tab === 'bath-plumbing' ? 'active' : ''; ?>"
            aria-current="<?= $current_tab === 'bath-plumbing' ? 'page' : 'false'; ?>"
        >
            Bath Plumbing
        </a>

    </div>


    <?php if ($category_setup_error): ?>

        <div class="category-setup-error">

            <strong>
                Category setup error:
            </strong>

            The selected parent category
            <strong><?= htmlspecialchars($parent_slug); ?></strong>
            could not be found.

        </div>

    <?php endif; ?>


    <!-- Filter Bar -->

    <div class="filters-container" id="filtersContainer">

        <div
            class="filters-header"
            onclick="toggleFilters(event)"
        >

            <h3>
                Filters
            </h3>

            <div class="toggle-filters">

                <button
                    id="resetFilters"
                    type="button"
                    class="btn-clear-filters"
                    onclick="event.stopPropagation();"
                >
                    Clear All
                </button>

                <span class="toggle-icon">
                    ▼
                </span>

            </div>

        </div>


        <form
            method="GET"
            id="filterForm"
        >

            <!-- Important: keep selected parent tab -->

            <input
                type="hidden"
                name="product_group"
                value="<?= htmlspecialchars($current_tab); ?>"
            >


            <div class="filters-row">


                <!-- Search -->

                <div class="filter-group filter-search">

                    <label for="searchName">
                        Search
                    </label>

                    <input
                        type="text"
                        id="searchName"
                        name="search"
                        value="<?= htmlspecialchars($_GET['search'] ?? ''); ?>"
                        placeholder="Search by name"
                    >

                </div>


                <!-- Category -->

                <div class="filter-group">

                    <label for="filterCategory">
                        Category
                    </label>

                    <select
                        id="filterCategory"
                        name="category"
                    >

                        <option value="">
                            All Categories
                        </option>

                        <?php foreach ($visible_categories as $category): ?>

                            <option
                                value="<?= (int) $category['id']; ?>"
                                <?= (
                                    ($_GET['category'] ?? '') == $category['id']
                                ) ? 'selected' : ''; ?>
                            >

                                <?= htmlspecialchars($category['name']); ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <!-- Stock -->

                <div class="filter-group">

                    <label for="filterStock">
                        Stock Status
                    </label>

                    <select
                        id="filterStock"
                        name="stock_status"
                    >

                        <option value="">
                            All
                        </option>

                        <option
                            value="instock"
                            <?= (
                                ($_GET['stock_status'] ?? '') === 'instock'
                            ) ? 'selected' : ''; ?>
                        >
                            In Stock
                        </option>

                        <option
                            value="outofstock"
                            <?= (
                                ($_GET['stock_status'] ?? '') === 'outofstock'
                            ) ? 'selected' : ''; ?>
                        >
                            Out of Stock
                        </option>

                    </select>

                </div>


                <!-- Price -->

                <div class="filter-group filter-price">

                    <label>
                        Price Range
                    </label>

                    <input
                        type="number"
                        id="priceMin"
                        placeholder="Min"
                        min="0"
                    >

                    <span>
                        to
                    </span>

                    <input
                        type="number"
                        id="priceMax"
                        placeholder="Max"
                        min="0"
                    >

                </div>

            </div>

        </form>


        <div class="filter-results">

            <span id="recordCount">
                Showing all records
            </span>

        </div>

    </div>


    <!-- Products -->

    <?php if (empty($products)): ?>

        <div class="empty-state">

            <p>
                No products available in
                <?= htmlspecialchars($page_title); ?>.
            </p>

        </div>

    <?php else: ?>

        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>

                        <th>
                            Image
                        </th>

                        <th
                            class="sortable"
                            data-sort-column="name"
                        >
                            Name
                            <span class="sort-indicator"></span>
                        </th>

                        <th
                            class="sortable"
                            data-sort-column="category"
                        >
                            Category
                            <span class="sort-indicator"></span>
                        </th>

                        <th
                            class="sortable"
                            data-sort-column="price"
                        >
                            Price
                            <span class="sort-indicator"></span>
                        </th>

                        <th
                            class="sortable"
                            data-sort-column="in_stock"
                        >
                            Stock Status
                            <span class="sort-indicator"></span>
                        </th>

                        <th
                            class="sortable"
                            data-sort-column="is_hidden"
                        >
                            Hidden
                            <span class="sort-indicator"></span>
                        </th>

                        <th
                            class="sortable"
                            data-sort-column="created_at"
                        >
                            Added
                            <span class="sort-indicator"></span>
                        </th>

                        <th>
                            Actions
                        </th>

                    </tr>

                </thead>


                <tbody id="productTableBody">

                    <?php foreach ($products as $product): ?>

                        <?php include 'includes/product-row.php'; ?>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    <?php endif; ?>

</div>


<script src="js/wc-sales-filters.js"></script>

</body>

</html>