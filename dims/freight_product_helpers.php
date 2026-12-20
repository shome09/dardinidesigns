<?php
require_once __DIR__ . '/includes/category_tree.php';

function resolveFreightProductCategory($conn, $product) {
    $rootId = (int) ($product['category_id'] ?? 0);
    $nodeId = !empty($product['category_node_id'])
        ? (int) $product['category_node_id']
        : (int) dimsCategoryRequestId($conn, $product);
    if ($rootId > 0 || $nodeId > 0) return [$rootId, $nodeId ?: $rootId];

    $result = $conn->query("SELECT c.id FROM woo_category_taxonomy_map m JOIN categories c ON c.id=m.category_id WHERE c.parent_id IS NULL AND c.is_active=1 AND LOWER(c.name)='uncategorized' ORDER BY m.woocommerce_category_id LIMIT 1");
    $row = $result->fetch_assoc();
    if (!$row) throw new InvalidArgumentException('Sync the WooCommerce Uncategorized category before saving an unclassified product.');
    return [(int) $row['id'], (int) $row['id']];
}

function normalizeStoneName($name) {
    return mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $name)), 'UTF-8');
}

function getFreightProductSpecifications($conn, $categoryId, $subcategoryId = 0, $freightProductId = 0, $stockId = 0) {
    $definitions = [];
    if ($subcategoryId > 0) {
        $legacy = $conn->prepare('SELECT category_id FROM legacy_subcategory_category_map WHERE subcategory_id=?');
        $legacy->bind_param('i', $subcategoryId);
        $legacy->execute();
        $categoryId = (int) ($legacy->get_result()->fetch_assoc()['category_id'] ?? $categoryId);
        $legacy->close();
    }
    foreach (dimsCategoryFields($conn, $categoryId) as $field) {
        $key = (string) $field['field_name'];
        $field['field_options'] = !empty($field['field_options'])
            ? (json_decode($field['field_options'], true) ?: [])
            : [];
        $field['field_value'] = (string) ($field['default_value'] ?? '');
        $definitions[$key] = $field;
    }

    if ($stockId > 0 && $definitions) {
        $stockStmt = $conn->prepare('SELECT description, finish, thickness, slab_area, primary_color, secondary_color FROM stock WHERE id = ?');
        $stockStmt->bind_param('i', $stockId);
        $stockStmt->execute();
        $stock = $stockStmt->get_result()->fetch_assoc() ?: [];
        $stockStmt->close();
        $stockFallbacks = [
            'material' => $stock['description'] ?? '',
            'finish' => $stock['finish'] ?? '',
            'thickness' => $stock['thickness'] ?? '',
            'size' => $stock['slab_area'] ?? '',
            'color_finish' => trim(($stock['primary_color'] ?? '') . ', ' . ($stock['secondary_color'] ?? ''), ', '),
        ];
        foreach ($stockFallbacks as $key => $value) {
            if (isset($definitions[$key]) && trim((string) $value) !== '') {
                $definitions[$key]['field_value'] = (string) $value;
            }
        }

        $stmt = $conn->prepare("
            SELECT ccf.field_name, pcfv.field_value
            FROM product_custom_field_values pcfv
            JOIN category_custom_fields ccf ON ccf.id = pcfv.category_custom_field_id
            WHERE pcfv.product_id = ?
        ");
        $stmt->bind_param('i', $stockId);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($value = $result->fetch_assoc()) {
            if (isset($definitions[$value['field_name']])) {
                $definitions[$value['field_name']]['field_value'] = (string) $value['field_value'];
            }
        }
        $stmt->close();
    }

    if ($freightProductId > 0) {
        $stmt = $conn->prepare("
            SELECT category_custom_field_id, field_name, field_label, field_value
            FROM shipping_freight_product_spec_values
            WHERE freight_product_id = ?
            ORDER BY id
        ");
        $stmt->bind_param('i', $freightProductId);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($value = $result->fetch_assoc()) {
            $key = (string) $value['field_name'];
            if (isset($definitions[$key])) {
                $definitions[$key]['field_value'] = (string) $value['field_value'];
            } else {
                $definitions[$key] = [
                    'id' => $value['category_custom_field_id'],
                    'field_name' => $key,
                    'field_label' => $value['field_label'],
                    'field_type' => 'text',
                    'field_options' => [],
                    'field_order' => 999,
                    'is_required' => 0,
                    'default_value' => '',
                    'subcategory_id' => null,
                    'field_value' => (string) $value['field_value'],
                ];
            }
        }
        $stmt->close();
    }

    return array_values($definitions);
}

function calculateFreightProductCosts($products, $containerCost) {
    $totalUnits = 0;
    foreach ($products as $product) {
        $units = max(0, (int) ($product['units_ordered'] ?? 0));
        $totalUnits += $units;
    }

    $containerPerUnit = $totalUnits > 0 ? max(0, (float) $containerCost) / $totalUnits : 0.0;
    $calculated = [];
    foreach ($products as $product) {
        $units = max(0, (int) ($product['units_ordered'] ?? 0));
        $unitCost = max(0, (float) ($product['unit_cost'] ?? 0));
        $productCost = $unitCost * $units;
        $freightCost = max(0, (float) ($product['freight_cost'] ?? 0));
        $otherFees = max(0, (float) ($product['other_fees'] ?? 0));
        $dutyInput = trim((string) ($product['duty_tariff_cost'] ?? '0'));
        if (substr($dutyInput, -1) === '%') {
            $duty = $productCost * max(0, (float) substr($dutyInput, 0, -1)) / 100;
        } else {
            $duty = max(0, (float) $dutyInput);
        }
        $lineCost = $productCost + $freightCost + $duty + $otherFees;
        $basePerUnit = $units > 0 ? $lineCost / $units : 0.0;
        $product['total_product_cost'] = round($productCost, 2);
        $product['duty_tariff_cost'] = round($duty, 2);
        $product['total_landed_cost'] = round($lineCost, 2);
        $product['allocated_container_cost'] = round($containerPerUnit, 2);
        $product['unit_landed_cost'] = round($basePerUnit, 2);
        $product['final_landed_cost_per_unit'] = round($basePerUnit + $containerPerUnit, 2);
        $product['final_landed_cost_total'] = round(($basePerUnit + $containerPerUnit) * $units, 2);
        $calculated[] = $product;
    }

    return $calculated;
}

function validateNonNegativeProductValues($product) {
    $fields = [
        'gross_weight_unit', 'net_weight_unit', 'units_per_carton', 'cartons_per_container',
        'cbm_in_container', 'declared_customs_value', 'units_ordered', 'unit_cost',
        'freight_cost', 'other_fees',
    ];
    foreach ($fields as $field) {
        if (isset($product[$field]) && $product[$field] !== '' && (float) $product[$field] < 0) {
            throw new InvalidArgumentException(str_replace('_', ' ', $field) . ' cannot be negative.');
        }
    }
    $duty = trim((string) ($product['duty_tariff_cost'] ?? ''));
    if ($duty !== '' && (float) rtrim($duty, "% \t\n\r\0\x0B") < 0) {
        throw new InvalidArgumentException('Duty/tariff cost cannot be negative.');
    }
}

function recalculateFreightProductCostsInDatabase($conn, $freightId) {
    $freight = $conn->prepare('SELECT total_container_cost FROM shipping_freight WHERE id = ?');
    $freight->bind_param('i', $freightId);
    $freight->execute();
    $containerCost = (float) ($freight->get_result()->fetch_assoc()['total_container_cost'] ?? 0);
    $freight->close();

    $stmt = $conn->prepare("
        SELECT id, units_ordered, unit_cost, freight_cost, duty_tariff_cost, other_fees
        FROM shipping_freight_products WHERE freight_id = ? ORDER BY id
    ");
    $stmt->bind_param('i', $freightId);
    $stmt->execute();
    $products = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $calculated = calculateFreightProductCosts($products, $containerCost);

    $update = $conn->prepare("
        UPDATE shipping_freight_products
        SET total_product_cost = ?, total_landed_cost = ?, allocated_container_cost = ?,
            unit_landed_cost = ?, final_landed_cost_per_unit = ?, final_landed_cost_total = ?,
            allocation_method = 'per_unit', last_allocation_date = NOW()
        WHERE id = ? AND freight_id = ?
    ");
    foreach ($calculated as $product) {
        $update->bind_param(
            'ddddddii',
            $product['total_product_cost'],
            $product['total_landed_cost'],
            $product['allocated_container_cost'],
            $product['unit_landed_cost'],
            $product['final_landed_cost_per_unit'],
            $product['final_landed_cost_total'],
            $product['id'],
            $freightId
        );
        if (!$update->execute()) {
            throw new RuntimeException($update->error);
        }
    }
    $update->close();
}
