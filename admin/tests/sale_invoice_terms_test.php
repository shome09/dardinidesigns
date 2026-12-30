<?php
/** Temporary tables shadow application tables for this connection only. */
$adminRoot = getenv('DARDINI_ADMIN_TEST_ROOT') ?: dirname(__DIR__);
require_once $adminRoot . '/includes/sale-invoice.php';
$settings = parse_ini_file(__DIR__ . '/../.env', false, INI_SCANNER_RAW);
if (($settings['ADMIN_ENV'] ?? '') !== 'local' || !in_array($settings['LOCAL_DB_HOST'], ['localhost','127.0.0.1'], true)) throw new RuntimeException('Use the local test harness and local database only.');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $conn = new mysqli($settings['LOCAL_DB_HOST'], $settings['LOCAL_DB_USER'], $settings['LOCAL_DB_PASS'], $settings['LOCAL_DB_NAME'], (int) $settings['LOCAL_DB_PORT']);
} catch (mysqli_sql_exception $error) { fwrite(STDERR, 'Local database unavailable (code ' . $error->getCode() . ").\n"); exit(1); }
$conn->set_charset('utf8mb4');
foreach (['20261202_sale_invoice_drafts.sql','20261218_sale_invoice_terms_templates.sql'] as $migration) {
    $conn->query(str_replace('CREATE TABLE IF NOT EXISTS', 'CREATE TEMPORARY TABLE', file_get_contents($adminRoot . '/db_migrations/' . $migration)));
}
$defaults = sale_invoice_load_terms_templates($conn, 'https://fixture.invalid');
if (count(array_unique($defaults)) !== 1 || count($defaults) !== 3) throw new RuntimeException('Initial terms must preserve existing wording.');
$templates = ['builder'=>"Builder terms\nRenée <script>test</script>", 'fabricator'=>'Fabricator terms', 'homeowner'=>'Homeowner terms'];
sale_invoice_save_terms_templates($conn, 'https://fixture.invalid/', $templates, 'fixture-editor');
if (sale_invoice_load_terms_templates($conn, 'https://fixture.invalid') !== $templates) throw new RuntimeException('Shared templates did not reload.');
if (sale_invoice_load_terms_templates($conn, 'https://other.invalid') !== $defaults) throw new RuntimeException('Template stores were mixed.');
try { sale_invoice_save_terms_templates($conn, 'https://fixture.invalid', array_replace($templates,['builder'=>'']), 'invalid-editor'); throw new RuntimeException('Blank template accepted.'); } catch (InvalidArgumentException $expected) {}
if (sale_invoice_load_terms_templates($conn, 'https://fixture.invalid') !== $templates) throw new RuntimeException('Invalid template save overwrote existing text.');
$order = require __DIR__ . '/fixtures/sale-invoice-order.php';
$fields = sale_invoice_defaults($order);
$fields['terms_template'] = 'builder'; $fields['terms'] = $templates['builder'];
$fields['amounts'] = ['currency'=>'USD','items'=>['101'=>'95.10','102'=>'20.20'],'discount'=>'10.00','fees'=>'2.00','shipping'=>'5.00','tax'=>'13.03'];
sale_invoice_save_draft($conn, 'https://fixture.invalid', 123, $fields, 'invoice-editor', $order);
if (sale_invoice_load_draft($conn, 'https://fixture.invalid', 123)['fields'] !== $fields) throw new RuntimeException('Invoice amounts/terms were not persisted.');
sale_invoice_save_terms_templates($conn, 'https://fixture.invalid', array_replace($templates,['builder'=>'Updated shared builder terms']), 'other-editor');
if (sale_invoice_load_draft($conn, 'https://fixture.invalid', 123)['fields']['terms'] !== $templates['builder']) throw new RuntimeException('Template edits changed the saved invoice.');
try {
    $invalid = $fields; $invalid['amounts']['tax'] = '-1.00';
    sale_invoice_save_draft($conn, 'https://fixture.invalid', 123, $invalid, 'invalid-editor', $order);
    throw new RuntimeException('Unbalanced invoice saved.');
} catch (InvalidArgumentException $expected) {}
if (sale_invoice_load_draft($conn, 'https://fixture.invalid', 123)['fields'] !== $fields) throw new RuntimeException('Unbalanced save changed a valid draft.');
$legacy = sale_invoice_defaults($order); unset($legacy['amounts'],$legacy['terms_template']);
$stmt = $conn->prepare('INSERT INTO dd_sale_invoice_drafts (store_key,order_id,fields_json,updated_by) VALUES (?,?,?,?)');
$stmt->execute([hash('sha256','https://fixture.invalid'),124,json_encode($legacy),'legacy']);
$loaded = sale_invoice_load_draft($conn, 'https://fixture.invalid',124)['fields'];
if ($loaded['amounts'] !== null || $loaded['terms_template'] !== 'custom') throw new RuntimeException('Legacy stored draft failed.');
echo "Terms persistence, store isolation, validation, invoice snapshots and amount-save protection passed.\n";
