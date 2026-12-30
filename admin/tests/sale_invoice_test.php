<?php
$adminTestRoot = getenv('DARDINI_ADMIN_TEST_ROOT') ?: dirname(__DIR__);

require_once $adminTestRoot . '/includes/sale-invoice.php';

function expectInvoice($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}

$order = require __DIR__ . '/fixtures/sale-invoice-order.php';
$fields = sale_invoice_defaults($order);
expectInvoice($fields['invoice_number'] === 'INV-123' && $fields['invoice_date'] === '2026-07-16', 'Defaults must use the public order number and order date.');
expectInvoice(str_contains($fields['customer_details'], 'AMG STONE') && str_contains($fields['customer_details'], 'Renée'), 'Customer details should retain company and Unicode names.');
expectInvoice(sale_invoice_validate_fields($fields) === $fields, 'Default fields should validate unchanged.');
foreach (['invoice_date' => '2026-02-30', 'invoice_number' => '', 'notes' => str_repeat('x', 4001), 'contact_name' => []] as $key => $invalid) {
    try {
        sale_invoice_validate_fields(array_replace($fields, [$key => $invalid]));
        throw new RuntimeException('Invalid invoice text was accepted: ' . $key);
    } catch (InvalidArgumentException $expected) {
        // Invalid client fields must never be saved or rendered as an invoice.
    }
}
$model = sale_invoice_model($order);
expectInvoice($model['subtotal'] === 12030, 'Product subtotals must be summed without floating-point errors.');
expectInvoice($model['discount'] === 1000 && $model['fees'] === 200 && $model['shipping'] === 500 && $model['tax'] === 803, 'Invoice components should come from WooCommerce.');
expectInvoice($model['total'] === 12533 && $model['refunded'] === 1510, 'Order total and refunds must remain separate.');
expectInvoice(sale_invoice_money(12533, 'USD', 2) === 'USD 125.33', 'Currency code and decimal amount should be explicit.');
expectInvoice(sale_invoice_minor('0.105', 2) === 11 && sale_invoice_minor('-0.105', 2) === -11, 'Money rounding should be decimal-safe.');
expectInvoice(sale_invoice_model(array_replace($order, ['currency' => 'JPY', 'total' => '1234']))['precision'] === 0, 'JPY should have no decimal places.');
expectInvoice(sale_invoice_model(array_replace($order, ['currency' => 'BHD', 'line_items'=>[['subtotal'=>'1.234']], 'discount_total'=>'0', 'fee_lines'=>[], 'shipping_total'=>'0', 'total_tax'=>'0']))['total'] === 1234, 'Three-decimal currencies should retain precision.');
$html = sale_invoice_html($order, array_replace($fields, ['notes' => '<img src="https://invalid.example">']));
expectInvoice(str_contains($html, '&lt;script&gt;') && !str_contains($html, '<script>'), 'Order descriptions must be escaped.');
expectInvoice(str_contains($html, '&lt;img src=') && !str_contains($html, 'src="https://invalid.example"'), 'Draft text must not become remote PDF resources.');
expectInvoice(str_contains($html, 'USD 125.33') && str_contains($html, 'Olivia Bakeman'), 'The shared template should include financial and business details.');
echo "Invoice validation, calculations and template tests passed.\n";

if (in_array('--pdf', $argv, true)) {
    $pdf = sale_invoice_pdf($html);
    expectInvoice(str_starts_with($pdf, '%PDF-'), 'PDF output must have a valid header.');
    expectInvoice(preg_match_all('/\/Type\s*\/Page\b/', $pdf) === 1, 'A normal invoice should fit on one page including its terms and footer.');
    expectInvoice(str_contains($pdf, '/MediaBox [0.000 0.000 612.000 792.000]'), 'PDF paper size must be US Letter.');
    echo "Invoice PDF generation tests passed.\n";
}
