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
$project_name = trim($_POST['project_name'] ?? '');
$customer_id = !empty($_POST['customer_id']) ? intval($_POST['customer_id']) : null;
$description = trim($_POST['description'] ?? '');
$status = $_POST['status'] ?? 'active';

// Validate
if ($project_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid project ID']);
    exit;
}

if (empty($project_name)) {
    echo json_encode(['success' => false, 'message' => 'Project name is required']);
    exit;
}

// Check if another project has this name
$check_stmt = $conn->prepare("SELECT id FROM projects WHERE project_name = ? AND id != ? AND is_active = 1");
$check_stmt->bind_param('si', $project_name, $project_id);
$check_stmt->execute();
if ($check_stmt->get_result()->num_rows > 0) {
    echo json_encode(['success' => false, 'message' => 'Project with this name already exists']);
    exit;
}

try {
    $stmt = $conn->prepare("UPDATE projects SET project_name = ?, customer_id = ?, description = ?, status = ?, updated_at = NOW() WHERE id = ?");
    $stmt->bind_param('sissi', $project_name, $customer_id, $description, $status, $project_id);

    if ($stmt->execute()) {
        echo json_encode([
            'success' => true,
            'message' => 'Project updated successfully'
        ]);
    } else {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Error updating project']);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>
