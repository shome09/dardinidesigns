<?php
require_once (getenv('DARDINI_SALES_TEST_ROOT') ?: dirname(__DIR__)) . '/includes/product-batches.php';
function wc_api_request($route, $method, $parameters) {
    if (!empty($GLOBALS['offline'])) throw new RuntimeException('Offline');
    return ['products' => [12 => ['tracked' => true, 'batches' => [['id' => 9, 'available' => 0, 'kind' => 'fixed', 'unit_price' => '120.00']]]]];
}
function expectSalesBatch($condition, $message) { if (!$condition) throw new RuntimeException($message); }
$product = ['id' => 12, 'meta_data' => [['key' => '_dardini_batch_managed', 'value' => 'yes']]];
$state = sales_batch_state($product);
expectSalesBatch($state['tracked'] && $state['available'], 'Tracked products should load fresh batch data.');
try { sales_select_batch($state, 9, 2); throw new RuntimeException('New sales must reject unavailable stock.'); }
catch (InvalidArgumentException $expected) {}
expectSalesBatch(sales_select_batch($state, 9, 2, false)['unit_price'] === '120.00', 'A replay must reach the authoritative endpoint even after its original sale exhausted stock.');
try { sales_select_batch($state, 99, 1, false); throw new RuntimeException('Unknown batches must be rejected.'); }
catch (InvalidArgumentException $expected) {}
$GLOBALS['offline'] = true;
$state = sales_batch_state($product);
expectSalesBatch($state['tracked'] && !$state['available'], 'Plugin failure must pause tracked sales.');
expectSalesBatch(!sales_batch_state(['id' => 13])['tracked'], 'Untracked products retain their original sale flow.');
echo "Sales batch selection, retry and outage tests passed.\n";
