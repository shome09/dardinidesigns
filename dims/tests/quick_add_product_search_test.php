<?php

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/quick_add_products.php';

function expectQuickAddSearch($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}

$marker = 'Codex Search ' . bin2hex(random_bytes(5));
$category = $conn->query('SELECT id FROM categories WHERE is_active = 1 ORDER BY id LIMIT 1')->fetch_assoc();
if (!$category) throw new RuntimeException('An active category is required for the test.');
$categoryId = (int) $category['id'];
$conn->begin_transaction();

try {
    $insert = $conn->prepare('INSERT INTO stock (sku, product_name, stone_name, category_id, quantity, landed_cost, is_sold) VALUES (?, ?, ?, ?, 1, ?, ?)');
    $fixtures = [
        ['sku' => 'SEARCH-A-' . bin2hex(random_bytes(3)), 'name' => $marker . ' Duplicate', 'cost' => 12.34, 'sold' => 0],
        ['sku' => 'SEARCH-B-' . bin2hex(random_bytes(3)), 'name' => strtoupper($marker . ' Duplicate'), 'cost' => 56.78, 'sold' => 0],
        ['sku' => 'SEARCH-C-' . bin2hex(random_bytes(3)), 'name' => $marker . ' Unique', 'cost' => 90.12, 'sold' => 0],
        ['sku' => 'SEARCH-D-' . bin2hex(random_bytes(3)), 'name' => $marker . ' Sold', 'cost' => 10.00, 'sold' => 1],
    ];
    $ids = [];
    foreach ($fixtures as $fixture) {
        $insert->bind_param('sssidi', $fixture['sku'], $fixture['name'], $fixture['name'], $categoryId, $fixture['cost'], $fixture['sold']);
        $insert->execute();
        $ids[] = (int) $conn->insert_id;
    }
    $insert->close();

    $results = quickAddSearchProducts($conn, strtolower($marker));
    expectQuickAddSearch(count($results) === 3, 'Search should be case-insensitive and exclude sold inventory.');

    $selected = quickAddResolveProductSelection($conn, 'ignored client name', $ids[0]);
    expectQuickAddSearch($selected['id'] === $ids[0] && $selected['unit_cost'] === 12.34, 'Explicit selection should return the server-side inventory cost.');

    $conn->query('UPDATE stock SET landed_cost = 21.43 WHERE id = ' . $ids[0]);
    $refreshed = quickAddResolveProductSelection($conn, $fixtures[0]['name'], $ids[0]);
    expectQuickAddSearch($refreshed['unit_cost'] === 21.43, 'Matched products should use the live inventory cost.');

    $unique = quickAddResolveProductSelection($conn, strtoupper($marker . ' Unique'));
    expectQuickAddSearch($unique['id'] === $ids[2] && $unique['unit_cost'] === 90.12, 'A unique exact match should resolve without an explicit selection.');

    try {
        quickAddResolveProductSelection($conn, strtolower($marker . ' Duplicate'));
        throw new RuntimeException('Duplicate exact names should require a selected inventory row.');
    } catch (DomainException $error) {
        expectQuickAddSearch(str_contains($error->getMessage(), 'Multiple inventory products'), 'Duplicate matching returned the wrong validation error.');
    }

    expectQuickAddSearch(quickAddResolveProductSelection($conn, $marker . ' New') === null, 'An unmatched name should remain a new product.');
    try {
        quickAddResolveProductSelection($conn, $fixtures[3]['name'], $ids[3]);
        throw new RuntimeException('Sold inventory should not remain selectable.');
    } catch (DomainException $error) {
        expectQuickAddSearch(str_contains($error->getMessage(), 'no longer available'), 'Sold-product matching returned the wrong validation error.');
    }
    echo "Quick Add product search tests passed.\n";
} finally {
    $conn->rollback();
}
