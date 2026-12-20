<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

ob_start(); // Capture any output

try {
    require_once 'config.php';
    require_once 'auth.php';

    header('Content-Type: application/json');

    // Log all POST data
    error_log("mark_sold_stock.php - POST data: " . print_r($_POST, true));

    // Check permissions
    if (!isLoggedIn() || !hasAnyRole(['admin', 'manager'])) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }

$stock_id = intval($_POST['stock_id'] ?? 0);
$is_sold = isset($_POST['is_sold']) ? (bool)$_POST['is_sold'] : false;
$status_type = $_POST['status_type'] ?? 'sold'; // 'unsold', 'sold', 'used_in_project' or 'restock'
$status_data = $_POST['status_data'] ?? ''; // sold amount or project name
$quantity_sold = intval($_POST['quantity_sold'] ?? 1); // Number of units being sold

// Customer info (new fields for sales tracking)
$customer_id = !empty($_POST['customer_id']) ? intval($_POST['customer_id']) : null;
$customer_name = trim($_POST['customer_name'] ?? '');
$customer_email = trim($_POST['customer_email'] ?? '');
$customer_phone = trim($_POST['customer_phone'] ?? '');
$sale_notes = trim($_POST['sale_notes'] ?? '');
$reference_number = trim($_POST['reference'] ?? '');

if ($stock_id <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid stock ID']);
    exit;
}

// Check if stock exists and get current quantities
$check = $conn->prepare("
    SELECT s.id, s.quantity,
           COALESCE(SUM(sa.quantity_sold), 0) AS total_sold,
           s.quantity - COALESCE(SUM(sa.quantity_sold), 0) AS available
    FROM stock s
    LEFT JOIN sales sa ON s.id = sa.stock_id
    WHERE s.id = ?
    GROUP BY s.id, s.quantity
");
$check->bind_param('i', $stock_id);
$check->execute();
$stock_data = $check->get_result()->fetch_assoc();

if (!$stock_data) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Product not found']);
    exit;
}

try { dimsAssertLocalStockOwnership($stock_id); }
catch (RuntimeException $error) { http_response_code(409); echo json_encode(['success' => false, 'message' => $error->getMessage()]); exit; }

// Get current user ID for logging and sale tracking
$user_id = $_SESSION['user_id'] ?? null;

// Update stock based on status type
$sold_at = null;
$message = '';

if ($status_type === 'unsold') {
    // Mark as unsold - reset all status fields
    $stmt = $conn->prepare("UPDATE stock SET is_sold = 0, sold_at = NULL, sold_amount = NULL, project_name = NULL WHERE id = ?");
    $stmt->bind_param('i', $stock_id);
    $message = 'Product marked as unsold';

    // Delete corresponding sales record if exists
    if ($stmt->execute()) {
        $delete_sales = $conn->prepare("DELETE FROM sales WHERE stock_id = ?");
        $delete_sales->bind_param('i', $stock_id);
        $delete_sales->execute();
    }
} else if ($status_type === 'sold') {
    // Validate quantity available
    if ($quantity_sold > $stock_data['available']) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => "Cannot sell $quantity_sold units. Only {$stock_data['available']} available."
        ]);
        exit;
    }

    $sold_at = date('Y-m-d H:i:s');

    // Calculate if all units will be sold after this transaction
    $new_total_sold = $stock_data['total_sold'] + $quantity_sold;
    $is_fully_sold = ($new_total_sold >= $stock_data['quantity']) ? 1 : 0;

    // Update stock is_sold flag only if all units are sold
    $stmt = $conn->prepare("UPDATE stock SET is_sold = ?, sold_at = ?, sold_amount = ?, project_name = NULL WHERE id = ?");
    $stmt->bind_param('issi', $is_fully_sold, $sold_at, $status_data, $stock_id);

    if ($stmt->execute()) {
        // Create or update customer if new customer data provided
        $new_customer_created = false;
        if (!empty($customer_name) && $customer_id === null) {
            // Validate phone is provided for new customers
            if (empty($customer_phone)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Phone number is required for new customers']);
                exit;
            }

            $stmt_cust = $conn->prepare("INSERT INTO customers (customer_name, email, phone, created_by) VALUES (?, ?, ?, ?)");
            $stmt_cust->bind_param('sssi', $customer_name, $customer_email, $customer_phone, $user_id);
            if ($stmt_cust->execute()) {
                $customer_id = $stmt_cust->insert_id;
                $new_customer_created = true;
            }
        }

        // Create sales record with quantity
        $sale_type = 'direct_sale';
        $sale_amount = !empty($status_data) && is_numeric($status_data) ? floatval($status_data) : null;
        $stmt_sales = $conn->prepare("INSERT INTO sales (stock_id, customer_id, sale_type, sale_amount, quantity_sold, sale_date, reference_number, notes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt_sales->bind_param('iisdisssi', $stock_id, $customer_id, $sale_type, $sale_amount, $quantity_sold, $sold_at, $reference_number, $sale_notes, $user_id);
        $stmt_sales->execute();

        $remaining = $stock_data['available'] - $quantity_sold;
        $message = "Sold $quantity_sold unit(s)" . ($sale_amount ? ' for $' . number_format($sale_amount, 2) : '');
        $message .= ". Remaining: $remaining unit(s)";
        if ($new_customer_created) {
            $message .= ' (new customer created)';
        }
    }
} else if ($status_type === 'used_in_project') {
    // used_in_project
    $sold_at = date('Y-m-d H:i:s');
    $sale_amount = isset($_POST['sale_amount']) ? floatval($_POST['sale_amount']) : null;

    $stmt = $conn->prepare("UPDATE stock SET is_sold = 1, sold_at = ?, project_name = ?, sold_amount = ? WHERE id = ?");
    $stmt->bind_param('ssdi', $sold_at, $status_data, $sale_amount, $stock_id);

    if ($stmt->execute()) {
        // Create or get project_id
        $project_id = null;
        $new_project_created = false;

        // Check if project exists
        $stmt_check = $conn->prepare("SELECT id FROM projects WHERE project_name = ? LIMIT 1");
        $stmt_check->bind_param('s', $status_data);
        $stmt_check->execute();
        $result = $stmt_check->get_result();

        if ($result->num_rows > 0) {
            // Project exists
            $project_id = $result->fetch_assoc()['id'];
        } else {
            // Create new project
            $stmt_proj = $conn->prepare("INSERT INTO projects (project_name, customer_id, created_by) VALUES (?, ?, ?)");
            $stmt_proj->bind_param('sii', $status_data, $customer_id, $user_id);
            if ($stmt_proj->execute()) {
                $project_id = $stmt_proj->insert_id;
                $new_project_created = true;
            }
        }

        // Create or update customer if new customer data provided (optional for projects)
        $new_customer_created = false;
        if (!empty($customer_name) && $customer_id === null) {
            // Phone required for new customers
            if (empty($customer_phone)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Phone number is required for new customers']);
                exit;
            }

            $stmt_cust = $conn->prepare("INSERT INTO customers (customer_name, email, phone, created_by) VALUES (?, ?, ?, ?)");
            $stmt_cust->bind_param('sssi', $customer_name, $customer_email, $customer_phone, $user_id);
            if ($stmt_cust->execute()) {
                $customer_id = $stmt_cust->insert_id;
                $new_customer_created = true;

                logActivity('create', 'customer', $customer_id, null, "Quick add customer: $customer_name", null, json_encode(['customer_name' => $customer_name, 'phone' => $customer_phone]));
            }
        }

        // Create sales record for project
        $sale_type = 'project';
        $stmt_sales = $conn->prepare("INSERT INTO sales (stock_id, customer_id, sale_type, project_name, project_id, sale_amount, quantity_sold, sale_date, reference_number, notes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt_sales->bind_param('iissidisssi', $stock_id, $customer_id, $sale_type, $status_data, $project_id, $sale_amount, $quantity_sold, $sold_at, $reference_number, $sale_notes, $user_id);
        $stmt_sales->execute();

        $message = 'Product marked as used in project: ' . htmlspecialchars($status_data);
        if ($new_customer_created) {
            $message .= ' (new customer created)';
        }
    }
} else if ($status_type === 'restock') {
    // Restock units from a specific sale
    $sale_id = intval($_POST['sale_id'] ?? 0);

    if ($sale_id <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Missing sale_id']);
        exit;
    }

    // Get original sale details
    $check_sale = $conn->prepare("SELECT quantity_sold FROM sales WHERE id = ? AND stock_id = ?");
    $check_sale->bind_param('ii', $sale_id, $stock_id);
    $check_sale->execute();
    $sale_data = $check_sale->get_result()->fetch_assoc();

    if (!$sale_data) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Sale not found']);
        exit;
    }

    if ($quantity_sold > $sale_data['quantity_sold']) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => "Cannot restock more than sold quantity ({$sale_data['quantity_sold']})"]);
        exit;
    }

    // Reduce quantity from original sale or delete if fully restocked
    if ($quantity_sold >= $sale_data['quantity_sold']) {
        // Delete entire sale record
        $delete = $conn->prepare("DELETE FROM sales WHERE id = ?");
        $delete->bind_param('i', $sale_id);
        $delete->execute();
        $message = "Restocked {$quantity_sold} unit(s) (sale record removed)";
    } else {
        // Reduce quantity
        $new_qty = $sale_data['quantity_sold'] - $quantity_sold;
        $update_sale = $conn->prepare("UPDATE sales SET quantity_sold = ? WHERE id = ?");
        $update_sale->bind_param('ii', $new_qty, $sale_id);
        $update_sale->execute();
        $message = "Restocked {$quantity_sold} unit(s) ({$new_qty} still sold)";
    }

    // Recalculate is_sold flag
    $check_total = $conn->prepare("
        SELECT s.quantity, COALESCE(SUM(sa.quantity_sold), 0) AS total_sold
        FROM stock s
        LEFT JOIN sales sa ON s.id = sa.stock_id
        WHERE s.id = ?
        GROUP BY s.id
    ");
    $check_total->bind_param('i', $stock_id);
    $check_total->execute();
    $totals = $check_total->get_result()->fetch_assoc();

    $is_fully_sold = ($totals['total_sold'] >= $totals['quantity']) ? 1 : 0;
    $update_stock = $conn->prepare("UPDATE stock SET is_sold = ? WHERE id = ?");
    $update_stock->bind_param('ii', $is_fully_sold, $stock_id);
    $update_stock->execute();

    $stmt = null; // Skip default execute
}

if (!isset($stmt) || $stmt->execute()) {
    // Get stock info for logging
    $stock_info = $conn->prepare("SELECT sku FROM stock WHERE id = ?");
    $stock_info->bind_param('i', $stock_id);
    $stock_info->execute();
    $stock_result = $stock_info->get_result()->fetch_assoc();
    $sku = $stock_result['sku'] ?? '';

    // Log the activity with customer info
    error_log("mark_sold_stock.php - About to send success response. Message: " . $message);

    // Removed logActivity call

    $response = [
        'success' => true,
        'message' => $message,
        'is_sold' => ($status_type === 'unsold') ? 0 : 1,
        'status_type' => $status_type,
        'status_data' => $status_data
    ];
    if ($sold_at !== null) {
        $response['sold_at'] = $sold_at;
    }

    error_log("mark_sold_stock.php - Final response: " . json_encode($response));
    if (!empty($customer_name)) {
        $response['customer_name'] = $customer_name;
        $response['customer_id'] = $customer_id;
    }
    ob_clean(); // Clear any warnings/notices
    echo json_encode($response);
} else {
    http_response_code(500);
    ob_clean();
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
}

} catch (Exception $e) {
    $buffer = ob_get_clean();
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Server error: ' . $e->getMessage(),
        'debug' => [
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => $e->getTraceAsString(),
            'output_buffer' => $buffer
        ]
    ]);
}
?>
