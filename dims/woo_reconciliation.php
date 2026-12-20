<?php
require_once 'config.php';
require_once __DIR__ . '/woocommerce_sync.php';
require_once 'auth.php';
requireRole('admin');

if (empty($_SESSION['woo_sync_csrf'])) $_SESSION['woo_sync_csrf'] = bin2hex(random_bytes(32));
$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['woo_sync_csrf'], (string)($_POST['csrf_token'] ?? ''))) throw new RuntimeException('Session expired.');
        $action = $_POST['action'] ?? '';
        $stockId = (int)($_POST['stock_id'] ?? 0);
        if ($action === 'sync_all') {
            $conn->query("INSERT INTO product_sync_queue(stock_id,direction,status,attempts,available_at) SELECT id,'dims_to_woo','pending',0,NOW() FROM stock ON DUPLICATE KEY UPDATE status='pending',attempts=0,available_at=NOW(),last_error=NULL");
            $message='Queued all inventory for the background worker.';
        } elseif ($action === 'register_webhook') {
            $deliveryUrl=(string)getenv('DIMS_WEBHOOK_URL');
            if ($deliveryUrl==='' || !getenv('WC_WEBHOOK_SECRET')) throw new RuntimeException('Configure DIMS_WEBHOOK_URL and WC_WEBHOOK_SECRET first.');
            dimsWooRequest('webhooks','POST',['name'=>'DIMS Product Stock Sync','topic'=>'product.updated','delivery_url'=>$deliveryUrl,'secret'=>getenv('WC_WEBHOOK_SECRET'),'status'=>'active']);
            $message='WooCommerce product.updated webhook registered.';
        } elseif ($action === 'sync' && $stockId > 0) {
            $syncResult=dimsSyncSingleWooProduct($stockId);
            $message=$syncResult['created']?'WooCommerce product created.':'Product synchronized to WooCommerce.';
        } elseif (in_array($action, ['link','match'], true) && $stockId > 0) {
            $wooId=(int)($_POST['woocommerce_product_id'] ?? 0);
            if ($action === 'match') {
                $skuStmt=$conn->prepare('SELECT sku FROM stock WHERE id=? AND sku IS NOT NULL AND sku<>\'\''); $skuStmt->bind_param('i',$stockId); $skuStmt->execute(); $skuRow=$skuStmt->get_result()->fetch_assoc();
                if (!$skuRow) throw new RuntimeException('This DIMS record has no original SKU to match.');
                $countStmt=$conn->prepare('SELECT COUNT(*) total FROM stock WHERE sku=?'); $countStmt->bind_param('s',$skuRow['sku']); $countStmt->execute();
                if ((int)$countStmt->get_result()->fetch_assoc()['total'] !== 1) throw new RuntimeException('The DIMS SKU is not unique; link a Woo product ID manually.');
                $matches=dimsWooRequest('products?sku='.rawurlencode($skuRow['sku']),'GET');
                if (count($matches)!==1) throw new RuntimeException('No single unique WooCommerce SKU match was found.');
                $wooId=(int)$matches[0]['id'];
            }
            if ($wooId <= 0) throw new RuntimeException('Enter a valid WooCommerce product ID.');
            $woo=dimsWooRequest('products/'.$wooId,'GET');
            $check=$conn->prepare('SELECT id FROM stock WHERE woocommerce_product_id=? AND id<>?'); $check->bind_param('ii',$wooId,$stockId); $check->execute();
            if ($check->get_result()->num_rows) throw new RuntimeException('That WooCommerce product is already linked.');
            $conn->query('SET @dims_woo_sync_suppress=1');
            $link=$conn->prepare("UPDATE stock SET woocommerce_product_id=?,woo_sync_status='pending' WHERE id=?"); $link->bind_param('ii',$wooId,$stockId); $link->execute();
            $conn->query('SET @dims_woo_sync_suppress=0');
            $syncResult=dimsSyncSingleWooProduct($stockId);
            $message=$syncResult['created']?'WooCommerce product created.':'Existing WooCommerce product linked and synchronized.';
        } else throw new RuntimeException('Invalid synchronization action.');
    } catch (Throwable $e) {
        $message=$e->getMessage();
        $messageType='error';
        if ($stockId > 0) {
            $syncError=$conn->prepare("UPDATE stock SET woo_sync_status='error',woo_sync_error=? WHERE id=?");
            $syncError->bind_param('si',$message,$stockId);
            $syncError->execute();
        }
    }
}

$result=$conn->query("SELECT s.id,s.product_name,s.stone_name,s.sku,s.quantity,s.landed_cost,s.woocommerce_product_id,s.woo_sync_status,s.woo_sync_error,s.woo_last_synced_at,COALESCE((SELECT SUM(quantity_sold) FROM sales WHERE stock_id=s.id),0) quantity_sold FROM stock s ORDER BY s.updated_at DESC LIMIT 500");
$stocks=[]; while($result && $row=$result->fetch_assoc()) $stocks[]=$row;
$pending=(int)($conn->query("SELECT COUNT(*) total FROM product_sync_queue WHERE status IN ('pending','error')")->fetch_assoc()['total']??0);
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>DIMS WooCommerce Sync</title><style>
*{box-sizing:border-box}body{margin:0;font-family:Segoe UI,Arial,sans-serif;background:#1f1f1f;color:#333}.container{max-width:1450px;margin:auto;padding:30px 20px}.header,.panel{background:#fff;padding:20px;border-radius:9px;margin-bottom:20px}.header{display:flex;justify-content:space-between;align-items:center}h1{margin:0;color:#b5962f}.actions{display:flex;gap:8px;flex-wrap:wrap}.btn{border:0;border-radius:5px;padding:9px 13px;background:#b5962f;color:#fff;text-decoration:none;cursor:pointer}.secondary{background:#555}.message{padding:13px;border-radius:5px;margin-bottom:20px;background:#d4edda;color:#155724}.message.error{background:#f8d7da;color:#721c24}.table-wrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:1050px}th{background:#292929;color:#d4af37;text-align:left;padding:11px}td{padding:11px;border-bottom:1px solid #eee;vertical-align:top}.status{font-weight:700;text-transform:capitalize}.error-text{color:#a00;max-width:260px}input{padding:8px;border:1px solid #bbb;border-radius:4px;width:120px}@media(max-width:700px){.header{align-items:flex-start;flex-direction:column;gap:12px}}
</style></head><body><div class="container"><div class="header"><div><h1>DIMS ↔ WooCommerce Sync</h1><p><?php echo $pending; ?> pending or failed job(s)</p></div><div class="actions"><a class="btn secondary" href="/admin">← Back to Admin</a><a class="btn secondary" href="inventory.php">Inventory</a><form method="POST"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['woo_sync_csrf'],ENT_QUOTES,'UTF-8'); ?>"><input type="hidden" name="action" value="register_webhook"><button class="btn secondary" type="submit">Register Webhook</button></form><form method="POST"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['woo_sync_csrf'],ENT_QUOTES,'UTF-8'); ?>"><input type="hidden" name="action" value="sync_all"><button class="btn" type="submit">Sync All</button></form></div></div>
<?php if($message): ?><div class="message <?php echo $messageType; ?>"><?php echo htmlspecialchars($message,ENT_QUOTES,'UTF-8'); ?></div><?php endif; ?>
<div class="panel table-wrap"><table><thead><tr><th>DIMS</th><th>Original SKU</th><th>Landed Cost</th><th>Available</th><th>Woo Product</th><th>Status</th><th>Last Synced</th><th>Error</th><th>Actions</th></tr></thead><tbody><?php foreach($stocks as $stock): $available=max(0,(int)$stock['quantity']-(int)$stock['quantity_sold']); ?><tr><td>#<?php echo (int)$stock['id']; ?> <strong><?php echo htmlspecialchars($stock['product_name']?:$stock['stone_name'],ENT_QUOTES,'UTF-8'); ?></strong></td><td><?php echo htmlspecialchars($stock['sku'],ENT_QUOTES,'UTF-8'); ?></td><td>$<?php echo number_format((float)$stock['landed_cost'],2); ?></td><td><?php echo $available; ?></td><td><?php echo $stock['woocommerce_product_id']?'#'.(int)$stock['woocommerce_product_id']:'Unlinked'; ?></td><td class="status"><?php echo htmlspecialchars($stock['woo_sync_status']??'pending',ENT_QUOTES,'UTF-8'); ?></td><td><?php echo htmlspecialchars($stock['woo_last_synced_at']??'—',ENT_QUOTES,'UTF-8'); ?></td><td class="error-text"><?php echo htmlspecialchars($stock['woo_sync_error']??'',ENT_QUOTES,'UTF-8'); ?></td><td><div class="actions"><form method="POST"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['woo_sync_csrf'],ENT_QUOTES,'UTF-8'); ?>"><input type="hidden" name="action" value="sync"><input type="hidden" name="stock_id" value="<?php echo (int)$stock['id']; ?>"><button class="btn" type="submit"><?php echo $stock['woocommerce_product_id']?'DIMS → Woo':'Create in Woo'; ?></button></form><?php if(!$stock['woocommerce_product_id']): ?><form method="POST"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['woo_sync_csrf'],ENT_QUOTES,'UTF-8'); ?>"><input type="hidden" name="action" value="match"><input type="hidden" name="stock_id" value="<?php echo (int)$stock['id']; ?>"><button class="btn secondary" type="submit">Match Unique SKU</button></form><form method="POST"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['woo_sync_csrf'],ENT_QUOTES,'UTF-8'); ?>"><input type="hidden" name="action" value="link"><input type="hidden" name="stock_id" value="<?php echo (int)$stock['id']; ?>"><input type="number" name="woocommerce_product_id" min="1" placeholder="Woo ID" required><button class="btn secondary" type="submit">Link</button></form><?php endif; ?></div></td></tr><?php endforeach; ?></tbody></table></div></div></body></html>
