<?php
header('Content-Type: application/json');
require_once '../config.php';
require_once '../auth.php';

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$product_id = intval($_GET['product_id'] ?? 0);

if (empty($product_id)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing required parameter: product_id']);
    exit;
}

// Fetch the latest 3 notes for this product
$notes_stmt = $conn->prepare("
    SELECT
        sfpn.id,
        sfpn.note,
        sfpn.created_at,
        u.username,
        u.username as full_name
    FROM shipping_freight_product_notes sfpn
    LEFT JOIN users u ON sfpn.created_by = u.id
    WHERE sfpn.product_id = ?
    ORDER BY sfpn.created_at DESC
");
$notes_stmt->bind_param('i', $product_id);
$notes_stmt->execute();
$notes_result = $notes_stmt->get_result();

$notes = [];
while ($row = $notes_result->fetch_assoc()) {
    $notes[] = [
        'id' => $row['id'],
        'note' => $row['note'],
        'created_at' => $row['created_at'],
        'username' => $row['username'] ?? 'Unknown',
        'full_name' => $row['full_name'] ?? 'Unknown User'
    ];
}
$notes_stmt->close();

echo json_encode([
    'success' => true,
    'notes' => $notes
]);
