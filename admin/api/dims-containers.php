<?php

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../auth.php';

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}
session_write_close();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

require_once __DIR__ . '/../includes/dims-containers.php';
try {
    echo json_encode(dimsContainerApiRequest($_GET), JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    if (function_exists('admin_report_exception')) admin_report_exception($error);
    $status = $error->getCode();
    http_response_code(in_array($status, [400, 502, 503], true) ? $status : 502);
    echo json_encode(['success' => false, 'error' => 'Container lookup is unavailable. Enter a container number manually.']);
}
