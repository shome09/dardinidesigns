<?php

header('Content-Type: application/json');

require_once '../config.php';
require_once '../auth.php';
require_once '../includes/quick_add_products.php';

if (!isLoggedIn() || !hasAnyRole(['admin', 'manager'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true) ?: [];
$csrfToken = (string) ($input['csrf_token'] ?? '');
if ($csrfToken === '' || !hash_equals((string) ($_SESSION['quick_add_inventory_csrf'] ?? ''), $csrfToken)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Session expired. Reload the page and try again.']);
    exit;
}

$action = (string) ($input['action'] ?? '');
$userId = (int) ($_SESSION['user_id'] ?? 0);

function quickAddUncategorizedId($conn) {
    $result = $conn->query("
        SELECT id FROM categories
        WHERE LOWER(TRIM(name)) = 'uncategorized' AND is_active = 1
        ORDER BY id LIMIT 1
    ");
    $category = $result->fetch_assoc();
    if (!$category) throw new RuntimeException('The Uncategorized category is unavailable.');
    return (int) $category['id'];
}

function quickAddValidatedFields($conn, $input) {
    $productName = trim((string) ($input['product_name'] ?? ''));
    $quantity = filter_var($input['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $costInput = trim((string) ($input['unit_cost'] ?? ''));
    $unitCost = $costInput === '' ? 0.0 : filter_var($costInput, FILTER_VALIDATE_FLOAT);
    $addedDate = trim((string) ($input['added_date'] ?? ''));
    $date = DateTime::createFromFormat('!Y-m-d', $addedDate);
    if ($productName === '' || mb_strlen($productName) > 255 || $quantity === false || $unitCost === false || $unitCost < 0 || !$date || $date->format('Y-m-d') !== $addedDate) {
        throw new InvalidArgumentException('Enter a product, a valid date, a quantity of at least one, and a non-negative cost.');
    }

    $matchedProduct = quickAddResolveProductSelection($conn, $productName, $input['matched_stock_id'] ?? null);
    if ($matchedProduct) {
        $productName = $matchedProduct['product_name'];
        $unitCost = $matchedProduct['unit_cost'];
    }

    $categoryInput = trim((string) ($input['category_id'] ?? ''));
    $categoryId = $categoryInput === ''
        ? quickAddUncategorizedId($conn)
        : filter_var($categoryInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($categoryId === false) throw new InvalidArgumentException('The selected category is invalid.');
    $categoryStmt = $conn->prepare('SELECT id, name FROM categories WHERE id = ? AND is_active = 1');
    $categoryStmt->bind_param('i', $categoryId);
    $categoryStmt->execute();
    $category = $categoryStmt->get_result()->fetch_assoc();
    $categoryStmt->close();
    if (!$category) throw new InvalidArgumentException('The selected category is unavailable.');

    $containerInput = trim((string) ($input['container_id'] ?? ''));
    $containerId = $containerInput === ''
        ? null
        : filter_var($containerInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($containerId === false) throw new InvalidArgumentException('The selected container is invalid.');
    $container = null;
    if ($containerId !== null) {
        $containerStmt = $conn->prepare('SELECT id, container_number FROM shipping_freight WHERE id = ?');
        $containerStmt->bind_param('i', $containerId);
        $containerStmt->execute();
        $container = $containerStmt->get_result()->fetch_assoc();
        $containerStmt->close();
        if (!$container) throw new InvalidArgumentException('The selected container is unavailable.');
    }

    return [
        'product_name' => $productName,
        'matched_stock_id' => $matchedProduct['id'] ?? null,
        'matched_inventory_product' => $matchedProduct ? 1 : 0,
        'quantity' => $quantity,
        'unit_cost' => round((float) $unitCost, 2),
        'added_date' => $addedDate,
        'category_id' => (int) $category['id'],
        'category_name' => (string) $category['name'],
        'freight_id' => $container ? (int) $container['id'] : null,
        'container_number' => $container ? (string) $container['container_number'] : null,
    ];
}

function quickAddItemResponse($conn, $itemId) {
    $stmt = $conn->prepare("
        SELECT qai.id, qai.stock_id, qai.matched_stock_id, qai.matched_inventory_product,
               qai.freight_id, qai.container_number,
               qai.category_id, qai.product_name, qai.quantity,
               CASE WHEN qai.status = 'pending' AND ms.id IS NOT NULL AND ms.is_sold = 0
                    THEN ms.landed_cost ELSE qai.unit_cost END AS unit_cost,
               qai.added_date, qai.status, qai.created_at, qai.inserted_at,
               c.name AS category_name
        FROM quick_add_items qai
        LEFT JOIN categories c ON c.id = qai.category_id
        LEFT JOIN stock ms ON ms.id = qai.matched_stock_id
        WHERE qai.id = ?
    ");
    $stmt->bind_param('i', $itemId);
    $stmt->execute();
    $item = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$item) return null;
    foreach (['id', 'stock_id', 'matched_stock_id', 'matched_inventory_product', 'freight_id', 'category_id', 'quantity'] as $field) {
        $item[$field] = $item[$field] === null ? null : (int) $item[$field];
    }
    $item['unit_cost'] = (float) $item['unit_cost'];
    return $item;
}

try {
    if ($action === 'create') {
        $fields = quickAddValidatedFields($conn, $input);
        $stmt = $conn->prepare("
            INSERT INTO quick_add_items
                (freight_id, container_number, category_id, matched_stock_id, matched_inventory_product, product_name,
                 quantity, unit_cost, added_date, status, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)
        ");
        $stmt->bind_param('isiiisidsi', $fields['freight_id'], $fields['container_number'], $fields['category_id'], $fields['matched_stock_id'], $fields['matched_inventory_product'], $fields['product_name'], $fields['quantity'], $fields['unit_cost'], $fields['added_date'], $userId);
        if (!$stmt->execute()) throw new RuntimeException($stmt->error);
        $itemId = (int) $conn->insert_id;
        $stmt->close();
        echo json_encode(['success' => true, 'message' => 'Quick Add item saved.', 'item' => quickAddItemResponse($conn, $itemId)]);
        exit;
    }

    if ($action === 'update') {
        $itemId = filter_var($input['item_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($itemId === false) throw new InvalidArgumentException('A valid Quick Add item is required.');
        $fields = quickAddValidatedFields($conn, $input);
        $stmt = $conn->prepare("
            UPDATE quick_add_items
            SET freight_id = ?, container_number = ?, category_id = ?, matched_stock_id = ?,
                matched_inventory_product = ?, product_name = ?,
                quantity = ?, unit_cost = ?, added_date = ?
            WHERE id = ? AND status = 'pending'
        ");
        $stmt->bind_param('isiiisidsi', $fields['freight_id'], $fields['container_number'], $fields['category_id'], $fields['matched_stock_id'], $fields['matched_inventory_product'], $fields['product_name'], $fields['quantity'], $fields['unit_cost'], $fields['added_date'], $itemId);
        if (!$stmt->execute()) throw new RuntimeException($stmt->error);
        if ($stmt->affected_rows !== 1) {
            $checkStmt = $conn->prepare("SELECT id FROM quick_add_items WHERE id = ? AND status = 'pending'");
            $checkStmt->bind_param('i', $itemId);
            $checkStmt->execute();
            if ($checkStmt->get_result()->num_rows === 0) {
                $checkStmt->close();
                throw new DomainException('Only pending Quick Add items can be edited.');
            }
            $checkStmt->close();
        }
        $stmt->close();
        echo json_encode(['success' => true, 'message' => 'Quick Add item updated.', 'item' => quickAddItemResponse($conn, $itemId)]);
        exit;
    }

    if ($action === 'delete') {
        $itemId = filter_var($input['item_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($itemId === false || empty($input['confirmed'])) throw new InvalidArgumentException('A confirmed Quick Add item is required.');
        $stmt = $conn->prepare("
            UPDATE quick_add_items
            SET status = 'deleted', deleted_by = ?, deleted_at = NOW()
            WHERE id = ? AND status = 'pending'
        ");
        $stmt->bind_param('ii', $userId, $itemId);
        if (!$stmt->execute()) throw new RuntimeException($stmt->error);
        if ($stmt->affected_rows !== 1) throw new DomainException('Only pending Quick Add items can be deleted.');
        $stmt->close();
        echo json_encode(['success' => true, 'message' => 'Quick Add item deleted.']);
        exit;
    }

    if ($action === 'insert') {
        $itemId = filter_var($input['item_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($itemId === false) throw new InvalidArgumentException('A valid Quick Add item is required.');
        $conn->begin_transaction();
        $itemStmt = $conn->prepare("
            SELECT qai.*, c.name AS category_name
            FROM quick_add_items qai
            LEFT JOIN categories c ON c.id = qai.category_id
            WHERE qai.id = ? AND qai.status = 'pending'
            FOR UPDATE
        ");
        $itemStmt->bind_param('i', $itemId);
        $itemStmt->execute();
        $item = $itemStmt->get_result()->fetch_assoc();
        $itemStmt->close();
        if (!$item) throw new DomainException('This Quick Add item is no longer pending.');

        $categoryId = (int) ($item['category_id'] ?: quickAddUncategorizedId($conn));
        $categoryName = (string) ($item['category_name'] ?: 'Uncategorized');
        $containerNumber = trim((string) ($item['container_number'] ?? ''));
        $productName = trim((string) $item['product_name']);
        $incomingQuantity = (int) $item['quantity'];
        $incomingCost = (float) $item['unit_cost'];
        if ((int) $item['matched_inventory_product'] === 1 && empty($item['matched_stock_id'])) {
            throw new DomainException('The selected inventory product is no longer available. Edit this item and choose another product.');
        }
        $matchedProduct = quickAddResolveProductSelection($conn, $productName, $item['matched_stock_id'], true);
        if ($matchedProduct) {
            $productName = $matchedProduct['product_name'];
            $incomingCost = $matchedProduct['unit_cost'];
            $matchedStockId = $matchedProduct['id'];
            $refreshStmt = $conn->prepare('UPDATE quick_add_items SET matched_stock_id = ?, product_name = ?, unit_cost = ? WHERE id = ?');
            $refreshStmt->bind_param('isdi', $matchedStockId, $productName, $incomingCost, $itemId);
            $refreshStmt->execute();
            $refreshStmt->close();
        }
        $duplicateStmt = $conn->prepare("
            SELECT id, quantity, landed_cost
            FROM stock
            WHERE is_sold = 0 AND category_id = ?
              AND COALESCE(TRIM(container), '') = ?
              AND LOWER(TRIM(COALESCE(NULLIF(stone_name, ''), product_name))) = LOWER(?)
            ORDER BY id DESC LIMIT 1 FOR UPDATE
        ");
        $duplicateStmt->bind_param('iss', $categoryId, $containerNumber, $productName);
        $duplicateStmt->execute();
        $duplicate = $duplicateStmt->get_result()->fetch_assoc();
        $duplicateStmt->close();

        if ($duplicate) {
            dimsAssertLocalStockOwnership((int) $duplicate['id']);
            $existingQuantity = (int) $duplicate['quantity'];
            $resultingQuantity = $existingQuantity + $incomingQuantity;
            $stockId = (int) $duplicate['id'];
            $updateStmt = $conn->prepare('UPDATE stock SET quantity = ?, updated_at = NOW() WHERE id = ?');
            $updateStmt->bind_param('ii', $resultingQuantity, $stockId);
            if (!$updateStmt->execute()) throw new RuntimeException($updateStmt->error);
            $updateStmt->close();

            $historyAction = 'quick_add_insert';
            $historyReason = 'Inserted from Quick Add' . ($containerNumber === '' ? '' : ' for container ' . $containerNumber);
            $historyStmt = $conn->prepare('INSERT INTO stock_history (stock_id, action, old_quantity, new_quantity, reason, created_by) VALUES (?, ?, ?, ?, ?, ?)');
            $historyStmt->bind_param('isiisi', $stockId, $historyAction, $existingQuantity, $resultingQuantity, $historyReason, $userId);
            if (!$historyStmt->execute()) throw new RuntimeException($historyStmt->error);
            $historyStmt->close();
        } else {
            if ($incomingCost <= 0) {
                $conn->rollback();
                http_response_code(409);
                echo json_encode(['success' => false, 'requires_cost' => true, 'error' => 'Add a cost greater than $0 before inserting this new inventory item.']);
                exit;
            }

            $sku = 'QUICK-' . $itemId;
            $isSold = 0;
            $insertStmt = $conn->prepare("
                INSERT INTO stock
                    (sku, product_name, stone_name, quantity, landed_cost, container,
                     category, category_id, created_by, is_sold)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $insertStmt->bind_param('sssidssiii', $sku, $productName, $productName, $incomingQuantity, $incomingCost, $item['container_number'], $categoryName, $categoryId, $userId, $isSold);
            if (!$insertStmt->execute()) throw new RuntimeException($insertStmt->error);
            $stockId = (int) $conn->insert_id;
            $insertStmt->close();
        }

        $markStmt = $conn->prepare("
            UPDATE quick_add_items
            SET status = 'inserted', stock_id = ?, inserted_by = ?, inserted_at = NOW()
            WHERE id = ? AND status = 'pending'
        ");
        $markStmt->bind_param('iii', $stockId, $userId, $itemId);
        if (!$markStmt->execute() || $markStmt->affected_rows !== 1) throw new RuntimeException('The Quick Add item state changed; reload and try again.');
        $markStmt->close();
        $conn->commit();

        logActivity('quick_add_insert', 'stock', $stockId, 'QUICK-' . $itemId, 'Quick Add item inserted into inventory: ' . $productName, null, ['quick_add_item_id' => $itemId, 'quantity' => $incomingQuantity, 'container' => $containerNumber]);
        echo json_encode(['success' => true, 'message' => 'Item inserted into inventory.', 'item' => quickAddItemResponse($conn, $itemId)]);
        exit;
    }

    throw new InvalidArgumentException('Unsupported action.');
} catch (Throwable $e) {
    try { $conn->rollback(); } catch (Throwable $ignored) {}
    http_response_code($e instanceof InvalidArgumentException ? 400 : ($e instanceof DomainException ? 409 : 500));
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
