<?php

require_once __DIR__ . '/../wc_admin_config.php';

header('Content-Type: application/json; charset=utf-8');


// =====================================================
// GET FILTER VALUES
// =====================================================

$search = trim($_POST['search'] ?? '');
$status = trim($_POST['status'] ?? '');


// =====================================================
// BUILD QUERY
// =====================================================

$sql = "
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
    WHERE 1=1
";

$params = [];
$types  = '';


// =====================================================
// SEARCH
// =====================================================

if ($search !== '') {

    $sql .= "
        AND (
            name LIKE ?
            OR email LIKE ?
            OR phone LIKE ?
            OR subject LIKE ?
            OR message LIKE ?
        )
    ";

    $searchValue = '%' . $search . '%';

    $params[] = $searchValue;
    $params[] = $searchValue;
    $params[] = $searchValue;
    $params[] = $searchValue;
    $params[] = $searchValue;

    $types .= 'sssss';
}


// =====================================================
// STATUS FILTER
// =====================================================

if ($status !== '') {

    $sql .= " AND status = ?";

    $params[] = $status;

    $types .= 's';
}


// =====================================================
// ORDER
// =====================================================

$sql .= " ORDER BY created_at DESC";


// =====================================================
// PREPARE
// =====================================================

$stmt = $conn->prepare($sql);

if (!$stmt) {

    echo json_encode([
        'success' => false,
        'message' => 'Database query preparation failed.'
    ]);

    exit;
}


// =====================================================
// BIND PARAMETERS
// =====================================================

if (!empty($params)) {

    $stmt->bind_param(
        $types,
        ...$params
    );
}


// =====================================================
// EXECUTE
// =====================================================

$stmt->execute();

$result = $stmt->get_result();

$entries = [];


// =====================================================
// FETCH
// =====================================================

while ($row = $result->fetch_assoc()) {

    $entries[] = [
        'id'         => (int) $row['id'],
        'name'       => $row['name'],
        'email'      => $row['email'],
        'phone'      => $row['phone'],
        'subject'    => $row['subject'],
        'message'    => $row['message'],
        'status'     => $row['status'],
        'ip_address' => $row['ip_address'],
        'created_at' => $row['created_at']
    ];
}


$stmt->close();


// =====================================================
// RESPONSE
// =====================================================

echo json_encode([
    'success' => true,
    'entries' => $entries,
    'count'   => count($entries)
]);

exit;