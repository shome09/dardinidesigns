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
$freightId = (int) ($input['freight_id'] ?? 0);
$mode = (string) ($input['mode'] ?? 'soft');
if ($productId <= 0 || $freightId <= 0 || !in_array($mode, ['soft', 'hard'], true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'A valid product, freight, and deletion mode are required.']);
    exit;
}

$check = $conn->prepare("SELECT sfp.id,sfp.stock_id,sfp.inserted_to_stock,COALESCE(NULLIF(sfp.stone_name,''),sfp.product_name) product_name,s.woocommerce_product_id FROM shipping_freight_products sfp LEFT JOIN stock s ON s.id=sfp.stock_id WHERE sfp.id=? AND sfp.freight_id=?");
$check->bind_param('ii', $productId, $freightId);
$check->execute();
$product = $check->get_result()->fetch_assoc();
$check->close();
if (!$product) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Product not found or does not belong to this freight.']);
    exit;
}

if ($mode === 'hard') {
    if (!hasRole('admin')) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Only an administrator can delete a product from inventory and WooCommerce.']);
        exit;
    }
    if (($input['confirmation'] ?? '') !== $product['product_name']) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'The product-name confirmation did not match.']);
        exit;
    }
    $stockId = (int) ($product['stock_id'] ?? 0);
    if ($stockId > 0) {
        $sales = $conn->prepare('SELECT COUNT(*) total FROM sales WHERE stock_id=?');
        $sales->bind_param('i', $stockId);
        $sales->execute();
        $saleCount = (int) ($sales->get_result()->fetch_assoc()['total'] ?? 0);
        $sales->close();
        if ($saleCount > 0) {
            http_response_code(409);
            echo json_encode(['success' => false, 'error' => 'Hard delete is blocked because this inventory product has sales history. Use soft delete instead.']);
            exit;
        }
    }
}

$wooId = $mode === 'hard' ? (int) ($product['woocommerce_product_id'] ?? 0) : 0;
$previousWooStatus = null;
$wooTrashed = false;

try {
    if ($wooId > 0) {
        try {
            $wooProduct = dimsWooRequest('products/' . $wooId, 'GET');
            $previousWooStatus = (string) ($wooProduct['status'] ?? 'publish');
            dimsWooRequest('products/' . $wooId . '?force=false', 'DELETE');
            $wooTrashed = true;
        } catch (RuntimeException $e) {
            if ($e->getCode() !== 404) throw $e;
            $wooId = 0;
        }
    }

    $conn->begin_transaction();
    $deleteNotes = $conn->prepare('DELETE FROM shipping_freight_product_notes WHERE product_id=?');
    $deleteNotes->bind_param('i', $productId);
    $deleteNotes->execute();
    $deleteNotes->close();

    $deleteFreight = $conn->prepare('DELETE FROM shipping_freight_products WHERE id=? AND freight_id=?');
    $deleteFreight->bind_param('ii', $productId, $freightId);
    if (!$deleteFreight->execute() || $deleteFreight->affected_rows !== 1) {
        throw new RuntimeException('The freight product could not be deleted.');
    }
    $deleteFreight->close();

    if ($mode === 'hard' && !empty($product['stock_id'])) {
        $stockId = (int) $product['stock_id'];
        $deleteQueue = $conn->prepare('DELETE FROM product_sync_queue WHERE stock_id=?');
        $deleteQueue->bind_param('i', $stockId);
        $deleteQueue->execute();
        $deleteQueue->close();
        $deleteStock = $conn->prepare('DELETE FROM stock WHERE id=?');
        $deleteStock->bind_param('i', $stockId);
        if (!$deleteStock->execute()) throw new RuntimeException($deleteStock->error);
        $deleteStock->close();
    }
    $conn->commit();
    echo json_encode(['success' => true, 'mode' => $mode, 'message' => $mode === 'hard' ? 'Product removed from freight and inventory; WooCommerce product moved to Trash.' : 'Product removed from this freight only.']);
} catch (Throwable $e) {
    try { $conn->rollback(); } catch (Throwable $ignored) {}
    if ($wooTrashed && $wooId > 0 && $previousWooStatus) {
        try { dimsWooRequest('products/' . $wooId, 'PUT', ['status' => $previousWooStatus]); } catch (Throwable $ignored) {}
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
