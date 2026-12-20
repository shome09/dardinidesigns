<?php

require_once '../auth.php';
requireLogin();

require_once '../wc_admin_config.php';

header('Content-Type: application/json; charset=utf-8');

try {

    $search = trim($_POST['search'] ?? '');
    $table = 'dd_dardini_newsletter';

    if ($search !== '') {

        $like = '%' . $search . '%';

        $sql = "
            SELECT id, fname, lname, email, created_at
            FROM {$table}
            WHERE fname LIKE ?
               OR lname LIKE ?
               OR email LIKE ?
            ORDER BY id DESC
        ";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception('Unable to prepare newsletter query.');
        }

        $stmt->bind_param('sss', $like, $like, $like);

        if (!$stmt->execute()) {
            $stmt->close();
            throw new Exception('Unable to execute newsletter query.');
        }

        $result = $stmt->get_result();

    } else {

        $result = $conn->query("
            SELECT id, fname, lname, email, created_at
            FROM {$table}
            ORDER BY id DESC
        ");

        if (!$result) {
            throw new Exception('Unable to load newsletter subscribers.');
        }
    }

    $subscribers = [];

    while ($row = $result->fetch_assoc()) {
        $subscribers[] = [
            'id' => (int) $row['id'],
            'fname' => $row['fname'],
            'lname' => $row['lname'],
            'email' => $row['email'],
            'created_at' => $row['created_at']
        ];
    }

    if (isset($stmt) && $stmt instanceof mysqli_stmt) {
        $stmt->close();
    }

    echo json_encode([
        'success' => true,
        'count' => count($subscribers),
        'subscribers' => $subscribers
    ]);

} catch (Throwable $e) {

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
