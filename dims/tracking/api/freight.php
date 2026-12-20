<?php
/**
 * Get freight details and timeline
 * GET /tracking/api/freight.php?id=123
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
    $freight_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

    if (!$freight_id) {
        http_response_code(400);
        echo json_encode(['error' => 'Freight ID required']);
        exit;
    }

    $form_data = getFreightTrackingFormData($conn, $freight_id);
    if (!$form_data) {
        http_response_code(404);
        echo json_encode(['error' => 'Freight not found']);
        exit;
    }

    $latest = $form_data['latest'];

    // Get timeline
    $timeline = getFreightTimeline($conn, $freight_id);

    // Add status colors to timeline
    foreach ($timeline as &$update) {
        $status_info = getStatusColor($update['status']);
        $update['status_color'] = $status_info['color'];
        $update['status_label'] = $status_info['label'];
    }

    if ($latest) {
        $status_info = getStatusColor($latest['status']);
        $latest['status_color'] = $status_info['color'];
        $latest['status_label'] = $status_info['label'];
    }

    echo json_encode([
        'freight' => $form_data['freight'],
        'has_tracking' => $form_data['has_tracking'],
        'defaults' => $form_data['defaults'],
        'latest' => $latest,
        'timeline' => $timeline
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
