<?php
/** Run against a LOCAL WordPress installation; all fixture products/orders are removed. */
$root = $argv[1] ?? '';
if (!$root || !is_file($root . '/wp-load.php')) throw new RuntimeException('Pass the local WordPress root directory.');
if (!defined('DISABLE_WP_CRON')) define('DISABLE_WP_CRON', true);
require_once $root . '/wp-load.php';
if (!in_array(DB_HOST, ['localhost', '127.0.0.1', 'localhost:3306'], true)) throw new RuntimeException('Only a local WordPress database may be tested.');
if (!function_exists('wc_get_product')) throw new RuntimeException('Activate WooCommerce in the test site, or use isolated_wordpress_test.py.');
if (!class_exists('Dardini_Batch_Store')) {
    require_once dirname(__DIR__) . '/dardini-product-batches.php';
    Dardini_Batch_Integration::register();
    add_action('rest_api_init', ['Dardini_Batch_API', 'register']);
}
Dardini_Batch_Store::install();
add_filter('pre_wp_mail', static fn() => true);
add_filter('woocommerce_webhook_should_deliver', '__return_false');
$admins = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
if (!$admins) throw new RuntimeException('A local administrator is required.');
wp_set_current_user((int) $admins[0]);
require_once __DIR__ . '/validation_test.php';
require_once WC_ABSPATH . 'includes/admin/wc-admin-functions.php';
$product = null;
$orders = [];
$keys = [];
$originalHold = get_option('woocommerce_hold_stock_minutes');
$operation = static function () use (&$keys) { $keys[] = wp_generate_uuid4(); return end($keys); };
$request = static function ($payload) {
    $request = new WP_REST_Request('POST', '/wc/v3/dardini-batches/orders');
    $request->set_header('Content-Type', 'application/json');
    $request->set_body(wp_json_encode($payload));
    return Dardini_Batch_API::order($request);
};
try {
    $product = new WC_Product_Simple();
    $product->set_name('Dardini batch test ' . wp_generate_uuid4());
    $product->set_status('draft');
    $product->set_regular_price('100.00');
    $product->set_manage_stock(true);
    $product->set_stock_quantity(5);
    $product->set_tax_status('none');
    $id = $product->save();
    $receipt = ['product_id' => $id, 'mode' => 'new_batch', 'quantity' => 3, 'price' => '120.00',
        'container' => 'BATCH-TEST', 'added_date' => '2026-12-03', 'operation_id' => $operation()];
    $added = Dardini_Batch_Store::receipt($receipt);
    $batchId = $added['batch_id'];
    expectBatch((int) wc_get_product($id)->get_stock_quantity('edit') === 8, 'Receiving a batch should increase aggregate stock.');
    expectBatch(wc_get_product($id)->get_regular_price('edit') === '100.00', 'A new batch must never overwrite the product price.');
    expectBatch(Dardini_Batch_Store::receipt($receipt) === $added, 'Repeated receipts should return the original result.');
    expectBatch((int) wc_get_product($id)->get_stock_quantity('edit') === 8, 'A retry must not increase stock again.');
    try { Dardini_Batch_Store::receipt(array_replace($receipt, ['quantity' => 4])); throw new RuntimeException('Changed retry data must conflict.'); }
    catch (DomainException $expected) {}
    $standard = Dardini_Batch_Store::standard($id);
    expectBatch((int) $standard['remaining'] === 5 && $standard['unit_price'] === '100.00', 'Initial stock and its price must remain separate.');
    update_option('woocommerce_hold_stock_minutes', 60);
    $heldOrders = [];
    for ($index = 0; $index < 2; $index++) {
        $pending = wc_create_order();
        $pending->add_product(wc_get_product($id), 4);
        $pending->save();
        $heldOrders[] = $pending;
        $orders[] = $pending->get_id();
    }
    wc_reserve_stock_for_order($heldOrders[0]);
    $reservationBlocked = false;
    try { wc_reserve_stock_for_order($heldOrders[1]); }
    catch (Automattic\WooCommerce\Checkout\Helpers\ReserveStockException $expected) { $reservationBlocked = true; }
    expectBatch($reservationBlocked, 'Public checkout reservations must not count override-priced units.');
    expectBatch(Dardini_Batch_Store::available(Dardini_Batch_Store::standard($id)) === 1, 'Standard availability must subtract existing checkout holds.');
    $sale = ['product_id' => $id, 'batch_id' => $batchId, 'quantity' => 2, 'operation_id' => $operation(),
        'order' => ['payment_method' => 'manual', 'payment_method_title' => 'Manual sale',
            'billing' => ['first_name' => 'Batch', 'last_name' => 'Test', 'email' => 'batch-test@example.invalid', 'country' => 'US'],
            'line_items' => [['product_id' => $id, 'quantity' => 2, 'subtotal' => '0.01', 'total' => '0.01']]]];
    $response = $request($sale);
    if (is_wp_error($response)) throw new RuntimeException('Batch sale failed: ' . $response->get_error_message());
    $created = $response->get_data();
    $orders[] = $created['id'];
    expectBatch($created['total'] === '240.00', 'The server must charge the saved batch price, not a submitted amount.');
    expectBatch((int) Dardini_Batch_Store::batch($batchId, $id)['remaining'] === 1, 'A sale should consume only its selected batch.');
    expectBatch((int) Dardini_Batch_Store::standard($id)['remaining'] === 5, 'A private batch sale must preserve standard stock.');
    foreach ($heldOrders as $held) wc_release_stock_for_order($held);
    expectBatch($request($sale)->get_data() === $created, 'Order retries should return the original order.');
    $order = wc_get_order($created['id']);
    $items = array_values($order->get_items());
    $item = $items[0];
    expectBatch((int) $item->get_meta('_dardini_batch_id') === $batchId, 'Order items must retain their batch identity.');
    $item->set_quantity(3);
    wc_maybe_adjust_line_item_product_stock($item);
    expectBatch((int) Dardini_Batch_Store::batch($batchId, $id)['remaining'] === 0, 'Increasing an order quantity should consume the same batch.');
    $item->set_quantity(2);
    wc_maybe_adjust_line_item_product_stock($item);
    expectBatch((int) Dardini_Batch_Store::batch($batchId, $id)['remaining'] === 1, 'Decreasing quantity should restore the original batch.');
    $order = wc_get_order($created['id']);
    $order->update_status('cancelled');
    expectBatch((int) Dardini_Batch_Store::batch($batchId, $id)['remaining'] === 3, 'Cancelling should restore the exact batch.');
    wc_increase_stock_levels($order);
    expectBatch((int) Dardini_Batch_Store::batch($batchId, $id)['remaining'] === 3, 'Repeating a cancellation must not restore twice.');
    $sale['operation_id'] = $operation();
    $response = $request($sale);
    if (is_wp_error($response)) throw new RuntimeException($response->get_error_message());
    $orders[] = $response->get_data()['id'];
    $order = wc_get_order(end($orders));
    $item = array_values($order->get_items())[0];
    $refund = wc_create_refund(['order_id' => $order->get_id(), 'amount' => 120, 'refund_payment' => false, 'restock_items' => true,
        'line_items' => [$item->get_id() => ['qty' => 1, 'refund_total' => 120, 'refund_tax' => []]]]);
    if (is_wp_error($refund)) throw new RuntimeException('Refund failed: ' . $refund->get_error_message());
    $keys[] = 'refund-restock:' . $refund->get_id();
    expectBatch((int) Dardini_Batch_Store::batch($batchId, $id)['remaining'] === 2, 'Partial restocking refunds must restore the original batch quantity.');
    wc_restock_refunded_items(wc_get_order($order->get_id()), [$item->get_id() => ['qty' => 1]]);
    expectBatch((int) Dardini_Batch_Store::batch($batchId, $id)['remaining'] === 2, 'Repeating the same refund must not restock twice.');
    $refund = wc_create_refund(['order_id' => $order->get_id(), 'amount' => 10, 'refund_payment' => false, 'restock_items' => false]);
    if (is_wp_error($refund)) throw new RuntimeException($refund->get_error_message());
    expectBatch((int) Dardini_Batch_Store::batch($batchId, $id)['remaining'] === 2, 'Money-only refunds must not change stock.');
    $publicOrder = wc_create_order();
    $orders[] = $publicOrder->get_id();
    $publicOrder->add_product(wc_get_product($id), 1);
    $publicOrder->save();
    wc_reduce_stock_levels($publicOrder);
    expectBatch((int) Dardini_Batch_Store::standard($id)['remaining'] === 4, 'A normal WooCommerce sale must consume standard stock.');
    expectBatch((int) Dardini_Batch_Store::batch($batchId, $id)['remaining'] === 2, 'Normal orders must preserve private batch stock.');
    wc_increase_stock_levels($publicOrder);
    expectBatch((int) Dardini_Batch_Store::standard($id)['remaining'] === 5, 'Normal cancellation must restore standard stock.');
    $_SERVER['REQUEST_URI'] = '/wp-json/wc/store/v1/cart';
    expectBatch((int) wc_get_product($id)->get_stock_quantity() === 5, 'The public Store API must expose only standard stock.');
    $product = wc_get_product($id);
    $product->set_backorders('yes');
    expectBatch(!$product->backorders_allowed(), 'The native backorders filter passes a product ID and must disable public backorders without crashing.');
    ob_start();
    try {
        woocommerce_simple_add_to_cart();
        $productForm = ob_get_contents();
    } finally { ob_end_clean(); }
    expectBatch(str_contains($productForm, 'name="quantity"'), 'The native product purchase form must render for a batch-managed product.');
    expectBatch((bool) preg_match('/max=["\x27]5["\x27]/', $productForm), 'The product form must cap purchases at standard stock.');
    $_SERVER['REQUEST_URI'] = '/wp-json/wc/v3/products/' . $id;
    expectBatch($product->backorders_allowed(), 'The public backorders filter must preserve internal product settings.');
    $_SERVER['REQUEST_URI'] = '/wp-json/wc/store/v1/cart';
    $untrackedProduct = new WC_Product_Simple();
    $untrackedProduct->set_backorders('yes');
    expectBatch($untrackedProduct->backorders_allowed(), 'Untracked products retain their own backorders setting.');
    unset($_SERVER['REQUEST_URI']);
    try { wc_update_product_stock(wc_get_product($id), 100, 'set'); throw new RuntimeException('Ambiguous aggregate stock edits must be rejected.'); }
    catch (WC_Data_Exception $expected) {}
    $unsafeUpdate = wc_get_product($id);
    $unsafeUpdate->set_regular_price('1.00');
    $unsafeUpdate->set_stock_quantity(100);
    try { $unsafeUpdate->save(); throw new RuntimeException('A combined legacy price/stock update must be rejected before any fields are saved.'); }
    catch (WC_Data_Exception $expected) {}
    clean_post_cache($id);
    expectBatch(wc_get_product($id)->get_regular_price('edit') === '100.00', 'Rejected stock updates must not partially overwrite the original price.');
    $adjust = Dardini_Batch_Store::adjust(['product_id' => $id, 'batch_id' => $standard['id'], 'delta' => -5, 'reason' => 'Test standard exhaustion', 'operation_id' => $operation()]);
    $_SERVER['REQUEST_URI'] = '/wp-json/wc/store/v1/products';
    expectBatch(!wc_get_product($id)->is_in_stock(), 'Override-only stock must not be purchasable publicly.');
    unset($_SERVER['REQUEST_URI']);
    expectBatch((int) wc_get_product($id)->get_stock_quantity('edit') === 2, 'Internal stock must still include the private batch.');
    expectBatch(wc_get_product($id)->get_regular_price('edit') === '100.00', 'All stock lifecycle operations must preserve the original product price.');
    $children = [];
    for ($index = 0; $index < 2; $index++) {
        $pipes = [];
        $process = proc_open([PHP_BINARY, __DIR__ . '/concurrent_sale.php', $root, (string) $id, (string) $batchId, $operation()],
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $children[] = [$process, $pipes];
    }
    $outcomes = [];
    foreach ($children as [$process, $pipes]) {
        $output = stream_get_contents($pipes[1]);
        $diagnostics = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        if (proc_close($process) !== 0) throw new RuntimeException('Concurrent worker failed: ' . $diagnostics . $output);
        $result = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        $outcomes[] = $result['status'];
        if ($result['status'] === 'ok') $orders[] = $result['id'];
        else expectBatch($result['code'] === 409, 'An exhausted concurrent batch sale should return a conflict.');
    }
    sort($outcomes);
    expectBatch($outcomes === ['error', 'ok'], 'Only one concurrent sale may consume the last two units.');
    expectBatch((int) Dardini_Batch_Store::batch($batchId, $id)['remaining'] === 0, 'Concurrent sales must not produce negative batch stock.');
    clean_post_cache($id);
    $listing = wc_get_product($id);
    $listing->set_status('publish'); $listing->save();
    Dardini_Batch_Store::pause();
    clean_post_cache($id);
    expectBatch(wc_get_product($id)->get_status('edit') === 'draft', 'Deactivation must pause tracked public listings.');
    Dardini_Batch_Store::resume();
    clean_post_cache($id);
    expectBatch(wc_get_product($id)->get_status('edit') === 'publish', 'Reactivation should restore the original listing status.');
    require __DIR__ . '/manual_orders_test.php';
    require __DIR__ . '/invoice_financials_test.php';
    wp_set_current_user(0);
    expectBatch(!Dardini_Batch_API::can_read() && !Dardini_Batch_API::can_write(), 'Unauthenticated callers must not access batch records.');
    $unauthorisedRequest = new WP_REST_Request('GET', '/wc/v3/dardini-batches');
    $unauthorisedRequest->set_query_params(['product_ids' => (string) $id]);
    $unauthorised = rest_do_request($unauthorisedRequest);
    expectBatch($unauthorised->get_status() === 401, 'The registered batch route must reject unauthenticated requests.');
    echo "WordPress batch receipt, sale, retry, quantity, cancellation, refund and public-stock tests passed.\n";
} finally {
    Dardini_Batch_Store::rollback();
    if ($originalHold === false) delete_option('woocommerce_hold_stock_minutes'); else update_option('woocommerce_hold_stock_minutes', $originalHold);
    foreach ($orders as $orderId) {
        $order = wc_get_order($orderId);
        if ($order) $order->delete(true);
    }
    if ($product && $product->get_id()) {
        global $wpdb;
        $id = $product->get_id();
        $wpdb->query($wpdb->prepare('DELETE a FROM ' . Dardini_Batch_Store::table('allocations') . ' a JOIN ' . Dardini_Batch_Store::table('stock') . ' b ON b.id=a.batch_id WHERE b.product_id=%d', $id));
        $wpdb->delete(Dardini_Batch_Store::table('stock'), ['product_id' => $id]);
        $product->delete(true);
    }
    foreach ($keys as $key) $wpdb->delete(Dardini_Batch_Store::table('operations'), ['operation_key' => $key]);
}
