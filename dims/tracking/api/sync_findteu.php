<?php

header('Content-Type: application/json');

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../includes/findteu.php';

if (!isLoggedIn() || !hasAnyRole(['admin', 'manager'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true) ?: [];
$csrf_token = (string)($input['csrf_token'] ?? '');
if ($csrf_token === '' || !hash_equals((string)($_SESSION['findteu_csrf'] ?? ''), $csrf_token)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Session expired. Reload the page and try again.']);
    exit;
}

$freight_id = filter_var($input['freight_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($freight_id === false) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'A valid freight record is required.']);
    exit;
}

try {
    $details = syncFindTeuFreight($conn, $freight_id, (int)$_SESSION['user_id']);
    if (function_exists('logActivity')) {
        logActivity('findteu_sync', 'shipping_freight', $freight_id, (string)$freight_id, 'FindTEU tracking synchronised', null, ['provider' => 'findteu']);
    }
    echo json_encode(['success' => true, 'message' => 'FindTEU tracking synchronised.', 'details' => $details]);
} catch (Throwable $error) {
    http_response_code($error instanceof InvalidArgumentException ? 400 : ($error instanceof DomainException ? 429 : 502));
    echo json_encode(['success' => false, 'error' => $error->getMessage()]);
}
