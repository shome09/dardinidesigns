<?php
require_once __DIR__ . '/../includes/validation.php';
function expectBatch($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
expectBatch(dardini_batch_price('00120.5') === '120.50', 'Prices should normalise without floating-point rounding.');
foreach (['0', '0.00', '-10', '12.345', 'NaN', '', '1e3', [], '10000000000'] as $invalid) {
    try { dardini_batch_price($invalid); throw new RuntimeException('An invalid batch price was accepted.'); }
    catch (InvalidArgumentException $expected) {}
}
expectBatch(dardini_batch_quantity('3') === 3, 'Whole-number quantities should be accepted.');
foreach (['0', '-1', '1.5', [], '2147483648'] as $invalid) {
    try { dardini_batch_quantity($invalid); throw new RuntimeException('An invalid quantity was accepted.'); }
    catch (InvalidArgumentException $expected) {}
}
expectBatch(dardini_batch_date('2026-12-03') === '2026-12-03', 'Valid ISO dates should be retained.');
try { dardini_batch_date('2026-02-30'); throw new RuntimeException('An invalid date was accepted.'); }
catch (InvalidArgumentException $expected) {}
expectBatch(dardini_batch_operation(str_repeat('a', 32)) === str_repeat('a', 32), 'Retry identifiers should be stable.');
echo "Batch validation tests passed.\n";
