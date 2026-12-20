<?php

function quick_add_product_batch_managed($product) {
    foreach ($product['meta_data'] ?? [] as $meta) {
        if (($meta['key'] ?? '') === '_dardini_batch_managed' && ($meta['value'] ?? '') === 'yes') return true;
    }
    return !empty($product['dardini_batches']['tracked']);
}

/** New-batch values are stricter than the legacy Quick Add defaults. */
function quick_add_batch_validate($input) {
    $mode = $input['batch_mode'] ?? false;
    if (!in_array($mode, [false, true, 0, 1, '0', '1'], true)) throw new InvalidArgumentException('Invalid batch mode.');
    if (!$mode) return 0;
    if (filter_var($input['product_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) throw new InvalidArgumentException('Select an existing product for a new batch.');
    $price = $input['price'] ?? null;
    if (!is_scalar($price) || !preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', (string) $price) || (float) $price <= 0) throw new InvalidArgumentException('Enter a positive batch price with at most two decimal places.');
    if (filter_var($input['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]) === false) throw new InvalidArgumentException('Enter a positive whole-number batch quantity.');
    $date = is_string($input['added_date'] ?? null) ? DateTimeImmutable::createFromFormat('!Y-m-d', $input['added_date']) : false;
    if (!$date || $date->format('Y-m-d') !== $input['added_date']) throw new InvalidArgumentException('Enter a valid batch date.');
    return 1;
}

function quick_add_assert_batch_editable($conn, $id) {
    $statement = $conn->prepare('SELECT publish_operation_id FROM dd_quick_add_items WHERE id = ?');
    $statement->execute([$id]);
    $row = $statement->get_result()->fetch_assoc();
    $statement->close();
    if (!empty($row['publish_operation_id'])) throw new RuntimeException('Publication has started. Retry Add to WooCommerce with this item before editing or deleting it.');
}

function quick_add_batch_publish($conn, $item) {
    $conn->begin_transaction();
    try {
        $statement = $conn->prepare('SELECT * FROM dd_quick_add_items WHERE id=? FOR UPDATE');
        $statement->execute([$item['id']]);
        $fresh = $statement->get_result()->fetch_assoc();
        $statement->close();
        if (!$fresh || $fresh['status'] === 'deleted' || (int) $fresh['product_id'] !== (int) $item['product_id'] || (int) $fresh['batch_mode'] !== (int) $item['batch_mode']) throw new RuntimeException('This item changed. Reload the pending list before publishing.');
        if ($fresh['status'] === 'added') { $conn->commit(); return ['product_id' => (int) $fresh['product_id'], 'batch_id' => (int) $fresh['batch_id']]; }
        $item = $fresh;
        $operation = $item['publish_operation_id'] ?: bin2hex(random_bytes(16));
        $statement = $conn->prepare("UPDATE dd_quick_add_items SET publish_operation_id=? WHERE id=? AND status='pending'");
        $statement->execute([$operation, $item['id']]);
        $statement->close();
        $conn->commit();
    } catch (Throwable $error) { if (function_exists('admin_report_exception')) admin_report_exception($error); $conn->rollback(); throw $error; }
    $response = wc_admin_api_request('dardini-batches/receipts', 'POST', [
        'operation_id' => $operation, 'product_id' => (int) $item['product_id'],
        'mode' => !empty($item['batch_mode']) ? 'new_batch' : 'standard', 'price' => (string) $item['price'],
        'quantity' => (int) $item['quantity'], 'container' => (string) ($item['container_id'] ?? ''), 'added_date' => $item['added_date'],
    ]);
    if (empty($response['batch_id']) || (int) ($response['product_id'] ?? 0) !== (int) $item['product_id']) throw new RuntimeException('The batch service did not confirm the receipt. Retry this item without editing it.');
    $statement = $conn->prepare("UPDATE dd_quick_add_items SET status='added', added_at=NOW(), woocommerce_product_id=?, batch_id=? WHERE id=? AND status='pending'");
    $statement->execute([$item['product_id'], $response['batch_id'], $item['id']]);
    $statement->close();
    return $response;
}

function quick_add_csrf_valid($input) {
    return is_string($input['csrf_token'] ?? null) && !empty($_SESSION['quick_add_csrf'])
        && hash_equals($_SESSION['quick_add_csrf'], $input['csrf_token']);
}
