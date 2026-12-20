<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/audit_schema.php';
require_once __DIR__ . '/../includes/audit_query.php';
require_once __DIR__ . '/../includes/audit_retention.php';

function expectAudit($value, $message) {
    if (!$value) throw new RuntimeException($message);
}

$database = 'dims_audit_test_' . bin2hex(random_bytes(6));
$source = $conn->query('SELECT DATABASE()')->fetch_row()[0];
$conn->query('CREATE DATABASE `' . $database . '`');
$test = new DimsAuditConnection(DB_HOST, DB_USER, DB_PASS, $database);
$test->set_charset('utf8mb4');
try {
    foreach (array_merge(dimsAuditTables(), ['activity_logs']) as $table) $test->query('CREATE TABLE `' . $table . '` LIKE `' . $source . '`.`' . $table . '`');
    if ($test->query("SHOW COLUMNS FROM activity_logs LIKE 'actor_type'")->num_rows) {
        $test->query('ALTER TABLE activity_logs ADD CONSTRAINT fk_audit_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL');
    } else {
        $test->query('ALTER TABLE activity_logs ADD CONSTRAINT activity_logs_ibfk_1 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE');
        $test->multi_query(file_get_contents(__DIR__ . '/../migrations/20261120_activity_audit.sql'));
        do { if ($result = $test->store_result()) $result->free(); } while ($test->more_results() && $test->next_result());
    }
    expectAudit(count(dimsInstallAuditTriggers($test)) === count(dimsAuditTables()) * 3, 'All business tables need insert, update and delete coverage.');
    $test->query('ALTER TABLE supplier_documents ADD CONSTRAINT audit_test_supplier_fk FOREIGN KEY(supplier_id) REFERENCES suppliers(id) ON DELETE CASCADE');
    $test->query('ALTER TABLE shipping_freight_products ADD CONSTRAINT audit_test_freight_fk FOREIGN KEY(freight_id) REFERENCES shipping_freight(id) ON DELETE CASCADE');
    $test->query('ALTER TABLE shipping_freight_product_spec_values ADD CONSTRAINT audit_test_specs_fk FOREIGN KEY(freight_product_id) REFERENCES shipping_freight_products(id) ON DELETE CASCADE');
    dimsInstallAuditTriggers($test);
    $test->query("INSERT INTO users(username,password,role) VALUES('audit_actor','never-store-this-password','admin')");
    $actorId = (int) $test->insert_id;
    dimsAuditActor('user', $actorId, 'audit_actor', 'test');
    $test->query("INSERT INTO stock(sku,product_name,quantity,landed_cost) VALUES('AUDIT-TEST','Before',2,12.50)");
    $stockId = (int) $test->insert_id;
    $stmt = $test->prepare('UPDATE stock SET product_name=?,quantity=? WHERE id=?');
    $stmt->execute(['After',3,$stockId]);
    $entry = $test->query("SELECT * FROM activity_logs WHERE entity_type='stock' AND action_type='update' ORDER BY id DESC LIMIT 1")->fetch_assoc();
    expectAudit(json_decode($entry['old_values'], true)['quantity'] === 2, 'Updates need persisted before values.');
    expectAudit(json_decode($entry['new_values'], true)['product_name'] === 'After', 'Prepared writes need new values.');
    expectAudit((int) $entry['user_id'] === $actorId && $entry['actor_name'] === 'audit_actor', 'Actor context must reach prepared statements.');
    dimsAuditActor('api', $actorId, 'audit_actor', 'authenticated_api');
    $test->query("INSERT INTO customers(customer_name) VALUES('API fixture')");
    expectAudit($test->query("SELECT actor_type FROM activity_logs WHERE entity_type='customers' ORDER BY id DESC LIMIT 1")->fetch_row()[0] === 'api', 'API actors must be distinguishable.');
    $_SESSION['user_id'] = $actorId;
    dimsAuditActor('integration', null, 'WooCommerce webhook', 'woocommerce_webhook');
    $test->query("INSERT INTO projects(project_name) VALUES('Webhook fixture')");
    $systemEntry = $test->query("SELECT user_id,actor_type FROM activity_logs WHERE entity_type='projects' ORDER BY id DESC LIMIT 1")->fetch_assoc();
    expectAudit($systemEntry['user_id'] === null && $systemEntry['actor_type'] === 'integration', 'Integration actors must not inherit browser user IDs.');
    unset($_SESSION['user_id']);
    dimsAuditActor('user', $actorId, 'audit_actor', 'test');
    $test->query("INSERT INTO suppliers(supplier_name) VALUES('Cascade fixture')");
    $supplierId = (int) $test->insert_id;
    $test->query("INSERT INTO supplier_documents(supplier_id,document_name,file_path) VALUES($supplierId,'Document','document.pdf?signature=private')");
    $test->query("DELETE FROM suppliers WHERE id=$supplierId");
    $related = $test->query("SELECT related_context FROM activity_logs WHERE entity_type='suppliers' AND action_type='delete' ORDER BY id DESC LIMIT 1")->fetch_row()[0];
    expectAudit(str_contains($related, 'Document') && !str_contains($related, 'signature=private'), 'Cascading deletes must preserve redacted child snapshots.');
    $test->query("INSERT INTO shipping_freight(container_number) VALUES('AUDIT1234567')");
    $freightId = (int) $test->insert_id;
    $test->query("INSERT INTO shipping_freight_products(freight_id,product_name) VALUES($freightId,'Nested fixture')");
    $freightProductId = (int) $test->insert_id;
    $test->query("INSERT INTO shipping_freight_product_spec_values(freight_product_id,field_name,field_label,field_value) VALUES($freightProductId,'finish','Finish','nested preserved value')");
    $test->query("DELETE FROM shipping_freight WHERE id=$freightId");
    $nested = $test->query("SELECT related_context FROM activity_logs WHERE entity_type='shipping_freight' AND action_type='delete' ORDER BY id DESC LIMIT 1")->fetch_row()[0];
    expectAudit(str_contains($nested, 'nested preserved value'), 'Multi-level cascades must preserve product specification snapshots.');
    $count = (int) $test->query('SELECT COUNT(*) FROM activity_logs')->fetch_row()[0];
    $test->query("UPDATE stock SET product_name='After' WHERE id=$stockId");
    expectAudit((int) $test->query('SELECT COUNT(*) FROM activity_logs')->fetch_row()[0] === $count, 'No-op saves must not create events.');
    $test->query("UPDATE stock SET description=NULL WHERE id=$stockId");
    $test->query("UPDATE stock SET description='test' WHERE id=$stockId");
    $test->query("UPDATE stock SET description=NULL WHERE id=$stockId");
    $entry = $test->query("SELECT new_values FROM activity_logs WHERE entity_type='stock' ORDER BY id DESC LIMIT 1")->fetch_row()[0];
    expectAudit(array_key_exists('description', json_decode($entry, true)), 'Null field changes must remain visible.');
    $test->begin_transaction();
    $test->query("UPDATE stock SET quantity=7 WHERE id=$stockId");
    $test->rollback();
    expectAudit((int) $test->query("SELECT quantity FROM stock WHERE id=$stockId")->fetch_row()[0] === 3, 'Business writes must roll back.');
    $test->query("CREATE TRIGGER fail_audit BEFORE INSERT ON activity_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='audit unavailable'");
    try {
        $test->query("UPDATE stock SET quantity=8 WHERE id=$stockId");
        throw new RuntimeException('A save succeeded without its audit entry.');
    } catch (mysqli_sql_exception $expected) {
        expectAudit(str_contains($expected->getMessage(), 'audit unavailable'), 'Expected an audit-write failure.');
    }
    $test->query('DROP TRIGGER fail_audit');
    expectAudit((int) $test->query("SELECT quantity FROM stock WHERE id=$stockId")->fetch_row()[0] === 3, 'Audit failure must roll back autocommit writes too.');
    $secret = $test->query("SELECT new_values FROM activity_logs WHERE entity_type='users' LIMIT 1")->fetch_row()[0];
    expectAudit(!str_contains($secret, 'never-store-this-password'), 'Credentials must not be stored.');
    for ($i = 0; $i < 505; $i++) dimsWriteAudit($test, 'csv_fixture', 'test', $i, null, 'Comma, quote " and Unicode café', null, ['value'=>"line one\nline two"]);
    $cutoff = (int) $test->query('SELECT MAX(id) FROM activity_logs')->fetch_row()[0];
    dimsWriteAudit($test, 'csv_fixture', 'test', 999, null, 'excluded after cutoff');
    $filters = dimsAuditQuery(['action'=>'csv_fixture','sort'=>'action_type','order'=>'ASC']);
    $exported = iterator_to_array(dimsAuditExportRows($test, $filters, $cutoff));
    expectAudit(count($exported) === 505, 'CSV must include all pages but exclude post-cutoff entries.');
    expectAudit(count(array_unique(array_column($exported, 'id'))) === 505, 'Sort ties must not duplicate or skip rows.');
    $filters = dimsAuditQuery(['action'=>'csv_fixture','sort'=>'user_id','order'=>'DESC']);
    expectAudit(count(iterator_to_array(dimsAuditExportRows($test, $filters, $cutoff, 17))) === 505, 'Numeric sorting must preserve pagination.');
    expectAudit(!iterator_to_array(dimsAuditExportRows($test, dimsAuditQuery(['action'=>'no_matches']), $cutoff)), 'Empty exports must be valid.');
    foreach (['=1+1',' +SUM(A1:A2)',"\tformula",'@SUM(A1:A2)'] as $cell) expectAudit(str_starts_with(dimsAuditCsvCell($cell), "'"), 'Spreadsheet formulas must be neutralised.');
    expectAudit(dimsAuditSanitise(['password'=>'private','nested'=>['token'=>'private']])['nested']['token'] === '[redacted]', 'Nested secrets must be redacted.');
    expectAudit(dimsAuditSanitise('{"quantity":3}') === ['quantity'=>3], 'Legacy JSON strings must be decoded once.');
    $csv = fopen('php://temp', 'w+b');
    $fixture = ['Comma, quote " and Unicode café', "line one\nline two", '{"value":null}'];
    fputcsv($csv, $fixture, ',', '"', '');
    rewind($csv);
    expectAudit(fgetcsv($csv, 0, ',', '"', '') === $fixture, 'CSV quoting must round-trip Unicode, quotes, newlines and JSON.');
    fclose($csv);
    $test->query("INSERT INTO activity_logs(action_type,entity_type,description,created_at) VALUES('retention','test','expired','2021-02-28 11:59:59'),('retention','test','boundary','2021-02-28 12:00:00')");
    $retention = dimsPurgeAudit($test, false, '2024-02-29 12:00:00');
    expectAudit(str_starts_with($retention['cutoff'], '2021-02-28 12:00:00') && $retention['expired_count'] === 1, 'Retention must use a three-calendar-year leap-day cutoff: ' . json_encode($retention));
    expectAudit((int) $test->query("SELECT COUNT(*) FROM activity_logs WHERE action_type='retention'")->fetch_row()[0] === 2, 'Retention preview must not delete.');
    $test->query("CREATE TRIGGER fail_purge_audit BEFORE INSERT ON activity_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='purge audit unavailable'");
    try {
        dimsPurgeAudit($test, true, '2024-02-29 12:00:00');
        throw new RuntimeException('Purge must fail when its audit event cannot be written.');
    } catch (mysqli_sql_exception $expected) {
        expectAudit(str_contains($expected->getMessage(), 'purge audit unavailable'), 'Expected the purge audit failure.');
    }
    $test->query('DROP TRIGGER fail_purge_audit');
    expectAudit((int) $test->query("SELECT COUNT(*) FROM activity_logs WHERE action_type='retention'")->fetch_row()[0] === 2, 'Purge audit failure must restore the deleted records.');
    $purged = dimsPurgeAudit($test, true, '2024-02-29 12:00:00');
    expectAudit($purged['deleted_count'] === 1, 'Purge must report the actual deletion count.');
    expectAudit((int) $test->query("SELECT COUNT(*) FROM activity_logs WHERE action_type='retention'")->fetch_row()[0] === 1, 'Retention must preserve the exact boundary.');
    $expiredFixtures = implode(',', array_fill(0, 1001, "('retention_batch','test','batch fixture','2020-01-01 00:00:00')"));
    $test->query('INSERT INTO activity_logs(action_type,entity_type,description,created_at) VALUES' . $expiredFixtures);
    expectAudit(dimsPurgeAudit($test, true, '2024-02-29 12:00:00')['deleted_count'] === 1001, 'Manual purge must process multiple batches.');
    expectAudit(dimsAuditExternal('Test provider', 'fixture', static fn() => 'completed', $database) === 'completed', 'External result should be returned unchanged.');
    $external = $test->query("SELECT outcome FROM activity_logs WHERE action_type='external_result' ORDER BY id DESC LIMIT 1")->fetch_row()[0];
    expectAudit($external === 'success', 'External success needs a durable result.');
    try {
        dimsAuditExternal('Test provider', 'fixture failure', static function () { throw new RuntimeException('provider failure'); }, $database);
        throw new RuntimeException('Expected the provider failure.');
    } catch (RuntimeException $error) {
        expectAudit($error->getMessage() === 'provider failure', 'Provider errors must propagate.');
    }
    dimsWriteAudit($test, 'external_request', 'integration', null, null, 'Interrupted fixture', null, null, 'pending', ['external_operation_id'=>'missing_result']);
    $unresolved = iterator_to_array(dimsAuditExportRows($test, dimsAuditQuery(['outcome'=>'unresolved']), PHP_INT_MAX));
    expectAudit(count($unresolved) === 1 && $unresolved[0]['description'] === 'Interrupted fixture', 'Reconciliation must show only unpaired intents.');
    $test->query("DELETE FROM users WHERE id=$actorId");
    expectAudit($test->query("SELECT actor_name FROM activity_logs WHERE entity_type='stock' LIMIT 1")->fetch_row()[0] === 'audit_actor', 'Deleting a user must preserve history.');
    echo "Audit database tests passed.\n";
} finally {
    unset($GLOBALS['dims_audit_actor']);
    $test->close();
    $conn->query('DROP DATABASE `' . $database . '`');
}
