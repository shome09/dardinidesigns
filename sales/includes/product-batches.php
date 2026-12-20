<?php

/** Batch details are internal; failure never falls back to a base-price sale. */
function sales_batch_state($product) {
    $tracked = !empty($product['dardini_batches']['tracked']);
    foreach ($product['meta_data'] ?? [] as $meta) {
        if (($meta['key'] ?? '') === '_dardini_batch_managed' && ($meta['value'] ?? '') === 'yes') $tracked = true;
    }
    if (!$tracked) return ['tracked' => false, 'available' => true, 'batches' => []];
    try {
        $response = wc_api_request('dardini-batches', 'GET', ['product_ids' => (string) $product['id']]);
        $state = $response['products'][$product['id']] ?? null;
        if (!is_array($state) || empty($state['tracked']) || !is_array($state['batches'] ?? null)) throw new RuntimeException('Invalid batch data.');
        return $state + ['available' => true];
    } catch (RuntimeException $error) {
        return ['tracked' => true, 'available' => false, 'batches' => []];
    }
}

function sales_select_batch($state, $batchId, $quantity, $validateQuantity = true) {
    if (empty($state['available'])) throw new RuntimeException('The batch service is unavailable. This product cannot be sold until it recovers.');
    foreach ($state['batches'] as $batch) {
        if ((string) $batch['id'] !== (string) $batchId) continue;
        if ($validateQuantity && $quantity > (int) $batch['available']) throw new InvalidArgumentException('Insufficient stock in this batch. Choose a different quantity or batch.');
        return $batch;
    }
    throw new InvalidArgumentException('Select an available batch for this sale.');
}
