<?php

require_once '../auth.php';
requireLogin();

require_once '../wc_admin_config.php';

header('Content-Type: application/json; charset=utf-8');

try {

    $table = 'dd_dardini_newsletter';

    /*
    |--------------------------------------------------------------------------
    | UPDATE STATUS
    |--------------------------------------------------------------------------
    */

    if (($_POST['action'] ?? '') === 'update_status') {

        $id = (int) ($_POST['id'] ?? 0);
        $status = strtolower(trim($_POST['status'] ?? ''));

        if ($id <= 0) {
            throw new Exception('Invalid subscriber ID.');
        }

        if (!in_array($status, ['new', 'contacted'], true)) {
            throw new Exception('Invalid subscriber status.');
        }

        $stmt = $conn->prepare("
            UPDATE {$table}
            SET status = ?
            WHERE id = ?
        ");

        if (!$stmt) {
            throw new Exception('Unable to prepare status update.');
        }

        $stmt->bind_param(
            'si',
            $status,
            $id
        );

        if (!$stmt->execute()) {
            $stmt->close();
            throw new Exception('Unable to update subscriber status.');
        }

        $stmt->close();

        echo json_encode([
            'success' => true,
            'message' => 'Subscriber status updated successfully.',
            'id' => $id,
            'status' => $status
        ]);

        exit;
    }


    /*
    |--------------------------------------------------------------------------
    | LOAD SUBSCRIBERS
    |--------------------------------------------------------------------------
    */

    $search = trim($_POST['search'] ?? '');

    if ($search !== '') {

        $like = '%' . $search . '%';

        $sql = "
            SELECT
                id,
                fname,
                lname,
                email,
                status,
                created_at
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

        $stmt->bind_param(
            'sss',
            $like,
            $like,
            $like
        );

        if (!$stmt->execute()) {
            $stmt->close();
            throw new Exception('Unable to execute newsletter query.');
        }

        $result = $stmt->get_result();

    } else {

        $result = $conn->query("
            SELECT
                id,
                fname,
                lname,
                email,
                status,
                created_at
            FROM {$table}
            ORDER BY id DESC
        ");

        if (!$result) {
            throw new Exception('Unable to load newsletter subscribers.');
        }
    }


    $subscribers = [];

    while ($row = $result->fetch_assoc()) {

        $status = strtolower(
            trim($row['status'] ?? 'new')
        );

        if (!in_array($status, ['new', 'contacted'], true)) {
            $status = 'new';
        }

        $subscribers[] = [
            'id' => (int) $row['id'],
            'fname' => $row['fname'],
            'lname' => $row['lname'],
            'email' => $row['email'],
            'status' => $status,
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
    if (function_exists('admin_report_exception')) admin_report_exception($e);

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
