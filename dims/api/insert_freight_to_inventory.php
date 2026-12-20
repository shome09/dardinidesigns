<?php
header('Content-Type: application/json');
require_once '../config.php';
require_once '../auth.php';
require_once '../woocommerce_sync.php';

if (!isLoggedIn() || !hasAnyRole(['admin', 'manager'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true) ?: [];
$productId = (int) ($input['product_id'] ?? 0);
$confirmed = !empty($input['confirm_existing_increment']);
if ($productId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing required field: product_id']);
    exit;
}

try {
    $conn->begin_transaction();
    $stmt = $conn->prepare("
        SELECT sfp.*, sf.container_number, sf.country_port_origin,
               s.quantity AS current_quantity, s.sku AS stock_sku,
               s.woocommerce_product_id
        FROM shipping_freight_products sfp
        JOIN shipping_freight sf ON sf.id = sfp.freight_id
        LEFT JOIN stock s ON s.id = sfp.stock_id
        WHERE sfp.id = ? FOR UPDATE
    ");
    $stmt->bind_param('i', $productId);
    $stmt->execute();
    $product = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$product) throw new InvalidArgumentException('Freight product not found.');

    if ((int) $product['inserted_to_stock'] === 1 && !empty($product['stock_id'])) {
        $conn->commit();
        echo json_encode([
            'success' => true, 'already_inserted' => true,
            'stock_id' => (int) $product['stock_id'],
            'woocommerce_product_id' => (int) ($product['woocommerce_product_id'] ?? 0),
            'sku' => $product['stock_sku'], 'quantity' => (int) $product['current_quantity'],
        ]);
        exit;
    }

    $incoming = max(0, (int) $product['units_ordered']);
    if ($incoming <= 0) throw new InvalidArgumentException('Units Ordered must be greater than zero.');
    $stockId = (int) ($product['stock_id'] ?? 0);
    $userId = (int) ($_SESSION['user_id'] ?? 0);

    if ($stockId > 0) {
        dimsAssertLocalStockOwnership($stockId);
        $current = (int) ($product['current_quantity'] ?? 0);
        if (!$confirmed) {
            $conn->rollback();
            echo json_encode([
                'success' => false, 'requires_confirmation' => true,
                'stone_name' => $product['stone_name'] ?: $product['product_name'],
                'current_quantity' => $current, 'incoming_quantity' => $incoming,
                'resulting_quantity' => $current + $incoming,
            ]);
            exit;
        }
        $newQuantity = $current + $incoming;
        $update = $conn->prepare('UPDATE stock SET quantity = ?, updated_at = NOW() WHERE id = ?');
        $update->bind_param('ii', $newQuantity, $stockId);
        if (!$update->execute()) throw new RuntimeException($update->error);
        $update->close();

        $reason = 'Received from freight container ' . $product['container_number'];
        $action = 'add_freight';
        $history = $conn->prepare('INSERT INTO stock_history (stock_id, action, old_quantity, new_quantity, reason, created_by) VALUES (?, ?, ?, ?, ?, ?)');
        $history->bind_param('isiisi', $stockId, $action, $current, $newQuantity, $reason, $userId);
        if (!$history->execute()) throw new RuntimeException($history->error);
        $history->close();
    } else {
        $stoneName = trim((string) ($product['stone_name'] ?: $product['product_name']));
        $sku = $product['container_number'] . '-P' . $productId;
        $landedCost = max(0, (float) $product['final_landed_cost_per_unit']);
        $specStmt = $conn->prepare('SELECT field_name, field_value FROM shipping_freight_product_spec_values WHERE freight_product_id = ?');
        $specStmt->bind_param('i', $productId);
        $specStmt->execute();
        $specs = [];
        foreach ($specStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $spec) $specs[$spec['field_name']] = $spec['field_value'];
        $specStmt->close();
        $colors = preg_split('/[\/,]/', (string) ($specs['color_finish'] ?? ''), 2);
        $primaryColor = trim($colors[0] ?? '');
        $secondaryColor = trim($colors[1] ?? '');
        $description = (string) ($specs['material'] ?? '');
        $finish = (string) ($specs['finish'] ?? '');
        $thickness = (string) ($specs['thickness'] ?? '');
        $slabArea = (string) ($specs['size'] ?? '');
        $categoryId = (int) $product['category_id'];
        $subcategoryId = null;
        $isSold = 0;
        $insert = $conn->prepare("
            INSERT INTO stock
                (sku, product_name, stone_name, quantity, landed_cost, container,
                 primary_color, secondary_color, description, origin,
                 category_id, subcategory_id, finish, thickness, slab_area, created_by, is_sold)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insert->bind_param(
            'sssidsssssiisssii', $sku, $stoneName, $stoneName, $incoming, $landedCost,
            $product['container_number'], $primaryColor, $secondaryColor, $description,
            $product['country_port_origin'], $categoryId, $subcategoryId, $finish,
            $thickness, $slabArea, $userId, $isSold
        );
        if (!$insert->execute()) throw new RuntimeException($insert->error);
        $stockId = (int) $conn->insert_id;
        $insert->close();
    }

    $copySpecs = $conn->prepare("
        INSERT INTO product_custom_field_values (product_id, category_custom_field_id, field_value)
        SELECT ?, category_custom_field_id, field_value
        FROM shipping_freight_product_spec_values
        WHERE freight_product_id = ? AND category_custom_field_id IS NOT NULL
        ON DUPLICATE KEY UPDATE field_value = VALUES(field_value), updated_at = NOW()
    ");
    $copySpecs->bind_param('ii', $stockId, $productId);
    if (!$copySpecs->execute()) throw new RuntimeException($copySpecs->error);
    $copySpecs->close();

    $mark = $conn->prepare('UPDATE shipping_freight_products SET inserted_to_stock = 1, stock_id = ?, updated_at = NOW() WHERE id = ? AND inserted_to_stock = 0');
    $mark->bind_param('ii', $stockId, $productId);
    if (!$mark->execute() || $mark->affected_rows !== 1) throw new RuntimeException('Product inventory state changed; reload and try again.');
    $mark->close();
    $conn->commit();

    $wooError = null;
    $wooProductId = 0;
    try {
        $sync = dimsSyncSingleWooProduct($stockId);
        $wooProductId = (int) $sync['woocommerce_product_id'];
    } catch (Throwable $e) {
        $wooError = $e->getMessage();
        error_log('Freight inventory Woo sync failed: ' . $wooError);
    }
    $stock = $conn->prepare('SELECT sku, quantity, woocommerce_product_id FROM stock WHERE id = ?');
    $stock->bind_param('i', $stockId);
    $stock->execute();
    $stockRow = $stock->get_result()->fetch_assoc();
    $stock->close();
    echo json_encode([
        'success' => true, 'stock_id' => $stockId, 'sku' => $stockRow['sku'],
        'quantity' => (int) $stockRow['quantity'],
        'woocommerce_product_id' => $wooProductId ?: (int) ($stockRow['woocommerce_product_id'] ?? 0),
        'woo_sync_error' => $wooError,
        'message' => $wooError ? 'Added to DIMS inventory; WooCommerce sync needs retry.' : 'Product added and synchronized.',
    ]);
} catch (Throwable $e) {
    $conn->rollback();
    http_response_code($e instanceof InvalidArgumentException ? 400 : 500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

