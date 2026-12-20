<?php
require_once __DIR__ . '/includes/batch_inventory.php';
require_once __DIR__ . '/includes/category_tree.php';

function dimsQueueWooSync($stockId) {
    global $conn;
    $stmt = $conn->prepare("INSERT INTO product_sync_queue (stock_id,direction,status,attempts,available_at,last_error) VALUES (?,'dims_to_woo','pending',0,NOW(),NULL) ON DUPLICATE KEY UPDATE status='pending',attempts=0,available_at=NOW(),last_error=NULL");
    $stmt->bind_param('i', $stockId);
    return $stmt->execute();
}

function dimsWooRequest($endpoint, $method, $payload = []) {
    if ($method !== 'GET') return dimsAuditExternal('WooCommerce', $endpoint, static fn() => dimsWooHttpRequest($endpoint, $method, $payload));
    return dimsWooHttpRequest($endpoint, $method, $payload);
}

function dimsWooHttpRequest($endpoint, $method, $payload = []) {
    $storeUrl = (string)getenv('WC_STORE_URL');
    $url = rtrim($storeUrl, '/') . '/wp-json/wc/v3/' . ltrim($endpoint, '/');
    if ($storeUrl === '' || !getenv('WC_CONSUMER_KEY') || !getenv('WC_CONSUMER_SECRET')) throw new RuntimeException('WooCommerce sync environment is not configured.');
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_USERPWD=>getenv('WC_CONSUMER_KEY').':'.getenv('WC_CONSUMER_SECRET'), CURLOPT_HTTPAUTH=>CURLAUTH_BASIC, CURLOPT_HTTPHEADER=>['Content-Type: application/json'], CURLOPT_CONNECTTIMEOUT=>5, CURLOPT_TIMEOUT=>20, CURLOPT_CUSTOMREQUEST=>$method]);
    if ($payload) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    $body = curl_exec($ch);
    if ($body === false) { $error=curl_error($ch); curl_close($ch); throw new RuntimeException($error); }
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    $data = json_decode($body, true);
    if ($status < 200 || $status >= 300) throw new RuntimeException($data['message'] ?? "WooCommerce HTTP {$status}", $status);
    if (!is_array($data)) throw new RuntimeException('Invalid WooCommerce response.');
    return $data;
}

function dimsNormalizeWooStockStatus($status, $fallback = '') {
    $status = strtolower(trim((string) $status));
    if (in_array($status, ['instock', 'outofstock', 'onbackorder'], true)) {
        return $status;
    }

    return $fallback;
}

function dimsWooMetaValue($product, $key, $fallback = null) {
    foreach (($product['meta_data'] ?? []) as $meta) {
        if (($meta['key'] ?? '') === $key) {
            return $meta['value'] ?? $fallback;
        }
    }

    return $fallback;
}

function dimsWooPrimaryImageUrl($product) {
    $url = trim((string) ($product['images'][0]['src'] ?? ''));
    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    if ($url === '' || !in_array($scheme, ['http', 'https'], true) || filter_var($url, FILTER_VALIDATE_URL) === false) {
        return null;
    }

    return strlen($url) <= 255 ? $url : null;
}

function dimsWooInventoryImageUrl($imagePath) {
    $imagePath = trim((string) $imagePath);
    if ($imagePath === '') return null;
    $scheme = strtolower((string) parse_url($imagePath, PHP_URL_SCHEME));
    if (in_array($scheme, ['http', 'https'], true)) {
        return filter_var($imagePath, FILTER_VALIDATE_URL) ? $imagePath : null;
    }
    if (str_contains($imagePath, '..') || str_starts_with($imagePath, '/')) return null;
    $baseUrl = trim((string) getenv('DIMS_PUBLIC_URL'));
    if ($baseUrl === '') $baseUrl = rtrim((string) getenv('WC_STORE_URL'), '/') . '/dims';
    $url = rtrim($baseUrl, '/') . '/' . ltrim($imagePath, '/');
    return filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
}

function dimsResolveClassificationByStoneName($stoneName) {
    global $conn;
    $normalized = mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $stoneName)), 'UTF-8');
    if ($normalized === '') return [null, null];
    $result = $conn->query("SELECT id, name FROM categories WHERE is_active = 1");
    $match = null;
    while ($row = $result->fetch_assoc()) {
        $candidate = mb_strtolower(preg_replace('/\s+/u', ' ', trim($row['name'])), 'UTF-8');
        if ($candidate === $normalized) {
            if ($match !== null) return [null, null];
            $match = $row;
        }
    }
    return $match ? [(int) $match['id'], null] : [null, null];
}

function dimsResolveClassificationByWooProduct($woocommerceProductId, $stoneName = '', $wooCategories = []) {
    global $conn;
    $resolved = dimsResolveWooCategory($conn, $wooCategories);
    if ($resolved['resolved']) return [(int) $resolved['category_id'], null];
    return [null, null];
}

function dimsWooManagedQuantity($product) {
    return !empty($product['manage_stock']) && $product['stock_quantity'] !== null
        ? max(0, (int) $product['stock_quantity'])
        : null;
}

function dimsWooSpecificationValues($product) {
    $values = [
        'material' => (string) dimsWooMetaValue($product, 'product_material', ''),
        'finish' => (string) dimsWooMetaValue($product, 'product_finish', ''),
        'thickness' => (string) dimsWooMetaValue($product, 'product_thickness', ''),
        'size' => (string) dimsWooMetaValue($product, 'product_size', ''),
        'weight' => (string) dimsWooMetaValue($product, 'product_weight', ''),
    ];
    $custom = dimsWooMetaValue($product, 'custom_specifications', []);
    if (is_string($custom)) $custom = json_decode($custom, true) ?: [];
    foreach ((array) $custom as $specification) {
        $label = trim((string) ($specification['label'] ?? ''));
        if ($label === '') continue;
        $key = strtolower(preg_replace('/[^a-z0-9]+/i', '_', $label));
        $values[trim($key, '_')] = (string) ($specification['value'] ?? '');
    }
    foreach ((array) ($product['attributes'] ?? []) as $attribute) {
        $label = trim((string) ($attribute['name'] ?? ''));
        if ($label === '') continue;
        $key = trim(strtolower(preg_replace('/[^a-z0-9]+/i', '_', $label)), '_');
        $options = $attribute['options'] ?? [];
        $values[$key] = is_array($options) ? implode(', ', $options) : (string) $options;
    }
    return array_filter($values, static fn($value) => trim((string) $value) !== '');
}

function dimsStoreWooSpecifications($stockId, $categoryId, $subcategoryId, $product) {
    global $conn;
    if (!$categoryId) return;
    $incoming = dimsWooSpecificationValues($product);
    if (!$incoming) return;
    $definitions = [];
    foreach (dimsCategoryFields($conn, $categoryId) as $field) {
        $definitions[strtolower($field['field_name'])] = $field;
        $labelKey = trim(strtolower(preg_replace('/[^a-z0-9]+/i', '_', $field['field_label'])), '_');
        $definitions[$labelKey] = $field;
    }
    $upsert = $conn->prepare("INSERT INTO product_custom_field_values(product_id,category_custom_field_id,field_value) VALUES(?,?,?) ON DUPLICATE KEY UPDATE field_value=VALUES(field_value),updated_at=NOW()");
    foreach ($incoming as $key => $value) {
        if (!isset($definitions[$key])) continue;
        $definitionId = (int) $definitions[$key]['id'];
        $upsert->bind_param('iis', $stockId, $definitionId, $value);
        $upsert->execute();
    }
    $upsert->close();
}

function dimsWooStockPayload($stock, $creating) {
    global $conn;
    $name = trim((string)($stock['product_name'] ?: $stock['stone_name'] ?: ('DIMS Product ' . $stock['id'])));
    $available = max(0, (int)$stock['quantity'] - (int)$stock['quantity_sold']);
    $stockStatus = dimsNormalizeWooStockStatus($stock['woo_stock_status'] ?? '', $available > 0 ? 'instock' : 'outofstock');
    $meta = [
        ['key'=>'_dims_stock_id','value'=>(string)$stock['id']],
        ['key'=>'_dims_original_sku','value'=>(string)$stock['sku']],
        ['key'=>'_dims_container_id','value'=>(string)($stock['container'] ?? '')],
        ['key'=>'_dims_sync_revision','value'=>(string)((int)$stock['woo_sync_revision'] + 1)],
    ];
    $classification = $conn->prepare("
        SELECT c.name AS category_name
        FROM stock s
        LEFT JOIN categories c ON c.id = s.category_id
        WHERE s.id = ?
    ");
    $classification->bind_param('i', $stock['id']);
    $classification->execute();
    $classificationRow = $classification->get_result()->fetch_assoc() ?: [];
    $classification->close();
    $meta[] = ['key'=>'_dims_category_id','value'=>(string)($stock['category_id'] ?? '')];
    $meta[] = ['key'=>'_dims_category_name','value'=>(string)($classificationRow['category_name'] ?? '')];
    $meta[] = ['key'=>'_dims_category_path','value'=>$stock['category_id'] ? dimsCategoryBreadcrumb($conn, (int) $stock['category_id']) : ''];
    $specifications = [];
    $specStmt = $conn->prepare("
        SELECT ccf.field_label AS label, pcfv.field_value AS value
        FROM product_custom_field_values pcfv
        JOIN category_custom_fields ccf ON ccf.id = pcfv.category_custom_field_id
        WHERE pcfv.product_id = ? ORDER BY ccf.field_order, ccf.field_label
    ");
    $specStmt->bind_param('i', $stock['id']);
    $specStmt->execute();
    $specResult = $specStmt->get_result();
    while ($spec = $specResult->fetch_assoc()) {
        $specifications[] = $spec;
    }
    $specResult->free();
    $specStmt->close();
    $meta[] = ['key'=>'custom_specifications','value'=>json_encode($specifications, JSON_UNESCAPED_UNICODE)];
    $payload = [
        'name'=>$name, 'sku'=>'DIMS-' . $stock['id'], 'description'=>(string)$stock['description'],
        'regular_price'=>number_format((float)$stock['landed_cost'],2,'.',''),
        'manage_stock'=>true, 'stock_quantity'=>$available,
        'stock_status'=>$stockStatus, 'meta_data'=>$meta,
    ];
    $imageUrl = dimsWooInventoryImageUrl($stock['image_path'] ?? '');
    if ($imageUrl) $payload['images'] = [['src' => $imageUrl]];
    if ($creating) {
        $payload['status'] = 'publish';
        $payload['catalog_visibility'] = 'hidden';
        $payload['meta_data'][] = ['key'=>'_hide_from_gallery','value'=>'yes'];
    }
    if (!$creating && !empty($stock['woocommerce_product_id'])) {
        // Check the live owner even when an old DIMS queue entry predates batch tracking.
        $remote = dimsWooRequest('products/' . (int) $stock['woocommerce_product_id'], 'GET');
        if (!empty($stock['woo_batch_managed']) || dimsWooBatchManaged($remote)) {
            unset($payload['regular_price'], $payload['manage_stock'], $payload['stock_quantity'], $payload['stock_status']);
            $owned = $conn->prepare('UPDATE stock SET woo_batch_managed=1 WHERE id=?');
            $owned->execute([$stock['id']]);
            $owned->close();
        }
    }
    return $payload;
}

function dimsSyncSingleWooProduct($stockId) {
    global $conn;
    $stmt = $conn->prepare("SELECT s.*,COALESCE((SELECT SUM(quantity_sold) FROM sales WHERE stock_id=s.id),0) quantity_sold FROM stock s WHERE s.id=?");
    $stmt->bind_param('i', $stockId);
    $stmt->execute();
    $stock = $stmt->get_result()->fetch_assoc();
    if (!$stock) {
        throw new RuntimeException('DIMS product not found.');
    }

    $wooId = (int) ($stock['woocommerce_product_id'] ?? 0);
    if ($wooId > 0) {
        try {
            dimsWooRequest('products/' . $wooId, 'GET');
        } catch (RuntimeException $e) {
            if ($e->getCode() !== 404) {
                throw $e;
            }
            $wooId = 0;
        }
    }

    if ($wooId === 0) {
        $matches = dimsWooRequest('products?sku=' . rawurlencode('DIMS-' . $stockId), 'GET');
        if (count($matches) === 1) {
            $wooId = (int) $matches[0]['id'];
        }
    }

    if ($wooId === 0 && trim((string) $stock['sku']) !== '') {
        $unique = $conn->prepare('SELECT COUNT(*) total FROM stock WHERE sku=?');
        $unique->bind_param('s', $stock['sku']);
        $unique->execute();
        if ((int) $unique->get_result()->fetch_assoc()['total'] === 1) {
            $matches = dimsWooRequest('products?sku=' . rawurlencode($stock['sku']), 'GET');
            if (count($matches) === 1) {
                $wooId = (int) $matches[0]['id'];
            }
        }
    }

    $creating = $wooId === 0;
    $stock['woocommerce_product_id'] = $wooId;
    $payload = dimsWooStockPayload($stock, $creating);
    $result = dimsWooRequest($creating ? 'products' : 'products/' . $wooId, $creating ? 'POST' : 'PUT', $payload);
    $wooId = (int) $result['id'];
    $wooStockStatus = dimsNormalizeWooStockStatus($result['stock_status'] ?? '', $payload['stock_status'] ?? ($stock['woo_stock_status'] ?? ''));
    $revision = (int) $stock['woo_sync_revision'] + 1;

    $conn->query('SET @dims_woo_sync_suppress=1');
    try {
        $update = $conn->prepare("UPDATE stock SET woocommerce_product_id=?,woo_sync_status='synced',woo_stock_status=?,woo_sync_error=NULL,woo_sync_revision=?,woo_last_synced_at=NOW() WHERE id=?");
        $update->bind_param('isii', $wooId, $wooStockStatus, $revision, $stockId);
        if (!$update->execute()) {
            throw new RuntimeException($update->error);
        }
    } finally {
        $conn->query('SET @dims_woo_sync_suppress=0');
    }

    $clear = $conn->prepare("DELETE FROM product_sync_queue WHERE stock_id=? AND direction='dims_to_woo'");
    $clear->bind_param('i', $stockId);
    $clear->execute();
    $message = $creating ? 'WooCommerce product created' : 'Existing WooCommerce product synchronized';
    $log = $conn->prepare("INSERT INTO product_sync_log(stock_id,woocommerce_product_id,direction,status,message) VALUES (?,?,'dims_to_woo','success',?)");
    $log->bind_param('iis', $stockId, $wooId, $message);
    $log->execute();

    return ['created' => $creating, 'woocommerce_product_id' => $wooId, 'stock_status' => $wooStockStatus];
}

function dimsProcessWooSyncQueue($limit = 3) {
    global $conn;
    if (!getenv('WC_STORE_URL')) return 0;
    $limit = max(1, min(50, (int)$limit));
    $conn->query("UPDATE product_sync_queue SET status='error',available_at=NOW(),last_error='Worker lease expired' WHERE status='processing' AND updated_at < DATE_SUB(NOW(), INTERVAL 10 MINUTE)");
    $jobs = $conn->query("SELECT id,stock_id,attempts FROM product_sync_queue WHERE status IN ('pending','error') AND available_at<=NOW() ORDER BY updated_at ASC LIMIT {$limit}");
    if (!$jobs) return 0;
    $processed = 0;
    while ($job = $jobs->fetch_assoc()) {
        $jobId=(int)$job['id']; $stockId=(int)$job['stock_id'];
        $claim=$conn->prepare("UPDATE product_sync_queue SET status='processing' WHERE id=? AND status IN ('pending','error')");
        $claim->bind_param('i',$jobId); $claim->execute();
        if ($claim->affected_rows !== 1) continue;
        try {
            $stmt=$conn->prepare("SELECT s.*,COALESCE((SELECT SUM(quantity_sold) FROM sales WHERE stock_id=s.id),0) quantity_sold FROM stock s WHERE s.id=?");
            $stmt->bind_param('i',$stockId); $stmt->execute(); $stock=$stmt->get_result()->fetch_assoc();
            if (!$stock) { $conn->query("DELETE FROM product_sync_queue WHERE id={$jobId}"); continue; }
            $creating=empty($stock['woocommerce_product_id']);
            $payload=dimsWooStockPayload($stock,$creating);
            $result=dimsWooRequest($creating?'products':'products/'.(int)$stock['woocommerce_product_id'],$creating?'POST':'PUT',$payload);
            $wooId=(int)$result['id']; $wooStockStatus=dimsNormalizeWooStockStatus($result['stock_status']??'',$payload['stock_status']??($stock['woo_stock_status']??'')); $revision=(int)$stock['woo_sync_revision']+1;
            $conn->query("SET @dims_woo_sync_suppress=1");
            $update=$conn->prepare("UPDATE stock SET woocommerce_product_id=?,woo_sync_status='synced',woo_stock_status=?,woo_sync_error=NULL,woo_sync_revision=?,woo_last_synced_at=NOW() WHERE id=?");
            $update->bind_param('isii',$wooId,$wooStockStatus,$revision,$stockId); $update->execute();
            $conn->query("SET @dims_woo_sync_suppress=0");
            $conn->query("DELETE FROM product_sync_queue WHERE id={$jobId}");
            $log=$conn->prepare("INSERT INTO product_sync_log(stock_id,woocommerce_product_id,direction,status,message) VALUES (?,?,'dims_to_woo','success','Product synchronized')"); $log->bind_param('ii',$stockId,$wooId); $log->execute();
            $processed++;
        } catch (Throwable $e) {
            $attempts=(int)$job['attempts']+1; $delay=min(3600,(int)pow(2,min($attempts,10))*30); $error=$e->getMessage();
            $update=$conn->prepare("UPDATE product_sync_queue SET status='error',attempts=?,available_at=DATE_ADD(NOW(),INTERVAL ? SECOND),last_error=? WHERE id=?"); $update->bind_param('iisi',$attempts,$delay,$error,$jobId); $update->execute();
            $stockUpdate=$conn->prepare("UPDATE stock SET woo_sync_status='error',woo_sync_error=? WHERE id=?"); $stockUpdate->bind_param('si',$error,$stockId); $stockUpdate->execute();
        }
    }
    return $processed;
}
