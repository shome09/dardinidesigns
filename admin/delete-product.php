<?php

/*
|--------------------------------------------------------------------------
| Load required files
|--------------------------------------------------------------------------
*/


require_once 'wc_admin_config.php';
require_once 'wc_admin_api.php';
require_once 'wc_admin_helpers.php';


/*
|--------------------------------------------------------------------------
| Get Product ID
|--------------------------------------------------------------------------
*/

$product_id = isset($_GET['id'])
    ? (int) $_GET['id']
    : 0;

if ($product_id <= 0) {
    die('Invalid product ID.');
}


/*
|--------------------------------------------------------------------------
| Delete Product from WooCommerce
|--------------------------------------------------------------------------
|
| force=true permanently deletes the product instead of
| moving it to the WooCommerce trash.
|
*/

$result = wc_api(
    "products/{$product_id}",
    'DELETE',
    [
        'force' => false
    ]
);


/*
|--------------------------------------------------------------------------
| Check API Response
|--------------------------------------------------------------------------
*/

if (
    is_array($result) &&
    !empty($result['id']) &&
    (int) $result['id'] === $product_id
) {

    /*
     * Product deleted successfully.
     */
    header('Location: products.php?deleted=1');
    exit;
}


/*
|--------------------------------------------------------------------------
| Delete failed
|--------------------------------------------------------------------------
*/

echo '<!DOCTYPE html>';
echo '<html>';
echo '<head>';
echo '<title>Delete Product</title>';
echo '</head>';
echo '<body>';

echo '<h2>Unable to delete product.</h2>';

echo '<pre>';
print_r($result);
echo '</pre>';

echo '<p>';
echo '<a href="products.php">← Back to Products</a>';
echo '</p>';

echo '</body>';
echo '</html>';