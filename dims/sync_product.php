<?php
require_once 'config.php';
require_once __DIR__ . '/woocommerce_sync.php';
require_once 'auth.php';

requireAnyRole(['admin', 'manager']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: inventory.php');
    exit;
}

if (!hash_equals((string) ($_SESSION['inventory_woo_sync_csrf'] ?? ''), (string) ($_POST['csrf_token'] ?? ''))) {
    header('Location: inventory.php?woo_sync_error=' . rawurlencode('Session expired. Please try again.'));
    exit;
}

$stockId = filter_var($_POST['stock_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($stockId === false) {
    header('Location: inventory.php?woo_sync_error=' . rawurlencode('Invalid DIMS product.'));
    exit;
}

try {
    $result = dimsSyncSingleWooProduct($stockId);
    $action = $result['created'] ? 'created' : 'synchronized';
    header('Location: inventory.php?woo_product_synced=' . $stockId . '&woo_product_action=' . $action . '&woo_product_id=' . (int) $result['woocommerce_product_id']);
} catch (Throwable $e) {
    $message = $e->getMessage();
    $error = $conn->prepare("UPDATE stock SET woo_sync_status='error',woo_sync_error=? WHERE id=?");
    $error->bind_param('si', $message, $stockId);
    $error->execute();
    error_log('DIMS product WooCommerce sync: ' . $message);
    header('Location: inventory.php?woo_sync_error=' . rawurlencode($message));
}
exit;
