<?php
/**
 * Get Stock Availability API
 * Returns current availability stats for a stock item
 *
 * GET /api/get_stock_availability.php?stock_id=5
 */

header('Content-Type: application/json');
require_once '../config.php';
require_once '../auth.php';

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$stock_id = intval($_GET['stock_id'] ?? 0);

if ($stock_id <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid stock_id']);
    exit;
}

// Get availability stats
$stmt = $conn->prepare("
    SELECT
        s.quantity AS total,
        COALESCE(SUM(sa.quantity_sold), 0) AS sold,
        s.quantity - COALESCE(SUM(sa.quantity_sold), 0) AS available
    FROM stock s
    LEFT JOIN sales sa ON s.id = sa.stock_id
    WHERE s.id = ?
    GROUP BY s.id, s.quantity
");
$stmt->bind_param('i', $stock_id);
$stmt->execute();
$result = $stmt->get_result()->fetch_assoc();

if (!$result) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Stock item not found']);
    exit;
}

echo json_encode([
    'success' => true,
    'total' => intval($result['total']),
    'sold' => intval($result['sold']),
    'available' => intval($result['available'])
]);
