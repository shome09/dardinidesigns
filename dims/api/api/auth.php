<?php
/**
 * API Authentication Handler
 * Handles bearer token authentication for API endpoints
 */

require_once __DIR__ . '/../../config.php';

// API response helper
function jsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// Generate API token
function generateApiToken() {
    return bin2hex(random_bytes(32)); // 64 character hex string
}

// Hash API token for storage
function hashApiToken($token) {
    return hash('sha256', $token);
}

// Create new API token for user
function createApiToken($userId, $tokenName = null, $expiresAt = null) {
    global $conn;

    $token = generateApiToken();
    $tokenHash = hashApiToken($token);

    $stmt = $conn->prepare("
        INSERT INTO api_tokens (user_id, token, token_hash, name, expires_at, is_active)
        VALUES (?, ?, ?, ?, ?, 1)
    ");

    if (!$stmt) {
        return ['success' => false, 'error' => 'Database error'];
    }

    $stmt->bind_param('issss', $userId, $token, $tokenHash, $tokenName, $expiresAt);
    if ($stmt->execute()) {
        return ['success' => true, 'token' => $token, 'message' => 'API token created successfully'];
    }

    return ['success' => false, 'error' => 'Failed to create token'];
}

// Validate bearer token
function validateBearerToken() {
    global $conn;

    // Get authorization header
    $headers = array_change_key_case(getallheaders(), CASE_LOWER);
    $authHeader = $headers['authorization'] ?? ($_SERVER['HTTP_AUTHORIZATION'] ?? '');

    if (empty($authHeader)) {
        return ['valid' => false, 'error' => 'Missing Authorization header'];
    }

    // Extract bearer token
    if (!preg_match('/^Bearer[ \t]+(\S+)[ \t]*$/iD', $authHeader, $matches)) {
        return ['valid' => false, 'error' => 'Invalid Authorization header format'];
    }

    $token = $matches[1];
    $tokenHash = hashApiToken($token);

    // Check if token exists and is active
    $stmt = $conn->prepare("
        SELECT id, user_id, expires_at, is_active
        FROM api_tokens
        WHERE token_hash = ? AND is_active = 1
    ");

    if (!$stmt) {
        return ['valid' => false, 'error' => 'Database error'];
    }

    $stmt->bind_param('s', $tokenHash);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        return ['valid' => false, 'error' => 'Invalid or inactive token'];
    }

    $tokenData = $result->fetch_assoc();

    // Check if token has expired
    if ($tokenData['expires_at'] !== null && strtotime($tokenData['expires_at']) < time()) {
        return ['valid' => false, 'error' => 'Token has expired'];
    }

    // Update last used time
    $updateStmt = $conn->prepare("UPDATE api_tokens SET last_used_at = NOW() WHERE id = ?");
    $tokenId = $tokenData['id'];
    $updateStmt->bind_param('i', $tokenId);
    $updateStmt->execute();

    // Get user data
    $userStmt = $conn->prepare("
        SELECT id, username, email, role
        FROM users
        WHERE id = ?
    ");
    $userId = $tokenData['user_id'];
    $userStmt->bind_param('i', $userId);
    $userStmt->execute();
    $userResult = $userStmt->get_result();

    if ($userResult->num_rows === 0) {
        return ['valid' => false, 'error' => 'User not found'];
    }

    $user = $userResult->fetch_assoc();

    dimsAuditActor('api', (int) $user['id'], $user['username'], 'authenticated_api');

    return [
        'valid' => true,
        'user' => $user,
        'token_id' => $tokenData['id']
    ];
}

// Require API authentication
function requireApiAuth() {
    $auth = validateBearerToken();

    if (!$auth['valid']) {
        jsonResponse([
            'success' => false,
            'error' => $auth['error']
        ], 401);
    }

    return $auth['user'];
}

// Require specific role for API
function requireApiRole($role) {
    $user = getCurrentApiUser();

    if ($user['role'] !== $role) {
        jsonResponse([
            'success' => false,
            'error' => 'Access Denied: Insufficient permissions'
        ], 403);
    }
}

// Require any of the roles for API
function requireApiAnyRole($roles) {
    $user = getCurrentApiUser();

    if (!in_array($user['role'], (array)$roles)) {
        jsonResponse([
            'success' => false,
            'error' => 'Access Denied: Insufficient permissions'
        ], 403);
    }
}

// Get current API user from global variable
function getCurrentApiUser() {
    global $apiUser;
    return $apiUser ?? null;
}

// List all tokens for a user
function listUserTokens($userId) {
    global $conn;

    $stmt = $conn->prepare("
        SELECT id, name, expires_at, last_used_at, is_active, created_at
        FROM api_tokens
        WHERE user_id = ?
        ORDER BY created_at DESC
    ");

    if (!$stmt) {
        return [];
    }

    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    $tokens = [];
    while ($row = $result->fetch_assoc()) {
        $tokens[] = $row;
    }

    return $tokens;
}

// Revoke API token
function revokeApiToken($tokenId, $userId) {
    global $conn;

    // Verify token belongs to user
    $stmt = $conn->prepare("
        SELECT id FROM api_tokens
        WHERE id = ? AND user_id = ?
    ");
    $stmt->bind_param('ii', $tokenId, $userId);
    $stmt->execute();

    if ($stmt->get_result()->num_rows === 0) {
        return ['success' => false, 'error' => 'Token not found'];
    }

    // Revoke token
    $revokeStmt = $conn->prepare("
        UPDATE api_tokens
        SET is_active = 0
        WHERE id = ?
    ");
    $revokeStmt->bind_param('i', $tokenId);

    if ($revokeStmt->execute()) {
        return ['success' => true, 'message' => 'Token revoked successfully'];
    }

    return ['success' => false, 'error' => 'Failed to revoke token'];
}

?>
