<?php
/**
 * Get Sales History API
 * Returns all sales transactions for a stock item
 *
 * GET /api/get_sales_history.php?stock_id=5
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

// Fetch all sales for this stock item
$stmt = $conn->prepare("
    SELECT
        s.id,
        s.sale_type,
        s.quantity_sold,
        s.sale_amount,
        s.sale_date,
        s.reference_number,
        s.notes,
        s.project_name,
        c.customer_name,
        u.username as created_by_username
    FROM sales s
    LEFT JOIN customers c ON s.customer_id = c.id
    LEFT JOIN users u ON s.created_by = u.id
    WHERE s.stock_id = ?
    ORDER BY s.sale_date DESC
");
$stmt->bind_param('i', $stock_id);
$stmt->execute();
$result = $stmt->get_result();

$sales = [];
while ($row = $result->fetch_assoc()) {
    $sales[] = $row;
}

echo json_encode([
    'success' => true,
    'sales' => $sales
]);
