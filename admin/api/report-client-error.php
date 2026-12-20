<?php
require_once dirname(__DIR__) . '/auth.php';
requireLogin(true);
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}
$origin = parse_url($_SERVER['HTTP_ORIGIN'] ?? '');
$host = parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''));
if (!is_array($origin) || !is_array($host) || !in_array($origin['scheme'] ?? '', ['http', 'https'], true)
    || strtolower($origin['host'] ?? '') !== strtolower($host['host'] ?? '')
    || ($origin['port'] ?? ($origin['scheme'] === 'https' ? 443 : 80)) !== ($host['port'] ?? ($origin['scheme'] === 'https' ? 443 : 80))) {
    http_response_code(403);
    exit;
}
$csrf = $_SERVER['HTTP_X_ADMIN_ERROR_CSRF'] ?? '';
if (!is_string($csrf) || $csrf === '' || !hash_equals($_SESSION['admin_error_csrf'] ?? '', $csrf)) {
    http_response_code(403);
    exit;
}
if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 8192) {
    http_response_code(413);
    exit;
}
$input = json_decode(file_get_contents('php://input', false, null, 0, 8193), true);
if (!is_array($input) || !is_string($input['message'] ?? null) || $input['message'] === '' || strlen($input['message']) > 6000
    || !is_string($input['file'] ?? null) || strlen($input['file']) > 1024
    || ($input['file'] !== 'external-script' && !preg_match('~^/admin/[a-zA-Z0-9_./%\-]*$~D', $input['file']))
    || str_contains($input['file'], '..') || !is_int($input['line'] ?? null) || $input['line'] < 0 || $input['line'] > 10000000) {
    http_response_code(400);
    exit;
}
session_write_close();
AdminErrorReporter::current()?->report($input['message'], $input['file'], $input['line'], 'Browser error');
http_response_code(204);
