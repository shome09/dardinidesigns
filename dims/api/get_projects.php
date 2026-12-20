<?php
require_once '../config.php';
require_once '../auth.php';

requireLogin();

header('Content-Type: application/json');

try {
    // Fetch active projects from projects table
    $sql = "SELECT id, project_name
            FROM projects
            WHERE is_active = 1
            ORDER BY project_name ASC";

    $result = $conn->query($sql);

    $projects = [];
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $projects[] = [
                'id' => $row['id'],
                'name' => $row['project_name']
            ];
        }
    }

    echo json_encode([
        'success' => true,
        'projects' => $projects
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Error fetching projects: ' . $e->getMessage()
    ]);
}
?>
