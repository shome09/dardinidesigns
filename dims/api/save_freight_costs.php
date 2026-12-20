<?php
/**
 * Save Freight Container Costs API
 * Saves container-level cost information
 *
 * POST /api/save_freight_costs.php
 * Request body: JSON with cost data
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
    error_log("PHP ERROR in save_freight_costs: [$errno] $errstr in $errfile:$errline");
    echo json_encode(['success' => false, 'error' => "$errstr in $errfile:$errline"]);
    exit;
});
set_exception_handler(function($exception) {
    http_response_code(500);
    error_log("EXCEPTION in save_freight_costs: " . $exception->getMessage());
    echo json_encode(['success' => false, 'error' => $exception->getMessage()]);
    exit;
});

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once '../config.php';
require_once '../auth.php';
require_once '../freight_product_helpers.php';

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
$check = $conn->prepare("SELECT id, fob_cost_from_supplier, entry_fee, inspection_fee, isf_fee,
                                transportation_fee, fuel_fee, labor_fee, container_fee,
                                other_container_cost
                         FROM shipping_freight WHERE id = ?");
$check->bind_param('i', $freight_id);
$check->execute();
$freight = $check->get_result()->fetch_assoc();
if (!$freight) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Freight not found']);
    $check->close();
    exit;
}
$check->close();

// Map API field names to database column names
$cost_field_map = [
    'fob_cost_from_supplier' => 'fob_cost_from_supplier',
    'entry_fee' => 'entry_fee',
    'inspection_fee' => 'inspection_fee',
    'isf_fee' => 'isf_fee',
    'transportation_fee' => 'transportation_fee',
    'fuel_fee' => 'fuel_fee',
    'labor_fee' => 'labor_fee',
    'container_fee' => 'container_fee',
    'other_container_cost' => 'other_container_cost'
];

$update_fields = [];
$params = [];
$types = '';
$total_container_cost = 0.0;
foreach ($cost_field_map as $api_field => $db_field) {
    $raw_value = array_key_exists($api_field, $input) ? $input[$api_field] : $freight[$db_field];
    if (!is_numeric($raw_value) || !is_finite((float) $raw_value) || (float) $raw_value < 0) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error' => ucwords(str_replace('_', ' ', $api_field)) . ' must be zero or greater'
        ]);
        exit;
    }
    $value = (float) $raw_value;
    $update_fields[] = "`{$db_field}` = ?";
    $params[] = $value;
    $types .= 'd';
    $total_container_cost += $value;
}
$update_fields[] = '`total_container_cost` = ?';
$params[] = $total_container_cost;
$types .= 'd';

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
    $error_msg = 'Failed to save costs: ' . $stmt->error;
    error_log("SAVE_FREIGHT_COSTS ERROR: " . $error_msg . " | Query: " . $query);
    echo json_encode(['success' => false, 'error' => $error_msg]);
    $stmt->close();
    exit;
}

$stmt->close();

recalculateFreightProductCostsInDatabase($conn, $freight_id);

// Fetch saved values to return
$query = "SELECT fob_cost_from_supplier, entry_fee, inspection_fee, isf_fee,
          transportation_fee, fuel_fee, labor_fee, container_fee,
          other_container_cost, total_container_cost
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
    'message' => 'Container costs saved successfully',
    'freight_id' => $freight_id,
    'data' => $saved_data
]);
exit;
