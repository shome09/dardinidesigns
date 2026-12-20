<?php
/**
 * API Endpoints for Product Management
 * Requires Bearer Token Authentication
 */

require_once __DIR__ . '/auth.php';

// Set JSON content type
header('Content-Type: application/json');

// Get request method
$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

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
    case 'PUT':
        handlePutRequest();
        break;
    case 'DELETE':
        handleDeleteRequest();
        break;
    default:
        jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}

// GET /api/products - List all products
// GET /api/products/{id} - Get single product
function handleGetRequest() {
    global $conn, $apiUser;

    $id = $_GET['id'] ?? null;
    $category = $_GET['category'] ?? null;
    $page = (int)($_GET['page'] ?? 1);
    $limit = (int)($_GET['limit'] ?? 20);
    $offset = ($page - 1) * $limit;

    if ($id) {
        // Get single product
        $stmt = $conn->prepare("
            SELECT s.*, u.username as created_by_name
            FROM stock s
            LEFT JOIN users u ON s.created_by = u.id
            WHERE s.id = ?
        ");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 0) {
            jsonResponse(['success' => false, 'error' => 'Product not found'], 404);
        }

        jsonResponse(['success' => true, 'data' => $result->fetch_assoc()]);
    } else {
        // Get all products with filters
        $whereClause = "1=1";
        $types = "";
        $params = [];

        if ($category) {
            $whereClause .= " AND category = ?";
            $types .= "s";
            $params[] = $category;
        }

        // Count total
        $countStmt = $conn->prepare("SELECT COUNT(*) as total FROM stock WHERE $whereClause");
        if ($types) {
            $countStmt->bind_param($types, ...$params);
        }
        $countStmt->execute();
        $countResult = $countStmt->get_result();
        $total = $countResult->fetch_assoc()['total'];

        // Get paginated results
        $query = "
            SELECT s.*, u.username as created_by_name
            FROM stock s
            LEFT JOIN users u ON s.created_by = u.id
            WHERE $whereClause
            ORDER BY s.created_at DESC
            LIMIT ? OFFSET ?
        ";

        $stmt = $conn->prepare($query);
        $types .= "ii";
        $params[] = $limit;
        $params[] = $offset;
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();

        $products = [];
        while ($row = $result->fetch_assoc()) {
            $products[] = $row;
        }

        jsonResponse([
            'success' => true,
            'data' => $products,
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'pages' => ceil($total / $limit)
            ]
        ]);
    }
}

// POST /api/products - Create new product
function handlePostRequest() {
    global $conn, $apiUser;

    // Check permission
    requireApiAnyRole(['admin', 'manager']);

    $input = json_decode(file_get_contents('php://input'), true);

    // Validate required fields
    $required = ['product_name', 'sku'];
    foreach ($required as $field) {
        if (empty($input[$field])) {
            jsonResponse(['success' => false, 'error' => "Missing required field: $field"], 400);
        }
    }

    $stmt = $conn->prepare("
        INSERT INTO stock (
            product_name, sku, category, quantity, reorder_level,
            price, landed_cost, supplier, location, description, performa_date,
            ship_date, eta, vendor, units_ordered, deposit, created_by
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $product_name = $input['product_name'];
    $sku = $input['sku'];
    $category = $input['category'] ?? null;
    $quantity = (int)($input['quantity'] ?? 0);
    $reorder_level = (int)($input['reorder_level'] ?? 10);
    $price = (float)($input['price'] ?? 0);
    $landed_cost = (float)($input['landed_cost'] ?? $price);
    $supplier = $input['supplier'] ?? null;
    $location = $input['location'] ?? null;
    $description = $input['description'] ?? null;
    $performa_date = $input['performa_date'] ?? null;
    $ship_date = $input['ship_date'] ?? null;
    $eta = $input['eta'] ?? null;
    $vendor = $input['vendor'] ?? null;
    $units_ordered = (int)($input['units_ordered'] ?? 0);
    $deposit = (float)($input['deposit'] ?? 0);
    $created_by = $apiUser['id'];

    $stmt->bind_param(
        'sssiiddsssssssidi',
        $product_name, $sku, $category, $quantity, $reorder_level,
        $price, $landed_cost, $supplier, $location, $description, $performa_date,
        $ship_date, $eta, $vendor, $units_ordered, $deposit, $created_by
    );

    if ($stmt->execute()) {
        $product_id = $conn->insert_id;
        jsonResponse([
            'success' => true,
            'message' => 'Product created successfully',
            'id' => $product_id
        ], 201);
    }

    jsonResponse(['success' => false, 'error' => 'Failed to create product'], 500);
}

// PUT /api/products/{id} - Update product
function handlePutRequest() {
    global $conn, $apiUser;

    // Check permission
    requireApiAnyRole(['admin', 'manager']);

    $id = $_GET['id'] ?? null;
    if (!$id) {
        jsonResponse(['success' => false, 'error' => 'Product ID required'], 400);
    }

    $input = json_decode(file_get_contents('php://input'), true);

    $beforeStmt = $conn->prepare("SELECT product_name, stone_name, sku, category, quantity, reorder_level, landed_cost, price, supplier, location, description, performa_date, ship_date, eta, vendor, units_ordered, deposit FROM stock WHERE id = ?");
    $beforeStmt->bind_param('i', $id);
    $beforeStmt->execute();
    $before = $beforeStmt->get_result()->fetch_assoc();
    if (!$before) {
        jsonResponse(['success' => false, 'error' => 'Product not found'], 404);
    }

    // Build dynamic UPDATE query
    $updateFields = [];
    $types = "";
    $values = [];

    $allowedFields = [
        'product_name', 'stone_name', 'sku', 'category', 'quantity', 'reorder_level',
        'landed_cost',
        'price', 'supplier', 'location', 'description', 'performa_date',
        'ship_date', 'eta', 'vendor', 'units_ordered', 'deposit'
    ];

    foreach ($allowedFields as $field) {
        if (isset($input[$field])) {
            $updateFields[] = "$field = ?";
            $values[] = $input[$field];

            // Determine type
            if (in_array($field, ['quantity', 'reorder_level', 'units_ordered'])) {
                $types .= "i";
            } elseif (in_array($field, ['price', 'deposit', 'landed_cost'])) {
                $types .= "d";
            } else {
                $types .= "s";
            }
        }
    }

    if (empty($updateFields)) {
        jsonResponse(['success' => false, 'error' => 'No fields to update'], 400);
    }

    $updateFields[] = "updated_at = NOW()";
    $types .= "i";
    $values[] = $id;

    $query = "UPDATE stock SET " . implode(", ", $updateFields) . " WHERE id = ?";
    $stmt = $conn->prepare($query);

    if (!$stmt) {
        jsonResponse(['success' => false, 'error' => 'Database error'], 500);
    }

    $stmt->bind_param($types, ...$values);

    if ($stmt->execute()) {
        $after = array_merge($before, array_intersect_key($input, array_flip($allowedFields)));
        logActivity(
            'edit_stock',
            'stock',
            (int) $id,
            $after['sku'] ?? ($before['sku'] ?? ''),
            'Product updated through REST API: ' . ($after['stone_name'] ?: $after['product_name']),
            $before,
            $after,
            $apiUser['id']
        );
        jsonResponse(['success' => true, 'message' => 'Product updated successfully']);
    }

    jsonResponse(['success' => false, 'error' => 'Failed to update product'], 500);
}

// DELETE /api/products/{id} - Delete product
function handleDeleteRequest() {
    global $conn, $apiUser;

    // Check permission
    requireApiRole('admin');

    $id = $_GET['id'] ?? null;
    if (!$id) {
        jsonResponse(['success' => false, 'error' => 'Product ID required'], 400);
    }

    $stmt = $conn->prepare("DELETE FROM stock WHERE id = ?");
    $stmt->bind_param('i', $id);

    if ($stmt->execute()) {
        if ($stmt->affected_rows > 0) {
            jsonResponse(['success' => true, 'message' => 'Product deleted successfully']);
        }
        jsonResponse(['success' => false, 'error' => 'Product not found'], 404);
    }

    jsonResponse(['success' => false, 'error' => 'Failed to delete product'], 500);
}

?>
