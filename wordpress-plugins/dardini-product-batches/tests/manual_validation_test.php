<?php
require_once __DIR__ . '/../includes/validation.php';
require_once __DIR__ . '/../includes/manual-sale.php';
function expectManual($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
expectManual(dardini_manual_paid([]) === true, 'Omitted payment must retain paid compatibility.');
expectManual(dardini_manual_paid(['paid' => false]) === false, 'Unpaid must remain unpaid.');
try { dardini_manual_paid(['paid' => 'false']); throw new RuntimeException('Invalid payment accepted.'); }
catch (InvalidArgumentException $expected) {}
$lines = dardini_manual_lines([['product_id' => 12, 'quantity' => 3, 'unit_price' => '12.50']]);
expectManual($lines[0]['total'] === '37.50', 'Line totals must use the order-specific price.');
foreach ([[], [['product_id' => 12, 'quantity' => 0, 'unit_price' => '2']],
    [['product_id' => 12, 'quantity' => 1, 'unit_price' => '0']],
    [['product_id' => 12, 'quantity' => 1, 'unit_price' => '1.234']],
    [['product_id' => 12, 'quantity' => 1, 'unit_price' => '2'], ['product_id' => 12, 'quantity' => 1, 'unit_price' => '3']]] as $invalid) {
    try { dardini_manual_lines($invalid); throw new RuntimeException('Invalid sale lines accepted.'); }
    catch (InvalidArgumentException $expected) {}
}
$plan = dardini_manual_allocate([
    ['id' => 3, 'added_date' => '2026-12-03', 'available' => 3],
    ['id' => 2, 'added_date' => '2026-12-01', 'available' => 1],
    ['id' => 1, 'added_date' => '2026-12-01', 'available' => 2],
], 4);
expectManual($plan === [1 => 2, 2 => 1, 3 => 1], 'FIFO must sort by receipt date then ID and span stock sources.');
try { dardini_manual_allocate([['id' => 1, 'added_date' => '2026-01-01', 'available' => 0]], 1); throw new RuntimeException('Unavailable stock accepted.'); }
catch (DomainException $expected) {}
echo "Manual sale validation, totals and FIFO tests passed.\n";
