<?php
require_once '../config.php';
require_once '../auth.php';

requireLogin();

header('Content-Type: application/json');

$project_id = intval($_GET['id'] ?? 0);

if ($project_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid project ID']);
    exit;
}

try {
    $stmt = $conn->prepare("SELECT id, project_name, customer_id, description, status, created_at FROM projects WHERE id = ? AND is_active = 1");
    $stmt->bind_param('i', $project_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        echo json_encode([
            'success' => true,
            'project' => $result->fetch_assoc()
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Project not found']);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>
