<?php
require_once $argv[1] . '/wp-load.php';
if (!in_array(DB_HOST, ['localhost', '127.0.0.1', 'localhost:3306'], true)) throw new RuntimeException('Local test database required.');
require_once dirname(__DIR__) . '/dardini-product-batches.php';
Dardini_Batch_Integration::register();
$admins = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
wp_set_current_user((int) $admins[0]);
$request = new WP_REST_Request('POST', '/wc/v3/dardini-batches/orders');
$request->set_header('Content-Type', 'application/json');
$request->set_body(wp_json_encode(['product_id' => (int) $argv[2], 'batch_id' => (int) $argv[3], 'quantity' => 2, 'operation_id' => $argv[4],
    'order' => ['billing' => ['email' => 'concurrent-batch-test@example.invalid'], 'line_items' => [['product_id' => (int) $argv[2], 'quantity' => 2, 'subtotal' => '1.00', 'total' => '1.00']]]]));
$response = Dardini_Batch_API::order($request);
echo wp_json_encode(is_wp_error($response)
    ? ['status' => 'error', 'code' => $response->get_error_data()['status'], 'message' => $response->get_error_message()]
    : ['status' => 'ok', 'id' => $response->get_data()['id']]);
