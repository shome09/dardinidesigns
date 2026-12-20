<?php
/**
 * API Endpoints for Token Management
 * Requires Bearer Token Authentication
 */

require_once __DIR__ . '/auth.php';

// Set JSON content type
header('Content-Type: application/json');

// Get request method
$method = $_SERVER['REQUEST_METHOD'];

// Authenticate user
$apiUser = requireApiAuth();

// Route handling
switch ($method) {
    case 'GET':
        handleGetRequest();
        break;
    case 'POST':
        handlePostRequest();
        break;
    case 'DELETE':
        handleDeleteRequest();
        break;
    default:
        jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}

// GET /api/tokens - List current user's tokens
function handleGetRequest() {
    global $apiUser;

    $tokens = listUserTokens($apiUser['id']);

    // Don't return the actual token hash, just metadata
    foreach ($tokens as &$token) {
        unset($token['token_hash']);
    }

    jsonResponse([
        'success' => true,
        'data' => $tokens
    ]);
}

// POST /api/tokens - Create new token
function handlePostRequest() {
    global $apiUser;

    $input = json_decode(file_get_contents('php://input'), true);

    $tokenName = $input['name'] ?? 'API Token ' . date('Y-m-d H:i:s');
    $expiresAt = $input['expires_at'] ?? null;

    // Validate expiry date if provided
    if ($expiresAt && strtotime($expiresAt) < time()) {
        jsonResponse(['success' => false, 'error' => 'Expiry date must be in the future'], 400);
    }

    $result = createApiToken($apiUser['id'], $tokenName, $expiresAt);

    if ($result['success']) {
        jsonResponse([
            'success' => true,
            'message' => $result['message'],
            'token' => $result['token'],
            'note' => 'Save this token securely. You will not be able to see it again.'
        ], 201);
    }

    jsonResponse($result, 500);
}

// DELETE /api/tokens/{id} - Revoke token
function handleDeleteRequest() {
    global $apiUser;

    $id = $_GET['id'] ?? null;
    if (!$id) {
        jsonResponse(['success' => false, 'error' => 'Token ID required'], 400);
    }

    $result = revokeApiToken($id, $apiUser['id']);

    if ($result['success']) {
        jsonResponse($result);
    }

    jsonResponse($result, 400);
}

?>
