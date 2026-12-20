<?php

require_once __DIR__ . '/../api/api/auth.php';
if (APP_ENV !== 'development' || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true)) {
    throw new RuntimeException('HTTP tests require a local development database.');
}
$url = $argv[1] ?? 'http://localhost:8001/dims/api/containers.php';
if (!in_array(parse_url($url, PHP_URL_HOST), ['localhost', '127.0.0.1'], true)) {
    throw new RuntimeException('HTTP tests must target a local server.');
}
$user = $conn->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetch_assoc();
if (!$user) throw new RuntimeException('A local DIMS user is required.');
$tokens = [];
try {
    foreach (['active' => null, 'expired' => '2000-01-01 00:00:00', 'revoked' => null] as $name => $expiry) {
        $created = createApiToken((int) $user['id'], 'Container HTTP test', $expiry);
        if (!$created['success']) throw new RuntimeException('Could not create a test token.');
        $tokens[$name] = $created['token'];
    }
    $revoke = $conn->prepare('UPDATE api_tokens SET is_active = 0 WHERE token_hash = ?');
    $revoke->execute([hashApiToken($tokens['revoked'])]);
    foreach ([
        ['GET', '', null, 401],
        ['GET', '', 'invalid-token', 401],
        ['GET', '', $tokens['expired'], 401],
        ['GET', '', $tokens['revoked'], 401],
        ['POST', '', $tokens['active'], 405],
        ['GET', '?limit=101', $tokens['active'], 400],
        ['GET', '?q[]=invalid', $tokens['active'], 400],
        ['GET', '?limit=1', $tokens['active'], 200],
        ['GET', '?q=ContainerNoMatch' . bin2hex(random_bytes(8)), $tokens['active'], 200],
    ] as [$method, $query, $token, $expectedStatus]) {
        $curl = curl_init($url . $query);
        $allow = '';
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => $token === null ? [] : ['authorization: bearer ' . $token],
            CURLOPT_HEADERFUNCTION => static function ($curl, $header) use (&$allow) {
                if (stripos($header, 'Allow:') === 0) $allow = trim(substr($header, 6));
                return strlen($header);
            }]);
        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $type = curl_getinfo($curl, CURLINFO_CONTENT_TYPE);
        curl_close($curl);
        $response = is_string($body) ? json_decode($body, true) : null;
        if ($status !== $expectedStatus || !is_array($response)
            || !str_starts_with((string) $type, 'application/json')
            || ($response['success'] ?? null) !== ($expectedStatus === 200)) {
            throw new RuntimeException("Unexpected HTTP result: $method $query ($status, expected $expectedStatus).");
        }
        foreach ($tokens as $secret) {
            if (str_contains($body, $secret)) throw new RuntimeException('A token leaked into the response.');
        }
        if ($expectedStatus === 405 && $allow !== 'GET') throw new RuntimeException('Non-GET responses must advertise GET.');
        if (isset($response['data']) && !array_is_list($response['data'])) {
            throw new RuntimeException('Container data must be a JSON list.');
        }
    }
    echo "Container HTTP authentication and response tests passed.\n";
} finally {
    $delete = $conn->prepare('DELETE FROM api_tokens WHERE token_hash = ?');
    foreach ($tokens as $token) $delete->execute([hashApiToken($token)]);
}
