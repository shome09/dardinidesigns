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

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

$query = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($query) > 255) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'The product search is too long.']);
    exit;
}

echo json_encode(['success' => true, 'products' => quickAddSearchProducts($conn, $query)]);
