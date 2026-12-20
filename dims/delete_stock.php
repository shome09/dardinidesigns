<?php
require_once 'config.php';
require_once 'auth.php';

requireAnyRole(['admin', 'manager']);

$stock_id = intval($_GET['id'] ?? 0);

if ($stock_id === 0) {
    header("Location: inventory.php");
    exit;
}

// Verify stock exists
$stmt = $conn->prepare("SELECT id, product_name FROM stock WHERE id = ?");
$stmt->bind_param('i', $stock_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header("Location: inventory.php?error=Product not found");
    exit;
}

$stock = $result->fetch_assoc();

// Delete the stock
$delete_stmt = $conn->prepare("DELETE FROM stock WHERE id = ?");
$delete_stmt->bind_param('i', $stock_id);

if ($delete_stmt->execute()) {
    // Also delete related history
    $conn->query("DELETE FROM stock_history WHERE stock_id = $stock_id");
    header("Location: inventory.php?success=Product deleted successfully");
} else {
    header("Location: inventory.php?error=Error deleting product");
}
exit;
?>
