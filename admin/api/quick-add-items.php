<?php
/**
 * /admin/api/quick-add-items.php
 *
 * Quick Add Items API
 *
 * This API manages:
 *
 *     dd_quick_add_items
 *
 * It does NOT create or update WooCommerce products.
 *
 * Supported actions:
 *
 * GET:
 *     ?action=list&status=pending
 *     ?action=list&status=added
 *
 * POST:
 *     action=save
 *     action=update
 *     action=delete
 *
 * Status:
 *
 *     pending = waiting to be added to WooCommerce
 *     added   = successfully added to WooCommerce
 */

require_once dirname(__DIR__) . '/auth.php';

requireLogin();

require_once dirname(__DIR__) . '/wc_admin_config.php';
require_once dirname(__DIR__) . '/includes/product-batches.php';

header('Content-Type: application/json; charset=utf-8');


/* ============================================================
 * JSON RESPONSE
 * ============================================================ */

function quick_add_json_response(
    $success,
    $message = '',
    $data = [],
    $status = 200
) {

    http_response_code($status);

    echo json_encode(
        [
            'success' => $success,
            'message' => $message,
            'data'    => $data
        ],
        JSON_UNESCAPED_UNICODE
    );

    exit;
}


/* ============================================================
 * DATABASE CHECK
 * ============================================================ */

if (
    !isset($conn) ||
    !($conn instanceof mysqli)
) {

    quick_add_json_response(
        false,
        'Database connection is not available.',
        [],
        500
    );
}


/* ============================================================
 * CURRENT ADMIN
 * ============================================================ */

$added_by = trim(
    (string) (
        $_SESSION['admin_name'] ?? ''
    )
);

if ($added_by === '') {

    $added_by = 'Admin';

}


/* ============================================================
 * TABLE
 * ============================================================ */

$table = 'dd_quick_add_items';


/* ============================================================
 * REQUEST METHOD
 * ============================================================ */

$method = strtoupper(
    $_SERVER['REQUEST_METHOD'] ?? 'GET'
);


/* ============================================================
 * READ ACTION
 * ============================================================ */

$action = '';


if (
    isset($_GET['action'])
) {

    $action =
        trim(
            (string) $_GET['action']
        );

}


/* ============================================================
 * READ POST DATA
 * ============================================================ */

$input = [];


if ($method === 'POST') {

    /*
     * First try JSON.
     */

    $raw_input =
        file_get_contents(
            'php://input'
        );


    if (
        is_string($raw_input) &&
        trim($raw_input) !== ''
    ) {

        $decoded =
            json_decode(
                $raw_input,
                true
            );


        if (
            is_array($decoded)
        ) {

            $input =
                $decoded;

        }

    }


    /*
     * If JSON was not available,
     * use normal POST variables.
     */

    if (
        empty($input) &&
        !empty($_POST)
    ) {

        $input =
            $_POST;

    }


    /*
     * POST action takes priority.
     */

    if (
        isset($input['action'])
    ) {

        $action =
            trim(
                (string) $input['action']
            );

    }

}


if ($method === 'POST' && !quick_add_csrf_valid($input)) {
    quick_add_json_response(false, 'Your session expired. Reload Quick Add and retry.', [], 403);
}

$action =
    strtolower(
        $action
    );


/* ============================================================
 * DEBUG-SAFE ACTION VALIDATION
 * ============================================================ */

$allowed_actions = [
    'list',
    'save',
    'update',
    'delete'
];


if (
    $action === ''
) {

    quick_add_json_response(
        false,
        'Invalid or missing action.',
        [
            'allowed_actions' =>
                $allowed_actions
        ],
        400
    );

}


if (
    !in_array(
        $action,
        $allowed_actions,
        true
    )
) {

    quick_add_json_response(
        false,
        'Invalid Quick Add API action.',
        [
            'action_received' =>
                $action,

            'allowed_actions' =>
                $allowed_actions
        ],
        400
    );

}


/* ============================================================
 * LIST
 *
 * Supports:
 *
 * ?action=list&status=pending
 * ?action=list&status=added
 *
 * If status is not supplied, pending is used.
 * ============================================================ */

if (
    $action === 'list'
) {

    try {

        $requested_status =
            isset($_GET['status'])
                ? strtolower(
                    trim(
                        (string) $_GET['status']
                    )
                )
                : 'pending';


        if (
            !in_array(
                $requested_status,
                ['pending', 'added', 'deleted'],
                true
            )
        ) {

            $requested_status = 'pending';

        }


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
                edited_by,
                edited_at,
                status,
                added_at,
                deleted_by,
                deleted_at,
                woocommerce_product_id,
                batch_mode,
                batch_id,
                created_at,
                updated_at
            FROM {$table}
            WHERE status = ?
            ORDER BY
                " . (
                    $requested_status === 'added'
                        ? "added_at DESC, id DESC"
                        : ($requested_status === 'deleted'
                            ? "deleted_at DESC, id DESC"
                            : "created_at DESC, id DESC")
                ) . "
        ";


        $stmt =
            $conn->prepare(
                $sql
            );


        if (
            !$stmt
        ) {

            throw new Exception(
                'Database prepare failed: ' .
                $conn->error
            );

        }


        $stmt->bind_param(
            's',
            $requested_status
        );


        if (
            !$stmt->execute()
        ) {

            throw new Exception(
                'Database query failed: ' .
                $stmt->error
            );

        }


        $result =
            $stmt->get_result();


        $items = [];


        while (
            $row =
                $result->fetch_assoc()
        ) {

            $items[] = [

                'id' =>
                    (int) $row['id'],

                'batch_mode' => !empty($row['batch_mode']),
                'batch_id' => !empty($row['batch_id']) ? (int) $row['batch_id'] : null,
                'product_id' =>
                    !empty(
                        $row['product_id']
                    )
                        ? (int) $row['product_id']
                        : null,

                'product_name' =>
                    $row['product_name'],

                'category_id' =>
                    !empty(
                        $row['category_id']
                    )
                        ? (int) $row['category_id']
                        : null,

                'category_name' =>
                    $row['category_name'] ?? '',

                'container_id' =>
                    $row['container_id'] ?? '',

                'price' =>
                    number_format(
                        (float) $row['price'],
                        2,
                        '.',
                        ''
                    ),

                'quantity' =>
                    max(
                        1,
                        (int) $row['quantity']
                    ),

                'added_date' =>
                    $row['added_date'],

                'added_by' =>
                    $row['added_by'],

                'edited_by' =>
                    $row['edited_by'] ?? null,

                'edited_at' =>
                    $row['edited_at'] ?? null,

                'status' =>
                    $row['status'],

                'added_at' =>
                    $row['added_at'] ?? null,

                'deleted_by' =>
                    $row['deleted_by'] ?? null,

                'deleted_at' =>
                    $row['deleted_at'] ?? null,

                'woocommerce_product_id' =>
                    !empty(
                        $row['woocommerce_product_id']
                    )
                        ? (int) $row['woocommerce_product_id']
                        : null,

                'created_at' =>
                    $row['created_at'],

                'updated_at' =>
                    $row['updated_at']

            ];

        }


        $stmt->close();


        quick_add_json_response(
            true,
            ucfirst(
                $requested_status
            ) .
            ' Quick Add items loaded successfully.',
            [
                'items' =>
                    $items,

                'count' =>
                    count($items),

                'status' =>
                    $requested_status
            ]
        );


    } catch (
        Throwable $e
    ) {
        if (function_exists('admin_report_exception')) admin_report_exception($e);

        quick_add_json_response(
            false,
            $e->getMessage(),
            [],
            $e instanceof InvalidArgumentException ? 400 : ($e instanceof RuntimeException && !($e instanceof mysqli_sql_exception) ? 409 : 500)
        );

    }

}


/* ============================================================
 * SAVE
 *
 * New records automatically receive:
 *
 *     status = pending
 *
 * because the database column has DEFAULT 'pending'.
 * ============================================================ */

if (
    $action === 'save'
) {

    try {

        $product_id =
            isset(
                $input['product_id']
            )
                ? (int) $input['product_id']
                : 0;


        $product_name =
            trim(
                (string) (
                    $input['product_name']
                    ?? ''
                )
            );


        $category_id =
            isset(
                $input['category_id']
            ) &&
            $input['category_id'] !== ''
                ? (int) $input['category_id']
                : 0;


        $category_name =
            trim(
                (string) (
                    $input['category_name']
                    ?? ''
                )
            );


        $container_id =
            trim(
                (string) (
                    $input['container_id']
                    ?? ''
                )
            );


        $price_raw =
            trim(
                (string) (
                    $input['price']
                    ?? ''
                )
            );


        $quantity =
            isset(
                $input['quantity']
            )
                ? (int) $input['quantity']
                : 1;


        $added_date =
            trim(
                (string) (
                    $input['added_date']
                    ?? ''
                )
            );


        /* ----------------------------------------------------
         * Validation
         * ---------------------------------------------------- */

        if (
            $product_name === ''
        ) {

            quick_add_json_response(
                false,
                'Product name is required.',
                [],
                400
            );

        }


        if (
            $category_id <= 0
        ) {

            quick_add_json_response(
                false,
                'Category is required.',
                [],
                400
            );

        }


        /*
         * Quantity MUST be at least 1.
         */

        if (
            $quantity < 1
        ) {

            $quantity = 1;

        }


        /*
         * Blank price becomes 0.00.
         */

        if (
            $price_raw === ''
        ) {

            $price = 0.00;

        } elseif (
            !is_numeric(
                $price_raw
            )
        ) {

            quick_add_json_response(
                false,
                'Price must be a valid number.',
                [],
                400
            );

        } else {

            $price =
                (float) $price_raw;


            if (
                $price < 0
            ) {

                $price = 0.00;

            }

        }


        /*
         * Date.
         */

        if (
            $added_date === ''
        ) {

            $added_date =
                date('Y-m-d');

        }


        $date_object =
            DateTime::createFromFormat(
                'Y-m-d',
                $added_date
            );


        $date_errors =
            DateTime::getLastErrors();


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


        /*
         * If category name was not supplied,
         * get it from WooCommerce.
         */

        if (
            $category_name === '' &&
            $category_id > 0
        ) {

            try {

                $category_response =
                    wc_admin_api_request(
                        'products/categories/' .
                        $category_id,
                        'GET'
                    );


                if (
                    is_array(
                        $category_response
                    ) &&
                    isset(
                        $category_response['name']
                    )
                ) {

                    $category_name =
                        (string)
                        $category_response['name'];

                }

            } catch (
                Throwable $category_error
            ) {
                if (function_exists('admin_report_exception')) admin_report_exception($category_error);

                /*
                 * Do not fail Quick Add save
                 * just because category name
                 * could not be retrieved.
                 */

                $category_name = '';

            }

        }


        /* ----------------------------------------------------
         * Insert
         * ---------------------------------------------------- */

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
                added_by,
                batch_mode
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
                ?,
                ?
            )
        ";


        $stmt =
            $conn->prepare(
                $sql
            );


        if (
            !$stmt
        ) {

            throw new Exception(
                'Database prepare failed: ' .
                $conn->error
            );

        }


        $batch_mode = quick_add_batch_validate($input);
        $stmt->bind_param(
            'isissdissi',
            $product_id,
            $product_name,
            $category_id,
            $category_name,
            $container_id,
            $price,
            $quantity,
            $added_date,
            $added_by,
            $batch_mode
        );


        if (
            !$stmt->execute()
        ) {

            throw new Exception(
                'Unable to save Quick Add item: ' .
                $stmt->error
            );

        }


        $new_id =
            (int) $stmt->insert_id;


        $stmt->close();


        quick_add_json_response(
            true,
            'Quick Add item saved as pending.',
            [
                'id' =>
                    $new_id,

                'product_id' =>
                    $product_id > 0
                        ? $product_id
                        : null,

                'product_name' =>
                    $product_name,

                'category_id' =>
                    $category_id,

                'category_name' =>
                    $category_name,

                'container_id' =>
                    $container_id,

                'price' =>
                    number_format(
                        $price,
                        2,
                        '.',
                        ''
                    ),

                'quantity' =>
                    $quantity,

                'added_date' =>
                    $added_date,

                'added_by' =>
                    $added_by,

                'status' =>
                    'pending'
            ]
        );


    } catch (
        Throwable $e
    ) {
        if (function_exists('admin_report_exception')) admin_report_exception($e);

        quick_add_json_response(
            false,
            $e->getMessage(),
            [],
            $e instanceof InvalidArgumentException ? 400 : ($e instanceof RuntimeException && !($e instanceof mysqli_sql_exception) ? 409 : 500)
        );

    }

}


/* ============================================================
 * UPDATE
 *
 * IMPORTANT:
 * Only pending records can be edited.
 * ============================================================ */

if (
    $action === 'update'
) {

    try {

        $id =
            isset(
                $input['id']
            )
                ? (int) $input['id']
                : 0;


        if (
            $id <= 0
        ) {

            quick_add_json_response(
                false,
                'Invalid Quick Add item ID.',
                [],
                400
            );

        }


        /* ----------------------------------------------------
         * Confirm record exists AND is still pending.
         * ---------------------------------------------------- */

        $check_sql = "
            SELECT
                id,
                added_by,
                status
            FROM {$table}
            WHERE id = ?
              AND status = 'pending'
            LIMIT 1
        ";


        $check_stmt =
            $conn->prepare(
                $check_sql
            );


        if (
            !$check_stmt
        ) {

            throw new Exception(
                'Database prepare failed: ' .
                $conn->error
            );

        }


        $check_stmt->bind_param(
            'i',
            $id
        );


        $check_stmt->execute();


        $check_result =
            $check_stmt->get_result();


        $existing =
            $check_result->fetch_assoc();


        $check_stmt->close();


        if (
            !$existing
        ) {

            quick_add_json_response(
                false,
                'Pending Quick Add item was not found or has already been added to WooCommerce.',
                [],
                404
            );

        }


        $product_id =
            isset(
                $input['product_id']
            )
                ? (int) $input['product_id']
                : 0;


        $product_name =
            trim(
                (string) (
                    $input['product_name']
                    ?? ''
                )
            );


        $category_id =
            isset(
                $input['category_id']
            ) &&
            $input['category_id'] !== ''
                ? (int) $input['category_id']
                : 0;


        $category_name =
            trim(
                (string) (
                    $input['category_name']
                    ?? ''
                )
            );


        $container_id =
            trim(
                (string) (
                    $input['container_id']
                    ?? ''
                )
            );


        $price_raw =
            trim(
                (string) (
                    $input['price']
                    ?? ''
                )
            );


        $quantity =
            isset(
                $input['quantity']
            )
                ? (int) $input['quantity']
                : 1;


        $added_date =
            trim(
                (string) (
                    $input['added_date']
                    ?? ''
                )
            );


        /* ----------------------------------------------------
         * Validation
         * ---------------------------------------------------- */

        if (
            $product_name === ''
        ) {

            quick_add_json_response(
                false,
                'Product name is required.',
                [],
                400
            );

        }


        if (
            $category_id <= 0
        ) {

            quick_add_json_response(
                false,
                'Category is required.',
                [],
                400
            );

        }


        /*
         * Quantity MUST be at least 1.
         */

        if (
            $quantity < 1
        ) {

            $quantity = 1;

        }


        /*
         * Blank price becomes 0.00.
         */

        if (
            $price_raw === ''
        ) {

            $price = 0.00;

        } elseif (
            !is_numeric(
                $price_raw
            )
        ) {

            quick_add_json_response(
                false,
                'Price must be a valid number.',
                [],
                400
            );

        } else {

            $price =
                (float) $price_raw;


            if (
                $price < 0
            ) {

                $price = 0.00;

            }

        }


        if (
            $added_date === ''
        ) {

            $added_date =
                date('Y-m-d');

        }


        /*
         * If category name is missing,
         * retrieve it from WooCommerce.
         */

        if (
            $category_name === '' &&
            $category_id > 0
        ) {

            try {

                $category_response =
                    wc_admin_api_request(
                        'products/categories/' .
                        $category_id,
                        'GET'
                    );


                if (
                    is_array(
                        $category_response
                    ) &&
                    isset(
                        $category_response['name']
                    )
                ) {

                    $category_name =
                        (string)
                        $category_response['name'];

                }

            } catch (
                Throwable $category_error
            ) {
                if (function_exists('admin_report_exception')) admin_report_exception($category_error);

                $category_name = '';

            }

        }


        /* ----------------------------------------------------
         * Update ONLY pending records.
         * ---------------------------------------------------- */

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
                added_date = ?,
                edited_by = ?,
                edited_at = NOW(),
                batch_mode = ?
            WHERE id = ?
              AND status = 'pending'
              AND publish_operation_id IS NULL
            LIMIT 1
        ";


        $stmt =
            $conn->prepare(
                $sql
            );


        if (
            !$stmt
        ) {

            throw new Exception(
                'Database prepare failed: ' .
                $conn->error
            );

        }


        quick_add_assert_batch_editable($conn, $id);
        $batch_mode = quick_add_batch_validate($input);
        $stmt->bind_param(
            'isissdissii',
            $product_id,
            $product_name,
            $category_id,
            $category_name,
            $container_id,
            $price,
            $quantity,
            $added_date,
            $added_by,
            $batch_mode,
            $id
        );


        if (
            !$stmt->execute()
        ) {

            throw new Exception(
                'Unable to update Quick Add item: ' .
                $stmt->error
            );

        }


        $affected_rows =
            $stmt->affected_rows;


        $stmt->close();


        if (
            $affected_rows === 0
        ) {

            quick_add_json_response(
                false,
                'The Quick Add item could not be updated because it is no longer pending.',
                [],
                409
            );

        }


        quick_add_json_response(
            true,
            'Quick Add item updated successfully.',
            [
                'id' =>
                    $id
            ]
        );


    } catch (
        Throwable $e
    ) {
        if (function_exists('admin_report_exception')) admin_report_exception($e);

        quick_add_json_response(
            false,
            $e->getMessage(),
            [],
            $e instanceof InvalidArgumentException ? 400 : ($e instanceof RuntimeException && !($e instanceof mysqli_sql_exception) ? 409 : 500)
        );

    }

}


/* ============================================================
 * DELETE
 *
 * IMPORTANT:
 * This is a SOFT DELETE.
 * The record is retained for audit/history and its status becomes
 * "deleted". It is never physically removed from the table.
 * ============================================================ */

if (
    $action === 'delete'
) {

    try {

        $id =
            isset($input['id'])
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


        quick_add_assert_batch_editable($conn, $id);

        /* ----------------------------------------------------
         * Confirm record exists AND is still pending.
         * ---------------------------------------------------- */

        $check_sql = "
            SELECT id, status
            FROM {$table}
            WHERE id = ?
              AND status = 'pending'
            LIMIT 1
        ";

        $check_stmt =
            $conn->prepare($check_sql);

        if (!$check_stmt) {
            throw new Exception(
                'Database prepare failed: ' . $conn->error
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
                'Pending Quick Add item was not found or is no longer pending.',
                [],
                404
            );

        }


        /* ----------------------------------------------------
         * Soft delete.
         * Keep the complete record for Deleted Items history.
         * ---------------------------------------------------- */

        $delete_sql = "
            UPDATE {$table}
            SET
                status = 'deleted',
                deleted_by = ?,
                deleted_at = NOW()
            WHERE id = ?
              AND status = 'pending'
              AND publish_operation_id IS NULL
            LIMIT 1
        ";

        $delete_stmt =
            $conn->prepare($delete_sql);

        if (!$delete_stmt) {
            throw new Exception(
                'Database prepare failed: ' . $conn->error
            );
        }

        $delete_stmt->bind_param(
            'si',
            $added_by,
            $id
        );

        if (!$delete_stmt->execute()) {
            throw new Exception(
                'Unable to delete Quick Add item: ' .
                $delete_stmt->error
            );
        }

        $affected_rows =
            $delete_stmt->affected_rows;

        $delete_stmt->close();

        if ($affected_rows === 0) {
            quick_add_json_response(
                false,
                'The Quick Add item could not be deleted because it is no longer pending.',
                [],
                409
            );
        }

        quick_add_json_response(
            true,
            'Quick Add item moved to Deleted Items successfully.',
            [
                'id' => $id,
                'deleted_by' => $added_by
            ]
        );

    } catch (Throwable $e) {
        if (function_exists('admin_report_exception')) admin_report_exception($e);

        quick_add_json_response(
            false,
            $e->getMessage(),
            [],
            $e instanceof InvalidArgumentException ? 400 : ($e instanceof RuntimeException && !($e instanceof mysqli_sql_exception) ? 409 : 500)
        );

    }

}


/* ============================================================
 * FALLBACK
 * ============================================================ */

quick_add_json_response(
    false,
    'Invalid or missing action.',
    [
        'allowed_actions' =>
            $allowed_actions
    ],
    400
);

?>
