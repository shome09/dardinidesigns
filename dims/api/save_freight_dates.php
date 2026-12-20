<?php
/**
 * Save Freight Dates API
 * Saves date information for freight
 *
 * POST /api/save_freight_dates.php
 * Request body: JSON with date data
 *
 * @package dims-api
 * @subpackage freight
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');

// Capture errors as JSON
ini_set('display_errors', 0);
error_reporting(E_ALL);
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => "$errstr in $errfile:$errline"]);
    exit;
});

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

$freight_id = intval($input['freight_id']);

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

// Update date fields
$update_fields = [];
$params = [];
$types = '';

// Map API field names to database column names
$date_field_map = [
    'order_date' => 'order_date',
    'ship_date' => 'ship_date',
    'eta' => 'eta',
    'reimbursement_date' => 'reimbursement_date'
];

foreach ($date_field_map as $api_field => $db_field) {
    if (isset($input[$api_field])) {
        $value = $input[$api_field];
        // Convert empty strings to NULL for dates
        $value = ($value === '' || $value === null) ? null : $value;
        $update_fields[] = "`{$db_field}` = ?";
        $params[] = $value;
        $types .= 's';
    }
}

if (empty($update_fields)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'No date fields to update']);
    exit;
}

$query = "UPDATE shipping_freight SET " . implode(', ', $update_fields) . ", updated_at = NOW() WHERE id = ?";
$params[] = $freight_id;
$types .= 'i';

$stmt = $conn->prepare($query);
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Database error: ' . $conn->error]);
    exit;
}

$stmt->bind_param($types, ...$params);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Failed to save dates: ' . $stmt->error]);
    $stmt->close();
    exit;
}

$stmt->close();

// Fetch saved values to return
$query = "SELECT order_date, ship_date, eta, reimbursement_date
          FROM shipping_freight WHERE id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param('i', $freight_id);
$stmt->execute();
$result = $stmt->get_result();
$saved_data = $result->fetch_assoc();
$stmt->close();

http_response_code(200);
echo json_encode([
    'success' => true,
    'message' => 'Dates saved successfully',
    'freight_id' => $freight_id,
    'data' => $saved_data
]);
exit;
