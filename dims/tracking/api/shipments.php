<?php
/**
 * Get all freight shipments with latest tracking
 * GET /tracking/api/shipments.php
 */

require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/status-colors.php';

// Check auth
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

header('Content-Type: application/json');

try {
    // Get page from query
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $per_page = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 10;

    // Validate pagination
    if ($page < 1) $page = 1;
    if ($per_page < 1 || $per_page > 100) $per_page = 10;

    $result = getAllTrackingRecords($conn, $page, $per_page);

    // Add status colors to each record
    foreach ($result['records'] as &$record) {
        $status_info = getStatusColor($record['status']);
        $record['status_color'] = $status_info['color'];
        $record['status_label'] = $status_info['label'];
    }

    echo json_encode($result);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
