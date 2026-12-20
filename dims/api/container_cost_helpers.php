<?php
/**
 * Container Cost Allocation Helpers
 * Handles per-slab allocation of container costs to individual slabs
 *
 * @package dims
 * @subpackage freight
 */

/**
 * Check if product should be excluded from allocation
 * Excludes samples, cut pieces, and discount items
 *
 * @param string $product_name Product name to check
 * @return bool True if product should be excluded
 */
function isExcludedProduct($product_name) {
    $exclusions = ['SAMPLE', 'RECORTADO', '0,15 x 0,15', 'discount'];
    if (!$product_name) {
        return true;
    }

    $product_lower = strtoupper(trim($product_name));

    foreach ($exclusions as $pattern) {
        if (stripos($product_lower, $pattern) !== false) {
            return true;
        }
    }
    return false;
}

/**
 * Parse value as number safely
 *
 * @param mixed $value Value to parse
 * @return float Parsed numeric value or 0
 */
function parseValueAsNumber($value) {
    if (!$value) {
        return 0.0;
    }
    $parsed = floatval($value);
    return is_nan($parsed) ? 0.0 : $parsed;
}

/**
 * Round to 2 decimal places for currency
 *
 * @param float $value Value to round
 * @return float Rounded value
 */
function roundCurrency($value) {
    return round($value, 2);
}

/**
 * Get all slabs for a specific container
 *
 * @param mysqli $conn Database connection
 * @param string $container_number Container/SKU identifier
 * @return array Array of slab records, empty if none found
 */
function getSlabsForContainer($conn, $container_number) {
    if (!$container_number) {
        return [];
    }

    // Query slabs by container prefix (e.g., "30953" matches "30953/001", "30953/002")
    $query = "SELECT id, sku, product_name, stone_name, finish, thickness,
                     slab_area, allocated_container_cost, stone_cost_per_slab,
                     total_slab_landed_cost
              FROM stock
              WHERE sku LIKE ?
              ORDER BY sku ASC";

    $stmt = $conn->prepare($query);
    if (!$stmt) {
        error_log("Database error in getSlabsForContainer: " . $conn->error);
        return [];
    }

    $search_pattern = $container_number . '%';
    $stmt->bind_param('s', $search_pattern);
    $stmt->execute();
    $result = $stmt->get_result();

    $slabs = [];
    while ($row = $result->fetch_assoc()) {
        $slabs[] = $row;
    }
    $stmt->close();

    return $slabs;
}

/**
 * Get products in a freight container (excluding samples/cut pieces)
 *
 * @param mysqli $conn Database connection
 * @param int $freight_id Freight container ID
 * @return array Array of product records
 */
function getFreightProducts($conn, $freight_id) {
    $query = "SELECT id, product_name, units_ordered, unit_cost, total_product_cost,
                     freight_cost, duty_tariff_cost, other_fees
              FROM shipping_freight_products
              WHERE freight_id = ?
              ORDER BY product_name ASC";

    $stmt = $conn->prepare($query);
    if (!$stmt) {
        error_log("Database error in getFreightProducts: " . $conn->error);
        return [];
    }

    $stmt->bind_param('i', $freight_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $products = [];
    while ($row = $result->fetch_assoc()) {
        $products[] = $row;
    }
    $stmt->close();

    return $products;
}

/**
 * Get freight container details
 *
 * @param mysqli $conn Database connection
 * @param int $freight_id Freight ID
 * @return array|null Freight record or null if not found
 */
function getFreightDetails($conn, $freight_id) {
    $query = "SELECT id, container_number, order_date, ship_date, eta, status,
                     fob_cost_from_supplier, entry_fee, inspection_fee, isf_fee,
                     transportation_fee, fuel_fee, labor_fee, container_fee,
                     other_container_cost, total_container_cost,
                     total_product_cost, freight_cost, duty_tariff_cost, other_fees,
                     total_landed_cost, stone_total, extra_cost_total, slab_count_total
              FROM shipping_freight
              WHERE id = ?";

    $stmt = $conn->prepare($query);
    if (!$stmt) {
        error_log("Database error in getFreightDetails: " . $conn->error);
        return null;
    }

    $stmt->bind_param('i', $freight_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $freight = $result->fetch_assoc();
    $stmt->close();

    return $freight;
}

/**
 * Calculate per-slab cost allocation for a freight container
 *
 * Implements allocation logic:
 * Step A: Confirm slab count
 * Step B: Compute overhead per slab = extra_cost_total / slab_count
 * Step C: Compute stone cost per slab per product
 * Step D: Compute landed cost per slab per product
 * Step E: Validate checks
 *
 * @param mysqli $conn Database connection
 * @param int $freight_id Freight container ID
 * @return array Allocation breakdown with structure:
 *   - success (bool)
 *   - error (string, if failed)
 *   - freight_id (int)
 *   - container_number (string)
 *   - shipment_totals (array) - summary totals
 *   - products (array) - per-product breakdown
 *   - validation (array) - validation results
 */
function calculateSlabAllocation($conn, $freight_id) {
    // Initialize result structure
    $result = [
        'success' => false,
        'error' => '',
        'freight_id' => $freight_id,
        'container_number' => '',
        'shipment_totals' => [],
        'products' => [],
        'validation' => [
            'stone_total_match' => false,
            'slab_count_match' => false,
            'landed_cost_match' => false,
            'rounding_diff' => 0.0
        ]
    ];

    // Get freight details
    $freight = getFreightDetails($conn, $freight_id);
    if (!$freight) {
        $result['error'] = 'Freight container not found';
        return $result;
    }

    $result['container_number'] = $freight['container_number'] ?? '';

    // Get all products in freight (excluding samples)
    $products = getFreightProducts($conn, $freight_id);

    // STEP A: Calculate total slab count and stone cost
    $total_slab_count = 0;
    $total_stone_cost = 0;
    $product_breakdown = [];

    foreach ($products as $product) {
        if (isExcludedProduct($product['product_name'])) {
            continue; // Skip samples, cut pieces, etc.
        }

        $slab_qty = intval($product['units_ordered']);
        $line_cost = parseValueAsNumber($product['total_product_cost']);

        if ($slab_qty <= 0 || $line_cost <= 0) {
            continue;
        }

        $total_slab_count += $slab_qty;
        $total_stone_cost += $line_cost;

        $product_breakdown[] = [
            'product_id' => $product['id'],
            'product_name' => $product['product_name'],
            'slab_qty' => $slab_qty,
            'line_total_stone_cost' => $line_cost
        ];
    }

    // Validate: must have slabs
    if ($total_slab_count <= 0) {
        $result['error'] = 'No slabs found or all products excluded';
        return $result;
    }

    // STEP B: Calculate container costs and extra per slab
    $total_container_cost = parseValueAsNumber($freight['total_container_cost']);

    // If total_container_cost is 0, calculate from components
    if ($total_container_cost <= 0) {
        $total_container_cost =
            parseValueAsNumber($freight['fob_cost_from_supplier']) +
            parseValueAsNumber($freight['entry_fee']) +
            parseValueAsNumber($freight['inspection_fee']) +
            parseValueAsNumber($freight['isf_fee']) +
            parseValueAsNumber($freight['transportation_fee']) +
            parseValueAsNumber($freight['fuel_fee']) +
            parseValueAsNumber($freight['labor_fee']) +
            parseValueAsNumber($freight['container_fee']) +
            parseValueAsNumber($freight['other_container_cost']);
    }

    $total_landed_cost = $total_stone_cost + $total_container_cost;
    $extra_per_slab = roundCurrency($total_container_cost / $total_slab_count);
    $avg_landed_per_slab = roundCurrency($total_landed_cost / $total_slab_count);

    // Store shipment totals
    $result['shipment_totals'] = [
        'stone_total' => roundCurrency($total_stone_cost),
        'extra_cost_total' => roundCurrency($total_container_cost),
        'total_landed_cost' => roundCurrency($total_landed_cost),
        'slab_count_total' => $total_slab_count,
        'extra_per_slab' => $extra_per_slab,
        'avg_landed_cost_per_slab' => $avg_landed_per_slab
    ];

    // STEP C & D: Calculate per-product costs
    $sum_landed_costs = 0;

    foreach ($product_breakdown as &$product) {
        $stone_cost_per_slab = roundCurrency(
            $product['line_total_stone_cost'] / $product['slab_qty']
        );
        $landed_cost_per_slab = roundCurrency(
            $stone_cost_per_slab + $extra_per_slab
        );
        $total_product_landed = roundCurrency(
            $landed_cost_per_slab * $product['slab_qty']
        );

        $product['stone_cost_per_slab'] = $stone_cost_per_slab;
        $product['landed_cost_per_slab'] = $landed_cost_per_slab;
        $product['total_product_landed'] = $total_product_landed;

        $sum_landed_costs += $total_product_landed;
    }

    $result['products'] = $product_breakdown;

    // STEP E: Validation checks
    $rounding_tolerance = 0.10; // Allow $0.10 rounding difference

    // Check 1: Stone total matches
    $result['validation']['stone_total_match'] =
        abs($total_stone_cost - $result['shipment_totals']['stone_total']) < 0.01;

    // Check 2: Slab count matches
    $result['validation']['slab_count_match'] =
        ($total_slab_count === $result['shipment_totals']['slab_count_total']);

    // Check 3: Landed cost sum matches (with tolerance for rounding)
    $rounding_diff = abs($sum_landed_costs - $total_landed_cost);
    $result['validation']['landed_cost_match'] =
        ($rounding_diff <= $rounding_tolerance);
    $result['validation']['rounding_diff'] = roundCurrency($rounding_diff);

    // Overall success if validations pass
    $result['success'] =
        $result['validation']['stone_total_match'] &&
        $result['validation']['slab_count_match'] &&
        $result['validation']['landed_cost_match'];

    if (!$result['success']) {
        $result['error'] = 'Validation failed: ' .
            ($result['validation']['stone_total_match'] ? '' : 'stone mismatch, ') .
            ($result['validation']['slab_count_match'] ? '' : 'slab count mismatch, ') .
            ($result['validation']['landed_cost_match'] ? '' : 'landed cost mismatch ') .
            '(diff: $' . number_format($rounding_diff, 2) . ')';
    }

    return $result;
}

/**
 * Apply calculated allocation to stock table
 * Updates each slab with allocated container costs and landed costs
 *
 * @param mysqli $conn Database connection
 * @param int $freight_id Freight container ID
 * @param array $allocation_data Result from calculateSlabAllocation
 * @return array Result with success status and details
 */
function applySlabAllocation($conn, $freight_id, $allocation_data) {
    $result = [
        'success' => false,
        'error' => '',
        'updated_count' => 0,
        'failed_updates' => []
    ];

    // Validate input
    if (!$allocation_data['success']) {
        $result['error'] = 'Cannot apply allocation: ' . $allocation_data['error'];
        return $result;
    }

    $freight = getFreightDetails($conn, $freight_id);
    if (!$freight) {
        $result['error'] = 'Freight container not found';
        return $result;
    }

    $container_number = $freight['container_number'];
    $extra_per_slab = $allocation_data['shipment_totals']['extra_per_slab'];
    $now = date('Y-m-d H:i:s');

    // Get all slabs for this container
    $slabs = getSlabsForContainer($conn, $container_number);

    if (empty($slabs)) {
        $result['error'] = 'No slabs found for container: ' . $container_number;
        return $result;
    }

    // Create mapping of product -> costs for quick lookup
    $product_costs = [];
    foreach ($allocation_data['products'] as $product) {
        $product_costs[$product['product_name']] = [
            'stone_cost_per_slab' => $product['stone_cost_per_slab'],
            'landed_cost_per_slab' => $product['landed_cost_per_slab']
        ];
    }

    // Update each slab
    $update_query = "UPDATE stock
                     SET allocated_container_cost = ?,
                         stone_cost_per_slab = ?,
                         total_slab_landed_cost = ?,
                         allocation_method = 'per_slab',
                         last_allocation_date = ?
                     WHERE id = ?";

    $stmt = $conn->prepare($update_query);
    if (!$stmt) {
        $result['error'] = 'Database error: ' . $conn->error;
        return $result;
    }

    foreach ($slabs as $slab) {
        $product_name = $slab['product_name'];

        // Find matching product costs
        $costs = $product_costs[$product_name] ?? null;
        if (!$costs) {
            $result['failed_updates'][] = [
                'slab_id' => $slab['id'],
                'sku' => $slab['sku'],
                'reason' => 'Product not found in allocation'
            ];
            continue;
        }

        $stone_per_slab = $costs['stone_cost_per_slab'];
        $landed_per_slab = $costs['landed_cost_per_slab'];

        $stmt->bind_param(
            'dddsi',
            $extra_per_slab,
            $stone_per_slab,
            $landed_per_slab,
            $now,
            $slab['id']
        );

        if (!$stmt->execute()) {
            $result['failed_updates'][] = [
                'slab_id' => $slab['id'],
                'sku' => $slab['sku'],
                'reason' => $stmt->error
            ];
        } else {
            $result['updated_count']++;
        }
    }

    $stmt->close();

    // Update freight summary fields
    $update_freight_query = "UPDATE shipping_freight
                             SET stone_total = ?,
                                 extra_cost_total = ?,
                                 slab_count_total = ?
                             WHERE id = ?";

    $freight_stmt = $conn->prepare($update_freight_query);
    if ($freight_stmt) {
        $stone_total = $allocation_data['shipment_totals']['stone_total'];
        $extra_total = $allocation_data['shipment_totals']['extra_cost_total'];
        $slab_count = $allocation_data['shipment_totals']['slab_count_total'];

        $freight_stmt->bind_param('ddii', $stone_total, $extra_total, $slab_count, $freight_id);
        $freight_stmt->execute();
        $freight_stmt->close();
    }

    $result['success'] = true;
    return $result;
}

/**
 * Validate allocation data structure
 *
 * @param array $allocation_data Data from calculateSlabAllocation
 * @return array Validation report with errors and warnings
 */
function validateAllocationData($allocation_data) {
    $report = [
        'valid' => true,
        'errors' => [],
        'warnings' => []
    ];

    // Check required fields
    if (!isset($allocation_data['success'])) {
        $report['errors'][] = 'Missing "success" field';
        $report['valid'] = false;
    }

    if (!isset($allocation_data['shipment_totals'])) {
        $report['errors'][] = 'Missing "shipment_totals" field';
        $report['valid'] = false;
        return $report;
    }

    $totals = $allocation_data['shipment_totals'];

    // Check totals
    if ($totals['slab_count_total'] <= 0) {
        $report['errors'][] = 'Invalid slab count: ' . $totals['slab_count_total'];
        $report['valid'] = false;
    }

    if ($totals['stone_total'] < 0) {
        $report['errors'][] = 'Negative stone total: ' . $totals['stone_total'];
        $report['valid'] = false;
    }

    if ($totals['extra_cost_total'] < 0) {
        $report['errors'][] = 'Negative extra cost total: ' . $totals['extra_cost_total'];
        $report['valid'] = false;
    }

    // Check products
    if (empty($allocation_data['products'])) {
        $report['errors'][] = 'No products in allocation';
        $report['valid'] = false;
    }

    // Check validation results
    if (isset($allocation_data['validation'])) {
        $validation = $allocation_data['validation'];
        if (!$validation['stone_total_match']) {
            $report['warnings'][] = 'Stone total validation failed';
        }
        if (!$validation['slab_count_match']) {
            $report['warnings'][] = 'Slab count validation failed';
        }
        if (!$validation['landed_cost_match']) {
            $report['warnings'][] = 'Landed cost validation failed (diff: $' .
                                   number_format($validation['rounding_diff'], 2) . ')';
        }
    }

    return $report;
}

/**
 * Calculate per-unit container cost allocation for products
 * Distributes container costs across all products in a freight container
 */
function calculateProductAllocation($conn, $freight_id) {
    $allocation_data = array(
        'freight_id' => $freight_id,
        'shipment_totals' => array(),
        'products' => array(),
        'validation' => array()
    );

    // Get freight container costs
    $freight_stmt = $conn->prepare("SELECT * FROM shipping_freight WHERE id = ?");
    $freight_stmt->bind_param('i', $freight_id);
    $freight_stmt->execute();
    $freight = $freight_stmt->get_result()->fetch_assoc();
    $freight_stmt->close();

    if (!$freight) {
        return $allocation_data;
    }

    // Calculate total container cost
    $total_container_cost = floatval($freight['fob_cost_from_supplier'] ?? 0) +
                          floatval($freight['entry_fee'] ?? 0) +
                          floatval($freight['inspection_fee'] ?? 0) +
                          floatval($freight['isf_fee'] ?? 0) +
                          floatval($freight['transportation_fee'] ?? 0) +
                          floatval($freight['fuel_fee'] ?? 0) +
                          floatval($freight['labor_fee'] ?? 0) +
                          floatval($freight['container_fee'] ?? 0) +
                          floatval($freight['other_container_cost'] ?? 0);

    // Get all products for this freight
    $products_stmt = $conn->prepare("SELECT * FROM shipping_freight_products WHERE freight_id = ? ORDER BY id");
    $products_stmt->bind_param('i', $freight_id);
    $products_stmt->execute();
    $products_result = $products_stmt->get_result();

    $total_units = 0;
    $total_product_cost = 0;
    $products = array();

    while ($product = $products_result->fetch_assoc()) {
        $units = intval($product['units_ordered'] ?? 1);
        $landed_cost = floatval($product['total_landed_cost'] ?? 0);

        $products[] = $product;
        $total_units += $units;
        $total_product_cost += $landed_cost;
    }
    $products_stmt->close();

    // Calculate per-unit allocation
    $container_cost_per_unit = $total_units > 0 ? $total_container_cost / $total_units : 0;

    // Calculate allocation for each product
    $total_final_landed_cost = 0;
    foreach ($products as &$product) {
        $units = intval($product['units_ordered'] ?? 1);
        $product_landed_cost = floatval($product['total_landed_cost'] ?? 0);
        $product_landed_cost_per_unit = $units > 0 ? $product_landed_cost / $units : 0;
        $unit_final_landed_cost = $product_landed_cost_per_unit + $container_cost_per_unit;
        $total_line_final_landed_cost = $unit_final_landed_cost * $units;

        $product['allocated_container_cost'] = round($container_cost_per_unit, 2);
        $product['unit_landed_cost'] = round($unit_final_landed_cost, 2);
        $product['total_line_landed_cost'] = round($total_line_final_landed_cost, 2);

        $total_final_landed_cost += $total_line_final_landed_cost;
    }

    // Validation
    $total_check = $total_product_cost + $total_container_cost;
    $rounding_diff = abs($total_final_landed_cost - $total_check);
    $is_valid = $rounding_diff <= 0.10; // Allow $0.10 tolerance

    $allocation_data['shipment_totals'] = array(
        'total_units' => $total_units,
        'total_product_landed_cost' => round($total_product_cost, 2),
        'total_container_cost' => round($total_container_cost, 2),
        'container_cost_per_unit' => round($container_cost_per_unit, 2),
        'total_final_landed_cost' => round($total_final_landed_cost, 2)
    );

    $allocation_data['products'] = $products;
    $allocation_data['validation'] = array(
        'total_match' => $is_valid,
        'rounding_diff' => $rounding_diff,
        'expected_total' => $total_check,
        'calculated_total' => $total_final_landed_cost
    );

    return $allocation_data;
}

/**
 * Apply per-unit container cost allocation to products
 * Saves calculated allocation back to shipping_freight_products table
 */
function applyProductAllocation($conn, $freight_id, $allocation_data) {
    if (empty($allocation_data['products'])) {
        return array('success' => false, 'error' => 'No products to allocate');
    }

    $timestamp = date('Y-m-d H:i:s');
    $update_stmt = $conn->prepare("
        UPDATE shipping_freight_products SET
            allocated_container_cost = ?,
            unit_landed_cost = ?,
            final_landed_cost_per_unit = ?,
            final_landed_cost_total = ?,
            allocation_method = 'per_unit',
            last_allocation_date = ?
        WHERE id = ?
    ");

    if (!$update_stmt) {
        return array('success' => false, 'error' => 'Database error: ' . $conn->error);
    }

    $count = 0;
    $failed_updates = array();
    foreach ($allocation_data['products'] as $product) {
        $allocated_cost = floatval($product['allocated_container_cost'] ?? 0);
        $unit_landed = floatval($product['unit_landed_cost'] ?? 0);
        $units = intval($product['units_ordered'] ?? 1);
        $final_landed_cost_per_unit = $unit_landed;
        $final_landed_cost_total = $unit_landed * $units;
        $product_id = intval($product['id']);

        $update_stmt->bind_param('ddddsi', $allocated_cost, $unit_landed, $final_landed_cost_per_unit, $final_landed_cost_total, $timestamp, $product_id);
        if ($update_stmt->execute()) {
            $count++;
        } else {
            $failed_updates[] = array(
                'product_id' => $product_id,
                'product_name' => $product['product_name'] ?? 'Unknown',
                'error' => $update_stmt->error
            );
        }
    }

    $update_stmt->close();

    return array(
        'success' => true,
        'updated_count' => $count,
        'failed_updates' => $failed_updates,
        'allocation_method' => 'per_unit',
        'totals' => $allocation_data['shipment_totals']
    );
}

?>
