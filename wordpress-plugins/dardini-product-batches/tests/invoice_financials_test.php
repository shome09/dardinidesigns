<?php
/** Runs only inside the disposable WordPress integration harness. */
Dardini_Invoice_Financials::register();
$invoiceProduct = new WC_Product_Simple();
$invoiceProduct->set_name('Invoice fixture'); $invoiceProduct->set_regular_price('99.00');
$invoiceProduct->set_manage_stock(true); $invoiceProduct->set_stock_quantity(10); $invoiceProduct->save();
$invoiceOrders = []; $invoiceKeys = []; $invoiceCoupons = [];
$callInvoice = static function ($id, $payload = null) {
    $request = new WP_REST_Request($payload === null ? 'GET' : 'POST', '/wc/v3/dardini-invoices/orders/' . $id . '/financials');
    if ($payload !== null) { $request->set_header('Content-Type','application/json'); $request->set_body(wp_json_encode($payload)); }
    return rest_do_request($request);
};
try {
    foreach (['on-hold','processing','completed'] as $status) {
        $order = wc_create_order(); $invoiceOrders[] = $order->get_id();
        $lineId = $order->add_product($invoiceProduct, 2);
        $order->calculate_totals();
        if ($status === 'on-hold') {
            $coupon = new WC_Coupon(); $coupon->set_code('invoice-fixture-' . wp_generate_password(8,false));
            $coupon->set_discount_type('fixed_cart'); $coupon->set_amount('10.00'); $coupon->save(); $invoiceCoupons[] = $coupon;
            $order->apply_coupon($coupon->get_code());
        }
        $order->set_status($status); $order->save();
        $stockBefore = wc_get_product($invoiceProduct->get_id())->get_stock_quantity();
        $before = $callInvoice($order->get_id())->get_data();
        $key = wp_generate_uuid4(); $invoiceKeys[] = $key;
        $payload = ['operation_id'=>$key, 'version'=>$before['version'], 'actor'=>'fixture-admin','invoice_number'=>'AUTO-123',
            'amounts'=>['currency'=>'USD','items'=>[$lineId=>'198.00'],'quantities'=>[$lineId=>'2'],
                'discount'=>'17.00','fees'=>'2.00','shipping'=>'5.00','tax'=>'12.00','total'=>'200.00']];
        $response = $callInvoice($order->get_id(),$payload);
        expectBatch($response->get_status() === 200, 'Invoice overwrite failed: ' . wp_json_encode($response->get_data()));
        $after = $callInvoice($order->get_id())->get_data();
        $notes=wc_get_order_notes(['order_id'=>$order->get_id(),'type'=>'internal']);
        expectBatch((bool) array_filter($notes,static fn($note)=>str_contains($note->content,'Invoice AUTO-123 financial overwrite')), 'Private invoice note missing.');
        $noteCount=count($notes);
        expectBatch(!wc_get_order($order->get_id())->get_items('coupon'), 'Coupon-derived discount was not replaced.');
        expectBatch($after['snapshot']['total'] === '200.00' && Dardini_Invoice_Financials::minor((string) $after['snapshot']['discount'], 2) === 1700, 'Invoice financials not persisted.');
        expectBatch($after['snapshot']['status'] === $status && wc_get_product($invoiceProduct->get_id())->get_stock_quantity() === $stockBefore, 'Invoice overwrite changed status or stock.');
        expectBatch($callInvoice($order->get_id(),$payload)->get_data() === $response->get_data(), 'Invoice retry did not replay.');
        expectBatch(count(wc_get_order_notes(['order_id'=>$order->get_id(),'type'=>'internal']))===$noteCount,'Retry duplicated the private note.');
        $payload['operation_id'] = wp_generate_uuid4();
        expectBatch($callInvoice($order->get_id(),$payload)->get_status() === 409, 'Stale order snapshot accepted.');
        $payload['version'] = $after['version']; $payload['amounts']['total']='201.00';
        expectBatch($callInvoice($order->get_id(),$payload)->get_status() === 400, 'Unbalanced order overwrite accepted.');
        expectBatch($callInvoice($order->get_id())->get_data()['snapshot']['total'] === '200.00', 'Rejected request altered the order.');
        $payload['amounts']['total']='200.00';
        $failure = static function () { throw new RuntimeException('Injected failure after order save'); };
        add_action('woocommerce_after_order_object_save', $failure);
        $payload['amounts']['fees']='3.00'; $payload['amounts']['total']='201.00';
        try { $failed = $callInvoice($order->get_id(),$payload); }
        finally { remove_action('woocommerce_after_order_object_save', $failure); }
        $rolledBack = $callInvoice($order->get_id())->get_data();
        expectBatch($failed->get_status() === 503 && $rolledBack['snapshot']['total'] === '200.00', 'Failed overwrite was not rolled back: ' . wp_json_encode(['response'=>$failed->get_data(), 'total'=>$rolledBack['snapshot']['total']]));
        $payload['version'] = $callInvoice($order->get_id())->get_data()['version'];
        $payload['amounts']['fees']='-2.00'; $payload['amounts']['total']='196.00';
        expectBatch($callInvoice($order->get_id(),$payload)->get_status()===200, 'Signed invoice fees failed.');
        if ($status === 'on-hold') {
            $payload['version']=$callInvoice($order->get_id())->get_data()['version'];
            $payload['amounts']['fees']='-1.00'; $payload['amounts']['total']='197.00';
            $children=[];
            for ($child=0;$child<2;$child++) {
                $payload['operation_id']=wp_generate_uuid4();$invoiceKeys[]=$payload['operation_id'];
                $process=proc_open([PHP_BINARY,__DIR__.'/concurrent_invoice.php',$root,(string)$order->get_id(),(string)$admins[0],base64_encode(wp_json_encode($payload))],
                    [0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
                $children[]=[$process,$pipes];
            }
            $statuses=[];
            foreach ($children as [$process,$pipes]) {
                $output=stream_get_contents($pipes[1]);$diagnostics=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
                expectBatch(proc_close($process)===0,'Concurrent invoice child failed: '.$diagnostics);
                $statuses[]=json_decode($output,true,512,JSON_THROW_ON_ERROR)['status'];
            }
            sort($statuses);expectBatch($statuses===[200,409],'Concurrent financial overwrites both succeeded.');
            $callInvoice($order->get_id());
        }
        $order = wc_get_order($order->get_id()); $order->set_status('cancelled'); $order->save();
        $payload['version'] = $callInvoice($order->get_id())->get_data()['version'];
        expectBatch($callInvoice($order->get_id(),$payload)->get_status() === 409, 'Cancelled order accepted.');
        $order->set_status('processing'); $order->save();
        $refund = wc_create_refund(['order_id'=>$order->get_id(),'amount'=>'1.00','reason'=>'fixture','refund_payment'=>false,'restock_items'=>false]);
        expectBatch(!is_wp_error($refund), 'Refund fixture could not be created.');
        $payload['version'] = $callInvoice($order->get_id())->get_data()['version'];
        expectBatch($callInvoice($order->get_id(),$payload)->get_status() === 409, 'Partially refunded order accepted.');
        $refund->delete(true);
    }
    $invoiceKeys[]=wp_generate_uuid4();
    Dardini_Batch_Store::receipt(['product_id'=>$invoiceProduct->get_id(),'mode'=>'new_batch','quantity'=>3,'price'=>'120.00','added_date'=>'2020-01-01','container'=>'INVOICE','operation_id'=>end($invoiceKeys)]);
    $invoiceKeys[]=wp_generate_uuid4();
    $manual=new WP_REST_Request('POST','/wc/v3/dardini-batches/manual-orders');
    $manual->set_header('Content-Type','application/json');
    $manual->set_body(wp_json_encode(['operation_id'=>end($invoiceKeys),'sale_rep'=>'Invoice fixture','paid'=>true,
        'billing'=>['first_name'=>'Test','last_name'=>'Buyer','email'=>'test@example.invalid','phone'=>'123','address_1'=>'Test','city'=>'Test','state'=>'AZ','postcode'=>'85260','country'=>'US'],
        'items'=>[['product_id'=>$invoiceProduct->get_id(),'quantity'=>1,'unit_price'=>'99.00']]]));
    $created=Dardini_Manual_Sale::create($manual);expectBatch(!is_wp_error($created),'Tracked invoice order fixture failed: ' . (is_wp_error($created) ? $created->get_error_message() : ''));
    $trackedId=$created->get_data()['id'];$invoiceOrders[]=$trackedId;
    $current=$callInvoice($trackedId)->get_data();
    $trackedLine=array_values(array_filter($current['snapshot']['items'],static fn($row)=>$row['type']==='line_item'))[0]['id'];
    $allocations=Dardini_Batch_Store::rows('SELECT * FROM '.Dardini_Batch_Store::table('allocations').' WHERE item_id=%d',[$trackedLine]);
    $stock=wc_get_product($invoiceProduct->get_id())->get_stock_quantity();
    $invoiceKeys[]=wp_generate_uuid4();
    $result=$callInvoice($trackedId,['operation_id'=>end($invoiceKeys),'version'=>$current['version'],'actor'=>'fixture-admin',
        'amounts'=>['currency'=>'USD','items'=>[$trackedLine=>'105.00'],'quantities'=>[$trackedLine=>'1'],'discount'=>'5.00','fees'=>'0.00','shipping'=>'0.00','tax'=>'0.00','total'=>'100.00']]);
    expectBatch($result->get_status()===200,'Tracked order financial overwrite failed.');
    expectBatch($allocations===Dardini_Batch_Store::rows('SELECT * FROM '.Dardini_Batch_Store::table('allocations').' WHERE item_id=%d',[$trackedLine]) && $stock===wc_get_product($invoiceProduct->get_id())->get_stock_quantity(),'Invoice overwrite changed FIFO allocations or stock.');
    foreach (['JPY'=>['105','5','0','100'],'BHD'=>['105.000','5.000','0.123','100.123']] as $currency=>$money) {
        $currencyOrder=wc_create_order();$invoiceOrders[]=$currencyOrder->get_id();
        $currencyOrder->set_currency($currency);$currencyLine=$currencyOrder->add_product($invoiceProduct,1);$currencyOrder->calculate_totals();$currencyOrder->save();
        $snapshot=$callInvoice($currencyOrder->get_id())->get_data();$invoiceKeys[]=wp_generate_uuid4();
        $precisionBefore=wc_get_price_decimals();
        $result=$callInvoice($currencyOrder->get_id(),['operation_id'=>end($invoiceKeys),'version'=>$snapshot['version'],'actor'=>'fixture-admin',
            'amounts'=>['currency'=>$currency,'items'=>[$currencyLine=>$money[0]],'quantities'=>[$currencyLine=>'1'],'discount'=>$money[1],'fees'=>'0','shipping'=>'0','tax'=>$money[2],'total'=>$money[3]]]);
        expectBatch($result->get_status()===200,'Currency precision overwrite failed: '.wp_json_encode($result->get_data()));
        expectBatch(wc_get_price_decimals()===$precisionBefore,'Request currency precision leaked.');
    }
    wp_set_current_user(0);
    expectBatch($callInvoice($invoiceOrders[0])->get_status() === 401, 'Anonymous financial snapshot allowed.');
    wp_set_current_user((int) $admins[0]);
    $split = Dardini_Invoice_Financials::allocate(99999999999999, [1=>50000000000000,2=>50000000000001]);
    expectBatch(array_sum($split) === 99999999999999 && $split[2] >= $split[1], 'Large exact allocation failed.');
    echo "Invoice overwrite, paid/unpaid, replay, conflict, rejection and rollback tests passed.\n";
} finally {
    wp_set_current_user((int) $admins[0]);
    foreach ($invoiceOrders as $id) { $order=wc_get_order($id); if ($order) $order->delete(true); }
    foreach ($invoiceCoupons as $coupon) $coupon->delete(true);
    global $wpdb;
    $wpdb->query($wpdb->prepare('DELETE a FROM '.Dardini_Batch_Store::table('allocations').' a JOIN '.Dardini_Batch_Store::table('stock').' b ON b.id=a.batch_id WHERE b.product_id=%d',$invoiceProduct->get_id()));
    $wpdb->delete(Dardini_Batch_Store::table('stock'),['product_id'=>$invoiceProduct->get_id()]);
    $invoiceProduct->delete(true);
    foreach ($invoiceKeys as $key) Dardini_Batch_Store::query('DELETE FROM ' . Dardini_Batch_Store::table('operations') . ' WHERE operation_key=%s', [$key]);
}
