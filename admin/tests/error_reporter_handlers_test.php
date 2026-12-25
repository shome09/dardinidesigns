<?php
/** Isolated PHP processes and an injected transport; never makes an HTTP request. */
$root = sys_get_temp_dir() . '/error-handlers-' . bin2hex(random_bytes(6));
mkdir($root . '/includes', 0700, true);
mkdir($root . '/public', 0700);
$source = file_get_contents(dirname(__DIR__) . '/includes/error-reporter.php');
file_put_contents($root . '/includes/error-reporter.php', str_replace('AdminErrorReporter::boot();', '', $source));
copy(dirname(__DIR__) . '/auth.php', $root . '/auth.php');
copy(dirname(__DIR__) . '/azure-auth.php', $root . '/azure-auth.php');
file_put_contents($root . '/.env', "ADMIN_ENV=local\nLOCAL_TEAMS_ERROR_WEBHOOK_URL=https://workflow.invalid/hook\nLOCAL_TEAMS_ERROR_STATE_DIR=\"$root/state\"\n");
try {
    foreach (['warning', 'exception', 'parse', 'fatal', 'transport', 'previous', 'suppressed', 'script', 'script_closed', 'auth_closed', 'closed_without_token', 'anonymous_script'] as $case) {
        file_put_contents($root . '/page.php', <<<'SETUP'
<?php
require __DIR__ . '/includes/error-reporter.php';
$_SERVER['DOCUMENT_ROOT'] = __DIR__ . '/public';
session_start();
$_SESSION = ['admin_logged_in' => true, 'admin_name' => 'Test', 'admin_email' => 'test@example.invalid'];
if ($argv[1] === 'previous') set_error_handler(static function () {echo 'previous'; return true;});
AdminErrorReporter::boot(static function ($url, $payload) {
    file_put_contents(__DIR__ . '/sent.json', json_encode($payload));
    if ($GLOBALS['argv'][1] === 'transport') throw new RuntimeException('Transport down');
    return true;
});
switch ($argv[1]) {
    case 'warning': trigger_error('Warning fixture', E_USER_WARNING); echo 'continued'; break;
    case 'exception': throw new RuntimeException('Exception fixture');
    case 'parse': require __DIR__ . '/invalid.php'; break;
    case 'fatal': require __DIR__ . '/duplicate.php'; break;
    case 'transport': admin_report_exception(new RuntimeException('Caught fixture')); echo 'continued'; break;
    case 'previous': trigger_error('Previous handler fixture', E_USER_WARNING); break;
    case 'script': admin_error_reporter_script(); break;
    case 'script_closed':
        $_SESSION['admin_error_csrf'] = str_repeat('a',64);
        session_write_close(); admin_error_reporter_script(); break;
    case 'auth_closed':
        $_SERVER['REMOTE_ADDR']='127.0.0.1';
        $_SESSION['admin_auth_method']='azure_oidc';$_SESSION['admin_ip_address']='127.0.0.1';$_SESSION['admin_last_activity']=time();
        require __DIR__ . '/auth.php'; requireLogin();
        $token=$_SESSION['admin_error_csrf'] ?? null;
        session_write_close(); ob_start(); admin_error_reporter_script(); $html=ob_get_clean();
        session_start();
        if (!is_string($token) || ($_SESSION['admin_error_csrf'] ?? null)!==$token) throw new RuntimeException('Browser token was not persisted before session close.');
        session_write_close(); echo $html; break;
    case 'closed_without_token': session_write_close(); admin_error_reporter_script(); break;
    case 'anonymous_script': unset($_SESSION['admin_logged_in']); admin_error_reporter_script(); break;
    case 'suppressed': @trigger_error('Suppressed fixture', E_USER_WARNING); echo 'continued'; break;
}
SETUP);
        file_put_contents($root . '/invalid.php', '<?php if (');
        file_put_contents($root . '/duplicate.php', '<?php function duplicate_fixture() {} function duplicate_fixture() {}');
        if (is_file($root . '/sent.json')) unlink($root . '/sent.json');
        $process = proc_open([PHP_BINARY, '-d', 'display_errors=0', $root . '/page.php', $case], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $output = stream_get_contents($pipes[1]); $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]); $status = proc_close($process);
        if ($case === 'suppressed') {
            if (is_file($root . '/sent.json')) throw new RuntimeException('Suppressed error reported.');
        } elseif (in_array($case, ['closed_without_token','anonymous_script'], true)) {
            if ($output!=='' || is_file($root . '/sent.json') || $status!==0) throw new RuntimeException('Invalid browser instrumentation emitted.');
        } elseif (in_array($case, ['script','script_closed','auth_closed'], true)) {
            if (!str_contains($output, '/admin/js/error-reporter.js') || !preg_match('/data-csrf="[a-f0-9]{64}"/', $output)) throw new RuntimeException('Browser bootstrap omitted token/script.');
        } elseif (!is_file($root . '/sent.json')) throw new RuntimeException($case . ' was not reported: ' . $errors);
        if (in_array($case, ['warning', 'transport', 'suppressed'], true) && ($status !== 0 || $output !== 'continued')) throw new RuntimeException($case . ' broke the response: ' . $errors);
        if ($case === 'previous' && $output !== 'previous') throw new RuntimeException('Previous handler was bypassed.');
        if (in_array($case, ['fatal', 'parse', 'exception'], true) && $status === 0) throw new RuntimeException('Fatal failure unexpectedly succeeded.');
    }
    echo "PHP warning, exception, parse failure, suppression, handler chaining and transport-isolation tests passed.\n";
} finally {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $path) {
        $path->isDir() ? rmdir($path->getPathname()) : unlink($path->getPathname());
    }
    rmdir($root);
}
