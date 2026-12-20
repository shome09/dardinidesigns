<?php
require_once '../admin/auth.php';

handleSalesLogout();

// If already logged in, redirect to dashboard
if (isSalesLoggedIn()) {
    header('Location:products.php');
    exit;
}

$error = (string) ($_SESSION['azure_sales_login_error'] ?? '');
unset($_SESSION['azure_sales_login_error']);

// Display login form (sales version)
displayLoginForm($error, 'sales');
?>
