<?php
/**
 * /admin/api/quick-add-items.php
 *
 * Quick Add Pending Items API
 *
 * IMPORTANT:
 * This file ONLY manages the temporary/pending Quick Add table:
 *
 *     dd_quick_add_items
 *
 * It does NOT create or update WooCommerce products.
 *
 * Supported actions:
 *
 *   GET:
 *       ?action=list
 *
 *   POST:
 *       action=save
 *       action=update
 *       action=delete
 *
 * WooCommerce interaction will be handled separately by:
 *
 *       add-to-woocommerce.php
 */

require_once dirname(__DIR__) . '/auth.php';
requireLogin();

require_once dirname(__DIR__) . '/config.php';

header('Content-Type: application/json; charset=utf-8');


// ------------------------------------------------------------
// Helper: JSON response
// ------------------------------------------------------------

function quick_add_json_response($success, $message = '', $data = [], $status = 200)
{
    http_response_code($status);

    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data'    => $data
    ]);

    exit;
}


// ------------------------------------------------------------
// Get current logged-in admin user
// ------------------------------------------------------------

$current_user = getCurrentUser();

if (!is_array($current_user)) {
    quick_add_json_response(
        false,
        'Unable to determine the currently logged-in user.',
        [],
        401
    );
}

$added_by = trim((string) ($current_user['username'] ?? ''));

if ($added_by === '') {
    quick_add_json_response(
        false,
        'Logged-in username could not be determined.',
        [],
        401
    );
}


// ------------------------------------------------------------
// Database table
// ------------------------------------------------------------

$table = 'dd_quick_add_items';


// ------------------------------------------------------------
// Request method / action
// ------------------------------------------------------------

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');


// GET action
$action = $_GET['action'] ?? '';


// POST JSON body
$input = [];

if ($method === 'POST') {

    $raw_input = file_get_contents('php://input');

    if (!empty($raw_input)) {

        $decoded = json_decode($raw_input, true);

        if (is_array($decoded)) {
            $input = $decoded;
        }
    }

    /*
     * Allow normal POST form data as well.
     */
    if (empty($input) && !empty($_POST)) {
        $input = $_POST;
    }

    if (!empty($input['action'])) {
        $action = $input['action'];
    }
}


$action = strtolower(trim((string) $action));


// ------------------------------------------------------------
// LIST PENDING ITEMS
// ------------------------------------------------------------

if ($action === 'list') {

    try {

        /*
         * Only pending records exist in this table.
         *
         * We display newest records first.
         */
        $sql = "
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
                created_at,
                updated_at
            FROM {$table}
            ORDER BY created_at DESC, id DESC
        ";

        $result = $conn->query($sql);

        if (!$result) {
            throw new Exception(
                'Database query failed: ' . $conn->error
            );
        }

        $items = [];

        while ($row = $result->fetch_assoc()) {

            $items[] = [
                'id'            => (int) $row['id'],
                'product_id'    => !empty($row['product_id'])
                    ? (int) $row['product_id']
                    : null,

                'product_name'  => $row['product_name'],

                'category_id'   => !empty($row['category_id'])
                    ? (int) $row['category_id']
                    : null,

                'category_name' => $row['category_name'] ?? '',

                'container_id'  => $row['container_id'] ?? '',

                'price'         => number_format(
                    (float) $row['price'],
                    2,
                    '.',
                    ''
                ),

                'quantity'      => (int) $row['quantity'],

                'added_date'    => $row['added_date'],

                'added_by'      => $row['added_by'],

                'created_at'    => $row['created_at'],

                'updated_at'    => $row['updated_at']
            ];
        }

        quick_add_json_response(
            true,
            'Pending Quick Add items loaded successfully.',
            [
                'items' => $items,
                'count' => count($items)
            ]
        );

    } catch (Throwable $e) {

        quick_add_json_response(
            false,
            $e->getMessage(),
            [],
            500
        );
    }
}


// ------------------------------------------------------------
// SAVE NEW PENDING ITEM
// ------------------------------------------------------------

if ($action === 'save') {

    try {

        /*
         * Read values.
         *
         * IMPORTANT:
         * added_by is NOT accepted from the browser.
         * It always comes from the authenticated session.
         */

        $product_id = isset($input['product_id'])
            ? (int) $input['product_id']
            : 0;

        $product_name = trim(
            (string) ($input['product_name'] ?? '')
        );

        $category_id = isset($input['category_id'])
            && $input['category_id'] !== ''
            ? (int) $input['category_id']
            : null;

        $category_name = trim(
            (string) ($input['category_name'] ?? '')
        );

        $container_id = trim(
            (string) ($input['container_id'] ?? '')
        );

        $price_raw = trim(
            (string) ($input['price'] ?? '')
        );

        $quantity = isset($input['quantity'])
            ? (int) $input['quantity']
            : 1;

        $added_date = trim(
            (string) ($input['added_date'] ?? '')
        );


        // ----------------------------------------------------
        // Validation
        // ----------------------------------------------------

        if ($product_name === '') {

            quick_add_json_response(
                false,
                'Product name is required.',
                [],
                400
            );
        }


        /*
         * Quantity is allowed to be ZERO.
         */
        if ($quantity < 0) {
            $quantity = 0;
        }


        /*
         * Blank price becomes 0.00.
         */
        if ($price_raw === '') {

            $price = 0.00;

        } else {

            if (!is_numeric($price_raw)) {

                quick_add_json_response(
                    false,
                    'Price must be a valid number.',
                    [],
                    400
                );
            }

            $price = (float) $price_raw;

            if ($price < 0) {
                $price = 0.00;
            }
        }


        /*
         * If no date was supplied, use today.
         */
        if ($added_date === '') {

            $added_date = date('Y-m-d');

        } else {

            $date_object = DateTime::createFromFormat(
                'Y-m-d',
                $added_date
            );

            $date_errors = DateTime::getLastErrors();

            if (
                !$date_object ||
                (
                    is_array($date_errors) &&
                    (
                        $date_errors['warning_count'] > 0 ||
                        $date_errors['error_count'] > 0
                    )
                )
            ) {

                quick_add_json_response(
                    false,
                    'Invalid added date.',
                    [],
                    400
                );
            }
        }


        // ----------------------------------------------------
        // Insert pending record
        // ----------------------------------------------------

        $sql = "
            INSERT INTO {$table}
            (
                product_id,
                product_name,
                category_id,
                category_name,
                container_id,
                price,
                quantity,
                added_date,
                added_by
            )
            VALUES
            (
                NULLIF(?, 0),
                ?,
                NULLIF(?, 0),
                ?,
                ?,
                ?,
                ?,
                ?,
                ?
            )
        ";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception(
                'Database prepare failed: ' . $conn->error
            );
        }


        /*
         * product_id       i
         * product_name     s
         * category_id      i
         * category_name    s
         * container_id     s
         * price            d
         * quantity         i
         * added_date       s
         * added_by         s
         */

        $stmt->bind_param(
            'isissdiss',
            $product_id,
            $product_name,
            $category_id,
            $category_name,
            $container_id,
            $price,
            $quantity,
            $added_date,
            $added_by
        );


        if (!$stmt->execute()) {

            throw new Exception(
                'Unable to save Quick Add item: ' .
                $stmt->error
            );
        }


        $new_id = (int) $stmt->insert_id;

        $stmt->close();


        quick_add_json_response(
            true,
            'Quick Add item saved as pending.',
            [
                'id'            => $new_id,
                'product_id'    => $product_id > 0
                    ? $product_id
                    : null,
                'product_name'  => $product_name,
                'category_id'   => $category_id,
                'category_name' => $category_name,
                'container_id'  => $container_id,
                'price'         => number_format(
                    $price,
                    2,
                    '.',
                    ''
                ),
                'quantity'      => $quantity,
                'added_date'    => $added_date,
                'added_by'      => $added_by
            ]
        );

    } catch (Throwable $e) {

        quick_add_json_response(
            false,
            $e->getMessage(),
            [],
            500
        );
    }
}


// ------------------------------------------------------------
// UPDATE PENDING ITEM
// ------------------------------------------------------------

if ($action === 'update') {

    try {

        $id = isset($input['id'])
            ? (int) $input['id']
            : 0;


        if ($id <= 0) {

            quick_add_json_response(
                false,
                'Invalid Quick Add item ID.',
                [],
                400
            );
        }


        /*
         * First check that the pending item exists.
         */
        $check_sql = "
            SELECT
                id,
                added_by
            FROM {$table}
            WHERE id = ?
            LIMIT 1
        ";

        $check_stmt = $conn->prepare($check_sql);

        if (!$check_stmt) {
            throw new Exception(
                'Database prepare failed: ' .
                $conn->error
            );
        }

        $check_stmt->bind_param('i', $id);
        $check_stmt->execute();

        $check_result = $check_stmt->get_result();
        $existing = $check_result->fetch_assoc();

        $check_stmt->close();


        if (!$existing) {

            quick_add_json_response(
                false,
                'Pending Quick Add item was not found.',
                [],
                404
            );
        }


        /*
         * IMPORTANT:
         *
         * We deliberately do NOT allow the browser to change
         * added_by.
         *
         * The original creator remains stored in the database.
         */


        $product_id = isset($input['product_id'])
            ? (int) $input['product_id']
            : 0;

        $product_name = trim(
            (string) ($input['product_name'] ?? '')
        );

        $category_id = isset($input['category_id'])
            && $input['category_id'] !== ''
            ? (int) $input['category_id']
            : null;

        $category_name = trim(
            (string) ($input['category_name'] ?? '')
        );

        $container_id = trim(
            (string) ($input['container_id'] ?? '')
        );

        $price_raw = trim(
            (string) ($input['price'] ?? '')
        );

        $quantity = isset($input['quantity'])
            ? (int) $input['quantity']
            : 1;

        $added_date = trim(
            (string) ($input['added_date'] ?? '')
        );


        // ----------------------------------------------------
        // Validation
        // ----------------------------------------------------

        if ($product_name === '') {

            quick_add_json_response(
                false,
                'Product name is required.',
                [],
                400
            );
        }


        if ($quantity < 0) {
            $quantity = 0;
        }


        if ($price_raw === '') {

            $price = 0.00;

        } else {

            if (!is_numeric($price_raw)) {

                quick_add_json_response(
                    false,
                    'Price must be a valid number.',
                    [],
                    400
                );
            }

            $price = (float) $price_raw;

            if ($price < 0) {
                $price = 0.00;
            }
        }


        if ($added_date === '') {

            $added_date = date('Y-m-d');

        } else {

            $date_object = DateTime::createFromFormat(
                'Y-m-d',
                $added_date
            );

            $date_errors = DateTime::getLastErrors();

            if (
                !$date_object ||
                (
                    is_array($date_errors) &&
                    (
                        $date_errors['warning_count'] > 0 ||
                        $date_errors['error_count'] > 0
                    )
                )
            ) {

                quick_add_json_response(
                    false,
                    'Invalid added date.',
                    [],
                    400
                );
            }
        }


        // ----------------------------------------------------
        // Update
        // ----------------------------------------------------

        $sql = "
            UPDATE {$table}
            SET
                product_id = NULLIF(?, 0),
                product_name = ?,
                category_id = NULLIF(?, 0),
                category_name = ?,
                container_id = ?,
                price = ?,
                quantity = ?,
                added_date = ?
            WHERE id = ?
            LIMIT 1
        ";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception(
                'Database prepare failed: ' .
                $conn->error
            );
        }


        $stmt->bind_param(
            'isissdisi',
            $product_id,
            $product_name,
            $category_id,
            $category_name,
            $container_id,
            $price,
            $quantity,
            $added_date,
            $id
        );


        if (!$stmt->execute()) {

            throw new Exception(
                'Unable to update Quick Add item: ' .
                $stmt->error
            );
        }


        $stmt->close();


        quick_add_json_response(
            true,
            'Quick Add item updated successfully.',
            [
                'id' => $id
            ]
        );

    } catch (Throwable $e) {

        quick_add_json_response(
            false,
            $e->getMessage(),
            [],
            500
        );
    }
}


// ------------------------------------------------------------
// DELETE PENDING ITEM
// ------------------------------------------------------------

if ($action === 'delete') {

    try {

        $id = isset($input['id'])
            ? (int) $input['id']
            : 0;


        if ($id <= 0) {

            quick_add_json_response(
                false,
                'Invalid Quick Add item ID.',
                [],
                400
            );
        }


        /*
         * Make sure the item exists before deleting.
         */
        $check_sql = "
            SELECT id
            FROM {$table}
            WHERE id = ?
            LIMIT 1
        ";

        $check_stmt = $conn->prepare($check_sql);

        if (!$check_stmt) {
            throw new Exception(
                'Database prepare failed: ' .
                $conn->error
            );
        }

        $check_stmt->bind_param('i', $id);
        $check_stmt->execute();

        $check_result = $check_stmt->get_result();
        $exists = $check_result->fetch_assoc();

        $check_stmt->close();


        if (!$exists) {

            quick_add_json_response(
                false,
                'Pending Quick Add item was not found.',
                [],
                404
            );
        }


        // ----------------------------------------------------
        // Delete
        // ----------------------------------------------------

        $delete_sql = "
            DELETE FROM {$table}
            WHERE id = ?
            LIMIT 1
        ";

        $delete_stmt = $conn->prepare($delete_sql);

        if (!$delete_stmt) {
            throw new Exception(
                'Database prepare failed: ' .
                $conn->error
            );
        }

        $delete_stmt->bind_param('i', $id);


        if (!$delete_stmt->execute()) {

            throw new Exception(
                'Unable to delete Quick Add item: ' .
                $delete_stmt->error
            );
        }


        $delete_stmt->close();


        quick_add_json_response(
            true,
            'Quick Add item deleted successfully.',
            [
                'id' => $id
            ]
        );

    } catch (Throwable $e) {

        quick_add_json_response(
            false,
            $e->getMessage(),
            [],
            500
        );
    }
}


// ------------------------------------------------------------
// Unknown action
// ------------------------------------------------------------

quick_add_json_response(
    false,
    'Invalid Quick Add API action.',
    [
        'allowed_actions' => [
            'list',
            'save',
            'update',
            'delete'
        ]
    ],
    400
);
