<?php
/** Exercise the real endpoint with isolated authentication and WooCommerce doubles. */
$source = file_get_contents(__DIR__ . '/../api/manual-sale.php');
$source = preg_replace('/^require_once .*;$/m', '', $source);
$temporary = sys_get_temp_dir() . '/manual-sale-api-' . bin2hex(random_bytes(8));
mkdir($temporary);
try {
    foreach (['unauthenticated', 'search', 'csrf', 'operation', 'create', 'changed', 'validation', 'stock', 'allocation', 'conflict', 'uncertain'] as $scenario) {
        $setup = <<<'SETUP'
<?php
class WCAdminApiException extends RuntimeException {}
function requireLogin() { if (SCENARIO === 'unauthenticated') {echo 'login-required'; exit;} }
function verify_sale_admin_csrf() { if (SCENARIO === 'csrf') throw new InvalidArgumentException('Invalid CSRF'); }
function wc_admin_api_request($endpoint, $method, $data) {
    if (SCENARIO === 'stock') throw new WCAdminApiException('WooCommerce API error (409): Insufficient available stock for Test stone.', 409);
    if (SCENARIO === 'allocation') throw new WCAdminApiException('WooCommerce API error (409): Insufficient combined stock. Refresh availability and reduce the quantity.', 409);
    if (SCENARIO === 'conflict') throw new WCAdminApiException('Operation already used with a different payload.', 409);
    if (SCENARIO === 'validation') throw new WCAdminApiException('Invalid quantity', 400);
    if (SCENARIO === 'uncertain') throw new WCAdminApiException('Connection lost');
    if ($method === 'GET') return ['manual_sales' => true, 'products' => [], 'currency' => 'USD'];
    return ['manual_sale' => true, 'id' => 99, 'total' => '12.50', 'currency' => 'USD'];
}
$_SERVER['REQUEST_METHOD'] = SCENARIO === 'search' ? 'GET' : 'POST';
$_GET = ['search' => 'stone'];
$_POST = ['sale' => json_encode(['operation_id' => 'test', 'paid' => false])];
$_SESSION = ['manual_sale_operations' => ['test' => SCENARIO === 'changed' ? 'different' : '']];
if (SCENARIO === 'operation') $_SESSION = [];
SETUP;
        file_put_contents($temporary . '/scenario.php', str_replace('SCENARIO', var_export($scenario, true), $setup) . substr($source, 5));
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($temporary . '/scenario.php'), $output, $code);
        $response = implode("\n", $output);
        $output = [];
        if ($code !== 0) throw new RuntimeException('Endpoint fixture failed: ' . $scenario);
        if ($scenario === 'unauthenticated') {
            if ($response !== 'login-required') throw new RuntimeException('Unauthenticated access allowed.');
            continue;
        }
        $data = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
        $expected = in_array($scenario, ['search', 'create'], true);
        if ($data['success'] !== $expected) throw new RuntimeException('Unexpected result: ' . $scenario);
        if (in_array($scenario, ['stock', 'allocation'], true) && $data['message'] !== 'inventory not available to do this sale') throw new RuntimeException('Stock rejection must display the requested message.');
        if ($scenario === 'conflict' && $data['message'] !== 'Operation already used with a different payload.') throw new RuntimeException('Other conflicts must preserve their messages.');
        if ($scenario === 'uncertain' && $data['retry'] !== true) throw new RuntimeException('Uncertain result must permit retry.');
        if ($scenario === 'validation' && $data['retry'] !== false) throw new RuntimeException('Validation must allow correction.');
    }
    echo "Manual sale API authentication, CSRF, operations, validation and retry tests passed.\n";
} finally {
    unlink($temporary . '/scenario.php');
    rmdir($temporary);
}
