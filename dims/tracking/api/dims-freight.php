<?php
/**
 * Get DIMS freight list for dropdown
 * GET /tracking/api/dims-freight.php
 */

require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../includes/functions.php';

// Check auth
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

header('Content-Type: application/json');

try {
    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 100;
    if ($limit < 1 || $limit > 500) $limit = 100;

    $freights = getDimsFreightList($conn, $limit);

    echo json_encode([
        'success' => true,
        'freights' => $freights,
        'total' => count($freights)
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
