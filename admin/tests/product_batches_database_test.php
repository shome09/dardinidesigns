<?php
require_once __DIR__ . '/../includes/product-batches.php';
$environment = parse_ini_file(__DIR__ . '/../.env', false, INI_SCANNER_RAW);
if (($environment['ADMIN_ENV'] ?? '') !== 'local' || !in_array($environment['LOCAL_DB_HOST'], ['localhost', '127.0.0.1'], true)) throw new RuntimeException('Local database settings required.');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$connection = new mysqli($environment['LOCAL_DB_HOST'], $environment['LOCAL_DB_USER'], $environment['LOCAL_DB_PASS'], $environment['LOCAL_DB_NAME'], (int) $environment['LOCAL_DB_PORT']);
// A temporary table shadows the real pending list for this connection only.
$connection->query("CREATE TEMPORARY TABLE dd_quick_add_items (id int PRIMARY KEY, product_id int, batch_mode int, price decimal(12,2), quantity int, container_id varchar(255), added_date date, status varchar(20), publish_operation_id char(32), woocommerce_product_id int, batch_id int, added_at datetime) ENGINE=InnoDB");
$connection->query("INSERT INTO dd_quick_add_items (id,product_id,batch_mode,price,quantity,container_id,added_date,status) VALUES (1,12,1,120.50,3,'TEST','2026-12-03','pending')");
$receipts = [];
$attempts = 0;
function wc_admin_api_request($route, $method, $payload) {
    global $receipts, $attempts;
    if ($route !== 'dardini-batches/receipts' || $method !== 'POST') throw new RuntimeException('Wrong batch route.');
    $attempts++;
    $key = $payload['operation_id'];
    if (isset($receipts[$key]) && $receipts[$key]['payload'] !== $payload) throw new RuntimeException('Retry data changed.');
    $receipts[$key] = ['payload' => $payload, 'response' => ['product_id' => 12, 'batch_id' => 99]];
    if ($attempts === 1) throw new RuntimeException('Simulated lost response after remote commit.');
    return $receipts[$key]['response'];
}
$item = $connection->query('SELECT * FROM dd_quick_add_items WHERE id=1')->fetch_assoc();
try { quick_add_batch_publish($connection, $item); throw new LogicException('Expected lost response.'); }
catch (RuntimeException $expected) { if ($expected->getMessage() !== 'Simulated lost response after remote commit.') throw $expected; }
$pending = $connection->query('SELECT * FROM dd_quick_add_items WHERE id=1')->fetch_assoc();
if (!$pending['publish_operation_id'] || $pending['status'] !== 'pending') throw new RuntimeException('Unknown outcomes must retain the operation and pending status.');
try { quick_add_assert_batch_editable($connection, 1); throw new LogicException('Publication must prevent editing.'); }
catch (RuntimeException $expected) {}
quick_add_batch_publish($connection, $item);
$added = $connection->query('SELECT * FROM dd_quick_add_items WHERE id=1')->fetch_assoc();
if ($added['status'] !== 'added' || (int) $added['batch_id'] !== 99 || count($receipts) !== 1) throw new RuntimeException('Retry did not reconcile exactly one receipt.');
quick_add_batch_publish($connection, $item);
if ($attempts !== 2) throw new RuntimeException('Already added items must not send another receipt.');
echo "Admin publication, lost-response recovery and edit-lock tests passed.\n";
