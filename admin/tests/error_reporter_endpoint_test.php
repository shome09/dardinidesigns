<?php
/** Real HTTP validation against a temporary local server with a fake transport. */
$root = sys_get_temp_dir() . '/error-endpoint-' . bin2hex(random_bytes(6));
mkdir($root . '/api', 0700, true);
copy(dirname(__DIR__) . '/api/report-client-error.php', $root . '/api/report-client-error.php');
file_put_contents($root . '/auth.php', <<<'FIXTURE'
<?php
session_start();
$_SESSION = ['admin_error_csrf' => 'fixture', 'admin_logged_in' => true, 'admin_name' => 'Server user'];
function requireLogin($ajax) { if (($_SERVER['HTTP_X_TEST_AUTH'] ?? '') !== 'yes') {http_response_code(401); exit;} }
class AdminErrorReporter {
    public static function current() {return new self();}
    public function report($message, $file, $line, $severity) {file_put_contents(__DIR__ . '/received.json', json_encode(['user'=>$_SESSION['admin_name'],'message'=>$message,'file'=>$file,'line'=>$line]));}
}
FIXTURE);
$socket = stream_socket_server('tcp://127.0.0.1:0', $number, $message);
$address = stream_socket_get_name($socket, false); fclose($socket);
$server = proc_open([PHP_BINARY, '-S', $address, '-t', $root], [0 => ['file', '/dev/null', 'r'], 1 => ['file', $root . '/server.log', 'a'], 2 => ['file', $root . '/server.log', 'a']], $pipes);
try {
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $socket = @stream_socket_client('tcp://' . $address, $number, $message, .1);
        if ($socket) {fclose($socket); break;}
        usleep(50000);
    }
    $request = static function ($auth, $origin, $token, $body, $method = 'POST') use ($address) {
        $curl = curl_init('http://' . $address . '/api/report-client-error.php');
        curl_setopt_array($curl, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['X-Test-Auth: ' . ($auth ? 'yes' : 'no'), 'Origin: ' . $origin, 'X-Admin-Error-CSRF: ' . $token, 'Content-Type: application/json'], CURLOPT_TIMEOUT => 3]);
        curl_exec($curl); $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE); curl_close($curl); return $status;
    };
    $body = json_encode(['message' => 'JS fixture', 'file' => '/admin/js/app.js', 'line' => 12, 'user' => 'Forged user']);
    foreach ([[false, 'http://' . $address, 'fixture', $body, 'POST', 401], [true, 'https://attacker.invalid', 'fixture', $body, 'POST', 403],
        [true, 'http://' . $address, 'bad', $body, 'POST', 403], [true, 'http://' . $address, 'fixture', '{}', 'POST', 400],
        [true, 'http://' . $address, 'fixture', str_repeat('x', 9000), 'POST', 413], [true, 'http://' . $address, 'fixture', $body, 'GET', 405],
        [true, 'http://' . $address, 'fixture', json_encode(['message'=>'Root page error','file'=>'/admin/','line'=>0]), 'POST', 204],
        [true, 'http://' . $address, 'fixture', json_encode(['message'=>'Bad path','file'=>'/admin/../secret','line'=>1]), 'POST', 400],
        [true, 'http://' . $address, 'fixture', json_encode(['message'=>'Bad line','file'=>'/admin/index.php','line'=>-1]), 'POST', 400],
        [true, 'http://' . $address, 'fixture', $body, 'POST', 204]] as [$auth, $origin, $token, $input, $method, $expected]) {
        if ($request($auth, $origin, $token, $input, $method) !== $expected) throw new RuntimeException('Endpoint status failed: ' . $expected);
    }
    $received = json_decode(file_get_contents($root . '/received.json'), true);
    if ($received['user'] !== 'Server user') throw new RuntimeException('Client forged an identity.');
    echo "Browser endpoint authentication, origin, CSRF, size, method and server identity tests passed.\n";
} finally {
    proc_terminate($server); proc_close($server);
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $path) {
        $path->isDir() ? rmdir($path->getPathname()) : unlink($path->getPathname());
    }
    rmdir($root);
}
