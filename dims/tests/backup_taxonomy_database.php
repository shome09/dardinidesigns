<?php
if (PHP_SAPI !== 'cli') exit(1);
require_once __DIR__ . '/../config.php';
$directory = sys_get_temp_dir() . '/dims-taxonomy-backup-' . bin2hex(random_bytes(6));
if (!mkdir($directory, 0700)) throw new RuntimeException('Cannot create backup directory.');
$path = $directory . '/before-repair.sql';
$environment = getenv();
$environment['MYSQL_PWD'] = DB_PASS;
$process = proc_open([
    '/opt/homebrew/bin/mysqldump', '--host=' . DB_HOST, '--user=' . DB_USER,
    '--single-transaction', '--routines', '--triggers', '--no-tablespaces',
    '--set-gtid-purged=OFF', '--result-file=' . $path, DB_NAME,
], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, null, $environment);
if (!is_resource($process)) throw new RuntimeException('Could not start database backup.');
fclose($pipes[0]);
$output = stream_get_contents($pipes[1]);
$error = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
if (proc_close($process) !== 0) throw new RuntimeException('Database backup failed: ' . $error);
chmod($path, 0600);
if (filesize($path) === 0) throw new RuntimeException('Database backup is empty.');
echo 'Backup: ' . $path . "\nBytes: " . filesize($path) . "\nSHA256: " . hash_file('sha256', $path) . "\n";
