<?php
header('Content-Type: application/json');
require_once '../config.php';
require_once '../auth.php';
require_once '../freight_product_helpers.php';

requireAnyRole(['admin', 'manager']);
$query = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($query) < 2) {
    echo json_encode(['success' => true, 'matches' => []]);
    exit;
}

$needle = normalizeStoneName($query);
$result = $conn->query("
    SELECT sc.id AS subcategory_id, sc.name AS stone_name,
           c.id AS category_id, c.name AS category_name
    FROM categories sc
    JOIN categories c ON c.id = sc.id
    WHERE sc.is_active = 1 AND c.is_active = 1
");
$matches = [];
while ($row = $result->fetch_assoc()) {
    $normalized = normalizeStoneName($row['stone_name']);
    $position = mb_strpos($normalized, $needle);
    if ($position === false) {
        continue;
    }
    $row['match_rank'] = $normalized === $needle ? 0 : ($position === 0 ? 1 : 2);
    $path = dimsCategoryAncestors($conn, (int) $row['category_id']);
    $row['category_id'] = (int) $path[0]['id'];
    $row['category_name'] = $path[0]['name'];
    $stock = $conn->prepare("
        SELECT id, woocommerce_product_id
        FROM stock
        WHERE category_id = ? OR LOWER(TRIM(stone_name)) = LOWER(TRIM(?))
        ORDER BY category_id = ? DESC, updated_at DESC, id DESC
        LIMIT 1
    ");
    $stock->bind_param('isi', $row['subcategory_id'], $row['stone_name'], $row['subcategory_id']);
    $stock->execute();
    $linked = $stock->get_result()->fetch_assoc();
    $stock->close();
    $row['stock_id'] = $linked ? (int) $linked['id'] : null;
    $row['woocommerce_product_id'] = $linked ? (int) $linked['woocommerce_product_id'] : null;
    $row['specifications'] = getFreightProductSpecifications(
        $conn,
        (int) $row['subcategory_id'],
        0,
        0,
        (int) ($row['stock_id'] ?? 0)
    );
    $matches[] = $row;
}

usort($matches, static function ($a, $b) {
    return [$a['match_rank'], mb_strtolower($a['stone_name'])]
        <=> [$b['match_rank'], mb_strtolower($b['stone_name'])];
});
echo json_encode(['success' => true, 'matches' => array_slice($matches, 0, 12)]);

