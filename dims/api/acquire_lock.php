<?php
/**
 * Acquire Edit Lock API
 * Try to acquire edit lock on an entity
 *
 * POST /api/acquire_lock.php
 * Request: {entity_type, entity_id}
 * Response: {success, lock_token, locked_by_user, expires_at}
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
$entity_type = $input['entity_type'] ?? '';
$entity_id = intval($input['entity_id'] ?? 0);
$user_id = $_SESSION['user_id'];

if (empty($entity_type) || $entity_id <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid parameters']);
    exit;
}

// Clean up expired locks first
$conn->query("DELETE FROM edit_locks WHERE expires_at < NOW()");

// Check if entity is already locked
$check = $conn->prepare("
    SELECT el.*, u.username, u.name as user_name
    FROM edit_locks el
    JOIN users u ON el.user_id = u.id
    WHERE el.entity_type = ? AND el.entity_id = ?
");
$check->bind_param('si', $entity_type, $entity_id);
$check->execute();
$existing = $check->get_result()->fetch_assoc();

if ($existing) {
    // Check if current user owns the lock
    if ($existing['user_id'] == $user_id) {
        // Refresh existing lock
        $expires_at = date('Y-m-d H:i:s', strtotime('+30 minutes'));
        $update = $conn->prepare("UPDATE edit_locks SET expires_at = ? WHERE id = ?");
        $update->bind_param('si', $expires_at, $existing['id']);
        $update->execute();

        echo json_encode([
            'success' => true,
            'lock_token' => $existing['lock_token'],
            'expires_at' => $expires_at,
            'message' => 'Lock refreshed'
        ]);
    } else {
        // Locked by another user
        http_response_code(423); // Locked
        echo json_encode([
            'success' => false,
            'locked' => true,
            'locked_by_user' => $existing['user_name'] ?? $existing['username'],
            'locked_at' => $existing['locked_at'],
            'expires_at' => $existing['expires_at'],
            'error' => 'Entity is being edited by another user'
        ]);
    }
    exit;
}

// Acquire new lock
$lock_token = bin2hex(random_bytes(32));
$expires_at = date('Y-m-d H:i:s', strtotime('+30 minutes'));

$insert = $conn->prepare("
    INSERT INTO edit_locks (entity_type, entity_id, user_id, expires_at, lock_token)
    VALUES (?, ?, ?, ?, ?)
");
$insert->bind_param('siiss', $entity_type, $entity_id, $user_id, $expires_at, $lock_token);

if ($insert->execute()) {
    echo json_encode([
        'success' => true,
        'lock_token' => $lock_token,
        'expires_at' => $expires_at,
        'message' => 'Lock acquired'
    ]);
} else {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Failed to acquire lock']);
}
