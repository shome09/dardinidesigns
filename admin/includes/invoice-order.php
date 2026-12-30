<?php

class InvoiceOrderException extends RuntimeException {}

/** Server-side confirmation state keeps operation identity stable across uncertain retries. */
function invoice_order_pending($orderId, $replacement = null, $clear = false) {
    if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) throw new InvoiceOrderException('The confirmation session could not be opened.');
    if ($clear) unset($_SESSION['invoice_order_pending'][$orderId]);
    if ($replacement !== null) $_SESSION['invoice_order_pending'][$orderId] = $replacement;
    $pending = $_SESSION['invoice_order_pending'][$orderId] ?? null;
    session_write_close();
    return $pending;
}

function invoice_order_api($orderId, $method = 'GET', $payload = []) {
    try {
        return wc_admin_api_request('dardini-invoices/orders/' . (int) $orderId . '/financials', $method, $payload);
    } catch (WCAdminApiException $error) {
        $message = $error->getCode() === 404
            ? 'Order overwrite is not available. Deploy the updated Dardini plugin to the configured store first.'
            : ($error->getCode() === 400 ? 'Order overwrite was rejected. Check currency precision and ensure the discount does not exceed the product subtotal. The invoice draft is saved; discard this rejected confirmation before correcting it.'
                : ($error->getCode() === 409 ? 'The order changed or is cancelled/refunded. Review it and prepare a new confirmation.'
                : 'Order overwrite could not be confirmed. Your invoice draft is saved. Retry the same confirmation; do not start another overwrite until its result is known.'));
        if (in_array($error->getCode(), [400,409], true)) throw new InvalidArgumentException($message, $error->getCode(), $error);
        throw new InvoiceOrderException($message, 0, $error);
    }
}

function invoice_order_prepare($orderId, $fields, $actor, $action = 'save', $fallback = null) {
    $unavailable = '';
    try {
    $current = invoice_order_api($orderId);
    if (!is_array($current['snapshot'] ?? null) || !is_string($current['version'] ?? null)) throw new InvoiceOrderException('The store did not return a valid order snapshot.');
    $snapshot = $current['snapshot'];
    if (($snapshot['currency'] ?? null) !== ($fields['amounts']['currency'] ?? null)) throw new InvalidArgumentException('Order currency changed. Refresh and review the invoice.');
    $latestItems = [];
    foreach ($snapshot['items'] as $id=>$row) {
        if (($row['type'] ?? '') === 'line_item') $latestItems[(string) ($row['id'] ?? $id)] = (string) $row['quantity'];
    }
    if ($latestItems != ($fields['amounts']['quantities'] ?? [])) throw new InvalidArgumentException('Order products or quantities changed. Refresh and review the invoice.');
    if (in_array($snapshot['status'] ?? '', ['cancelled','refunded','trash'], true) || (float) ($snapshot['refunded'] ?? 0) !== 0.0) throw new InvalidArgumentException('Cancelled or refunded orders cannot be overwritten.');
    } catch (InvoiceOrderException|InvalidArgumentException $error) {
        if ($fallback === null) throw $error;
        $snapshot = $fallback; $current = ['version'=>null]; $unavailable = $error->getMessage();
    }
    $pending = ['action'=>$action, 'unavailable'=>$unavailable, 'token'=>bin2hex(random_bytes(32)), 'expires'=>time()+1800,
        'before'=>$snapshot, 'payload'=>['operation_id'=>'invoice-' . bin2hex(random_bytes(16)),
            'version'=>$current['version'], 'actor'=>$actor, 'invoice_number'=>$fields['invoice_number'], 'amounts'=>$fields['amounts']], 'fields'=>$fields];
    $old = invoice_order_pending($orderId);
    if ($old) throw new InvalidArgumentException('A previous confirmation is still pending. Complete or explicitly discard it before preparing another overwrite.');
    return invoice_order_pending($orderId, $pending);
}

function invoice_order_confirm($orderId, $token) {
    $pending = invoice_order_pending($orderId);
    if (!$pending || !is_string($token) || !hash_equals($pending['token'], $token)) throw new InvalidArgumentException('Invalid order overwrite confirmation.');
    if ($pending['expires'] < time()) throw new InvalidArgumentException('This confirmation expired. Verify the order before discarding it and preparing another.');
    if (!empty($pending['unavailable'])) throw new InvalidArgumentException('Order overwrite is unavailable. Keep the original order to finish.');
    $result = invoice_order_api($orderId, 'POST', $pending['payload']);
    if ((int) ($result['id'] ?? 0) !== (int) $orderId || !isset($result['after']['total'])) throw new InvoiceOrderException('Order overwrite response could not be verified. Retry the same confirmation.');
    return $pending['fields'];
}
