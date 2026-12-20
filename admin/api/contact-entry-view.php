<?php

// Adjust this path if your config.php is located elsewhere.
require_once __DIR__ . '/../wc_admin_config.php';

header('Content-Type: application/json; charset=utf-8');


// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid request method.'
    ]);
    exit;
}

// Get contact ID
$id = isset($_POST['id']) ? intval($_POST['id']) : 0;

if ($id <= 0) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid contact ID.'
    ]);
    exit;
}


/*
|--------------------------------------------------------------------------
| GET CONTACT ENTRY
|--------------------------------------------------------------------------
*/

$stmt = $conn->prepare("
    SELECT
        id,
        name,
        email,
        phone,
        subject,
        message,
        status,
        ip_address,
        created_at
    FROM dd_contact_entries
    WHERE id = ?
    LIMIT 1
");

if (!$stmt) {
    echo json_encode([
        'success' => false,
        'message' => 'Database query preparation failed.'
    ]);
    exit;
}

$stmt->bind_param('i', $id);

if (!$stmt->execute()) {
    echo json_encode([
        'success' => false,
        'message' => 'Failed to execute database query.'
    ]);
    exit;
}

$result = $stmt->get_result();

if (!$result || $result->num_rows === 0) {
    $stmt->close();

    echo json_encode([
        'success' => false,
        'message' => 'Contact entry not found.'
    ]);
    exit;
}

$entry = $result->fetch_assoc();

$stmt->close();


/*
|--------------------------------------------------------------------------
| MARK AS READ
|--------------------------------------------------------------------------
|
| Only change NEW / empty status to READ.
| Already-read entries remain READ.
|
*/

$currentStatus = strtolower(trim((string)($entry['status'] ?? '')));

if ($currentStatus === 'new' || $currentStatus === '') {

    $updateStmt = $conn->prepare("
        UPDATE dd_contact_entries
        SET status = 'read'
        WHERE id = ?
    ");

    if ($updateStmt) {

        $updateStmt->bind_param('i', $id);

        if ($updateStmt->execute()) {
            // Update returned data so popup immediately shows READ
            $entry['status'] = 'read';
        }

        $updateStmt->close();
    }
}


/*
|--------------------------------------------------------------------------
| RETURN CONTACT ENTRY
|--------------------------------------------------------------------------
*/

echo json_encode([
    'success' => true,
    'entry' => $entry
]);

exit;