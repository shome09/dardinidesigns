<?php
/**
 * Release Edit Lock API
 * Release lock when user leaves page or saves
 *
 * POST /api/release_lock.php
 * Request: {lock_token}
 * Response: {success}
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

// Delete lock (only if it belongs to current user)
$delete = $conn->prepare("DELETE FROM edit_locks WHERE lock_token = ? AND user_id = ?");
$delete->bind_param('si', $lock_token, $user_id);

if ($delete->execute()) {
    echo json_encode([
        'success' => true,
        'message' => 'Lock released'
    ]);
} else {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Failed to release lock']);
}
