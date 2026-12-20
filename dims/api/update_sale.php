<?php
require_once '../config.php';
require_once '../auth.php';

requireLogin();

header('Content-Type: application/json');

// Only admin and manager can update sales
if (!hasAnyRole(['admin', 'manager'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$sale_id = intval($_POST['sale_id'] ?? 0);
$quantity_sold = intval($_POST['quantity_sold'] ?? 0);
$sale_amount = floatval($_POST['sale_amount'] ?? 0);
$customer_id = !empty($_POST['customer_id']) ? intval($_POST['customer_id']) : null;
$project_name = $_POST['project_name'] ?? null;
$reference_number = $_POST['reference_number'] ?? null;
$notes = $_POST['notes'] ?? null;

if ($sale_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid sale ID']);
    exit;
}

if ($quantity_sold <= 0) {
    echo json_encode(['success' => false, 'message' => 'Quantity must be greater than 0']);
    exit;
}

if ($sale_amount < 0) {
    echo json_encode(['success' => false, 'message' => 'Sale amount cannot be negative']);
    exit;
}

try {
    $conn->begin_transaction();

    // Get current sale details
    $stmt = $conn->prepare("SELECT stock_id, quantity_sold as old_quantity, sale_type FROM sales WHERE id = ?");
    $stmt->bind_param('i', $sale_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        throw new Exception('Sale not found');
    }

    $sale = $result->fetch_assoc();
    $stock_id = $sale['stock_id'];
    if ($quantity_sold !== (int) $sale['old_quantity']) dimsAssertLocalStockOwnership((int) $stock_id);
    $old_quantity = $sale['old_quantity'];
    $sale_type = $sale['sale_type'];

    // Get stock details
    $stmt = $conn->prepare("SELECT quantity FROM stock WHERE id = ?");
    $stmt->bind_param('i', $stock_id);
    $stmt->execute();
    $stock_result = $stmt->get_result();

    if ($stock_result->num_rows === 0) {
        throw new Exception('Stock item not found');
    }

    $stock = $stock_result->fetch_assoc();
    $current_stock_qty = $stock['quantity'];

    // Calculate available quantity (current stock + old sale quantity)
    $available_for_sale = $current_stock_qty + $old_quantity;

    // Check if new quantity is available
    if ($quantity_sold > $available_for_sale) {
        throw new Exception("Insufficient stock. Available: {$available_for_sale} units");
    }

    // Update sale record
    $update_sql = "UPDATE sales
                   SET quantity_sold = ?,
                       sale_amount = ?,
                       customer_id = ?,
                       project_name = ?,
                       reference_number = ?,
                       notes = ?,
                       updated_at = NOW()
                   WHERE id = ?";

    $stmt = $conn->prepare($update_sql);
    $stmt->bind_param('idisssi',
        $quantity_sold,
        $sale_amount,
        $customer_id,
        $project_name,
        $reference_number,
        $notes,
        $sale_id
    );

    if (!$stmt->execute()) {
        throw new Exception('Failed to update sale');
    }

    // Recalculate stock quantity
    // Old logic: stock had reduced by old_quantity
    // New logic: stock should reduce by new quantity_sold
    // Adjustment: stock += old_quantity - quantity_sold
    $quantity_diff = $old_quantity - $quantity_sold;

    $update_stock_sql = "UPDATE stock
                        SET quantity = quantity + ?
                        WHERE id = ?";
    $stmt = $conn->prepare($update_stock_sql);
    $stmt->bind_param('ii', $quantity_diff, $stock_id);

    if (!$stmt->execute()) {
        throw new Exception('Failed to update stock quantity');
    }

    // Recalculate total sold and update is_sold flag
    $stmt = $conn->prepare("SELECT SUM(quantity_sold) as total_sold FROM sales WHERE stock_id = ?");
    $stmt->bind_param('i', $stock_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $total_sold = $result->fetch_assoc()['total_sold'] ?? 0;

    // Get updated stock quantity
    $stmt = $conn->prepare("SELECT quantity FROM stock WHERE id = ?");
    $stmt->bind_param('i', $stock_id);
    $stmt->execute();
    $updated_stock = $stmt->get_result()->fetch_assoc();
    $is_sold = ($updated_stock['quantity'] <= 0) ? 1 : 0;

    $stmt = $conn->prepare("UPDATE stock SET is_sold = ? WHERE id = ?");
    $stmt->bind_param('ii', $is_sold, $stock_id);
    $stmt->execute();

    // Log the update in stock history
    $action = 'sale_updated';
    $reason = "Sale #{$sale_id} updated. Quantity: {$old_quantity} → {$quantity_sold}";
    $user_id = getCurrentUser()['id'];

    // Calculate old and new quantities for stock_history
    $new_stock_quantity = $current_stock_qty + $quantity_diff;

    $history_sql = "INSERT INTO stock_history (stock_id, action, old_quantity, new_quantity, reason, created_by)
                    VALUES (?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($history_sql);
    $stmt->bind_param('isiisi', $stock_id, $action, $current_stock_qty, $new_stock_quantity, $reason, $user_id);
    $stmt->execute();

    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Sale updated successfully',
        'new_quantity' => $quantity_sold,
        'stock_available' => $updated_stock['quantity']
    ]);

} catch (Exception $e) {
    $conn->rollback();
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>
