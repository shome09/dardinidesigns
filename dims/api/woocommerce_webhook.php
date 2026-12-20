<?php

$rawBody = file_get_contents('php://input');

// WooCommerce sends this unsigned, non-mutating ping when a webhook is first
// activated. It must receive HTTP 200 before regular signed deliveries begin.
if (
    ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' &&
    preg_match('/^webhook_id=\d+$/', trim($rawBody)) === 1
) {
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'ping' => true]);
    exit;
}

$headers = function_exists('getallheaders') ? getallheaders() : [];
$headers = is_array($headers) ? array_change_key_case($headers, CASE_LOWER) : [];
if (empty($headers['x-wc-webhook-signature']) && !empty($_SERVER['HTTP_X_WC_WEBHOOK_SIGNATURE'])) {
    $headers['x-wc-webhook-signature'] = $_SERVER['HTTP_X_WC_WEBHOOK_SIGNATURE'];
}
if (empty($headers['x-wc-webhook-delivery-id']) && !empty($_SERVER['HTTP_X_WC_WEBHOOK_DELIVERY_ID'])) {
    $headers['x-wc-webhook-delivery-id'] = $_SERVER['HTTP_X_WC_WEBHOOK_DELIVERY_ID'];
}
if (empty($headers['x-wc-webhook-topic']) && !empty($_SERVER['HTTP_X_WC_WEBHOOK_TOPIC'])) {
    $headers['x-wc-webhook-topic'] = $_SERVER['HTTP_X_WC_WEBHOOK_TOPIC'];
}

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/woocommerce_sync.php';
$secret = html_entity_decode((string) getenv('WC_WEBHOOK_SECRET'), ENT_QUOTES | ENT_HTML5, 'UTF-8');

header('Content-Type: application/json');

if ($secret === '') {
    http_response_code(503);
    echo json_encode(['success'=>false,'error'=>'Webhook secret is not configured']);
    exit;
}

$signature = trim((string)($headers['x-wc-webhook-signature'] ?? ''));
$expected = base64_encode(hash_hmac('sha256', $rawBody, $secret, true));
if ($signature === '' || !hash_equals($expected, $signature)) {
    error_log('WooCommerce webhook signature rejected: signature_header=' . ($signature === '' ? 'missing' : 'present') . ', body_sha256=' . substr(hash('sha256', $rawBody), 0, 12));
    http_response_code(401);
    echo json_encode(['success'=>false,'error'=>'Invalid webhook signature']);
    exit;
}

$deliveryId = trim((string)($headers['x-wc-webhook-delivery-id'] ?? hash('sha256', $rawBody)));
dimsAuditActor('integration', null, 'WooCommerce webhook', 'woocommerce_webhook');
$topic = trim((string)($headers['x-wc-webhook-topic'] ?? 'product.updated'));
$check = $conn->prepare('SELECT delivery_id FROM woo_webhook_deliveries WHERE delivery_id=?');
$check->bind_param('s',$deliveryId); $check->execute();
if ($check->get_result()->num_rows > 0) {
    echo json_encode(['success'=>true,'duplicate'=>true]);
    exit;
}

$product = json_decode($rawBody, true);
if (!is_array($product) || empty($product['id'])) {
    http_response_code(400);
    echo json_encode(['success'=>false,'error'=>'Invalid product payload']);
    exit;
}

$stockId = 0;
$incomingRevision = 0;
foreach (($product['meta_data'] ?? []) as $meta) {
    if (($meta['key'] ?? '') === '_dims_stock_id') $stockId = (int)($meta['value'] ?? 0);
    if (($meta['key'] ?? '') === '_dims_sync_revision') $incomingRevision = (int)($meta['value'] ?? 0);
}

$wooId = (int)$product['id'];
if ($stockId <= 0) {
    $linked=$conn->prepare('SELECT id FROM stock WHERE woocommerce_product_id=? LIMIT 1');
    $linked->bind_param('i',$wooId); $linked->execute();
    $linkedStock=$linked->get_result()->fetch_assoc();
    if ($linkedStock) $stockId=(int)$linkedStock['id'];
}

if ($stockId <= 0) {
    $insert=$conn->prepare('INSERT INTO woo_webhook_deliveries(delivery_id,topic) VALUES (?,?)');
    $insert->bind_param('ss',$deliveryId,$topic); $insert->execute();
    echo json_encode(['success'=>true,'ignored'=>'Product is not linked to DIMS']);
    exit;
}

$stmt=$conn->prepare("SELECT s.*,COALESCE((SELECT SUM(quantity_sold) FROM sales WHERE stock_id=s.id),0) quantity_sold FROM stock s WHERE s.id=? AND woocommerce_product_id=?");
$stmt->bind_param('ii',$stockId,$wooId); $stmt->execute(); $stock=$stmt->get_result()->fetch_assoc();
if (!$stock) {
    http_response_code(404);
    echo json_encode(['success'=>false,'error'=>'Linked DIMS stock record not found']);
    exit;
}

if (!dimsWooBatchManaged($product)) {
    try { $product = dimsWooRequest('products/' . $wooId, 'GET'); }
    catch (Throwable $error) { http_response_code(503); echo json_encode(['success'=>false,'error'=>'Batch ownership could not be refreshed']); exit; }
}
if (!empty($stock['woo_batch_managed']) && !dimsWooBatchManaged($product)) {
    http_response_code(503);
    echo json_encode(['success'=>false,'error'=>'Batch ownership is missing from the current WooCommerce product']);
    exit;
}
$batchManaged = dimsWooBatchManaged($product) ? 1 : 0;
$batchRevision = dimsWooBatchRevision($product);
if (dimsWooBatchSnapshotIsStale($stock, $product)) {
    echo json_encode(['success'=>true,'ignored'=>'Stale batch revision']);
    exit;
}
$name=trim((string)($product['name'] ?? $stock['product_name']));
$description=(string)($product['description'] ?? $stock['description']);
$landedCost=$batchManaged ? (float) $stock['landed_cost'] : (float)($product['regular_price'] ?? $stock['landed_cost']);
$displayPrice=$batchManaged ? (float) $stock['price'] : $landedCost;
$managedQuantity=dimsWooManagedQuantity($product);
$rawQuantity=$managedQuantity === null ? null : $managedQuantity+(int)$stock['quantity_sold'];
$wooStockStatus=dimsNormalizeWooStockStatus($product['stock_status'] ?? '', (int)($managedQuantity ?? 0) > 0 ? 'instock' : 'outofstock');
$containerId=dimsWooMetaValue($product, '_dims_container_id');
$imagePath=dimsWooPrimaryImageUrl($product);
$revision=max((int)$stock['woo_sync_revision'],$incomingRevision);
[$categoryId,$subcategoryId]=dimsResolveClassificationByWooProduct($wooId, $name, $product['categories'] ?? []);

$conn->begin_transaction();
try {
    $conn->query('SET @dims_woo_sync_suppress=1');
    $update=$conn->prepare("UPDATE stock SET product_name=?,stone_name=?,container=COALESCE(?,container),image_path=COALESCE(?,image_path),description=?,landed_cost=?,price=?,quantity=COALESCE(?,quantity),category_id=COALESCE(?,category_id),subcategory_id=IF(? IS NULL,subcategory_id,NULL),woo_sync_status='synced',woo_stock_status=?,woo_sync_error=NULL,woo_sync_revision=?,woo_last_synced_at=NOW(),woo_batch_managed=?,woo_batch_revision=? WHERE id=? AND woo_batch_revision<=? AND (woo_batch_managed=0 OR ?=1)");
    $update->bind_param('sssssddiiisiiiiii',$name,$name,$containerId,$imagePath,$description,$landedCost,$displayPrice,$rawQuantity,$categoryId,$categoryId,$wooStockStatus,$revision,$batchManaged,$batchRevision,$stockId,$batchRevision,$batchManaged);
    if (!$update->execute()) throw new RuntimeException($update->error);
    $conn->query('SET @dims_woo_sync_suppress=0');
    dimsStoreWooSpecifications($stockId,$categoryId,$subcategoryId,$product);
    $insert=$conn->prepare('INSERT INTO woo_webhook_deliveries(delivery_id,topic) VALUES (?,?)'); $insert->bind_param('ss',$deliveryId,$topic); $insert->execute();
    $log=$conn->prepare("INSERT INTO product_sync_log(stock_id,woocommerce_product_id,direction,status,message) VALUES (?,?,'woo_to_dims','success','WooCommerce product update applied')"); $log->bind_param('ii',$stockId,$wooId); $log->execute();
    $conn->commit();
    echo json_encode(['success'=>true,'stock_id'=>$stockId]);
} catch (Throwable $e) {
    $conn->rollback();
    $conn->query('SET @dims_woo_sync_suppress=0');
    http_response_code(500);
    echo json_encode(['success'=>false,'error'=>'Unable to update DIMS']);
}
