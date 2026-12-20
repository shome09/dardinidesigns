<?php
/**
 * Refresh Edit Lock API
 * Heartbeat to keep lock alive (called every 30s)
 *
 * POST /api/refresh_lock.php
 * Request: {lock_token}
 * Response: {success, expires_at}
 */

header('Content-Type: application/json');
require_once '../config.php';
require_once '../auth.php';

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$lock_token = $input['lock_token'] ?? '';
$user_id = $_SESSION['user_id'];

if (empty($lock_token)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing lock_token']);
    exit;
}

// Verify lock exists and belongs to current user
$check = $conn->prepare("SELECT id FROM edit_locks WHERE lock_token = ? AND user_id = ?");
$check->bind_param('si', $lock_token, $user_id);
$check->execute();
$lock = $check->get_result()->fetch_assoc();

if (!$lock) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Lock not found or expired']);
    exit;
}

// Refresh lock expiry (extend by 30 minutes)
$expires_at = date('Y-m-d H:i:s', strtotime('+30 minutes'));
$update = $conn->prepare("UPDATE edit_locks SET expires_at = ? WHERE id = ?");
$update->bind_param('si', $expires_at, $lock['id']);

if ($update->execute()) {
    echo json_encode([
        'success' => true,
        'expires_at' => $expires_at,
        'message' => 'Lock refreshed'
    ]);
} else {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Failed to refresh lock']);
}
