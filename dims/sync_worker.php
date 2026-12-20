<?php
require_once 'config.php';
require_once __DIR__ . '/woocommerce_sync.php';

if (PHP_SAPI !== 'cli') {
    require_once 'auth.php';
    requireRole('admin');

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Location: inventory.php');
        exit;
    }
    if (!hash_equals((string) ($_SESSION['inventory_woo_sync_csrf'] ?? ''), (string) ($_POST['csrf_token'] ?? ''))) {
        header('Location: inventory.php?woo_sync_error=' . rawurlencode('Session expired. Please try again.'));
        exit;
    }
}

try {
    $count = dimsProcessWooSyncQueue(50);
    if (PHP_SAPI === 'cli') {
        echo "Processed {$count} WooCommerce synchronization job(s).\n";
    } else {
        header('Location: inventory.php?woo_jobs_processed=' . $count);
    }
} catch (Throwable $e) {
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "WooCommerce synchronization failed: {$e->getMessage()}\n");
        exit(1);
    }
    error_log('WooCommerce sync worker: ' . $e->getMessage());
    header('Location: inventory.php?woo_sync_error=' . rawurlencode($e->getMessage()));
}
exit;
