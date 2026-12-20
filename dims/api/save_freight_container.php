<?php
/**
 * Save Freight Container Info API
 * Saves container-level information and suppliers
 *
 * POST /api/save_freight_container.php
 * Request body: JSON with container and supplier data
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
require_once '../tracking/includes/status-colors.php';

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

if (isset($input['status']) && !array_key_exists($input['status'], getFreightStatusOptions())) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid freight status']);
    exit;
}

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

try {
    $conn->begin_transaction();

    // Update container information
    $update_fields = [];
    $params = [];
    $types = '';

    $container_fields = [
        'container_number', 'container_type', 'container_code', 'seal_code',
        'entry_bol_number', 'vendor', 'origin_port', 'origin_country', 'status'
    ];

    if (isset($input['origin_port']) || isset($input['origin_country'])) {
        $origin_parts = array_filter([
            trim((string)($input['origin_port'] ?? '')),
            trim((string)($input['origin_country'] ?? '')),
        ], static fn($part) => $part !== '');
        $input['country_port_origin'] = implode(', ', $origin_parts);
        $container_fields[] = 'country_port_origin';
    }

    foreach ($container_fields as $field) {
        if (isset($input[$field])) {
            $update_fields[] = "`{$field}` = ?";
            $params[] = $input[$field];
            $types .= 's';
        }
    }

    if (!empty($update_fields)) {
        $query = "UPDATE shipping_freight SET " . implode(', ', $update_fields) . ", updated_at = NOW() WHERE id = ?";
        $params[] = $freight_id;
        $types .= 'i';

        $stmt = $conn->prepare($query);
        if (!$stmt) {
            throw new Exception("Prepare failed: " . $conn->error);
        }

        $stmt->bind_param($types, ...$params);
        if (!$stmt->execute()) {
            throw new Exception("Execute failed: " . $stmt->error);
        }
        $stmt->close();
    }

    // Handle suppliers (if provided)
    if (isset($input['suppliers']) && is_array($input['suppliers'])) {
        // Delete existing suppliers
        $del = $conn->prepare("DELETE FROM shipping_freight_suppliers WHERE freight_id = ?");
        $del->bind_param('i', $freight_id);
        if (!$del->execute()) {
            throw new Exception("Failed to delete suppliers: " . $del->error);
        }
        $del->close();

        // Insert new suppliers
        if (!empty($input['suppliers'])) {
            $ins = $conn->prepare("INSERT INTO shipping_freight_suppliers (freight_id, supplier_id) VALUES (?, ?)");
            foreach ($input['suppliers'] as $supplier_id) {
                $supplier_id = intval($supplier_id);
                $ins->bind_param('ii', $freight_id, $supplier_id);
                if (!$ins->execute()) {
                    throw new Exception("Failed to insert supplier: " . $ins->error);
                }
            }
            $ins->close();
        }
    }

    $conn->commit();

    // Fetch saved values to return
    $query = "SELECT container_number, container_type, container_code, seal_code,
              entry_bol_number, vendor, origin_port, origin_country, status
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
        'message' => 'Container information saved successfully',
        'freight_id' => $freight_id,
        'data' => $saved_data
    ]);

} catch (Exception $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

?>
