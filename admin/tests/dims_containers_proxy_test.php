<?php

$temporary = sys_get_temp_dir() . '/dims-container-proxy-' . bin2hex(random_bytes(6));
mkdir($temporary . '/includes', 0700, true);
copy(__DIR__ . '/../includes/dims-containers.php', $temporary . '/includes/dims-containers.php');
require_once $temporary . '/includes/dims-containers.php';
mkdir($temporary . '/dims/api/api', 0700, true);
mkdir($temporary . '/dims/includes', 0700, true);
copy(__DIR__ . '/../../dims/api/containers.php', $temporary . '/dims/api/containers.php');
copy(__DIR__ . '/../../dims/includes/containers.php', $temporary . '/dims/includes/containers.php');
file_put_contents($temporary . '/dims/api/api/auth.php', '<?php die("Database Error: private diagnostics");');
$socket = stream_socket_server('tcp://127.0.0.1:0', $errorNumber, $errorMessage);
if (!$socket) throw new RuntimeException('Could not allocate a local test port.');
$address = stream_socket_get_name($socket, false);
fclose($socket);
file_put_contents($temporary . '/router.php', <<<'PHP'
<?php
header('Content-Type: application/json');
if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer local-test-secret') {
    http_response_code(401);
    exit;
}
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/database-failure') { require __DIR__ . '/dims/api/containers.php'; exit; }
if ($path === '/malformed') { echo '<html>not JSON</html>'; exit; }
if ($path === '/unauthorised') { http_response_code(401); exit; }
if ($path === '/failure') { http_response_code(500); exit; }
if ($path === '/invalid') { http_response_code(400); exit; }
if ($path === '/redirect') { header('Location: /success', true, 302); exit; }
if ($path === '/bad-pagination') { echo '{"success":true,"data":[],"pagination":{"page":"1","limit":50,"total":0}}'; exit; }
if ($path === '/bad-row') { echo '{"success":true,"data":[{"id":"1","container_number":"TEST"}],"pagination":{"page":1,"limit":50,"total":1}}'; exit; }
echo json_encode([
    'success' => true,
    'data' => [['id' => 1, 'container_number' => 'TEST-001', 'origin_country' => null,
                'private_token' => 'local-test-secret', 'total_landed_cost' => 100]],
    'pagination' => ['page' => 1, 'limit' => 50, 'total' => 1],
    'private_token' => 'local-test-secret',
]);
PHP);
$server = proc_open([PHP_BINARY, '-S', $address, $temporary . '/router.php'],
    [0 => ['file', '/dev/null', 'r'], 1 => ['file', $temporary . '/server.log', 'a'], 2 => ['file', $temporary . '/server.log', 'a']], $pipes);
try {
    $ready = false;
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $connection = @stream_socket_client('tcp://' . $address, $errorNumber, $errorMessage, 0.1);
        if ($connection) { fclose($connection); $ready = true; break; }
        usleep(50000);
    }
    if (!$ready) throw new RuntimeException('The local proxy fixture server did not start.');
    foreach (['success' => 200, 'malformed' => 502, 'unauthorised' => 502, 'failure' => 502,
              'invalid' => 400, 'redirect' => 502, 'bad-pagination' => 502, 'bad-row' => 502,
              'unconfigured' => 503] as $path => $expected) {
        file_put_contents($temporary . '/.env', "ADMIN_ENV=local\nLOCAL_DIMS_API_URL=http://$address/$path\nLOCAL_DIMS_API_TOKEN=" . ($path === 'unconfigured' ? '' : 'local-test-secret') . "\n");
        try {
            $response = dimsContainerApiRequest(['q' => 'India']);
            if ($expected !== 200 || $response !== [
                'success' => true,
                'data' => [['id' => 1, 'container_number' => 'TEST-001', 'origin_country' => null]],
                'pagination' => ['page' => 1, 'limit' => 50, 'total' => 1],
            ]) throw new LogicException('Proxy returned unexpected or private fields.');
        } catch (RuntimeException $error) {
            if ($error->getCode() !== $expected) throw $error;
        }
    }
    file_put_contents($temporary . '/.env', "ADMIN_ENV=sandbox\nSBX_DIMS_API_URL=http://$address/success\nSBX_DIMS_API_TOKEN=local-test-secret\n");
    try {
        dimsContainerApiRequest([]);
        throw new LogicException('Non-local HTTP should be rejected.');
    } catch (RuntimeException $error) {
        if ($error->getCode() !== 503) throw $error;
    }
    $curl = curl_init('http://' . $address . '/database-failure');
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer local-test-secret']]);
    $body = curl_exec($curl);
    if (curl_getinfo($curl, CURLINFO_RESPONSE_CODE) !== 500
        || json_decode($body, true) !== ['success' => false, 'error' => 'Container information is unavailable.']) {
        throw new RuntimeException('A database bootstrap failure must return a safe JSON 500 response.');
    }
    curl_close($curl);
    echo "Container proxy tests passed.\n";
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    foreach (['router.php', 'server.log', '.env', 'includes/dims-containers.php',
              'dims/api/containers.php', 'dims/includes/containers.php', 'dims/api/api/auth.php'] as $file) {
        if (file_exists($temporary . '/' . $file)) unlink($temporary . '/' . $file);
    }
    rmdir($temporary . '/includes');
    rmdir($temporary . '/dims/api/api');
    rmdir($temporary . '/dims/api');
    rmdir($temporary . '/dims/includes');
    rmdir($temporary . '/dims');
    rmdir($temporary);
}
