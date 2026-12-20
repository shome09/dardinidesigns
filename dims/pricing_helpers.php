<?php
/**
 * Pricing Helpers
 * Functions for calculating prices based on category assumptions
 */

/**
 * Calculate prices based on landing cost and category assumptions
 *
 * @param float $landing_cost The base cost per sqft
 * @param array $category The category array with pricing assumptions
 * @return array Calculated prices [approved_wholesale, builder_price, designer_price, homeowner_price]
 */
function calculatePricesFromLandingCost($landing_cost, $category) {
    if (empty($landing_cost) || $landing_cost <= 0) {
        return [
            'approved_wholesale' => null,
            'builder_price' => null,
            'designer_price' => null,
            'homeowner_price' => null
        ];
    }

    // Get percentages from category (with defaults)
    $wholesale_margin = floatval($category['wholesale_margin_percent'] ?? 150.00);
    $builder_markup = floatval($category['builder_markup_percent'] ?? 50.00);
    $designer_markup = floatval($category['designer_markup_percent'] ?? 80.00);
    $homeowner_markup = floatval($category['homeowner_markup_percent'] ?? 250.00);

    // Calculate Approved Wholesale: Landing Cost × (1 + Wholesale Margin %)
    $approved_wholesale = $landing_cost * (1 + ($wholesale_margin / 100));

    // Calculate other prices based on Approved Wholesale
    // Builder Price = Approved Wholesale × (1 + Builder Markup %)
    $builder_price = $approved_wholesale * (1 + ($builder_markup / 100));

    // Designer Price = Approved Wholesale × (1 + Designer Markup %)
    $designer_price = $approved_wholesale * (1 + ($designer_markup / 100));

    // Homeowner Price = Approved Wholesale × (1 + Homeowner Markup %)
    $homeowner_price = $approved_wholesale * (1 + ($homeowner_markup / 100));

    return [
        'approved_wholesale' => round($approved_wholesale, 2),
        'builder_price' => round($builder_price, 2),
        'designer_price' => round($designer_price, 2),
        'homeowner_price' => round($homeowner_price, 2)
    ];
}

/**
 * Get pricing assumptions for a category by category ID
 * Returns default values if category not found
 */
function getCategoryPricingAssumptions($conn, $category_id) {
    $stmt = $conn->prepare("
        WITH RECURSIVE ancestors AS (
            SELECT id,parent_id,name,wholesale_margin_percent,builder_markup_percent,designer_markup_percent,homeowner_markup_percent,0 depth
            FROM categories WHERE id=?
            UNION ALL
            SELECT c.id,c.parent_id,c.name,c.wholesale_margin_percent,c.builder_markup_percent,c.designer_markup_percent,c.homeowner_markup_percent,a.depth+1
            FROM categories c JOIN ancestors a ON a.parent_id=c.id
        )
        SELECT ? id,
               (SELECT name FROM ancestors ORDER BY depth LIMIT 1) name,
               COALESCE((SELECT wholesale_margin_percent FROM ancestors WHERE wholesale_margin_percent IS NOT NULL ORDER BY depth LIMIT 1),150.00) wholesale_margin_percent,
               COALESCE((SELECT builder_markup_percent FROM ancestors WHERE builder_markup_percent IS NOT NULL ORDER BY depth LIMIT 1),50.00) builder_markup_percent,
               COALESCE((SELECT designer_markup_percent FROM ancestors WHERE designer_markup_percent IS NOT NULL ORDER BY depth LIMIT 1),80.00) designer_markup_percent,
               COALESCE((SELECT homeowner_markup_percent FROM ancestors WHERE homeowner_markup_percent IS NOT NULL ORDER BY depth LIMIT 1),250.00) homeowner_markup_percent
    ");
    $stmt->bind_param('ii', $category_id, $category_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();

    if (!$result) {
        // Return defaults
        return [
            'id' => null,
            'name' => 'Unknown',
            'wholesale_margin_percent' => 150.00,
            'builder_markup_percent' => 50.00,
            'designer_markup_percent' => 80.00,
            'homeowner_markup_percent' => 250.00
        ];
    }

    return $result;
}

/**
 * Get category pricing by stone name (subcategory name)
 * Looks up stone_name in subcategories table to find category_id,
 * then returns the category pricing assumptions
 *
 * @param mysqli $conn Database connection
 * @param string $stone_name The stone/subcategory name
 * @return array Category pricing assumptions with defaults if not found
 */
function getCategoryPricingBySubcategoryName($conn, $stone_name) {
    if (empty($stone_name)) {
        return getDefaultCategoryAssumptions();
    }

    // Look up the most specific category node by name.
    $stmt = $conn->prepare("
        SELECT id AS category_id FROM categories
        WHERE name = ? AND is_active = 1
        LIMIT 1
    ");

    if (!$stmt) {
        return getDefaultCategoryAssumptions();
    }

    $stmt->bind_param('s', $stone_name);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();

    if (!$result) {
        // Subcategory not found, return defaults
        return getDefaultCategoryAssumptions();
    }

    $category_id = $result['category_id'];

    // Now get the category pricing assumptions
    return getCategoryPricingAssumptions($conn, $category_id);
}

/**
 * Get default category pricing assumptions
 * Used when no category is found
 */
function getDefaultCategoryAssumptions() {
    return [
        'id' => null,
        'name' => 'Unknown',
        'wholesale_margin_percent' => 150.00,
        'builder_markup_percent' => 50.00,
        'designer_markup_percent' => 80.00,
        'homeowner_markup_percent' => 250.00
    ];
}

/**
 * Get category-node ID by stone name. Retained under the legacy helper name.
 *
 * @param mysqli $conn Database connection
 * @param string $stone_name The stone/subcategory name
 * @return int|null Subcategory ID or null if not found
 */
function getSubcategoryIdByName($conn, $stone_name) {
    if (empty($stone_name)) {
        return null;
    }

    $stmt = $conn->prepare("
        SELECT id FROM categories
        WHERE name = ? AND is_active = 1
        LIMIT 1
    ");

    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('s', $stone_name);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();

    return $result ? $result['id'] : null;
}

/**
 * Get category-node ID by stone name. Retained for compatibility.
 *
 * @param mysqli $conn Database connection
 * @param string $stone_name The stone/subcategory name
 * @return int|null Category ID or null if not found
 */
function getCategoryIdBySubcategoryName($conn, $stone_name) {
    if (empty($stone_name)) {
        return null;
    }

    $stmt = $conn->prepare("
        SELECT id AS category_id FROM categories
        WHERE name = ? AND is_active = 1
        LIMIT 1
    ");

    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('s', $stone_name);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();

    return $result ? $result['category_id'] : null;
}

/**
 * Calculate prices with custom margin overrides
 * Used for simulating prices with custom margins before applying them
 *
 * @param float $landing_cost The base cost per sqft
 * @param array $category The category array with pricing assumptions
 * @param array $custom_margins Array with optional custom margin overrides
 *                              Keys: wholesale_margin, builder_markup, designer_markup, homeowner_markup
 * @return array Calculated prices with custom margins applied
 */
function calculatePricesWithCustomMargins($landing_cost, $category, $custom_margins = []) {
    if (empty($landing_cost) || $landing_cost <= 0) {
        return [
            'approved_wholesale' => null,
            'builder_price' => null,
            'designer_price' => null,
            'homeowner_price' => null
        ];
    }

    // Get percentages from category or custom overrides
    $wholesale_margin = $custom_margins['wholesale_margin'] ?? floatval($category['wholesale_margin_percent'] ?? 150.00);
    $builder_markup = $custom_margins['builder_markup'] ?? floatval($category['builder_markup_percent'] ?? 50.00);
    $designer_markup = $custom_margins['designer_markup'] ?? floatval($category['designer_markup_percent'] ?? 80.00);
    $homeowner_markup = $custom_margins['homeowner_markup'] ?? floatval($category['homeowner_markup_percent'] ?? 250.00);

    // Calculate Approved Wholesale: Landing Cost × (1 + Wholesale Margin %)
    $approved_wholesale = $landing_cost * (1 + ($wholesale_margin / 100));

    // Calculate other prices based on Approved Wholesale
    // Builder Price = Approved Wholesale × (1 + Builder Markup %)
    $builder_price = $approved_wholesale * (1 + ($builder_markup / 100));

    // Designer Price = Approved Wholesale × (1 + Designer Markup %)
    $designer_price = $approved_wholesale * (1 + ($designer_markup / 100));

    // Homeowner Price = Approved Wholesale × (1 + Homeowner Markup %)
    $homeowner_price = $approved_wholesale * (1 + ($homeowner_markup / 100));

    return [
        'approved_wholesale' => round($approved_wholesale, 2),
        'builder_price' => round($builder_price, 2),
        'designer_price' => round($designer_price, 2),
        'homeowner_price' => round($homeowner_price, 2)
    ];
}

/**
 * Get pricing information for a stock item, including custom margins if set
 *
 * @param mysqli $conn Database connection
 * @param int $stock_id Stock item ID
 * @return array Pricing information with all margins (custom or category defaults)
 */
function getStockPricingInfo($conn, $stock_id) {
    $stmt = $conn->prepare("
        SELECT s.landed_cost, s.category_id,
               s.custom_wholesale_margin_percent,
               s.custom_builder_markup_percent,
               s.custom_designer_markup_percent,
               s.custom_homeowner_markup_percent,
               s.margins_locked_for_item,
               s.margins_locked_for_category,
               c.wholesale_margin_percent,
               c.builder_markup_percent,
               c.designer_markup_percent,
               c.homeowner_markup_percent
        FROM stock s
        LEFT JOIN categories c ON s.category_id = c.id
        WHERE s.id = ?
    ");

    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('i', $stock_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($result && !empty($result['category_id'])) {
        $pricing = getCategoryPricingAssumptions($conn, (int) $result['category_id']);
        foreach (['wholesale_margin_percent','builder_markup_percent','designer_markup_percent','homeowner_markup_percent'] as $field) $result[$field] = $pricing[$field];
    }
    return $result;
}

?>

