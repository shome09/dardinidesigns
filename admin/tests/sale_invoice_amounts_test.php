<?php
require_once (getenv('DARDINI_ADMIN_TEST_ROOT') ?: dirname(__DIR__)) . '/includes/sale-invoice.php';
$order = require __DIR__ . '/fixtures/sale-invoice-order.php';
$order['line_items'][0]['id'] = 101;
$order['line_items'][1]['id'] = 102;
$fields = sale_invoice_defaults($order);
$fields['terms_template'] = 'builder';
$fields['terms'] = 'Invoice-only builder text';
$fields['amounts'] = ['currency'=>'USD','items'=>['101'=>'95.10','102'=>'20.20'], 'discount'=>'10.00','fees'=>'2.00','shipping'=>'5.00','tax'=>'13.03'];
$model = sale_invoice_model($order, sale_invoice_validate_fields($fields));
if ($model['subtotal'] !== 11530 || $model['tax'] !== 1303 || $model['total'] !== 12533 || $model['difference'] !== 0) throw new RuntimeException('Invoice-only amounts were not applied.');
sale_invoice_require_balanced($order, $fields);
$html = sale_invoice_html($order, $fields);
if (!str_contains($html, 'USD 95.10') || !str_contains($html, 'USD 13.03') || !str_contains($html, 'Invoice-only builder text')) throw new RuntimeException('Preview ignored financial/terms overrides.');
if ($order['line_items'][0]['subtotal'] !== '100.10') throw new RuntimeException('Order data was mutated.');
foreach ([['tax'=>'12.03'], ['items'=>['999'=>'115.30']], ['currency'=>'JPY']] as $override) {
    try {
        sale_invoice_require_balanced($order, array_replace($fields, ['amounts'=>array_replace($fields['amounts'],$override)]));
        throw new RuntimeException('Unbalanced/stale invoice was accepted.');
    } catch (InvalidArgumentException $expected) {}
}
foreach (['-1.00','1e3','1.001',[], '99999999999999'] as $value) {
    try {
        $invalid = $fields; $invalid['amounts']['tax'] = $value;
        sale_invoice_model($order, sale_invoice_validate_fields($invalid));
        throw new RuntimeException('Invalid amount accepted.');
    } catch (InvalidArgumentException $expected) {}
}
$fields['amounts']['fees'] = '-2.00'; $fields['amounts']['tax'] = '17.03';
sale_invoice_require_balanced($order, $fields);
$withSnapshot = $fields;
$withSnapshot['amounts']['quantities'] = ['101'=>'2','102'=>'1'];
$changed = $order; $changed['line_items'][0]['quantity'] = 3;
try { sale_invoice_require_balanced($changed, $withSnapshot); throw new RuntimeException('Changed quantity snapshot accepted.'); } catch (InvalidArgumentException $expected) {}
foreach (['JPY'=>['95','20','10','2','5','13'], 'BHD'=>['95.100','20.200','10.000','2.000','5.000','13.030']] as $currency=>$amounts) {
    $otherOrder = $order; $otherOrder['currency']=$currency;
    $otherFields = sale_invoice_defaults($otherOrder);
    $otherFields['amounts']=['currency'=>$currency,'items'=>['101'=>$amounts[0],'102'=>$amounts[1]],'discount'=>$amounts[2],'fees'=>$amounts[3],'shipping'=>$amounts[4],'tax'=>$amounts[5]];
    sale_invoice_require_balanced($otherOrder,$otherFields);
}
$legacy = sale_invoice_defaults($order); unset($legacy['amounts'], $legacy['terms_template']);
$legacy = sale_invoice_validate_fields($legacy);
if ($legacy['amounts'] !== null || $legacy['terms_template'] !== 'custom') throw new RuntimeException('Legacy draft compatibility failed.');
$fields['total'] = '0.01';
if (sale_invoice_model($order, $fields)['total'] !== 12533) throw new RuntimeException('Submitted total replaced the order total.');
try { sale_invoice_validate_fields(array_replace($fields,['terms_template'=>'unknown'])); throw new RuntimeException('Unknown template accepted.'); } catch (InvalidArgumentException $expected) {}
echo "Invoice overrides, reconciliation, stale lines, precision, signed fees, terms snapshot and legacy tests passed.\n";

$edited = $fields; $edited['amounts']['total'] = '150.33'; $edited['amounts']['tax'] = '42.03';
sale_invoice_require_balanced($order, $edited);
if (sale_invoice_model($order, $edited)['total'] !== 15033) throw new RuntimeException('Editable invoice total ignored.');
$latest = $order; $latest['total'] = '999.99';
sale_invoice_require_balanced($latest, $edited);
foreach (['-1','1e3','1.001',[],null] as $value) {
    $bad = $edited; $bad['amounts']['total'] = $value;
    try { sale_invoice_require_balanced($order, $bad); throw new RuntimeException('Invalid invoice total accepted.'); } catch (InvalidArgumentException $expected) {}
}
echo "Editable invoice total and order independence passed.\n";
