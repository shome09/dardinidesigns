<?php
/**
 * API Endpoint for Calculating Prices
 * Receives category_id and landing_cost, returns calculated prices
 * Supports custom margin overrides via query parameters for simulation
 * Used by AJAX calls from add_stock.php and edit_stock.php forms
 */

require_once 'config.php';
require_once 'pricing_helpers.php';

header('Content-Type: application/json');

// Check if required parameters are provided
$category_id = intval($_GET['category_id'] ?? $_POST['category_id'] ?? 0);
$landing_cost = floatval($_GET['landing_cost'] ?? $_POST['landing_cost'] ?? 0);

if ($category_id <= 0 || $landing_cost <= 0) {
    http_response_code(400);
    echo json_encode([
        'error' => 'Missing or invalid parameters',
        'required' => ['category_id', 'landing_cost']
    ]);
    exit;
}

// Get category pricing assumptions
$category = getCategoryPricingAssumptions($conn, $category_id);

// Check for custom margin overrides (for simulation or locked margins)
$custom_wholesale_margin = isset($_GET['custom_wholesale_margin']) ? floatval($_GET['custom_wholesale_margin']) : null;
$custom_builder_markup = isset($_GET['custom_builder_markup']) ? floatval($_GET['custom_builder_markup']) : null;
$custom_designer_markup = isset($_GET['custom_designer_markup']) ? floatval($_GET['custom_designer_markup']) : null;
$custom_homeowner_markup = isset($_GET['custom_homeowner_markup']) ? floatval($_GET['custom_homeowner_markup']) : null;

// If custom margins provided via query string, use them (for simulation)
if ($custom_wholesale_margin !== null) {
    $category['wholesale_margin_percent'] = $custom_wholesale_margin;
}
if ($custom_builder_markup !== null) {
    $category['builder_markup_percent'] = $custom_builder_markup;
}
if ($custom_designer_markup !== null) {
    $category['designer_markup_percent'] = $custom_designer_markup;
}
if ($custom_homeowner_markup !== null) {
    $category['homeowner_markup_percent'] = $custom_homeowner_markup;
}

// Calculate prices
$prices = calculatePricesFromLandingCost($landing_cost, $category);

// Return as JSON
echo json_encode([
    'success' => true,
    'category_id' => $category_id,
    'category_name' => $category['name'],
    'landing_cost' => $landing_cost,
    'assumptions' => [
        'wholesale_margin_percent' => floatval($category['wholesale_margin_percent'] ?? 150.00),
        'builder_markup_percent' => floatval($category['builder_markup_percent'] ?? 50.00),
        'designer_markup_percent' => floatval($category['designer_markup_percent'] ?? 80.00),
        'homeowner_markup_percent' => floatval($category['homeowner_markup_percent'] ?? 250.00)
    ],
    'calculated_prices' => $prices
]);
?>
