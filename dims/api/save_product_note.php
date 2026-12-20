<?php
header('Content-Type: application/json');
require_once '../config.php';
require_once '../auth.php';

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$product_id = intval($input['product_id'] ?? 0);
$freight_id = intval($input['freight_id'] ?? 0);
$note = trim($input['note'] ?? '');
$user_id = $_SESSION['user_id'] ?? null;

// Validate required fields
if (empty($product_id) || empty($freight_id) || empty($note)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing required fields: product_id, freight_id, note']);
    exit;
}

// Validate product exists and belongs to the freight
$check_stmt = $conn->prepare("SELECT id FROM shipping_freight_products WHERE id = ? AND freight_id = ?");
$check_stmt->bind_param('ii', $product_id, $freight_id);
$check_stmt->execute();
$result = $check_stmt->get_result();

if ($result->num_rows === 0) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Product not found or does not belong to this freight']);
    exit;
}
$check_stmt->close();

// Insert the note
$insert_stmt = $conn->prepare("INSERT INTO shipping_freight_product_notes (product_id, freight_id, note, created_by) VALUES (?, ?, ?, ?)");
$insert_stmt->bind_param('iisi', $product_id, $freight_id, $note, $user_id);

if (!$insert_stmt->execute()) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Failed to save note: ' . $conn->error]);
    exit;
}
$insert_stmt->close();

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
    'message' => 'Note saved successfully',
    'notes' => $notes
]);
