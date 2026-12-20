<?php

header('Content-Type: application/json');

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../includes/findteu.php';

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$freight_id = filter_var($_GET['freight_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($freight_id === false) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'A valid freight record is required.']);
    exit;
}

echo json_encode(['success' => true, 'details' => getFindTeuTrackingDetails($conn, $freight_id)]);
