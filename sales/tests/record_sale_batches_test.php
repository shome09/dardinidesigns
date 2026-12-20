<?php
if (!isset($argv[1])) {
    foreach (['fixed', 'standard', 'missing', 'offline', 'retry'] as $case) {
        $process = proc_open([PHP_BINARY, __FILE__, $case], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || trim($output) !== 'ok') throw new RuntimeException($case . ' failed: ' . $output . $errors);
    }
    echo "Sales fixed-price, standard-price, selection, outage and exhausted-stock retry tests passed.\n";
    exit;
}
require_once (getenv('DARDINI_SALES_TEST_ROOT') ?: dirname(__DIR__)) . '/includes/product-batches.php';
require_once (getenv('DARDINI_SALES_TEST_ROOT') ?: dirname(__DIR__)) . '/record-sale.php';
$case = $argv[1];
$_SESSION = ['record_sale_csrf' => 'test-csrf'];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['action' => 'record_sale', 'csrf_token' => 'test-csrf', 'quantity' => '2', 'batch_id' => $case === 'missing' ? '' : '9',
    'operation_id' => str_repeat('a', 32), 'price_source' => 'custom', 'custom_price' => '1.00', 'sale_rep' => 'Test',
    'first_name' => 'Batch', 'last_name' => 'Test', 'email' => 'batch@example.invalid', 'phone' => '123',
    'address_1' => 'Test street', 'city' => 'Test', 'state' => 'AZ', 'postcode' => '85260', 'country' => 'US'];
$state = ['tracked' => true, 'available' => $case !== 'offline', 'batches' => [
    ['id' => 9, 'kind' => $case === 'standard' ? 'standard' : 'fixed', 'unit_price' => '120.00', 'available' => $case === 'retry' ? 0 : 3],
]];
function wc_api_request($route, $method, $payload) {
    $GLOBALS['submitted'] = $payload;
    if ($route !== 'dardini-batches/orders' || $method !== 'POST') throw new LogicException('Wrong sale endpoint.');
    return ['id' => 123];
}
register_shutdown_function(static function () use ($case) {
    $flash = $_SESSION['record_sale_flash'][12] ?? [];
    if (in_array($case, ['missing', 'offline'], true)) {
        if (($flash['type'] ?? '') !== 'error' || isset($GLOBALS['submitted'])) throw new RuntimeException('Invalid sale reached WooCommerce.');
    } else {
        $payload = $GLOBALS['submitted'] ?? [];
        $total = $case === 'standard' ? '2.00' : '240.00';
        if (($flash['type'] ?? '') !== 'success' || ($payload['order']['line_items'][0]['total'] ?? '') !== $total
            || ($payload['operation_id'] ?? '') !== str_repeat('a', 32)) throw new RuntimeException('Wrong selling price or retry identifier.');
    }
    echo 'ok';
});
handle_record_sale(['id' => 12, 'stock_status' => $case === 'retry' ? 'outofstock' : 'instock'], [], $state);
