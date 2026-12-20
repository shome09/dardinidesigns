<?php

// Normalise legacy configuration failures, which can terminate with plain text.
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
ob_start(static function ($output) {
    $decoded = json_decode($output, true);
    if (!is_array($decoded) || !isset($decoded['success'])) {
        http_response_code(500);
        return json_encode(['success' => false, 'error' => 'Container information is unavailable.']);
    }
    return $output;
});

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

require_once __DIR__ . '/../includes/containers.php';
try {
    $parameters = dimsContainerParameters($_GET);
} catch (InvalidArgumentException $error) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $error->getMessage()]);
    exit;
}

try {
    require_once __DIR__ . '/api/auth.php';
    requireApiAuth();
    jsonResponse(['success' => true] + dimsGetContainers($conn, $parameters));
} catch (Throwable $error) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Container information is unavailable.']);
}
