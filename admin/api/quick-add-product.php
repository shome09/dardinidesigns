<?php

require_once dirname(__DIR__) . '/auth.php';

requireLogin();

require_once dirname(__DIR__) . '/wc_admin_config.php';
require_once dirname(__DIR__) . '/wc_admin_api.php';
require_once dirname(__DIR__) . '/wc_admin_helpers.php';
require_once dirname(__DIR__) . '/includes/product-batches.php';

header('Content-Type: application/json; charset=utf-8');

try {

    /*
     * Read JSON request.
     */
    $raw_input = file_get_contents('php://input');

    $data = json_decode(
        $raw_input,
        true
    );

    if (!is_array($data)) {
        throw new InvalidArgumentException('Invalid request data.');
    }
    if (!quick_add_csrf_valid($data)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Your session expired. Reload Quick Add and retry.']);
        exit;
    }

    /*
     * Values
     */
    $product_id = isset($data['product_id'])
        ? (int) $data['product_id']
        : 0;

    $product_name = trim(
        (string) ($data['product_name'] ?? '')
    );

    $category_id = isset($data['category_id'])
        ? (int) $data['category_id']
        : 0;

    $quantity = isset($data['quantity'])
        ? (int) $data['quantity']
        : 1;

    $price = isset($data['price'])
        ? trim((string) $data['price'])
        : '';

    $container_id = trim(
        (string) ($data['container_id'] ?? '')
    );

    $added_date = trim(
        (string) ($data['added_date'] ?? '')
    );

    /*
     * Validate quantity.
     */
    $quantity = max(1, $quantity);

    /*
     * Validate product name.
     */
    if ($product_name === '') {
        throw new InvalidArgumentException('Product name is required.');
    }

    /*
     * Validate price for new products.
     */
    if ($product_id === 0 && $price === '') {
        throw new InvalidArgumentException('Price is required.');
    }

    /*
     |--------------------------------------------------------------------------
     | UPDATE EXISTING PRODUCT
     |--------------------------------------------------------------------------
     */

    if ($product_id > 0) {

        $product = get_product($product_id);

        if (
            !is_array($product) ||
            empty($product['id'])
        ) {
            throw new InvalidArgumentException(
                'The selected WooCommerce product could not be found.'
            );
        }

        if (!empty($data['batch_mode']) || quick_add_product_batch_managed($product)) {
            throw new InvalidArgumentException('Batch-tracked products must use the pending Quick Add workflow.');
        }

        /*
         * Existing stock.
         */
        $current_stock = $product['stock_quantity'] ?? 0;

        if ($current_stock === null || $current_stock === '') {
            $current_stock = 0;
        }

        $current_stock = (int) $current_stock;

        /*
         * IMPORTANT:
         *
         * Quick Add quantity is ADDED to existing stock.
         */
        $new_stock =
            $current_stock + $quantity;

        /*
         * Update product.
         */
        $update_data = [
            'manage_stock'   => true,
            'stock_quantity' => $new_stock
        ];

        /*
         * Container ID.
         */
        if ($container_id !== '') {

            $update_data['meta_data'] = [
                [
                    'key'   => '_dardini_container_id',
                    'value' => $container_id
                ]
            ];
        }

        /*
         * Update through existing WooCommerce API.
         */
        $updated_product = update_product(
            $product_id,
            $update_data
        );

        echo json_encode([
            'success'         => true,
            'action'          => 'updated',
            'message'         =>
                'Added ' .
                $quantity .
                ' unit(s) to "' .
                ($product['name'] ?? $product_name) .
                '". New stock quantity: ' .
                $new_stock .
                '.',
            'product_id'      => $product_id,
            'previous_stock'  => $current_stock,
            'added_quantity'  => $quantity,
            'new_stock'       => $new_stock
        ]);

        exit;
    }

    /*
     |--------------------------------------------------------------------------
     | CREATE NEW PRODUCT
     |--------------------------------------------------------------------------
     */

    $create_data = [
        'name'           => $product_name,
        'type'           => 'simple',
        'status'         => 'publish',
        'catalog_visibility' => 'visible',
        'regular_price'  => (string) $price,
        'manage_stock'   => true,
        'stock_quantity' => $quantity
    ];

    /*
     * Category.
     */
    if ($category_id > 0) {

        $create_data['categories'] = [
            [
                'id' => $category_id
            ]
        ];
    }

    /*
     * Container ID.
     */
    $meta_data = [];

    if ($container_id !== '') {

        $meta_data[] = [
            'key'   => '_dardini_container_id',
            'value' => $container_id
        ];
    }

    /*
     * Added date.
     */
    if ($added_date !== '') {

        $meta_data[] = [
            'key'   => '_dardini_added_date',
            'value' => $added_date
        ];
    }

    if (!empty($meta_data)) {
        $create_data['meta_data'] = $meta_data;
    }

    /*
     * Create product.
     */
    $new_product = wc_api(
        'products',
        'POST',
        $create_data
    );

    $new_product_id = (int) (
        $new_product['id'] ?? 0
    );

    if (!$new_product_id) {
        throw new Exception(
            'WooCommerce did not return a product ID.'
        );
    }

    echo json_encode([
        'success'         => true,
        'action'          => 'created',
        'message'         =>
            'Product "' .
            $product_name .
            '" created successfully with ' .
            $quantity .
            ' unit(s) in stock.',
        'product_id'      => $new_product_id,
        'new_stock'       => $quantity
    ]);

    exit;

} catch (WCAdminApiException $e) {
    if (function_exists('admin_report_exception')) admin_report_exception($e);

    http_response_code(
        $e->getCode() >= 400
            ? $e->getCode()
            : 500
    );

    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);

    exit;

} catch (Throwable $e) {
    if (function_exists('admin_report_exception')) admin_report_exception($e);

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);

    exit;
}
