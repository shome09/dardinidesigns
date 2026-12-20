<?php

require_once '../../admin/auth.php';
requireSalesLogin(true);

require_once '../wc_sales_config.php';
require_once '../wc_sales_api.php';
require_once '../wc_sales_helpers.php';

/*
|--------------------------------------------------------------------------
| Read Filters
|--------------------------------------------------------------------------
*/

$filters = [
    'search'       => $_POST['search'] ?? '',
    'category'     => $_POST['category'] ?? '',
    'stock_status' => $_POST['stock_status'] ?? '',
    'min_price'    => $_POST['min_price'] ?? '',
    'max_price'    => $_POST['max_price'] ?? '',
];

/*
|--------------------------------------------------------------------------
| Get Products
|--------------------------------------------------------------------------
*/

$products = get_products($filters);


/*
|--------------------------------------------------------------------------
| Price Filter (We'll implement later)
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| Output Table Rows
|--------------------------------------------------------------------------
*/

$totalRecords = count($products);

echo '<input type="hidden" id="totalRecords" value="' . $totalRecords . '">';

if (!empty($products)) {

    foreach ($products as $product) {

        include '../includes/product-row.php';

    }

} else {

    echo '<tr>';
    echo '<td colspan="20" style="text-align:center;">No products found.</td>';
    echo '</tr>';

}

