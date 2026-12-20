<?php
header('Content-Type: application/json');
require_once '../config.php';
require_once '../auth.php';
require_once '../freight_product_helpers.php';

requireAnyRole(['admin', 'manager']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true) ?: [];
$categoryId = (int) ($input['category_id'] ?? 0);
$name = preg_replace('/\s+/u', ' ', trim((string) ($input['stone_name'] ?? '')));
if ($categoryId <= 0 || $name === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Category and Stone Name are required.']);
    exit;
}

$lockName = 'dims_subcategory_' . substr(hash('sha256', $categoryId . ':' . normalizeStoneName($name)), 0, 40);
$lock = $conn->prepare('SELECT GET_LOCK(?, 5) acquired');
$lock->bind_param('s', $lockName);
$lock->execute();
if ((int) $lock->get_result()->fetch_assoc()['acquired'] !== 1) {
    http_response_code(409);
    echo json_encode(['success' => false, 'error' => 'Unable to reserve this Stone Name. Please retry.']);
    exit;
}

try {
    $category = $conn->prepare('SELECT id, name,is_woo_managed FROM categories WHERE id = ? AND is_active = 1');
    $category->bind_param('i', $categoryId);
    $category->execute();
    $categoryRow = $category->get_result()->fetch_assoc();
    if (!$categoryRow) {
        throw new InvalidArgumentException('Selected category does not exist.');
    }

    if ((int) $categoryRow['is_woo_managed'] === 1) throw new InvalidArgumentException('Create WooCommerce categories in WooCommerce, then sync the hierarchy.');
    $all = $conn->prepare('SELECT id, name FROM categories WHERE parent_id = ? AND is_active = 1');
    $all->bind_param('i', $categoryId);
    $all->execute();
    $existing = null;
    foreach ($all->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        if (normalizeStoneName($row['name']) === normalizeStoneName($name)) {
            $existing = $row;
            break;
        }
    }

    if (!$existing) {
        $insert = $conn->prepare('INSERT INTO categories (parent_id, name, display_order, is_active,wholesale_margin_percent,builder_markup_percent,designer_markup_percent,homeowner_markup_percent) VALUES (?, ?, 0, 1,NULL,NULL,NULL,NULL)');
        $insert->bind_param('is', $categoryId, $name);
        if (!$insert->execute()) {
            throw new RuntimeException($insert->error);
        }
        $existing = ['id' => $conn->insert_id, 'name' => $name];
    }

    echo json_encode([
        'success' => true,
        'subcategory_id' => (int) $existing['id'],
        'stone_name' => $existing['name'],
        'category_id' => $categoryId,
        'category_name' => $categoryRow['name'],
        'specifications' => getFreightProductSpecifications($conn, (int) $existing['id']),
    ]);
} catch (Throwable $e) {
    http_response_code($e instanceof InvalidArgumentException ? 400 : 500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
} finally {
    $release = $conn->prepare('SELECT RELEASE_LOCK(?)');
    $release->bind_param('s', $lockName);
    $release->execute();
}
