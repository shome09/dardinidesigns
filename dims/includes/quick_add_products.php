<?php

function quickAddSearchProducts($conn, $query) {
    $query = trim((string) $query);
    if ($query === '') return [];

    $stmt = $conn->prepare("
        SELECT s.id,
               TRIM(COALESCE(NULLIF(s.stone_name, ''), s.product_name)) AS product_name,
               s.sku, s.landed_cost, s.container, c.name AS category_name
        FROM stock s
        LEFT JOIN categories c ON c.id = s.category_id
        WHERE s.is_sold = 0
          AND TRIM(COALESCE(NULLIF(s.stone_name, ''), s.product_name)) <> ''
          AND LOWER(TRIM(COALESCE(NULLIF(s.stone_name, ''), s.product_name))) LIKE CONCAT('%', LOWER(?), '%')
        ORDER BY LOWER(TRIM(COALESCE(NULLIF(s.stone_name, ''), s.product_name))) = LOWER(?) DESC,
                 product_name, s.updated_at DESC, s.id DESC
        LIMIT 20
    ");
    $stmt->bind_param('ss', $query, $query);
    $stmt->execute();
    $products = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    foreach ($products as &$product) {
        $product['id'] = (int) $product['id'];
        $product['landed_cost'] = (float) $product['landed_cost'];
    }
    unset($product);
    return $products;
}

function quickAddResolveProductSelection($conn, $productName, $matchedStockId = null, $forUpdate = false) {
    $productName = trim((string) $productName);
    $hasMatchedStockId = trim((string) $matchedStockId) !== '';
    $matchedStockId = $hasMatchedStockId
        ? filter_var($matchedStockId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : false;
    if ($hasMatchedStockId && $matchedStockId === false) throw new InvalidArgumentException('The selected inventory product is invalid.');
    $lock = $forUpdate ? ' FOR UPDATE' : '';

    if ($matchedStockId !== false) {
        $stmt = $conn->prepare("
            SELECT id, TRIM(COALESCE(NULLIF(stone_name, ''), product_name)) AS product_name, landed_cost
            FROM stock WHERE id = ? AND is_sold = 0" . $lock
        );
        $stmt->bind_param('i', $matchedStockId);
        $stmt->execute();
        $product = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$product) throw new DomainException('The selected inventory product is no longer available. Choose another product.');
        return ['id' => (int) $product['id'], 'product_name' => $product['product_name'], 'unit_cost' => (float) $product['landed_cost']];
    }

    $stmt = $conn->prepare("
        SELECT id, TRIM(COALESCE(NULLIF(stone_name, ''), product_name)) AS product_name, landed_cost
        FROM stock
        WHERE is_sold = 0
          AND LOWER(TRIM(COALESCE(NULLIF(stone_name, ''), product_name))) = LOWER(?)
        ORDER BY updated_at DESC, id DESC
        LIMIT 2" . $lock
    );
    $stmt->bind_param('s', $productName);
    $stmt->execute();
    $matches = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    if (count($matches) > 1) throw new DomainException('Multiple inventory products have this name. Select the intended product from the search results.');
    if (!$matches) return null;
    return ['id' => (int) $matches[0]['id'], 'product_name' => $matches[0]['product_name'], 'unit_cost' => (float) $matches[0]['landed_cost']];
}
