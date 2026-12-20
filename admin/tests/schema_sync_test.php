<?php
/** Import schema-only snapshots into disposable LOCAL databases and verify upgrades. */
$root = dirname(__DIR__, 2);
$environment = parse_ini_file($root . '/admin/.env', false, INI_SCANNER_RAW);
if (($environment['ADMIN_ENV'] ?? '') !== 'local' || !in_array($environment['LOCAL_DB_HOST'], ['localhost', '127.0.0.1'], true)) throw new RuntimeException('A local Admin database connection is required.');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$connection = new mysqli($environment['LOCAL_DB_HOST'], $environment['LOCAL_DB_USER'], $environment['LOCAL_DB_PASS'], $environment['LOCAL_DB_NAME'], (int) $environment['LOCAL_DB_PORT']);
$connection->set_charset('utf8mb4');
function schemaSyncApply($connection, $sql) {
    $connection->multi_query($sql);
    do { if ($result = $connection->store_result()) $result->free(); }
    while ($connection->more_results() && $connection->next_result());
}
function schemaSyncDefinition($connection, $table) {
    return preg_replace('/ AUTO_INCREMENT=\d+/', '', $connection->query("SHOW CREATE TABLE `$table`")->fetch_assoc()['Create Table']);
}
function schemaSyncColumns($connection, $table) {
    $columns = $connection->query("SHOW FULL COLUMNS FROM `$table`")->fetch_all(MYSQLI_ASSOC);
    foreach ($columns as &$column) $column['Type'] = preg_replace('/\b(tinyint|smallint|mediumint|int|bigint)\(\d+\)/', '$1', $column['Type']);
    return $columns;
}
function schemaSyncRows($connection, $table) {
    return $connection->query("SELECT * FROM `$table` ORDER BY 1")->fetch_all(MYSQLI_ASSOC);
}
$local = [];
foreach (['dd_contact_entries', 'dd_dardini_newsletter', 'dd_quick_add_items', 'dd_sale_invoice_drafts'] as $table) $local[$table] = schemaSyncColumns($connection, $table);
$databases = [];
try {
    foreach (['prod' => ['prod/u248707046_ddesigns_wp.sql','prod/admin'], 'sbx' => ['sbx/u248707046_kA70y.sql','sbx/admin_sbx']] as $mode => [$dump, $admin]) {
        $database = 'dardini_schema_test_' . bin2hex(random_bytes(5)) . '_' . $mode;
        $databases[] = $database;
        $connection->query("CREATE DATABASE `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci");
        $connection->select_db($database);
        $connection->query("SET SESSION sql_mode='NO_AUTO_VALUE_ON_ZERO'");
        $source = file_get_contents($root . '/' . $dump);
        if (preg_match('/^(?:USE|DROP|INSERT|UPDATE|DELETE|REPLACE|CREATE DATABASE)\b/im', $source)) throw new RuntimeException('Only schema-only exports can be tested.');
        preg_match_all('/^(?:CREATE TABLE|ALTER TABLE)\s+`dd_[a-zA-Z0-9_]+`\s+.*?;/ms', $source, $statements);
        if (!$statements[0]) throw new RuntimeException('No schema DDL found.');
        schemaSyncApply($connection, implode("\n", $statements[0]));
        $initial = [];
        foreach ($connection->query('SHOW TABLES')->fetch_all(MYSQLI_NUM) as [$table]) $initial[$table] = schemaSyncDefinition($connection, $table);
        if (isset($initial['dd_sale_invoice_drafts'])) throw new RuntimeException('This fixture should reproduce the missing invoice table.');
        $connection->query("INSERT INTO dd_quick_add_items (id,product_id,product_name,price,quantity,added_date,added_by) VALUES (123,456,'Preserved schema fixture',120.50,7,'2026-12-09','schema-test@example.invalid')");
        $connection->query("INSERT INTO dd_dardini_newsletter (id,fname,lname,email) VALUES (123,'Schema','Test','schema-test@example.invalid')");
        if ($mode === 'sbx') {
            $connection->query("UPDATE dd_quick_add_items SET batch_mode=1,batch_id=42,publish_operation_id=REPEAT('a',32) WHERE id=123");
            $connection->query("UPDATE dd_dardini_newsletter SET status='contacted' WHERE id=123");
            $connection->query("INSERT INTO dd_dardini_batch_stock (id,product_id,kind,unit_price,received,remaining,added_date,created_at) VALUES (42,456,'fixed',120.50,7,6,'2026-12-09','2026-12-09 00:00:00')");
            $connection->query("INSERT INTO dd_dardini_batch_allocations VALUES (321,42,1)");
            $connection->query("INSERT INTO dd_dardini_batch_operations VALUES ('schema-test-operation','receipt',REPEAT('b',64),'{}',1,'2026-12-09 00:00:00')");
        }
        $before = [];
        foreach (['dd_quick_add_items','dd_dardini_newsletter'] as $table) $before[$table] = schemaSyncRows($connection, $table);
        if ($mode === 'sbx') foreach (['dd_dardini_batch_stock','dd_dardini_batch_allocations','dd_dardini_batch_operations'] as $table) $before[$table] = schemaSyncRows($connection, $table);
        $migration = file_get_contents($root . '/' . $admin . '/db_migrations/20261209_sync_admin_schema.sql');
        schemaSyncApply($connection, $migration);
        schemaSyncApply($connection, $migration);
        if ($mode === 'prod') {
            $batchMigration = file_get_contents($root . '/prod/db_migrations/20261209_create_wordpress_batch_tables.sql');
            schemaSyncApply($connection, $batchMigration);
            schemaSyncApply($connection, $batchMigration);
        }
        foreach ($local as $table => $columns) {
            if (schemaSyncColumns($connection, $table) !== $columns) throw new RuntimeException($mode . ': ' . $table . ' does not match the local Admin columns.');
        }
        foreach ($before as $table => $rows) {
            $after = schemaSyncRows($connection, $table);
            foreach ($rows as $index => $row) foreach ($row as $column => $value) {
                if ($after[$index][$column] !== $value) throw new RuntimeException($mode . ': existing ' . $table . '.' . $column . ' data changed.');
            }
        }
        if ($mode === 'prod') {
            $row = schemaSyncRows($connection, 'dd_quick_add_items')[0];
            if ($row['batch_mode'] !== '0' || $row['batch_id'] !== null || $row['publish_operation_id'] !== null) throw new RuntimeException('Historical Quick Add rows must retain standard-stock defaults.');
            if (schemaSyncRows($connection, 'dd_dardini_newsletter')[0]['status'] !== 'new') throw new RuntimeException('Existing newsletters must receive the new status default.');
        }
        $connection->query("INSERT INTO dd_sale_invoice_drafts (store_key,order_id,fields_json,updated_by) VALUES (REPEAT('c',64),123,'{}','schema-test@example.invalid')");
        $invoice = schemaSyncRows($connection, 'dd_sale_invoice_drafts');
        schemaSyncApply($connection, $migration);
        if (schemaSyncRows($connection, 'dd_sale_invoice_drafts') !== $invoice) throw new RuntimeException('Rerunning the migration changed a saved invoice.');
        $allowed = ['dd_quick_add_items','dd_dardini_newsletter'];
        foreach ($initial as $table => $definition) {
            if (!in_array($table, $allowed, true) && schemaSyncDefinition($connection, $table) !== $definition) throw new RuntimeException('An unrelated or existing batch table definition changed: ' . $table);
        }
        $batchDefinitions = [];
        foreach (['dd_dardini_batch_stock','dd_dardini_batch_allocations','dd_dardini_batch_operations'] as $table) $batchDefinitions[$table] = schemaSyncDefinition($connection, $table);
        if ($mode === 'prod') $productionBatches = $batchDefinitions;
        elseif ($batchDefinitions !== $productionBatches) throw new RuntimeException('Production batch tables must match the existing SBX schema, including indexes.');
        echo strtoupper($mode) . ": full schema imported locally; Admin columns match local; migration reruns preserve records and unrelated tables.\n";
    }
} finally {
    foreach ($databases as $database) {
        if (!preg_match('/^dardini_schema_test_[a-f0-9]{10}_(prod|sbx)$/D', $database)) throw new RuntimeException('Invalid temporary database name.');
        $connection->query("DROP DATABASE IF EXISTS `$database`");
    }
}
