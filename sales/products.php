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


/*
|--------------------------------------------------------------------------
| Current Parent Tab
|--------------------------------------------------------------------------
*/

$current_tab = isset($_GET['product_group'])
    ? preg_replace('/[^a-z0-9\-]/i', '', $_GET['product_group'])
    : 'slab-products';


if (
    !in_array(
        $current_tab,
        [
            'slab-products',
            'bath-plumbing'
        ],
        true
    )
) {

    $current_tab = 'slab-products';
}


/*
|--------------------------------------------------------------------------
| Parent Category
|--------------------------------------------------------------------------
*/

$category_scope =
    get_sales_category_scope(
        $current_tab
    );


$category_ids =
    $category_scope['category_ids'] ?? [];

$visible_categories =
    $category_scope['visible_categories'] ?? [];


$category_setup_error =
    empty($category_ids);


/*
|--------------------------------------------------------------------------
| Fetch Initial Products
|--------------------------------------------------------------------------
*/

if (!$category_setup_error) {

    $filters = [
        'category' =>
            implode(',', $category_ids)
    ];

    $products =
        get_products($filters);

} else {

    $products = [];
}


/*
|--------------------------------------------------------------------------
| Page Title
|--------------------------------------------------------------------------
*/

$page_title =
    $current_tab === 'bath-plumbing'
        ? 'Bath Plumbing'
        : 'Slabs';

?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        Sales Dashboard - Dardini Designs
    </title>

    <link
        rel="stylesheet"
        href="/admin/css/filters.css"
    >

    <link
        rel="stylesheet"
        href="/sales/css/sales.css"
    >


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
            margin-bottom: 25px;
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
        }


        .product-category-tabs a.active {
            background: #b3a08e;
            color: white;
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


        /*
        |--------------------------------------------------------------------------
        | Category Error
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


        .empty-state {
            text-align: center;
            padding: 40px;
            background: white;
            border-radius: 8px;
        }
        /* Sales product grid - fix oversized product images */
        .image-thumb
        {
            width: 50px;
            height: 50px;
            object-fit: cover;
            border-radius: 4px;
        }

        /* Keep product cards from expanding */
        .product-card {
            overflow: hidden;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .image-thumb
            {
                width: 50px;
                height: 50px;
                object-fit: cover;
                border-radius: 4px;
            }
        }


    </style>

</head>


<body>

<div class="sales-container">


    <!-- Header -->

    <div class="sales-header">
        <h1>Sales Dashboard
            <span class="sales-badge">READ ONLY</span>
        </h1>
        <a href="?logout=1">Logout</a>
    </div>


    <!-- Read Only Notice -->

    <div class="read-only-info">

        <strong>Read-Only View:</strong>

        Product information is displayed for reference only.
        Product modifications are handled from the Admin Dashboard.

    </div>


    <!-- Parent Category Tabs -->

    <div
        class="product-category-tabs"
        role="tablist"
        aria-label="Product categories"
    >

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

            The parent category

            <strong>
                <?= htmlspecialchars($current_tab); ?>
            </strong>

            could not be found in WooCommerce.

        </div>

    <?php endif; ?>


    <!-- Filters -->

    <div
        class="filters-container"
        id="filtersContainer"
    >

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

            <!-- Keep current parent tab during filtering -->

            <input
                type="hidden"
                name="product_group"
                id="productGroup"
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

                        <option value="instock">
                            In Stock
                        </option>

                        <option value="outofstock">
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

                Showing
                <?= count($products); ?>
                products

            </span>

        </div>

    </div>


    <!-- Products -->

    <?php if (empty($products)): ?>

        <div class="empty-state">

            <p>
                No products available in
                <strong><?= htmlspecialchars($page_title); ?></strong>.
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

                    <th class="sortable" data-sort-column="name">
                        Name
                        <span class="sort-indicator"></span>
                    </th>

                    <th class="sortable" data-sort-column="category">
                        Category
                        <span class="sort-indicator"></span>
                    </th>

                    <th class="sortable" data-sort-column="price">
                        Price
                        <span class="sort-indicator"></span>
                    </th>

                    <th class="sortable" data-sort-column="in_stock">
                        Stock Status
                        <span class="sort-indicator"></span>
                    </th>

                    <th class="sortable" data-sort-column="is_hidden">
                        Hidden
                        <span class="sort-indicator"></span>
                    </th>

                    <th class="sortable" data-sort-column="created_at">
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