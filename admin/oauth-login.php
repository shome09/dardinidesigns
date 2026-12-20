<?php

require_once __DIR__ . '/auth.php';

$portal = ($_GET['portal'] ?? '') === 'sales' ? 'sales' : 'admin';

if (($portal === 'sales' && isSalesLoggedIn()) || ($portal === 'admin' && isLoggedIn())) {
    header('Location: ' . ($portal === 'sales' ? '/sales/products.php' : 'products.php'));
    exit;
}

try {
    header('Location: ' . azureStartLogin($portal));
    exit;
} catch (Throwable $exception) {
    if (function_exists('admin_report_exception')) admin_report_exception($exception);
    (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')('Azure login could not be started: ' . $exception->getMessage());
    $_SESSION[$portal === 'sales' ? 'azure_sales_login_error' : 'azure_login_error'] =
        'Microsoft sign-in is temporarily unavailable. Please try again.';
    header('Location: ' . ($portal === 'sales' ? '/sales/login.php' : 'login.php'));
    exit;
}

