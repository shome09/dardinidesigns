<?php
/**
 * Check Edit Lock API
 * Check if entity is locked
 *
 * GET /api/check_lock.php?entity_type=freight&entity_id=5
 * Response: {locked, locked_by_user, expires_at}
 */

header('Content-Type: application/json');
require_once '../config.php';
require_once '../auth.php';

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$entity_type = $_GET['entity_type'] ?? '';
$entity_id = intval($_GET['entity_id'] ?? 0);
$user_id = $_SESSION['user_id'];

if (empty($entity_type) || $entity_id <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid parameters']);
    exit;
}

// Clean up expired locks
$conn->query("DELETE FROM edit_locks WHERE expires_at < NOW()");

// Check for existing lock
$check = $conn->prepare("
    SELECT el.*, u.username, u.name as user_name
    FROM edit_locks el
    JOIN users u ON el.user_id = u.id
    WHERE el.entity_type = ? AND el.entity_id = ?
");
$check->bind_param('si', $entity_type, $entity_id);
$check->execute();
$lock = $check->get_result()->fetch_assoc();

if ($lock) {
    $is_own_lock = ($lock['user_id'] == $user_id);
    echo json_encode([
        'success' => true,
        'locked' => true,
        'is_own_lock' => $is_own_lock,
        'locked_by_user' => $lock['user_name'] ?? $lock['username'],
        'locked_at' => $lock['locked_at'],
        'expires_at' => $lock['expires_at']
    ]);
} else {
    echo json_encode([
        'success' => true,
        'locked' => false
    ]);
}
