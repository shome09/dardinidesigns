<?php
require_once 'config.php';
require_once 'auth.php';
require_once 'lang.php';

requireAnyRole(['admin', 'manager']);

$user = getCurrentUser();
$freight_id = intval($_GET['id'] ?? 0);

if ($freight_id === 0) {
    header('Location: shipping_freight.php?error=Invalid freight ID');
    exit;
}

// Fetch freight record to get container number for logging
$stmt = $conn->prepare("SELECT container_number, product_name FROM shipping_freight WHERE id = ?");
$stmt->bind_param('i', $freight_id);
$stmt->execute();
$result = $stmt->get_result()->fetch_assoc();

if (!$result) {
    header('Location: shipping_freight.php?error=Freight record not found');
    exit;
}

$container_number = $result['container_number'];
$product_name = $result['product_name'];

// Delete the freight record
$stmt = $conn->prepare("DELETE FROM shipping_freight WHERE id = ?");
$stmt->bind_param('i', $freight_id);

if ($stmt->execute()) {
    // Log the activity
    logActivity(
        'delete_freight',
        'shipping_freight',
        $freight_id,
        $container_number,
        "Freight deleted: $product_name ($container_number)",
        null,
        [
            'container_number' => $container_number,
            'product_name' => $product_name
        ]
    );

    header('Location: shipping_freight.php?success=' . urlencode(__('success_delete_freight')));
} else {
    header('Location: shipping_freight.php?error=' . urlencode(__('error_delete_freight')));
}
exit;
?>
