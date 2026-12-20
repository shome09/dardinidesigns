<?php
require_once 'config.php';
require_once 'auth.php';
require_once 'lang.php';

requireLogin();

$user = getCurrentUser();
$supplier_id = intval($_GET['id'] ?? 0);

if ($supplier_id === 0) {
    header('Location: suppliers.php?error=Invalid+supplier');
    exit;
}

// Get supplier data
$stmt = $conn->prepare("SELECT * FROM suppliers WHERE id = ?");
$stmt->bind_param('i', $supplier_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header('Location: suppliers.php?error=Supplier+not+found');
    exit;
}

$supplier = $result->fetch_assoc();

// Deactivate supplier instead of hard delete (soft delete)
$sql = "UPDATE suppliers SET is_active = 0 WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $supplier_id);

if ($stmt->execute()) {
    header('Location: suppliers.php?success=1');
    exit;
} else {
    header('Location: suppliers.php?error=Failed+to+delete+supplier');
    exit;
}
?>
