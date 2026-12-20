<?php

require_once '../../admin/auth.php';
requireSalesLogin(true);

require_once '../wc_sales_config.php';
require_once '../wc_sales_api.php';
require_once '../wc_sales_helpers.php';


/*
|--------------------------------------------------------------------------
| Current Product Group
|--------------------------------------------------------------------------
*/

$product_group = $_POST['product_group'] ?? 'slab-products';

$product_group = preg_replace(
    '/[^a-z0-9\-]/i',
    '',
    $product_group
);

if (!in_array(
    $product_group,
    [
        'slab-products',
        'bath-plumbing'
    ],
    true
)) {
    $product_group = 'slab-products';
}


/*
|--------------------------------------------------------------------------
| Category Scope
|--------------------------------------------------------------------------
*/

$category_scope = get_sales_category_scope($product_group);

$category_ids = $category_scope['category_ids'] ?? [];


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
| Force Product Group Category Scope
|--------------------------------------------------------------------------
*/

// if (!empty($category_ids)) {

//     $filters['category'] = implode(',', $category_ids);

// }

if (!empty($category_ids)) {

    $selected_category = isset($_POST['category'])
        ? trim($_POST['category'])
        : '';

    /*
     * Specific category selected
     */
    if ($selected_category !== '') {

        $selected_category_id = (int) $selected_category;

        /*
         * Only allow categories that belong to
         * the current product group.
         */
        if (in_array($selected_category_id, $category_ids, true)) {

            $filters['category'] = (string) $selected_category_id;

        } else {

            // Invalid category for this product group
            $filters['category'] = implode(',', $category_ids);

        }

    } else {

        /*
         * No category selected:
         * show all products belonging to this group.
         */
        $filters['category'] = implode(',', $category_ids);
    }
}


/*
|--------------------------------------------------------------------------
| Get Products
|--------------------------------------------------------------------------
*/

$products = get_products($filters);


/*
|--------------------------------------------------------------------------
| Output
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
    echo '<td colspan="20" style="text-align:center;">';
    echo 'No products found.';
    echo '</td>';
    echo '</tr>';

}
