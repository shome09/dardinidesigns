<?php
require_once 'config.php';
require_once __DIR__ . '/woocommerce_sync.php';
require_once 'auth.php';

requireAnyRole(['admin', 'manager']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: inventory.php');
    exit;
}

if (!hash_equals((string) ($_SESSION['inventory_woo_sync_csrf'] ?? ''), (string) ($_POST['csrf_token'] ?? ''))) {
    header('Location: inventory.php?woo_sync_error=' . rawurlencode('Session expired. Please try again.'));
    exit;
}

$imported = 0;
$updated = 0;
$relinked = 0;
$unmanaged = 0;
$page = 1;

try {
    do {
        $products = dimsWooRequest('products?per_page=100&page=' . $page . '&status=any', 'GET');

        foreach ($products as $product) {
            $wooId = (int) ($product['id'] ?? 0);
            if ($wooId <= 0) {
                continue;
            }

            $wooStockStatus = dimsNormalizeWooStockStatus($product['stock_status'] ?? '');
            $name = trim((string) ($product['name'] ?? '')) ?: 'WooCommerce Product ' . $wooId;
            $containerId = dimsWooMetaValue($product, '_dims_container_id');
            $imagePath = dimsWooPrimaryImageUrl($product);
            $metadataStockId = (int) dimsWooMetaValue($product, '_dims_stock_id', 0);
            $managedQuantity = dimsWooManagedQuantity($product);
            [$categoryId, $subcategoryId] = dimsResolveClassificationByWooProduct($wooId, $name, $product['categories'] ?? []);
            $price = (float) (($product['regular_price'] ?? '') !== '' ? $product['regular_price'] : ($product['price'] ?? 0));
            $description = (string) ($product['description'] ?? '');
            $legacyCategory = $categoryId ? dimsCategoryBreadcrumb($conn, $categoryId) : 'WooCommerce';

            $existing = $conn->prepare('SELECT s.id,s.woo_batch_managed,s.woo_batch_revision, COALESCE((SELECT SUM(quantity_sold) FROM sales WHERE stock_id=s.id),0) quantity_sold FROM stock s WHERE s.woocommerce_product_id=?');
            $existing->bind_param('i', $wooId);
            $existing->execute();
            $existingStock = $existing->get_result()->fetch_assoc();
            if ($existingStock) {
                $existingStockId = (int) $existingStock['id'];
                if (dimsWooBatchSnapshotIsStale($existingStock, $product)) continue;
                dimsCacheBatchOwnership($existingStockId, $product);
                $rawQuantity = $managedQuantity === null ? null : $managedQuantity + (int) $existingStock['quantity_sold'];
                $batchRevision = dimsWooBatchRevision($product);
                $batchManaged = dimsWooBatchManaged($product) ? 1 : 0;
                $conn->query('SET @dims_woo_sync_suppress=1');
                try {
                    $refresh = $conn->prepare("UPDATE stock SET product_name=?,stone_name=?,container=COALESCE(?,container),image_path=COALESCE(?,image_path),description=?,landed_cost=IF(woo_batch_managed=1,landed_cost,?),price=IF(woo_batch_managed=1,price,?),quantity=COALESCE(?,quantity),category=?,category_id=COALESCE(?,category_id),subcategory_id=IF(? IS NULL,subcategory_id,NULL),woo_stock_status=?,woo_sync_status='synced',woo_sync_error=NULL,woo_last_synced_at=NOW() WHERE id=? AND woo_batch_revision<=? AND (woo_batch_managed=0 OR ?=1)");
                    $refresh->bind_param('sssssddisiisiii', $name, $name, $containerId, $imagePath, $description, $price, $price, $rawQuantity, $legacyCategory, $categoryId,$categoryId, $wooStockStatus, $existingStockId, $batchRevision, $batchManaged);
                    $refresh->execute();
                } finally {
                    $conn->query('SET @dims_woo_sync_suppress=0');
                }
                dimsStoreWooSpecifications($existingStockId, $categoryId, $subcategoryId, $product);
                $updated++;
                if ($managedQuantity === null) $unmanaged++;
                continue;
            }

            if ($metadataStockId > 0) {
                dimsCacheBatchOwnership($metadataStockId, $product);
                $sales = $conn->prepare('SELECT COALESCE(SUM(quantity_sold),0) AS quantity_sold FROM sales WHERE stock_id=?');
                $sales->bind_param('i', $metadataStockId);
                $sales->execute();
                $quantitySold = (int) ($sales->get_result()->fetch_assoc()['quantity_sold'] ?? 0);
                $sales->close();
                $rawQuantity = $managedQuantity === null ? null : $managedQuantity + $quantitySold;
                $conn->query('SET @dims_woo_sync_suppress=1');
                try {
                    $link = $conn->prepare("UPDATE stock SET product_name=?,stone_name=?,container=COALESCE(?,container),image_path=COALESCE(?,image_path),description=?,landed_cost=IF(woo_batch_managed=1,landed_cost,?),price=IF(woo_batch_managed=1,price,?),quantity=COALESCE(?,quantity),category=?,category_id=COALESCE(?,category_id),subcategory_id=IF(? IS NULL,subcategory_id,NULL),woocommerce_product_id=?,woo_sync_status='synced',woo_stock_status=?,woo_sync_error=NULL,woo_last_synced_at=NOW() WHERE id=? AND woocommerce_product_id IS NULL");
                    $link->bind_param('sssssddisiiisi', $name, $name, $containerId, $imagePath, $description, $price, $price, $rawQuantity, $legacyCategory, $categoryId,$categoryId, $wooId, $wooStockStatus, $metadataStockId);
                    $link->execute();
                } finally {
                    $conn->query('SET @dims_woo_sync_suppress=0');
                }
                if ($link->affected_rows === 1) {
                    dimsCacheBatchOwnership($metadataStockId, $product);
                    dimsStoreWooSpecifications($metadataStockId, $categoryId, $subcategoryId, $product);
                    $relinked++;
                    if ($managedQuantity === null) $unmanaged++;
                    continue;
                }
            }

            $sku = trim((string) ($product['sku'] ?? '')) ?: 'WOO-' . $wooId;
            $quantity = $managedQuantity ?? 0;
            $createdBy = (int) ($_SESSION['user_id'] ?? 0);

            $conn->begin_transaction();
            try {
                $insert = $conn->prepare("INSERT INTO stock (product_name,stone_name,sku,container,category,category_id,subcategory_id,quantity,price,landed_cost,description,image_path,created_by,woocommerce_product_id,woo_sync_status,woo_stock_status,woo_last_synced_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,'synced',?,NOW())");
                $insert->bind_param('sssssiiiddssiis', $name, $name, $sku, $containerId, $legacyCategory, $categoryId, $subcategoryId, $quantity, $price, $price, $description, $imagePath, $createdBy, $wooId, $wooStockStatus);
                if (!$insert->execute()) {
                    throw new RuntimeException($insert->error);
                }

                $stockId = (int) $conn->insert_id;
                dimsCacheBatchOwnership($stockId, $product);
                dimsStoreWooSpecifications($stockId, $categoryId, $subcategoryId, $product);
                // The stock insert trigger queues outbound changes. This record came
                // from WooCommerce and is already synchronized, so remove that job.
                $clearQueue = $conn->prepare("DELETE FROM product_sync_queue WHERE stock_id=? AND direction='dims_to_woo'");
                $clearQueue->bind_param('i', $stockId);
                $clearQueue->execute();

                $log = $conn->prepare("INSERT INTO product_sync_log(stock_id,woocommerce_product_id,direction,status,message) VALUES (?,?,'woo_to_dims','success','WooCommerce product imported')");
                $log->bind_param('ii', $stockId, $wooId);
                $log->execute();
                $conn->commit();
                $imported++;
                if ($managedQuantity === null) $unmanaged++;
            } catch (Throwable $e) {
                $conn->rollback();
                throw $e;
            }
        }

        $page++;
    } while (count($products) === 100);

    logActivity('woocommerce_import', 'stock', null, null, "Imported {$imported}; updated {$updated}; relinked {$relinked}; unmanaged {$unmanaged}");
    header('Location: inventory.php?woo_imported=' . $imported . '&woo_updated=' . $updated . '&woo_relinked=' . $relinked . '&woo_unmanaged=' . $unmanaged);
} catch (Throwable $e) {
    error_log('WooCommerce inventory import: ' . $e->getMessage());
    header('Location: inventory.php?woo_sync_error=' . rawurlencode($e->getMessage()));
}
exit;
