<?php
/**
 * /admin/api/add-to-woocommerce.php
 *
 * Quick Add → WooCommerce
 *
 * Existing product:
 * - Increase WooCommerce stock by Quick Add quantity.
 *
 * New product:
 * - Create a new simple WooCommerce product.
 *
 * After successful WooCommerce operation:
 * - Keep the Quick Add database record.
 * - Change status from "pending" to "added".
 * - Store added_at timestamp.
 * - Store the WooCommerce product ID.
 *
 * If WooCommerce fails:
 * - Keep the Quick Add record as "pending".
 */

header('Content-Type: application/json; charset=utf-8');


/* ============================================================
 * AUTHENTICATION
 * ============================================================ */

require_once dirname(__DIR__) . '/auth.php';

requireLogin();


/* ============================================================
 * WOOCOMMERCE CONFIGURATION
 * ============================================================ */

require_once dirname(__DIR__) . '/wc_admin_config.php';
require_once dirname(__DIR__) . '/wc_admin_api.php';
require_once dirname(__DIR__) . '/wc_admin_helpers.php';
require_once dirname(__DIR__) . '/includes/product-batches.php';


/* ============================================================
 * JSON RESPONSE HELPER
 * ============================================================ */

function quick_add_wc_json_response(
    $success,
    $message = '',
    $data = [],
    $status_code = 200
) {

    http_response_code($status_code);

    echo json_encode([
        'success' => (bool) $success,
        'message' => $message,
        'data'    => $data
    ]);

    exit;
}


/* ============================================================
 * READ REQUEST
 * ============================================================ */

$raw_input = file_get_contents('php://input');

$json_data = [];

if ($raw_input !== '') {

    $decoded = json_decode(
        $raw_input,
        true
    );

    if (is_array($decoded)) {
        $json_data = $decoded;
    }
}


/*
 * Support both:
 *
 * JSON:
 * { "id": 123 }
 *
 * and normal POST:
 * id=123
 */
$request = array_merge(
    $_POST,
    $json_data
);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !quick_add_csrf_valid($request)) {
    quick_add_wc_json_response(false, 'Your session expired. Reload Quick Add and retry.', [], 403);
}


/* ============================================================
 * VALIDATE ITEM ID
 * ============================================================ */

$item_id = isset($request['id'])
    ? (int) $request['id']
    : 0;


if ($item_id <= 0) {

    quick_add_wc_json_response(
        false,
        'Invalid Quick Add item ID.',
        [],
        400
    );
}


/* ============================================================
 * DATABASE CONNECTION
 * ============================================================ */

if (
    !isset($conn) ||
    !($conn instanceof mysqli)
) {

    quick_add_wc_json_response(
        false,
        'Database connection is not available.',
        [],
        500
    );
}


/* ============================================================
 * QUICK ADD TABLE
 * ============================================================ */

$table = 'dd_quick_add_items';


/* ============================================================
 * FETCH QUICK ADD ITEM
 * ============================================================ */

$stmt = $conn->prepare("
    SELECT
        id,
        product_id,
        product_name,
        category_id,
        category_name,
        container_id,
        price,
        quantity,
        added_date,
        added_by,
        status,
        added_at,
        woocommerce_product_id,
        batch_mode,
        batch_id
    FROM {$table}
    WHERE id = ?
    LIMIT 1
");


if (!$stmt) {

    quick_add_wc_json_response(
        false,
        'Unable to prepare Quick Add lookup query.',
        [],
        500
    );
}


$stmt->bind_param(
    'i',
    $item_id
);


$stmt->execute();


$result = $stmt->get_result();


$item = $result
    ? $result->fetch_assoc()
    : null;


$stmt->close();


/* ============================================================
 * CHECK ITEM
 * ============================================================ */

if (!$item) {

    quick_add_wc_json_response(
        false,
        'Quick Add item was not found.',
        [],
        404
    );
}


/* ============================================================
 * PREVENT DUPLICATE PROCESSING
 * ============================================================ */

$current_status = strtolower(
    trim((string) ($item['status'] ?? 'pending'))
);


if ($current_status === 'added') {

    quick_add_wc_json_response(
        false,
        'This Quick Add item has already been added to WooCommerce.',
        [
            'quick_add_id' =>
                (int) $item['id'],

            'woocommerce_product_id' =>
                !empty($item['woocommerce_product_id'])
                    ? (int) $item['woocommerce_product_id']
                    : null
        ],
        409
    );
}


/* ============================================================
 * NORMALIZE VALUES
 * ============================================================ */

$product_id = !empty($item['product_id'])
    ? (int) $item['product_id']
    : 0;


$product_name = trim(
    (string) $item['product_name']
);


$category_id = !empty($item['category_id'])
    ? (int) $item['category_id']
    : 0;


$category_name = trim(
    (string) ($item['category_name'] ?? '')
);


$container_id = trim(
    (string) ($item['container_id'] ?? '')
);


$price = (
    isset($item['price']) &&
    $item['price'] !== ''
)
    ? (float) $item['price']
    : 0.00;


$quantity = (int) $item['quantity'];


/* ============================================================
 * VALIDATION
 * ============================================================ */

if ($product_name === '') {

    quick_add_wc_json_response(
        false,
        'Product name is missing.',
        [],
        400
    );
}


if ($quantity < 1) {

    quick_add_wc_json_response(
        false,
        'Quantity must be at least 1.',
        [],
        400
    );
}


if ($price < 0) {
    $price = 0.00;
}


$formatted_price = number_format(
    $price,
    2,
    '.',
    ''
);


/* ============================================================
 * EXISTING PRODUCT
 * ============================================================ */

if ($product_id > 0) {

    /* --------------------------------------------------------
     * Get existing WooCommerce product
     * -------------------------------------------------------- */

    $product_response = wc_admin_api_request(
        'products/' . $product_id,
        'GET',
        []
    );


    if (!is_array($product_response)) {

        quick_add_wc_json_response(
            false,
            'Unable to retrieve the existing WooCommerce product.',
            [],
            500
        );
    }


    /* --------------------------------------------------------
     * WooCommerce API error
     * -------------------------------------------------------- */

    if (
        isset($product_response['code']) ||
        isset($product_response['message'])
    ) {

        $error_message =
            isset($product_response['message'])
                ? (string) $product_response['message']
                : 'WooCommerce returned an error while retrieving the product.';


        quick_add_wc_json_response(
            false,
            $error_message,
            [],
            500
        );
    }


    if (!empty($item['batch_mode']) || quick_add_product_batch_managed($product_response)) {
        try {
            $receipt = quick_add_batch_publish($conn, $item);
            quick_add_wc_json_response(true, 'Batch stock received. The original product price is unchanged.', ['action' => 'batch_received'] + $receipt);
        } catch (Throwable $error) {
            if (function_exists('admin_report_exception')) admin_report_exception($error);
            quick_add_wc_json_response(false, 'Batch publication could not be confirmed. Retry this same item; do not create a replacement. ' . $error->getMessage(), [], 503);
        }
    }

    /* --------------------------------------------------------
     * Get current stock
     * -------------------------------------------------------- */

    $current_stock = 0;


    if (
        isset($product_response['stock_quantity']) &&
        $product_response['stock_quantity'] !== null &&
        $product_response['stock_quantity'] !== ''
    ) {

        $current_stock =
            (int) $product_response['stock_quantity'];
    }


    /* --------------------------------------------------------
     * Calculate new stock
     * -------------------------------------------------------- */

    $new_stock =
        $current_stock + $quantity;


    /* --------------------------------------------------------
     * Update WooCommerce stock
     *
     * IMPORTANT:
     * We do not change:
     * - name
     * - price
     * - category
     * - container
     * -------------------------------------------------------- */

    $update_payload = [

        'manage_stock' =>
            true,

        'stock_quantity' =>
            $new_stock,

        'stock_status' =>
            'instock'
    ];


    $update_response = wc_admin_api_request(
        'products/' . $product_id,
        'PUT',
        $update_payload
    );


    /* --------------------------------------------------------
     * Check update response
     * -------------------------------------------------------- */

    if (
        !is_array($update_response) ||
        isset($update_response['code']) ||
        isset($update_response['message'])
    ) {

        $error_message =
            'Unable to update WooCommerce stock.';


        if (
            is_array($update_response) &&
            isset($update_response['message'])
        ) {

            $error_message =
                (string) $update_response['message'];
        }


        quick_add_wc_json_response(
            false,
            $error_message,
            [
                'product_id' =>
                    $product_id,

                'old_stock' =>
                    $current_stock,

                'requested_add' =>
                    $quantity
            ],
            500
        );
    }


    /* --------------------------------------------------------
     * WooCommerce succeeded.
     *
     * Mark Quick Add item as ADDED.
     * -------------------------------------------------------- */

    $update_stmt = $conn->prepare("
        UPDATE {$table}
        SET
            status = 'added',
            added_at = NOW(),
            woocommerce_product_id = ?
        WHERE id = ?
        LIMIT 1
    ");


    if (!$update_stmt) {

        quick_add_wc_json_response(
            false,
            'WooCommerce stock was updated, but the Quick Add status could not be updated.',
            [
                'product_id' =>
                    $product_id,

                'new_stock' =>
                    $new_stock
            ],
            500
        );
    }


    $update_stmt->bind_param(
        'ii',
        $product_id,
        $item_id
    );


    $update_success =
        $update_stmt->execute();


    $update_stmt->close();


    if (!$update_success) {

        quick_add_wc_json_response(
            false,
            'WooCommerce stock was updated, but the Quick Add status could not be updated.',
            [
                'product_id' =>
                    $product_id,

                'new_stock' =>
                    $new_stock
            ],
            500
        );
    }


    /* --------------------------------------------------------
     * Success
     * -------------------------------------------------------- */

    quick_add_wc_json_response(
        true,
        'Existing product stock updated successfully.',
        [
            'action' =>
                'stock_updated',

            'product_id' =>
                $product_id,

            'previous_stock' =>
                $current_stock,

            'added_quantity' =>
                $quantity,

            'new_stock' =>
                $new_stock,

            'quick_add_id' =>
                $item_id
        ]
    );
}


/* ============================================================
 * NEW PRODUCT
 * ============================================================ */


/* ------------------------------------------------------------
 * Build new product payload
 * ------------------------------------------------------------ */

$new_product_payload = [

    'name' =>
        $product_name,

    'type' =>
        'simple',

    'status' =>
        'publish',

    'regular_price' =>
        $formatted_price,

    'manage_stock' =>
        true,

    'stock_quantity' =>
        $quantity,

    'stock_status' =>
        'instock'
];


/* ------------------------------------------------------------
 * Category
 * ------------------------------------------------------------ */

if ($category_id > 0) {

    $new_product_payload['categories'] = [

        [
            'id' =>
                $category_id
        ]

    ];
}


/* ------------------------------------------------------------
 * Container ID
 *
 * Stored as WooCommerce custom meta:
 * _container_id
 * ------------------------------------------------------------ */

if ($container_id !== '') {

    $new_product_payload['meta_data'] = [

        [
            'key' =>
                '_container_id',

            'value' =>
                $container_id
        ]

    ];
}


/* ------------------------------------------------------------
 * Create WooCommerce product
 * ------------------------------------------------------------ */

$create_response = wc_admin_api_request(
    'products',
    'POST',
    $new_product_payload
);


/* ------------------------------------------------------------
 * Check creation response
 * ------------------------------------------------------------ */

if (
    !is_array($create_response) ||
    isset($create_response['code']) ||
    isset($create_response['message'])
) {

    $error_message =
        'Unable to create the WooCommerce product.';


    if (
        is_array($create_response) &&
        isset($create_response['message'])
    ) {

        $error_message =
            (string) $create_response['message'];
    }


    quick_add_wc_json_response(
        false,
        $error_message,
        [],
        500
    );
}


/* ------------------------------------------------------------
 * Get new product ID
 * ------------------------------------------------------------ */

$new_product_id =
    isset($create_response['id'])
        ? (int) $create_response['id']
        : 0;


if ($new_product_id <= 0) {

    quick_add_wc_json_response(
        false,
        'WooCommerce created the product, but no product ID was returned. The Quick Add item remains pending.',
        [],
        500
    );
}


/* ============================================================
 * MARK NEW PRODUCT AS ADDED
 * ============================================================ */

$update_stmt = $conn->prepare("
    UPDATE {$table}
    SET
        status = 'added',
        added_at = NOW(),
        woocommerce_product_id = ?
    WHERE id = ?
    LIMIT 1
");


if (!$update_stmt) {

    quick_add_wc_json_response(
        false,
        'WooCommerce product was created, but the Quick Add status could not be updated.',
        [
            'product_id' =>
                $new_product_id
        ],
        500
    );
}


$update_stmt->bind_param(
    'ii',
    $new_product_id,
    $item_id
);


$update_success =
    $update_stmt->execute();


$update_stmt->close();


if (!$update_success) {

    quick_add_wc_json_response(
        false,
        'WooCommerce product was created, but the Quick Add status could not be updated.',
        [
            'product_id' =>
                $new_product_id
        ],
        500
    );
}


/* ============================================================
 * SUCCESS
 * ============================================================ */

quick_add_wc_json_response(
    true,
    'New WooCommerce product created successfully.',
    [
        'action' =>
            'product_created',

        'product_id' =>
            $new_product_id,

        'product_name' =>
            $product_name,

        'quantity' =>
            $quantity,

        'price' =>
            $formatted_price,

        'category_id' =>
            $category_id,

        'category_name' =>
            $category_name,

        'container_id' =>
            $container_id,

        'quick_add_id' =>
            $item_id
    ]
);
