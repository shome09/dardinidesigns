<?php
/** Verify semicolon-split imports and guard behaviour in a disposable LOCAL database. */
$settings = parse_ini_file(__DIR__ . '/../.env', false, INI_SCANNER_RAW);
if (!in_array($settings['DB_HOST'] ?? '', ['localhost', '127.0.0.1'], true)) throw new RuntimeException('Local DIMS database settings required.');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli($settings['DB_HOST'], $settings['DB_USER'], $settings['DB_PASS'], $settings['DB_NAME']);
$database = 'dardini_trigger_import_test_' . bin2hex(random_bytes(5));
$nativeMariaDB = stripos($db->server_info, 'MariaDB') !== false;
$canonical = str_replace('$$', ';', preg_replace('/^DELIMITER.*$/m', '', file_get_contents(__DIR__ . '/../migrations/manual/20261203_batch_inventory.sql')));
$import = file_get_contents(__DIR__ . '/../migrations/manual/20261209_batch_inventory_mariadb.sql');
preg_match_all('/CREATE TRIGGER (dims_\w+)\b.*?^END;/ms', $canonical, $definitions);
$expected = [];
foreach ($definitions[0] as $definition) $expected[] = str_replace('CREATE TRIGGER', 'CREATE OR REPLACE TRIGGER', rtrim($definition, ';'));
$decoded = [];
$apply = static function ($sql) use ($db, $nativeMariaDB, &$decoded) {
    // Deliberately split at EVERY semicolon, like the failing import path.
    foreach (explode(';', preg_replace('/^--.*$/m', '', $sql)) as $statement) {
        $statement = trim($statement);
        if ($statement === '') continue;
        if (str_starts_with($statement, 'PREPARE dims_batch_trigger_stmt')) {
            $definition = $db->query('SELECT @dims_batch_trigger_sql')->fetch_row()[0];
            $decoded[] = $definition;
            if (!$nativeMariaDB) {
                // MySQL cannot PREPARE CREATE TRIGGER. Check the transported definition
                // and run its unchanged body using the native single-query interface.
                preg_match('/^CREATE OR REPLACE TRIGGER (dims_\w+)/', $definition, $name);
                if (!$name) throw new RuntimeException('Invalid encoded trigger definition.');
                $db->query('DROP TRIGGER IF EXISTS `' . $name[1] . '`');
                $db->query(str_replace('CREATE OR REPLACE TRIGGER', 'CREATE TRIGGER', $definition));
                continue;
            }
        }
        if (!$nativeMariaDB && in_array($statement, ['EXECUTE dims_batch_trigger_stmt', 'DEALLOCATE PREPARE dims_batch_trigger_stmt'], true)) continue;
        $db->query($statement);
    }
};
$blocked = static function ($sql) use ($db) {
    try { $db->query($sql); }
    catch (mysqli_sql_exception $error) {
        if ($error->getSqlState() === '45000') return;
        throw $error;
    }
    throw new RuntimeException('A protected stock mutation was accepted: ' . $sql);
};
try {
    $db->query("CREATE DATABASE `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $db->select_db($database);
    $db->query('CREATE TABLE stock(id int PRIMARY KEY,quantity int NOT NULL,is_sold tinyint NOT NULL DEFAULT 0,cost decimal(12,2)) ENGINE=InnoDB');
    $db->query("CREATE TABLE sales(id int PRIMARY KEY,stock_id int,quantity_sold int,note varchar(100) DEFAULT '') ENGINE=InnoDB");
    $apply(explode('DROP TRIGGER', $canonical, 2)[0]);
    try {
        $db->query(explode(';', $definitions[0][0], 2)[0]);
        throw new RuntimeException('The truncated trigger should reproduce SQL syntax error 1064.');
    } catch (mysqli_sql_exception $error) { if ($error->getCode() !== 1064) throw $error; }
    $apply($import);
    if ($decoded !== $expected) throw new RuntimeException('Encoded import changed the original guard definitions.');
    $db->query('INSERT INTO stock VALUES (1,5,0,20,0,0),(2,5,0,20,0,0)');
    $db->query('INSERT INTO sales(id,stock_id,quantity_sold) VALUES (1,1,1)');
    $db->query('UPDATE stock SET woo_batch_managed=1 WHERE id=1');
    $db->query('UPDATE stock SET cost=21 WHERE id=1');
    $blocked('UPDATE stock SET quantity=6 WHERE id=1');
    $blocked('UPDATE stock SET is_sold=1 WHERE id=1');
    $blocked('DELETE FROM stock WHERE id=1');
    $blocked('INSERT INTO sales(id,stock_id,quantity_sold) VALUES (2,1,1)');
    $blocked('UPDATE sales SET quantity_sold=2 WHERE id=1');
    $blocked('UPDATE sales SET stock_id=2 WHERE id=1');
    $blocked('DELETE FROM sales WHERE id=1');
    $db->query("UPDATE sales SET note='Bookkeeping allowed' WHERE id=1");
    $db->query('SET @dims_woo_sync_suppress=1');
    $db->query('UPDATE stock SET quantity=8 WHERE id=1');
    $db->query('SET @dims_woo_sync_suppress=0');
    $db->query('UPDATE stock SET quantity=6 WHERE id=2');
    $db->query('INSERT INTO sales(id,stock_id,quantity_sold) VALUES (2,2,1)');
    $rows = $db->query('SELECT * FROM stock ORDER BY id')->fetch_all(MYSQLI_ASSOC);
    $sales = $db->query('SELECT * FROM sales ORDER BY id')->fetch_all(MYSQLI_ASSOC);
    $decoded = [];
    $apply($import);
    if ($decoded !== $expected || $rows !== $db->query('SELECT * FROM stock ORDER BY id')->fetch_all(MYSQLI_ASSOC) || $sales !== $db->query('SELECT * FROM sales ORDER BY id')->fetch_all(MYSQLI_ASSOC)) throw new RuntimeException('Re-import must preserve data and trigger definitions.');
    if ((int) $db->query('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()')->fetch_row()[0] !== 5) throw new RuntimeException('Expected all five guards.');
    $blocked('UPDATE stock SET quantity=99 WHERE id=1');
    echo "Truncated trigger reproduced 1064; semicolon-split transport, five original guards and repeat import passed.\n";
    echo $nativeMariaDB ? "MariaDB prepared trigger creation executed natively.\n" : "MySQL verification: decoded trigger bodies executed directly; MariaDB PREPARE support is not exercised on this server.\n";
} finally {
    if (!preg_match('/^dardini_trigger_import_test_[a-f0-9]{10}$/D', $database)) throw new RuntimeException('Invalid fixture database name.');
    $db->query("DROP DATABASE IF EXISTS `$database`");
}
