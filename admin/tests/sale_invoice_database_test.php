<?php

require_once __DIR__ . '/../includes/sale-invoice.php';
$environment = parse_ini_file(__DIR__ . '/../.env', false, INI_SCANNER_RAW);
if (($environment['ADMIN_ENV'] ?? '') !== 'local'
    || !in_array($environment['LOCAL_DB_HOST'], ['localhost', '127.0.0.1'], true)) {
    throw new RuntimeException('Invoice database tests require local Admin settings.');
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$connection = new mysqli($environment['LOCAL_DB_HOST'], $environment['LOCAL_DB_USER'],
    $environment['LOCAL_DB_PASS'], $environment['LOCAL_DB_NAME'], (int) $environment['LOCAL_DB_PORT']);
$connection->set_charset('utf8mb4');
$store = 'https://invoice-test.invalid/' . bin2hex(random_bytes(6));
$fields = sale_invoice_defaults(['id' => 123, 'date_created' => '2026-07-16']);
$connection->begin_transaction();
try {
    if (sale_invoice_load_draft($connection, $store, 123) !== null) throw new RuntimeException('A new order should have no saved draft.');
    sale_invoice_save_draft($connection, $store, 123, $fields, 'invoice-test@example.invalid');
    if (sale_invoice_load_draft($connection, $store . '/', 123)['fields'] !== $fields) throw new RuntimeException('Saved draft fields did not reload.');
    $fields['notes'] = 'Updated invoice text';
    sale_invoice_save_draft($connection, $store, 123, $fields, 'second-editor@example.invalid');
    $draft = sale_invoice_load_draft($connection, $store, 123);
    if ($draft['fields']['notes'] !== 'Updated invoice text' || $draft['updated_by'] !== 'second-editor@example.invalid') throw new RuntimeException('Draft update or editor identity was not saved.');
    if (sale_invoice_load_draft($connection, $store . '/other', 123) !== null
        || sale_invoice_load_draft($connection, $store, 124) !== null) throw new RuntimeException('Drafts must be isolated by store and order.');
    try {
        sale_invoice_save_draft($connection, $store, 123, array_replace($fields, ['invoice_date' => 'invalid']), 'invalid-editor');
        throw new RuntimeException('Invalid fields should not be saved.');
    } catch (InvalidArgumentException $expected) {
        if (sale_invoice_load_draft($connection, $store, 123)['fields'] !== $fields) throw new RuntimeException('A failed save overwrote the existing draft.');
    }
    echo "Invoice database draft persistence and isolation tests passed.\n";
} finally {
    $connection->rollback();
}
