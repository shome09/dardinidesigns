<?php
require_once 'auth.php';

handleLogout();

// If already logged in, redirect to dashboard
if (isLoggedIn()) {
    header('Location: products.php');
    exit;
}

$error = (string) ($_SESSION['azure_login_error'] ?? '');
unset($_SESSION['azure_login_error']);

// Display login form
displayLoginForm($error);
?>
