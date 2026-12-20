<?php
/**
 * API Endpoint for Locking Category Margins
 * Allows locking margins for an entire category
 * When locked, all products in the category use the locked margins
 * Recalculates and updates prices for all items (except item-locked ones)
 */

require_once 'config.php';
require_once 'auth.php';
require_once 'pricing_helpers.php';
require_once __DIR__ . '/includes/category_tree.php';

requireAnyRole(['admin', 'manager']);

header('Content-Type: application/json');

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);

// Validate required parameters
if (!isset($input['category_id']) || !isset($input['wholesale_margin_percent']) ||
    !isset($input['builder_markup_percent']) || !isset($input['designer_markup_percent']) ||
    !isset($input['homeowner_markup_percent'])) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Missing required parameters'
    ]);
    exit;
}

$category_id = intval($input['category_id']);
$wholesale_margin = floatval($input['wholesale_margin_percent']);
$builder_markup = floatval($input['builder_markup_percent']);
$designer_markup = floatval($input['designer_markup_percent']);
$homeowner_markup = floatval($input['homeowner_markup_percent']);

// Validate values are within 0-999%
if ($wholesale_margin < 0 || $wholesale_margin > 999 ||
    $builder_markup < 0 || $builder_markup > 999 ||
    $designer_markup < 0 || $designer_markup > 999 ||
    $homeowner_markup < 0 || $homeowner_markup > 999) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Margin values must be between 0 and 999%'
    ]);
    exit;
}

// Get current user
$user = getCurrentUser();
$user_id = $user['id'] ?? null;

// First, update the category table to set new default margins
$category_update_stmt = $conn->prepare("
    UPDATE categories
    SET wholesale_margin_percent = ?,
        builder_markup_percent = ?,
        designer_markup_percent = ?,
        homeowner_markup_percent = ?
    WHERE id = ?
");

$category_update_stmt->bind_param('ddddi', $wholesale_margin, $builder_markup, $designer_markup, $homeowner_markup, $category_id);

if (!$category_update_stmt->execute()) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database error updating category: ' . $conn->error
    ]);
    $category_update_stmt->close();
    exit;
}
$category_update_stmt->close();

// Get all stock items in this category that DON'T have item-level locks
$categoryIds = dimsCategoryDescendantIds($conn, $category_id) ?: [0];
$categoryPlaceholders = implode(',', array_fill(0, count($categoryIds), '?'));
$items_stmt = $conn->prepare("
    SELECT id, landed_cost
    FROM stock
    WHERE category_id IN ($categoryPlaceholders) AND margins_locked_for_item = 0
");

$items_stmt->bind_param(str_repeat('i', count($categoryIds)), ...$categoryIds);
$items_stmt->execute();
$items_result = $items_stmt->get_result();

// Build category array for price calculations
$category_for_calc = [
    'wholesale_margin_percent' => $wholesale_margin,
    'builder_markup_percent' => $builder_markup,
    'designer_markup_percent' => $designer_markup,
    'homeowner_markup_percent' => $homeowner_markup
];

// Update prices for each item
$price_update_stmt = $conn->prepare("
    UPDATE stock
    SET approved_wholesale = ?,
        builder_price = ?,
        designer_price = ?,
        homeowner_price = ?
    WHERE id = ?
");

while ($item = $items_result->fetch_assoc()) {
    $item_id = $item['id'];
    $landed_cost = floatval($item['landed_cost']);

    // Calculate new prices with the locked margins
    $prices = calculatePricesFromLandingCost($landed_cost, $category_for_calc);

    // Update the stock item's prices
    $price_update_stmt->bind_param('ddddi',
        $prices['approved_wholesale'],
        $prices['builder_price'],
        $prices['designer_price'],
        $prices['homeowner_price'],
        $item_id
    );
    $price_update_stmt->execute();
}

$items_stmt->close();
$price_update_stmt->close();

// Now update all stock items in this category to store the locked margins and mark them as locked for category
$update_stmt = $conn->prepare("
    UPDATE stock
    SET custom_wholesale_margin_percent = ?,
        custom_builder_markup_percent = ?,
        custom_designer_markup_percent = ?,
        custom_homeowner_markup_percent = ?,
        margins_locked_for_category = 1,
        margins_locked_for_item = 0,
        margin_lock_type = 'category',
        margin_lock_applied_at = NOW(),
        margin_lock_applied_by = ?
    WHERE category_id IN ($categoryPlaceholders) AND margins_locked_for_item=0
");

$lockValues = array_merge([$wholesale_margin, $builder_markup, $designer_markup, $homeowner_markup, $user_id], $categoryIds);
$update_stmt->bind_param('ddddi' . str_repeat('i', count($categoryIds)), ...$lockValues);

if ($update_stmt->execute()) {
    $affected_rows = $conn->affected_rows;
    echo json_encode([
        'success' => true,
        'message' => 'Category margins locked successfully',
        'affected_rows' => $affected_rows
    ]);
} else {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database error updating stock items: ' . $conn->error
    ]);
}

$update_stmt->close();
?>
