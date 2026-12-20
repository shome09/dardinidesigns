<?php
// Session configuration
define('SESSION_TIMEOUT', 172800); // 48 hours in seconds (48 * 60 * 60)

session_start();

// Check if session has expired
function checkSessionExpiry() {
    $timeout = SESSION_TIMEOUT;

    if (isset($_SESSION['last_activity'])) {
        $elapsed = time() - $_SESSION['last_activity'];
        if ($elapsed > $timeout) {
            session_destroy();
            return false;
        }
    }

    // Update last activity time
    $_SESSION['last_activity'] = time();
    return true;
}

// Check if user is logged in
function isLoggedIn() {
    if (!isset($_SESSION['user_id'])) {
        return false;
    }
    return checkSessionExpiry();
}

// Get current user
function getCurrentUser() {
    if (isLoggedIn()) {
        return $_SESSION;
    }
    return null;
}

// Check user role
function hasRole($role) {
    if (isLoggedIn()) {
        return ($_SESSION['role'] ?? null) === $role;
    }
    return false;
}

// Check if user has any of the allowed roles
function hasAnyRole($roles) {
    if (!isLoggedIn()) {
        return false;
    }
    return in_array($_SESSION['role'] ?? null, (array)$roles);
}

// Login function
function login($username, $password) {
    global $conn;

    $username = $conn->real_escape_string($username);
    $sql = "SELECT id, username, password, email, role FROM users WHERE username='$username'";
    $result = $conn->query($sql);

    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();
        if (password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['last_activity'] = time();
            $_SESSION['created_at'] = time();

            // Update last_login timestamp
            $update_stmt = $conn->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
            $update_stmt->bind_param('i', $user['id']);
            $update_stmt->execute();

            return true;
        }
    }
    return false;
}

// Logout function
function logout() {
    session_destroy();
    return true;
}

// Redirect if not logged in
function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: login.php");
        exit;
    }
}

// Redirect if not the specified role
function requireRole($role) {
    requireLogin();
    if (!hasRole($role)) {
        header("Location: dashboard.php?error=Access Denied");
        exit;
    }
}

// Redirect if not any of the roles
function requireAnyRole($roles) {
    requireLogin();
    if (!hasAnyRole($roles)) {
        header("Location: dashboard.php?error=Access Denied");
        exit;
    }
}

// Get session expiry time remaining in seconds
function getSessionExpiryTime() {
    if (!isLoggedIn()) {
        return 0;
    }
    $elapsed = time() - $_SESSION['last_activity'];
    $remaining = SESSION_TIMEOUT - $elapsed;
    return max(0, $remaining);
}

// Get session creation time
function getSessionCreatedAt() {
    return $_SESSION['created_at'] ?? null;
}

?>
