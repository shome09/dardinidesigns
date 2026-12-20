<?php
/**
 * Customer Search API Endpoint
 * AJAX endpoint for customer search functionality
 * Used in inventory sold flow dropdown
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

// Require authentication
requireAnyRole(['admin', 'manager', 'staff']);

// Set JSON response header
header('Content-Type: application/json');

// Only accept GET requests
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

try {
    // Get search query parameter
    $search = isset($_GET['q']) ? trim($_GET['q']) : '';
    $limit = isset($_GET['limit']) ? intval($_GET['limit']) : 50;

    // Validate limit
    if ($limit < 1 || $limit > 100) {
        $limit = 50;
    }

    // Build query
    if (empty($search)) {
        // Return recent active customers if no search query
        $sql = "SELECT id, customer_name, phone, email
                FROM customers
                WHERE is_active = 1
                ORDER BY updated_at DESC
                LIMIT ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $limit);
    } else {
        // Search by name, phone, or email
        $search_param = "%{$search}%";
        $sql = "SELECT id, customer_name, phone, email
                FROM customers
                WHERE is_active = 1
                AND (
                    customer_name LIKE ?
                    OR phone LIKE ?
                    OR email LIKE ?
                )
                ORDER BY customer_name ASC
                LIMIT ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sssi", $search_param, $search_param, $search_param, $limit);
    }

    $stmt->execute();
    $result = $stmt->get_result();

    $customers = [];
    while ($row = $result->fetch_assoc()) {
        $customers[] = [
            'id' => (int)$row['id'],
            'customer_name' => $row['customer_name'],
            'phone' => $row['phone'] ?? '',
            'email' => $row['email'] ?? '',
            'display_name' => $row['customer_name'] . ' (' . ($row['phone'] ?? 'No phone') . ')'
        ];
    }

    $stmt->close();

    // Return success response
    echo json_encode([
        'success' => true,
        'customers' => $customers,
        'count' => count($customers)
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'error' => 'Internal server error',
        'message' => $e->getMessage()
    ]);
}

$conn->close();
