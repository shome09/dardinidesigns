<?php
/**
 * Save Product API Endpoint
 * Saves individual product information to shipping_freight_products
 *
 * POST /api/api/save_product.php
 * Request body: JSON with product data
 *
 * @package dims-api
 * @subpackage freight
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');

// Handle CORS preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Include dependencies
require_once '../../config.php';
require_once '../../auth.php';

// Check authentication
if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

// Only accept POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

// Get request body
$input = json_decode(file_get_contents('php://input'), true);

// Validate input
if (empty($input['product_id'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing product_id']);
    exit;
}

$product_id = intval($input['product_id']);

// Build UPDATE query dynamically based on provided fields
$update_fields = [];
$params = [];
$types = '';

$allowed_fields = [
    'product_name', 'material_components', 'color_finish', 'tariff_hs_code',
    'gross_weight_unit', 'net_weight_unit', 'units_per_carton', 'cartons_per_container',
    'box_dimensions', 'cbm_in_container', 'declared_customs_value', 'incoterm',
    'units_ordered', 'unit_cost', 'total_product_cost', 'freight_cost',
    'duty_tariff_cost', 'other_fees', 'total_landed_cost',
    'fob_cost_from_supplier', 'entry_fee', 'inspection_fee', 'isf_fee',
    'transportation_fee', 'fuel_fee', 'labor_fee', 'container_fee',
    'other_container_cost', 'total_container_cost',
    'paid_to_vendor', 'paid_by_whom', 'owed_to', 'reimbursed',
    'reimbursement_date', 'invoice_number', 'invoice_link',
    'final_payment_status', 'proforma_invoice_link'
];

// Collect fields to update
foreach ($allowed_fields as $field) {
    if (isset($input[$field])) {
        $update_fields[] = "`{$field}` = ?";
        $params[] = $input[$field];

        // Determine type
        if (in_array($field, ['units_ordered', 'units_per_carton', 'cartons_per_container'])) {
            $types .= 'i';
        } elseif (in_array($field, ['gross_weight_unit', 'net_weight_unit', 'cbm_in_container',
                                      'unit_cost', 'total_product_cost', 'freight_cost', 'duty_tariff_cost',
                                      'other_fees', 'total_landed_cost', 'fob_cost_from_supplier',
                                      'entry_fee', 'inspection_fee', 'isf_fee', 'transportation_fee',
                                      'fuel_fee', 'labor_fee', 'container_fee', 'other_container_cost',
                                      'total_container_cost', 'declared_customs_value'])) {
            $types .= 'd';
        } else {
            $types .= 's';
        }
    }
}

// If no fields to update, return error
if (empty($update_fields)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'No fields to update']);
    exit;
}

// Build and execute update query
$query = "UPDATE shipping_freight_products SET " . implode(', ', $update_fields) . ", updated_at = NOW() WHERE id = ?";
$params[] = $product_id;
$types .= 'i';

$stmt = $conn->prepare($query);
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Database error: ' . $conn->error]);
    exit;
}

// Bind parameters
$stmt->bind_param($types, ...$params);

// Execute
if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Failed to save product: ' . $stmt->error]);
    $stmt->close();
    exit;
}

$affected_rows = $stmt->affected_rows;
$stmt->close();

// Check if product exists
if ($affected_rows === 0) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Product not found or no changes made']);
    exit;
}

// Return success
http_response_code(200);
echo json_encode([
    'success' => true,
    'message' => 'Product saved successfully',
    'product_id' => $product_id,
    'affected_rows' => $affected_rows
]);

?>
