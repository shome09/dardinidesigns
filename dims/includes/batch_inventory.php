<?php

function dimsWooBatchManaged($product) {
    if (!empty($product['dardini_batches']['tracked'])) return true;
    foreach ($product['meta_data'] ?? [] as $meta) {
        if (($meta['key'] ?? '') === '_dardini_batch_managed' && ($meta['value'] ?? '') === 'yes') return true;
    }
    return false;
}

function dimsWooBatchRevision($product) {
    foreach ($product['meta_data'] ?? [] as $meta) {
        if (($meta['key'] ?? '') === '_dardini_batch_revision') return max(0, (int) ($meta['value'] ?? 0));
    }
    return 0;
}

function dimsWooBatchSnapshotIsStale($stock, $product) {
    return (!empty($stock['woo_batch_managed']) && !dimsWooBatchManaged($product))
        || (dimsWooBatchManaged($product) && dimsWooBatchRevision($product) < (int) ($stock['woo_batch_revision'] ?? 0));
}

function dimsCacheBatchOwnership($stockId, $product) {
    global $conn;
    $statement = $conn->prepare('UPDATE stock SET woo_batch_managed=GREATEST(woo_batch_managed, ?), woo_batch_revision=GREATEST(woo_batch_revision, ?) WHERE id=?');
    $statement->execute([dimsWooBatchManaged($product) ? 1 : 0, dimsWooBatchRevision($product), $stockId]);
    $statement->close();
}

/** Verify current ownership before local stock mutations, including before the first webhook arrives. */
function dimsAssertLocalStockOwnership($stockId) {
    global $conn;
    $statement = $conn->prepare('SELECT woocommerce_product_id, woo_batch_managed FROM stock WHERE id=?');
    $statement->execute([$stockId]);
    $stock = $statement->get_result()->fetch_assoc();
    $statement->close();
    if (!$stock || empty($stock['woocommerce_product_id'])) return;
    $managed = !empty($stock['woo_batch_managed']);
    if (!$managed) {
        require_once __DIR__ . '/../woocommerce_sync.php';
        try { $managed = dimsWooBatchManaged(dimsWooRequest('products/' . (int) $stock['woocommerce_product_id'], 'GET')); }
        catch (Throwable $error) { throw new RuntimeException('WooCommerce stock ownership could not be verified. Retry before changing linked inventory.'); }
        if ($managed) {
            $statement = $conn->prepare('UPDATE stock SET woo_batch_managed=1 WHERE id=?');
            $statement->execute([$stockId]);
            $statement->close();
        }
    }
    if ($managed) throw new RuntimeException('This stock is managed by WooCommerce batches. Use Admin Quick Add or the Sales batch selector.');
}
