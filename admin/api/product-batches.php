<?php
require_once __DIR__ . '/../auth.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (!isLoggedIn()) { http_response_code(401); echo json_encode(['success' => false, 'error' => 'Unauthorized']); exit; }
session_write_close();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') { http_response_code(405); header('Allow: GET'); echo json_encode(['success' => false, 'error' => 'Method not allowed']); exit; }
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) { http_response_code(400); echo json_encode(['success' => false, 'error' => 'Invalid product ID']); exit; }
require_once __DIR__ . '/../wc_admin_api.php';
try {
    $response = wc_admin_api_request('dardini-batches', 'GET', ['product_ids' => (string) $id]);
    $product = $response['products'][$id] ?? null;
    if (!is_array($product)) throw new RuntimeException('Invalid batch service response.');
    echo json_encode(['success' => true, 'product' => $product]);
} catch (Throwable $error) {
    if (function_exists('admin_report_exception')) admin_report_exception($error);
    http_response_code(503);
    echo json_encode(['success' => false, 'error' => 'The batch plugin is unavailable. New batches cannot be published.']);
}
