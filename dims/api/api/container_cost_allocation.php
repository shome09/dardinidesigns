<?php
/**
 * Container Cost Allocation API Endpoint
 *
 * Endpoints:
 * GET  /api/api/container_cost_allocation?freight_id={id} - Preview allocation
 * POST /api/api/container_cost_allocation - Calculate and apply allocation
 *
 * @package dims-api
 * @subpackage freight
 */

// Set headers
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');

// Handle CORS preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Include dependencies
require_once '../../config.php';
require_once '../../auth.php';
require_once '../container_cost_helpers.php';

// Check authentication
if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    handleGetRequest();
} elseif ($method === 'POST') {
    handlePostRequest();
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
}

/**
 * Handle GET request: Preview allocation without saving
 */
function handleGetRequest() {
    global $conn;

    // Validate input
    $freight_id = isset($_GET['freight_id']) ? intval($_GET['freight_id']) : 0;

    if ($freight_id <= 0) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error' => 'Invalid or missing freight_id'
        ]);
        return;
    }

    // Calculate allocation (preview only) - use product allocation
    $allocation = calculateProductAllocation($conn, $freight_id);

    // Check if allocation succeeded
    if (empty($allocation['products'])) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'error' => 'No products found for this freight container'
        ]);
        return;
    }

    if (!empty($allocation['validation']['errors'])) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error' => 'Validation failed',
            'errors' => $allocation['validation']['errors']
        ]);
        return;
    }

    // Return allocation with validation warnings if any
    $response = array_merge(['success' => true], $allocation);
    if (!empty($allocation['validation']['warnings'])) {
        $response['warnings'] = $allocation['validation']['warnings'];
    }

    http_response_code(200);
    echo json_encode($response);
}

/**
 * Handle POST request: Calculate and apply allocation
 */
function handlePostRequest() {
    global $conn;

    // Get request body
    $input = json_decode(file_get_contents('php://input'), true);

    // Validate input
    $freight_id = isset($input['freight_id']) ? intval($input['freight_id']) : 0;
    $allocation_method = isset($input['allocation_method']) ?
                        sanitizeString($input['allocation_method']) : 'per_slab';

    if ($freight_id <= 0) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error' => 'Invalid or missing freight_id'
        ]);
        return;
    }

    // Support 'per_unit' (product) allocation
    if ($allocation_method !== 'per_unit' && $allocation_method !== 'per_slab') {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error' => 'Unsupported allocation_method: ' . $allocation_method
        ]);
        return;
    }

    // Calculate allocation using product method
    $allocation = calculateProductAllocation($conn, $freight_id);

    // Check if calculation succeeded
    if (empty($allocation['products'])) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error' => 'No products found for allocation'
        ]);
        return;
    }

    // Apply allocation to database
    $apply_result = applyProductAllocation($conn, $freight_id, $allocation);

    if (!$apply_result['success']) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'error' => $apply_result['error']
        ]);
        return;
    }

    // Log the operation
    logAllocationOperation($conn, $freight_id, $allocation, $apply_result);

    // Return success response with summary
    http_response_code(200);
    echo json_encode([
        'success' => true,
        'message' => 'Allocation applied successfully',
        'freight_id' => $freight_id,
        'updated_slabs' => $apply_result['updated_count'],
        'failed_slabs' => count($apply_result['failed_updates']),
        'shipment_totals' => $allocation['shipment_totals'],
        'failed_updates' => $apply_result['failed_updates']
    ]);
}

/**
 * Sanitize string input
 *
 * @param string $string String to sanitize
 * @return string Sanitized string
 */
function sanitizeString($string) {
    return htmlspecialchars(trim($string), ENT_QUOTES, 'UTF-8');
}

/**
 * Log allocation operation to audit trail (optional)
 * Can be used for tracking changes and audit purposes
 *
 * @param mysqli $conn Database connection
 * @param int $freight_id Freight ID
 * @param array $allocation_data Allocation calculation result
 * @param array $apply_result Apply operation result
 */
function logAllocationOperation($conn, $freight_id, $allocation_data, $apply_result) {
    // This is optional logging functionality
    // Uncomment if you have an audit trail table
    /*
    $log_query = "INSERT INTO allocation_audit_log
                  (freight_id, user_id, allocation_method, updated_slabs, timestamp)
                  VALUES (?, ?, ?, ?, NOW())";

    $stmt = $conn->prepare($log_query);
    if ($stmt) {
        $user_id = $_SESSION['user_id'] ?? 0;
        $method = 'per_slab';
        $updated = $apply_result['updated_count'];

        $stmt->bind_param('iisi', $freight_id, $user_id, $method, $updated);
        $stmt->execute();
        $stmt->close();
    }
    */

    // For now, just log to PHP error log
    error_log("Allocation applied: freight_id=$freight_id, slabs_updated=" .
              $apply_result['updated_count']);
}

?>
