<?php
$root = sys_get_temp_dir() . '/admin-errors-' . bin2hex(random_bytes(6));
mkdir($root, 0700);
mkdir($root . '/public', 0700);
file_put_contents($root . '/.env', "ADMIN_ENV=local\nLOCAL_TEAMS_ERROR_WEBHOOK_URL=https://workflow.invalid/hook?secret=hidden\nLOCAL_TEAMS_ERROR_STATE_DIR=\"$root/state\"\nLOCAL_DB_PASS=super-secret-password\n");
$_SERVER['SCRIPT_FILENAME'] = $root . '/page.php';
$_SERVER['DOCUMENT_ROOT'] = $root . '/public';
$_SESSION = ['admin_logged_in' => true, 'admin_name' => 'Fixture user', 'admin_email' => 'fixture@example.invalid'];
try {
    require_once dirname(__DIR__) . '/includes/error-reporter.php';
    $sent = [];
    $reporter = new AdminErrorReporter($root, static function ($url, $payload) use (&$sent) { $sent[] = $payload; return true; });
    $reporter->report('password=super-secret-password https://service.invalid/?token=hidden customer@example.invalid', $root . '/page.php', 12, 'PHP warning');
    $facts = array_column($sent[0]['attachments'][0]['content']['body'][1]['facts'], 'value', 'title');
    if ($facts['User'] !== 'Fixture user | fixture@example.invalid' || $facts['File'] !== 'admin/page.php:12' || $facts['Environment'] !== 'Local') throw new RuntimeException('Missing identity, file or environment.');
    if (str_contains(json_encode($sent), 'super-secret-password') || str_contains(json_encode($sent), 'token=hidden') || str_contains($facts['Error'], 'customer@example.invalid')) throw new RuntimeException('Error data was not redacted.');
    $reporter->report('password=super-secret-password https://service.invalid/?token=hidden customer@example.invalid', $root . '/page.php', 12, 'PHP warning');
    if (count($sent) !== 1) throw new RuntimeException('Duplicate report delivered.');
    (new AdminErrorReporter($root, static function () { throw new RuntimeException('Persistent duplicate should not send.'); }))->report('password=super-secret-password https://service.invalid/?token=hidden customer@example.invalid', $root . '/page.php', 12, 'PHP warning');
    for ($index = 0; $index < 12; $index++) $reporter->report('Failure ' . $index, $root . '/page.php', 13, 'PHP warning');
    if (count($sent) !== 10) throw new RuntimeException('Environment rate limit failed.');
    foreach (['sandbox' => 'SBX', 'production' => 'PROD'] as $environment => $prefix) {
        file_put_contents($root . '/.env', "ADMIN_ENV=$environment\n{$prefix}_TEAMS_ERROR_WEBHOOK_URL=https://workflow.invalid/hook\n{$prefix}_TEAMS_ERROR_STATE_DIR=\"$root/$environment\"\n");
        $other = new AdminErrorReporter($root, static function ($url, $payload) use (&$sent) { $sent[] = $payload; return true; });
        $other->report('Environment check', $root . '/page.php', 10);
        $body = $sent[count($sent)-1]['attachments'][0]['content']['body'];
        if ($body[0]['text'] !== 'Admin error · ' . ucfirst($environment)) throw new RuntimeException('Wrong environment selected.');
    }
    $before = count($sent);
    $other->exception(new InvalidArgumentException('Insufficient inventory.'));
    if (count($sent) !== $before) throw new RuntimeException('Validation sent an alert.');
    $other->log('Connected to database', $root . '/page.php', 14);
    if (count($sent) !== $before) throw new RuntimeException('Informational log reported.');
    $other->log('API request failed', $root . '/page.php', 15);
    if (count($sent) !== $before + 1) throw new RuntimeException('Log-only failure not reported.');
    $other->exception(new RuntimeException('Caught technical failure'));
    $afterCatch = count($sent);
    $other->log('Operation error: Caught technical failure', $root . '/page.php', 16);
    if (count($sent) !== $afterCatch) throw new RuntimeException('Caught failure reported twice through logging.');
    $other->log('Validation error: Insufficient inventory.', $root . '/page.php', 17);
    if (count($sent) !== $afterCatch) throw new RuntimeException('Validation log reported.');
    $other->log('API failed: {"customer":"Sensitive fixture name","phone":"123456789"}', $root . '/page.php', 18);
    $last = json_encode($sent[count($sent)-1]);
    if (str_contains($last, 'Sensitive fixture name') || str_contains($last, '123456789')) throw new RuntimeException('Structured response leaked customer data.');
    $other->log('API error <html><body>Sensitive fixture content</body></html>', $root . '/page.php', 19);
    if (str_contains(json_encode($sent[count($sent)-1]), 'Sensitive fixture content')) throw new RuntimeException('HTML response body leaked.');
    $before = count($sent);
    $_SERVER['SCRIPT_FILENAME'] = dirname($root) . '/sales/page.php';
    $other->report('Sales excluded', $root . '/page.php', 12);
    if (count($sent) !== $before) throw new RuntimeException('Sales request reported.');
    echo "Reporter identity, redaction, environment selection, deduplication, rate limits and validation tests passed.\n";
} finally {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $path) {
        $path->isDir() ? rmdir($path->getPathname()) : unlink($path->getPathname());
    }
    rmdir($root);
}

foreach (['2026-01-15T12:00:00Z'=>'2026-01-15 04:00:00 PST','2026-07-15T12:00:00Z'=>'2026-07-15 05:00:00 PDT'] as $instant=>$expected) {
    if (admin_error_timestamp(new DateTimeImmutable($instant)) !== $expected) throw new RuntimeException('Pacific timestamp/DST failed.');
}
echo "Pacific winter/summer timestamps passed.\n";
