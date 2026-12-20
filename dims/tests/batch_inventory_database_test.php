<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../woocommerce_sync.php';
if (!in_array(DB_HOST, ['localhost', '127.0.0.1'], true)) throw new RuntimeException('Local DIMS database required.');
function expectBatchDatabase($condition, $message) { if (!$condition) throw new RuntimeException($message); }
function expectBatchBlocked($sql) {
    global $conn;
    try { $conn->query($sql); throw new RuntimeException('Batch mutation was accepted: ' . $sql); }
    catch (mysqli_sql_exception $error) { if ($error->getSqlState() !== '45000') throw $error; }
}
$category = $conn->query('SELECT id FROM categories WHERE is_active=1 ORDER BY id LIMIT 1')->fetch_assoc();
if (!$category) throw new RuntimeException('An active local category is required.');
$router = tempnam(sys_get_temp_dir(), 'dardini-batch-router-');
file_put_contents($router, '<?php header("Content-Type: application/json"); echo json_encode(["id"=>999,"meta_data"=>[["key"=>"_dardini_batch_managed","value"=>"yes"]]]);');
$socket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
if (!$socket) throw new RuntimeException($errorMessage);
$address = stream_socket_get_name($socket, false);
fclose($socket);
$process = proc_open([PHP_BINARY, '-S', $address, $router], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
putenv('WC_STORE_URL=http://' . $address);
putenv('WC_CONSUMER_KEY=test'); putenv('WC_CONSUMER_SECRET=test');
$conn->begin_transaction();
try {
    $conn->query('SET @dims_woo_sync_suppress=1');
    $sku = 'BATCH-TEST-' . bin2hex(random_bytes(5));
    $statement = $conn->prepare('INSERT INTO stock (sku,product_name,stone_name,category_id,quantity,landed_cost,price,woocommerce_product_id) VALUES (?,?,?, ?,5,20,30,999)');
    $statement->execute([$sku, $sku, $sku, $category['id']]);
    $id = (int) $conn->insert_id;
    $conn->query("INSERT INTO sales(stock_id,quantity_sold) VALUES ($id,1)");
    $saleId = (int) $conn->insert_id;
    dimsCacheBatchOwnership($id, ['meta_data' => [['key' => '_dardini_batch_managed', 'value' => 'yes'], ['key' => '_dardini_batch_revision', 'value' => '8']]]);
    $conn->query('SET @dims_woo_sync_suppress=0');
    expectBatchBlocked("UPDATE stock SET quantity=6 WHERE id=$id");
    expectBatchBlocked("UPDATE stock SET is_sold=1 WHERE id=$id");
    expectBatchBlocked("DELETE FROM stock WHERE id=$id");
    expectBatchBlocked("INSERT INTO sales(stock_id,quantity_sold) VALUES ($id,1)");
    expectBatchBlocked("UPDATE sales SET quantity_sold=2 WHERE id=$saleId");
    expectBatchBlocked("DELETE FROM sales WHERE id=$saleId");
    $conn->query("UPDATE stock SET landed_cost=21,price=31 WHERE id=$id");
    try { dimsAssertLocalStockOwnership($id); throw new LogicException('Tracked local sales must be blocked.'); }
    catch (RuntimeException $expected) {}
    dimsCacheBatchOwnership($id, ['dardini_batches' => ['tracked' => true]]);
    $stock = $conn->query("SELECT *,1 AS quantity_sold FROM stock WHERE id=$id")->fetch_assoc();
    expectBatchDatabase((int) $stock['woo_batch_revision'] === 8, 'Ownership revisions cannot move backwards.');
    $conn->query('SET @dims_woo_sync_suppress=1');
    $conn->query("UPDATE stock SET quantity=8 WHERE id=$id");
    $conn->query('SET @dims_woo_sync_suppress=0');
    // Exercise a stale pre-batch queue payload against a mock WooCommerce product.
    $stock['woo_batch_managed'] = 0;
    for ($attempt = 0; $attempt < 20; $attempt++) {
        try { $payload = dimsWooStockPayload($stock, false); break; }
        catch (RuntimeException $error) { if ($attempt === 19) throw $error; usleep(20000); }
    }
    foreach (['regular_price', 'manage_stock', 'stock_quantity', 'stock_status'] as $field) expectBatchDatabase(!array_key_exists($field, $payload), 'DIMS must not send ' . $field . ' for batch-owned stock.');
    expectBatchDatabase(isset($payload['name'], $payload['description'], $payload['meta_data']), 'Descriptive fields should still synchronise.');
    echo "DIMS SQL ownership, bookkeeping, mirroring and queued-payload tests passed.\n";
} finally {
    $conn->query('SET @dims_woo_sync_suppress=0');
    $conn->rollback();
    proc_terminate($process); proc_close($process);
    unlink($router);
}
