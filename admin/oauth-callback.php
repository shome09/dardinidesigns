<?php

require_once __DIR__ . '/auth.php';

$portal = ($_SESSION['azure_oauth_portal'] ?? '') === 'sales' ? 'sales' : 'admin';

try {
    $login = azureCompleteLogin();
    $portal = $login['portal'];
    if ($portal === 'sales') {
        establishSalesAuthentication($login['identity']);
    } else {
        establishAdminAuthentication($login['identity']);
    }

    // $redirect = adminSafeRedirectPath((string) ($_SESSION['redirect_after_login'] ?? ''), $portal);
    // unset($_SESSION['redirect_after_login']);
    // header('Location: ' . ($redirect ?? ($portal === 'sales' ? '/sales/products.php' : 'products.php')));
    // exit;
    unset($_SESSION['redirect_after_login']);

    if ($portal === 'sales') {
        header('Location: /sales/products.php');
    } else {
        header('Location: products.php');
    }

    exit;
} catch (Throwable $exception) {
    if (function_exists('admin_report_exception')) admin_report_exception($exception);
    if ($portal === 'sales') {
        clearSalesAuthentication();
    } else {
        clearAdminAuthentication();
    }
    unset($_SESSION['redirect_after_login']);
    (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')('Azure login failed: ' . $exception->getMessage());
    $_SESSION[$portal === 'sales' ? 'azure_sales_login_error' : 'azure_login_error'] =
        'Microsoft sign-in failed or this account is not authorised.';
    header('Location: ' . ($portal === 'sales' ? '/sales/login.php' : 'login.php'));
    exit;
}