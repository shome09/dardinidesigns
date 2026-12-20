<?php
/**
 * Save Freight Notes API
 * Saves additional information/notes for freight
 *
 * POST /api/save_freight_notes.php
 * Request body: JSON with notes data
 *
 * @package dims-api
 * @subpackage freight
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once '../config.php';
require_once '../auth.php';

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);

if (empty($input['freight_id'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing freight_id']);
    exit;
}

if (!isset($input['notes'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing notes field']);
    exit;
}

$freight_id = intval($input['freight_id']);
$notes = $input['notes'] ?? '';

// Verify freight exists
$check = $conn->prepare("SELECT id FROM shipping_freight WHERE id = ?");
$check->bind_param('i', $freight_id);
$check->execute();
if ($check->get_result()->num_rows === 0) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Freight not found']);
    $check->close();
    exit;
}
$check->close();

// Update notes
$stmt = $conn->prepare("UPDATE shipping_freight SET notes = ?, updated_at = NOW() WHERE id = ?");
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Database error: ' . $conn->error]);
    exit;
}

$stmt->bind_param('si', $notes, $freight_id);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Failed to save notes: ' . $stmt->error]);
    $stmt->close();
    exit;
}

$stmt->close();

// Fetch saved value to return
$query = "SELECT notes FROM shipping_freight WHERE id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param('i', $freight_id);
$stmt->execute();
$result = $stmt->get_result();
$saved_data = $result->fetch_assoc();
$stmt->close();

http_response_code(200);
echo json_encode([
    'success' => true,
    'message' => 'Notes saved successfully',
    'freight_id' => $freight_id,
    'data' => $saved_data
]);

?>