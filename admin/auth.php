<?php

require_once __DIR__ . '/includes/error-reporter.php';

define('ADMIN_IDLE_TIMEOUT', 8 * 60 * 60);

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.gc_maxlifetime', (string) ADMIN_IDLE_TIMEOUT);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/azure-auth.php';

function clearAdminAuthentication()
{
    unset(
        $_SESSION['admin_logged_in'],
        $_SESSION['admin_auth_method'],
        $_SESSION['admin_ip_address'],
        $_SESSION['admin_last_activity'],
        $_SESSION['admin_azure_tenant_id'],
        $_SESSION['admin_azure_object_id'],
        $_SESSION['admin_name'],
        $_SESSION['admin_email']
    );
}

function adminClientIpAddress()
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
}

function isLoggedIn()
{
    if (
        !isset($_SESSION['admin_logged_in'])
        || $_SESSION['admin_logged_in'] !== true
        || ($_SESSION['admin_auth_method'] ?? '') !== 'azure_oidc'
    ) {
        return false;
    }

    $storedIp = (string) ($_SESSION['admin_ip_address'] ?? '');
    $lastActivity = (int) ($_SESSION['admin_last_activity'] ?? 0);
    $now = time();

    if (
        $storedIp === ''
        || !hash_equals($storedIp, adminClientIpAddress())
        || $lastActivity <= 0
        || ($now - $lastActivity) >= ADMIN_IDLE_TIMEOUT
    ) {
        clearAdminAuthentication();
        return false;
    }

    $_SESSION['admin_last_activity'] = $now;
    return true;
}

function establishAdminAuthentication($identity)
{
    session_regenerate_id(true);
    $_SESSION['admin_logged_in'] = true;
    $_SESSION['admin_auth_method'] = 'azure_oidc';
    $_SESSION['admin_ip_address'] = adminClientIpAddress();
    $_SESSION['admin_last_activity'] = time();
    $_SESSION['admin_azure_tenant_id'] = $identity['tenant_id'];
    $_SESSION['admin_azure_object_id'] = $identity['object_id'];
    $_SESSION['admin_name'] = $identity['name'];
    $_SESSION['admin_email'] = $identity['email'];
}

function clearSalesAuthentication()
{
    unset(
        $_SESSION['sales_logged_in'],
        $_SESSION['sales_auth_method'],
        $_SESSION['sales_ip_address'],
        $_SESSION['sales_last_activity'],
        $_SESSION['sales_azure_tenant_id'],
        $_SESSION['sales_azure_object_id'],
        $_SESSION['sales_name'],
        $_SESSION['sales_email']
    );
}

function isSalesLoggedIn()
{
    if (
        !isset($_SESSION['sales_logged_in'])
        || $_SESSION['sales_logged_in'] !== true
        || ($_SESSION['sales_auth_method'] ?? '') !== 'azure_oidc'
    ) {
        return false;
    }

    $storedIp = (string) ($_SESSION['sales_ip_address'] ?? '');
    $lastActivity = (int) ($_SESSION['sales_last_activity'] ?? 0);
    $now = time();

    if (
        $storedIp === ''
        || !hash_equals($storedIp, adminClientIpAddress())
        || $lastActivity <= 0
        || ($now - $lastActivity) >= ADMIN_IDLE_TIMEOUT
    ) {
        clearSalesAuthentication();
        return false;
    }

    $_SESSION['sales_last_activity'] = $now;
    return true;
}

function establishSalesAuthentication($identity)
{
    session_regenerate_id(true);
    $_SESSION['sales_logged_in'] = true;
    $_SESSION['sales_auth_method'] = 'azure_oidc';
    $_SESSION['sales_ip_address'] = adminClientIpAddress();
    $_SESSION['sales_last_activity'] = time();
    $_SESSION['sales_azure_tenant_id'] = $identity['tenant_id'];
    $_SESSION['sales_azure_object_id'] = $identity['object_id'];
    $_SESSION['sales_name'] = $identity['name'];
    $_SESSION['sales_email'] = $identity['email'];
}

function handleLogout()
{
    if (!isset($_GET['logout'])) {
        return;
    }

    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $cookie = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $cookie['path'],
            'domain' => $cookie['domain'],
            'secure' => $cookie['secure'],
            'httponly' => $cookie['httponly'],
            'samesite' => $cookie['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();
    header('Location: login.php');
    exit;
}

function handleSalesLogout()
{
    if (!isset($_GET['logout'])) {
        return;
    }

    clearSalesAuthentication();
    unset($_SESSION['redirect_after_login']);
    header('Location: login.php');
    exit;
}

function adminSafeRedirectPath($candidate, $portal = 'admin')
{
    if (!is_string($candidate) || $candidate === '' || preg_match('/[\r\n]/', $candidate)) {
        return null;
    }

    $parts = parse_url($candidate);
    if (
        !is_array($parts)
        || isset($parts['scheme'])
        || isset($parts['host'])
        || str_starts_with($candidate, '//')
        || !isset($parts['path'])
        || (
            $parts['path'] !== ($portal === 'sales' ? '/sales' : '/admin')
            && !str_starts_with($parts['path'], ($portal === 'sales' ? '/sales/' : '/admin/'))
        )
    ) {
        return null;
    }

    return $candidate;
}

function requireLogin($ajax = false)
{
    if (isset($_GET['logout'])) {
        handleLogout();
    }

    if (isLoggedIn()) {
        admin_error_browser_token();
        return;
    }

    if ($ajax) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'login_required' => true]);
        exit;
    }

    $returnPath = adminSafeRedirectPath((string) ($_SERVER['REQUEST_URI'] ?? ''));
    if ($returnPath !== null) {
        $_SESSION['redirect_after_login'] = $returnPath;
    }
    header('Location: login.php');
    exit;
}

function requireSalesLogin($ajax = false)
{
    if (isset($_GET['logout'])) {
        handleSalesLogout();
    }

    if (isSalesLoggedIn()) {
        return;
    }

    if ($ajax) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'login_required' => true]);
        exit;
    }

    $returnPath = adminSafeRedirectPath((string) ($_SERVER['REQUEST_URI'] ?? ''), 'sales');
    if ($returnPath !== null) {
        $_SESSION['redirect_after_login'] = $returnPath;
    }
    header('Location: login.php');
    exit;
}

function displayLoginForm($error = '', $portal = 'admin')
{
    $isSales = $portal === 'sales';
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
<?php if (function_exists('admin_error_reporter_script')) admin_error_reporter_script(); ?>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title><?php echo $isSales ? 'Sales' : 'Admin'; ?> Login - Dardini Designs</title>
        <style>
            * { margin: 0; padding: 0; box-sizing: border-box; }
            body {
                font-family: 'Athena Light', Arial, sans-serif;
                background: linear-gradient(135deg, #f2f0eb 0%, #e8e4dc 100%);
                display: flex;
                justify-content: center;
                align-items: center;
                min-height: 100vh;
            }
            .login-container {
                background: white;
                padding: 40px;
                border-radius: 8px;
                box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
                width: 100%;
                max-width: 400px;
            }
            .login-container h1 {
                color: #b3a08e;
                font-size: 1.8rem;
                margin-bottom: 10px;
                text-align: center;
            }
            .subtitle { text-align: center; color: #666; margin-bottom: 30px; font-size: 0.95rem; }
            .btn-login {
                display: block;
                width: 100%;
                padding: 12px;
                background: #b3a08e;
                color: white;
                border-radius: 5px;
                font-size: 1rem;
                font-weight: 600;
                text-align: center;
                text-decoration: none;
                transition: background 0.3s ease;
            }
            .btn-login:hover { background: #a58877; }
            .error-message {
                background: #f8d7da;
                color: #721c24;
                padding: 12px;
                border-radius: 5px;
                margin-bottom: 20px;
                border: 1px solid #f5c6cb;
            }
            .info-message {
                background: #e7f3ff;
                color: #004085;
                padding: 12px;
                border-radius: 5px;
                margin-top: 30px;
                border: 1px solid #b3d9ff;
                font-size: 0.9rem;
            }
        </style>
    </head>
    <body>
        <div class="login-container">
            <h1><?php echo $isSales ? 'Sales Dashboard' : 'Admin Panel'; ?></h1>
            <p class="subtitle"><?php echo $isSales ? 'Sales Management' : 'Countertops Management'; ?></p>

            <?php if ($error): ?>
                <div class="error-message"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <a class="btn-login" href="<?php echo $isSales ? '../admin/oauth-login.php?portal=sales' : 'oauth-login.php'; ?>">Sign in with Microsoft</a>

            <div class="info-message">
                Only authorised Microsoft accounts can access this <?php echo $isSales ? 'sales dashboard' : 'admin panel'; ?>.
            </div>
        </div>
    </body>
    </html>
    <?php
}
