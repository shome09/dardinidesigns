<?php
$adminTestRoot = getenv('DARDINI_ADMIN_TEST_ROOT') ?: dirname(__DIR__);
require_once $adminTestRoot . '/includes/product-batches.php';
function expectAdminBatch($condition, $message) { if (!$condition) throw new RuntimeException($message); }
$input = ['product_id' => 12, 'batch_mode' => true, 'price' => '120.50', 'quantity' => 3, 'added_date' => '2026-12-03'];
expectAdminBatch(quick_add_batch_validate($input) === 1, 'Valid batch input should be accepted.');
foreach ([['price' => 0], ['price' => '1.234'], ['price' => '-5'], ['quantity' => '2.5'], ['quantity' => 0], ['added_date' => '2026-02-30'], ['product_id' => 0], ['batch_mode' => 'yes']] as $invalid) {
    try { quick_add_batch_validate(array_replace($input, $invalid)); throw new RuntimeException('Invalid batch input was accepted.'); }
    catch (InvalidArgumentException $expected) {}
}
expectAdminBatch(quick_add_batch_validate(['batch_mode' => false]) === 0, 'Standard mode retains the legacy validation flow.');
$_SESSION = ['quick_add_csrf' => 'test-token'];
expectAdminBatch(quick_add_csrf_valid(['csrf_token' => 'test-token']) && !quick_add_csrf_valid([]) && !quick_add_csrf_valid(['csrf_token' => 'wrong']), 'Mutation tokens must match the session.');
echo "Admin batch validation and CSRF tests passed.\n";
