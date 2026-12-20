<?php
/**
 * Quick Add Customer API Endpoint
 * Creates a new customer with minimal required fields
 * Used in inventory sold flow for on-the-fly customer creation
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

// Require authentication
requireAnyRole(['admin', 'manager', 'staff']);

// Set JSON response header
header('Content-Type: application/json');

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

try {
    // Get JSON input
    $input = json_decode(file_get_contents('php://input'), true);

    // Validate required fields
    $customer_name = isset($input['customer_name']) ? trim($input['customer_name']) : '';
    $phone = isset($input['phone']) ? trim($input['phone']) : '';

    $errors = [];

    if (empty($customer_name)) {
        $errors[] = 'Customer name is required';
    }

    if (empty($phone)) {
        $errors[] = 'Phone number is required';
    }

    if (!empty($errors)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'errors' => $errors
        ]);
        exit;
    }

    // Optional fields
    $email = isset($input['email']) ? trim($input['email']) : null;
    $address_line1 = isset($input['address_line1']) ? trim($input['address_line1']) : null;
    $address_line2 = isset($input['address_line2']) ? trim($input['address_line2']) : null;
    $city = isset($input['city']) ? trim($input['city']) : null;
    $state_province = isset($input['state_province']) ? trim($input['state_province']) : null;
    $zip_code = isset($input['zip_code']) ? trim($input['zip_code']) : null;
    $country = isset($input['country']) ? trim($input['country']) : 'USA';
    $notes = isset($input['notes']) ? trim($input['notes']) : null;

    // Get current user ID
    $created_by = $_SESSION['user_id'] ?? null;

    // Check for duplicate phone number
    $check_stmt = $conn->prepare("SELECT id, customer_name FROM customers WHERE phone = ? AND is_active = 1");
    $check_stmt->bind_param("s", $phone);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();

    if ($check_result->num_rows > 0) {
        $existing = $check_result->fetch_assoc();
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'error' => 'Duplicate phone number',
            'message' => "Customer '{$existing['customer_name']}' already exists with this phone number",
            'existing_customer' => [
                'id' => (int)$existing['id'],
                'customer_name' => $existing['customer_name']
            ]
        ]);
        $check_stmt->close();
        exit;
    }
    $check_stmt->close();

    // Insert new customer
    $sql = "INSERT INTO customers (
                customer_name, phone, email,
                address_line1, address_line2, city,
                state_province, zip_code, country,
                notes, created_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param(
        "ssssssssssi",
        $customer_name,
        $phone,
        $email,
        $address_line1,
        $address_line2,
        $city,
        $state_province,
        $zip_code,
        $country,
        $notes,
        $created_by
    );

    if ($stmt->execute()) {
        $customer_id = $conn->insert_id;

        // Log activity
        logActivity(
            'create',
            'customer',
            $customer_id,
            null,
            "Quick add customer: {$customer_name}",
            null,
            json_encode([
                'customer_name' => $customer_name,
                'phone' => $phone,
                'email' => $email
            ])
        );

        // Return success with customer data
        echo json_encode([
            'success' => true,
            'message' => 'Customer created successfully',
            'customer' => [
                'id' => $customer_id,
                'customer_name' => $customer_name,
                'phone' => $phone,
                'email' => $email,
                'display_name' => $customer_name . ' (' . $phone . ')'
            ]
        ]);
    } else {
        throw new Exception("Database error: " . $stmt->error);
    }

    $stmt->close();

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Internal server error',
        'message' => $e->getMessage()
    ]);
}

$conn->close();
