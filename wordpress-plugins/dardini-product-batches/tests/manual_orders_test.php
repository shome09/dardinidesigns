<?php
/** Included by the isolated WordPress suite; uses synthetic products only. */
$manualProducts = [];
$manualOrders = [];
$manualKeys = [];
$manualRequest = static function ($payload) {
    $request = new WP_REST_Request('POST', '/wc/v3/dardini-batches/manual-orders');
    $request->set_header('Content-Type', 'application/json');
    $request->set_body(wp_json_encode($payload));
    return Dardini_Manual_Sale::create($request);
};
try {
    for ($index = 0; $index < 2; $index++) {
        $fixture = new WC_Product_Simple();
        $fixture->set_name('Manual FIFO fixture ' . wp_generate_uuid4());
        $fixture->set_regular_price('100.00');
        $fixture->set_manage_stock(true);
        $fixture->set_stock_quantity(3);
        $fixture->set_tax_status('none');
        $fixture->save();
        $manualProducts[] = $fixture;
    }
    $manualId = $manualProducts[0]->get_id();
    $manualKeys[] = wp_generate_uuid4();
    $received = Dardini_Batch_Store::receipt(['product_id' => $manualId, 'mode' => 'new_batch', 'quantity' => 2,
        'price' => '125.00', 'added_date' => '2020-01-01', 'container' => 'FIFO', 'operation_id' => end($manualKeys)]);
    $manualKeys[] = wp_generate_uuid4();
    $payload = ['operation_id' => end($manualKeys), 'sale_rep' => 'Fixture rep', 'note' => 'Private fixture note',
        'billing' => ['first_name' => 'Manual', 'last_name' => 'Test', 'email' => 'manual@example.invalid',
            'phone' => '123', 'address_1' => 'Test street', 'city' => 'Test', 'state' => 'AZ', 'postcode' => '85260', 'country' => 'US'],
        'items' => [['product_id' => $manualId, 'quantity' => 4, 'unit_price' => '80.25'],
            ['product_id' => $manualProducts[1]->get_id(), 'quantity' => 1, 'unit_price' => '9.50']]];
    $response = $manualRequest($payload);
    if (is_wp_error($response)) throw new RuntimeException('Manual sale failed: ' . $response->get_error_message());
    $result = $response->get_data();
    $manualOrders[] = $result['id'];
    expectBatch($result['total'] === '330.50', 'Multi-product sale must use the submitted order-only prices.');
    $manualOrder = wc_get_order($result['id']);
    expectBatch(count($manualOrder->get_items()) === 2, 'Batch-spanning stock must remain one visible line per product.');
    expectBatch((int) Dardini_Batch_Store::batch($received['batch_id'], $manualId)['remaining'] === 0, 'The older fixed batch must be consumed first.');
    expectBatch((int) Dardini_Batch_Store::standard($manualId)['remaining'] === 1, 'The remaining quantity must come from standard stock.');
    expectBatch($manualRequest($payload)->get_data() === $result, 'An exhausted-stock retry must return the existing order.');
    $changed = $payload;
    $changed['items'][0]['unit_price'] = '1.00';
    expectBatch(is_wp_error($manualRequest($changed)), 'An operation cannot be reused with a different price.');
    expectBatch(wc_get_product($manualId)->get_regular_price('edit') === '100.00', 'The public product price must remain unchanged.');
    expectBatch(Dardini_Batch_Store::batch($received['batch_id'], $manualId)['unit_price'] === '125.00', 'The saved batch price must remain unchanged.');
    $manualItems = array_values($manualOrder->get_items());
    $manualItem = $manualItems[0];
    $manualItem->set_quantity(5);
    wc_maybe_adjust_line_item_product_stock($manualItem);
    $manualItem->save();
    expectBatch((int) Dardini_Batch_Store::standard($manualId)['remaining'] === 0, 'Increasing a manual line must consume additional FIFO stock.');
    $manualItem->set_quantity(4);
    wc_maybe_adjust_line_item_product_stock($manualItem);
    $manualItem->save();
    expectBatch((int) wc_get_product($manualId)->get_stock_quantity('edit') === 1, 'Decreasing a line must restore its recorded stock.');
    $refund = wc_create_refund(['order_id' => $manualOrder->get_id(), 'amount' => '80.25', 'refund_payment' => false,
        'restock_items' => true, 'line_items' => [$manualItem->get_id() => ['qty' => 1, 'refund_total' => '80.25']]]);
    if (is_wp_error($refund)) throw new RuntimeException($refund->get_error_message());
    expectBatch((int) wc_get_product($manualId)->get_stock_quantity('edit') === 2, 'A partial restocking refund must restore exactly one unit.');
    $manualOrder = wc_get_order($result['id']);
    $manualOrder->update_status('cancelled');
    expectBatch((int) Dardini_Batch_Store::batch($received['batch_id'], $manualId)['remaining'] === 2, 'Cancellation must restore the fixed batch allocation.');
    expectBatch((int) Dardini_Batch_Store::standard($manualId)['remaining'] === 3, 'Cancellation must restore the standard allocation.');
    $invalid = $payload;
    $manualKeys[] = wp_generate_uuid4();
    $invalid['operation_id'] = end($manualKeys);
    $invalid['items'][1]['quantity'] = 100;
    expectBatch(is_wp_error($manualRequest($invalid)), 'Insufficient stock on any line must reject the whole order.');
    expectBatch((int) wc_get_product($manualId)->get_stock_quantity('edit') === 5, 'Rejected orders must leave earlier product stock unchanged.');
    $unpaid = $payload;
    $manualKeys[] = wp_generate_uuid4();
    $unpaid['operation_id'] = end($manualKeys);
    $unpaid['paid'] = false;
    $unpaid['items'][0]['quantity'] = 1;
    $response = $manualRequest($unpaid);
    if (is_wp_error($response)) throw new RuntimeException($response->get_error_message());
    $manualOrders[] = $response->get_data()['id'];
    $unpaidOrder = wc_get_order($response->get_data()['id']);
    expectBatch($unpaidOrder->get_status() === 'on-hold' && !$unpaidOrder->get_date_paid(), 'Unpaid sales must remain on hold without a paid date.');
    $stockAfterHold = (int) wc_get_product($manualId)->get_stock_quantity('edit');
    $unpaidOrder->payment_complete();
    expectBatch((int) wc_get_product($manualId)->get_stock_quantity('edit') === $stockAfterHold, 'Paying an on-hold sale must not reduce stock twice.');
    expectBatch($manualRequest($unpaid)->get_data()['id'] === $unpaidOrder->get_id(), 'Unpaid retries must return the original order.');
    $unpaid['paid'] = true;
    expectBatch(is_wp_error($manualRequest($unpaid)), 'A retry cannot change payment state.');
    $unpaidOrder->update_status('cancelled');
    $search = new WP_REST_Request('GET', '/wc/v3/dardini-batches/manual-products');
    $search->set_query_params(['search' => $manualProducts[0]->get_name()]);
    $tierFilter = static function ($response) {
        $data = $response->get_data();
        $data['role_prices'] = ['homeowner' => ['price' => '110.00'], 'trade' => ['price' => '60.00']];
        $response->set_data($data);
        return $response;
    };
    add_filter('woocommerce_rest_prepare_product_object', $tierFilter, 200);
    $found = Dardini_Manual_Sale::search($search)->get_data();
    remove_filter('woocommerce_rest_prepare_product_object', $tierFilter, 200);
    expectBatch($found['products'][0]['role_prices'] === ['homeowner' => ['price' => '110.00']], 'Search must expose selling tiers without the trade commission reference.');
    expectBatch($found['products'][0]['available'] === 5, 'Search must return combined stock without double counting.');
    $children = [];
    for ($index = 0; $index < 2; $index++) {
        $concurrent = $payload;
        $manualKeys[] = wp_generate_uuid4();
        $concurrent['operation_id'] = end($manualKeys);
        $concurrent['items'] = [['product_id' => $manualId, 'quantity' => 4, 'unit_price' => '1.00']];
        $pipes = [];
        $process = proc_open([PHP_BINARY, __DIR__ . '/concurrent_manual_sale.php', $root, wp_json_encode($concurrent)],
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $children[] = [$process, $pipes];
    }
    $outcomes = [];
    foreach ($children as [$process, $pipes]) {
        $output = stream_get_contents($pipes[1]);
        $diagnostics = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        if (proc_close($process) !== 0) throw new RuntimeException('Concurrent manual worker failed: ' . $diagnostics . $output);
        $outcome = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        $outcomes[] = $outcome['status'];
        if ($outcome['status'] === 'ok') $manualOrders[] = $outcome['id'];
        else expectBatch($outcome['code'] === 409, 'An overselling manual sale must return a conflict.');
    }
    sort($outcomes);
    expectBatch($outcomes === ['error', 'ok'], 'Only one concurrent manual sale may consume four of five units.');
    clean_post_cache($manualId);
    expectBatch((int) wc_get_product($manualId)->get_stock_quantity('edit') === 1, 'Concurrent manual sales must preserve remaining stock.');
    echo "Manual multi-product FIFO, override, retry, edit, refund, cancellation and search tests passed.\n";
} finally {
    Dardini_Batch_Store::rollback();
    foreach ($manualOrders as $orderId) {
        $fixtureOrder = wc_get_order($orderId);
        if ($fixtureOrder) $fixtureOrder->delete(true);
    }
    foreach ($manualProducts as $fixture) {
        global $wpdb;
        $wpdb->query($wpdb->prepare('DELETE a FROM ' . Dardini_Batch_Store::table('allocations') . ' a JOIN ' . Dardini_Batch_Store::table('stock') . ' b ON b.id=a.batch_id WHERE b.product_id=%d', $fixture->get_id()));
        $wpdb->delete(Dardini_Batch_Store::table('stock'), ['product_id' => $fixture->get_id()]);
        $fixture->delete(true);
    }
    foreach ($manualKeys as $manualKey) $wpdb->delete(Dardini_Batch_Store::table('operations'), ['operation_key' => $manualKey]);
}
