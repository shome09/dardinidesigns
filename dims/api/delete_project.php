<?php
require_once '../config.php';
require_once '../auth.php';

header('Content-Type: application/json');

if (!isLoggedIn() || !hasAnyRole(['admin', 'manager'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$project_id = intval($_POST['project_id'] ?? 0);

if ($project_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid project ID']);
    exit;
}

try {
    // Check if project has sales
    $check_stmt = $conn->prepare("SELECT COUNT(*) as count FROM sales WHERE project_id = ?");
    $check_stmt->bind_param('i', $project_id);
    $check_stmt->execute();
    $result = $check_stmt->get_result();
    $sales_count = $result->fetch_assoc()['count'];

    if ($sales_count > 0) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => "Cannot delete project with {$sales_count} existing sales. Please remove sales first."
        ]);
        exit;
    }

    // Hard delete - permanently remove from database
    $stmt = $conn->prepare("DELETE FROM projects WHERE id = ?");
    $stmt->bind_param('i', $project_id);

    if ($stmt->execute()) {
        echo json_encode([
            'success' => true,
            'message' => 'Project permanently deleted'
        ]);
    } else {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Error deleting project']);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>
