<?php
$environment = parse_ini_file(__DIR__ . '/../.env', false, INI_SCANNER_RAW);
if (($environment['ADMIN_ENV'] ?? '') !== 'local' || !in_array($environment['LOCAL_DB_HOST'], ['localhost', '127.0.0.1'], true)) throw new RuntimeException('Local Admin database required.');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$connection = new mysqli($environment['LOCAL_DB_HOST'], $environment['LOCAL_DB_USER'], $environment['LOCAL_DB_PASS'], $environment['LOCAL_DB_NAME'], (int) $environment['LOCAL_DB_PORT']);
$table = 'dd_newsletter_test_' . bin2hex(random_bytes(5));
$sql = str_replace('dd_dardini_newsletter', $table, file_get_contents($argv[1] ?? __DIR__ . '/../db_migrations/20261209_newsletter_status.sql'));
$apply = static function () use ($connection, $sql) {
    $connection->multi_query($sql);
    do { if ($result = $connection->store_result()) $result->free(); }
    while ($connection->more_results() && $connection->next_result());
};
try {
    $connection->query("CREATE TABLE `$table` (id int PRIMARY KEY, email varchar(255)) ENGINE=InnoDB");
    $connection->query("INSERT INTO `$table` VALUES (1,'migration-test@example.invalid')");
    $apply(); $apply();
    $row = $connection->query("SELECT * FROM `$table` WHERE id=1")->fetch_assoc();
    if ($row['status'] !== 'new' || $row['email'] !== 'migration-test@example.invalid') throw new RuntimeException('Existing records must survive the schema upgrade with the new default status.');
    $connection->query("UPDATE `$table` SET status='contacted' WHERE id=1");
    $apply();
    if ($connection->query("SELECT status FROM `$table` WHERE id=1")->fetch_assoc()['status'] !== 'contacted') throw new RuntimeException('Rerunning the migration must preserve existing status values.');
    echo "Newsletter migration upgrades old tables and reruns without changing existing records.\n";
} finally {
    $connection->query("DROP TABLE IF EXISTS `$table`");
}
