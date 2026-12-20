<?php
require_once 'config.php';
require_once __DIR__ . '/includes/category_tree.php';

header('Content-Type: application/json');

$category_id = intval($_GET['category_id'] ?? 0);

if ($category_id <= 0) {
    echo json_encode(['success' => false, 'error' => 'Invalid category ID']);
    exit;
}

$stmt = $conn->prepare("
    SELECT id, name
    FROM categories
    WHERE parent_id = ? AND is_active = 1
    ORDER BY display_order ASC, name ASC
");

$stmt->bind_param('i', $category_id);
$stmt->execute();
$result = $stmt->get_result();

$subcategories = [];
while ($row = $result->fetch_assoc()) {
    $subcategories[] = $row;
}

echo json_encode([
    'success' => true,
    'subcategories' => $subcategories
]);
?>
