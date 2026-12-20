<?php
header('Content-Type: application/json');
require_once '../config.php';
require_once '../auth.php';
require_once '../freight_product_helpers.php';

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
$freightId = (int) ($input['freight_id'] ?? 0);
$products = $input['products'] ?? [];
if ($freightId <= 0 || !$products || !is_array($products)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Freight and at least one product are required.']);
    exit;
}

$check = $conn->prepare('SELECT id FROM shipping_freight WHERE id = ?');
$check->bind_param('i', $freightId);
$check->execute();
if ($check->get_result()->num_rows === 0) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Freight not found.']);
    exit;
}
$check->close();

$fieldTypes = [
    'stone_name' => 's', 'product_name' => 's', 'category_id' => 'i', 'subcategory_id' => 'i',
    'material_components' => 's', 'color_finish' => 's', 'tariff_hs_code' => 's',
    'gross_weight_unit' => 'd', 'net_weight_unit' => 'd', 'units_per_carton' => 'i',
    'cartons_per_container' => 'i', 'box_dimensions' => 's', 'cbm_in_container' => 'd',
    'declared_customs_value' => 'd', 'incoterm' => 's', 'units_ordered' => 'i',
    'unit_cost' => 'd', 'freight_cost' => 'd', 'duty_tariff_cost' => 'd', 'other_fees' => 'd',
    'paid_to_vendor' => 's', 'paid_by_whom' => 's', 'owed_to' => 's', 'reimbursed' => 's',
    'reimbursement_date' => 's', 'invoice_number' => 's', 'invoice_link' => 's',
    'final_payment_status' => 's', 'proforma_invoice_link' => 's', 'stock_id' => 'i',
];

try {
    $conn->begin_transaction();
    $savedIds = [];

    foreach ($products as $clientIndex => $product) {
        validateNonNegativeProductValues($product);
        $stoneName = preg_replace('/\s+/u', ' ', trim((string) ($product['stone_name'] ?? $product['product_name'] ?? '')));
        [$rootCategoryId, $categoryId] = resolveFreightProductCategory($conn, $product);
        $subcategoryId = null;
        if ($stoneName === '' || $rootCategoryId <= 0 || $categoryId <= 0) {
            throw new InvalidArgumentException('Stone Name and category path are required.');
        }

        $classification = $conn->prepare("
            WITH RECURSIVE ancestors AS (
                SELECT id,parent_id,name,is_active FROM categories WHERE id=?
                UNION ALL SELECT c.id,c.parent_id,c.name,c.is_active FROM categories c JOIN ancestors a ON a.parent_id=c.id
            )
            SELECT name,(SELECT id FROM ancestors WHERE parent_id IS NULL LIMIT 1) root_id
            FROM ancestors WHERE id=? AND is_active=1
        ");
        $classification->bind_param('ii', $categoryId, $categoryId);
        $classification->execute();
        $classificationRow = $classification->get_result()->fetch_assoc();
        $classification->close();
        if (!$classificationRow || (int) $classificationRow['root_id'] !== $rootCategoryId) {
            throw new InvalidArgumentException('Stone Name must match the selected category path.');
        }


        $dbProductId = (int) ($product['id'] ?? 0);
        $existingProduct = null;
        if ($dbProductId > 0) {
            $exists = $conn->prepare('SELECT id, inserted_to_stock, stock_id FROM shipping_freight_products WHERE id = ? AND freight_id = ? FOR UPDATE');
            $exists->bind_param('ii', $dbProductId, $freightId);
            $exists->execute();
            $existingProduct = $exists->get_result()->fetch_assoc();
            $exists->close();
            if (!$existingProduct) throw new InvalidArgumentException('Product does not belong to this freight.');
            if ((int) $existingProduct['inserted_to_stock'] === 1 && empty($product['inventory_edit_confirmed'])) {
                throw new InvalidArgumentException('This product is locked because it is already in inventory. Confirm Edit Product before saving changes.');
            }
        }

        $definitionList = getFreightProductSpecifications($conn, $categoryId, $subcategoryId);
        $definitions = [];
        foreach ($definitionList as $definition) $definitions[$definition['field_name']] = $definition;
        $legacyDefinitions = [];
        if ($dbProductId > 0) {
            $legacyStmt = $conn->prepare('SELECT field_name, field_label FROM shipping_freight_product_spec_values WHERE freight_product_id = ? AND category_custom_field_id IS NULL');
            $legacyStmt->bind_param('i', $dbProductId);
            $legacyStmt->execute();
            foreach ($legacyStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $legacyDefinition) {
                $legacyDefinitions[$legacyDefinition['field_name']] = $legacyDefinition;
            }
            $legacyStmt->close();
        }

        $incomingSpecifications = is_array($product['specifications'] ?? null) ? $product['specifications'] : [];
        $incomingByName = [];
        foreach ($incomingSpecifications as $incomingSpecification) {
            $incomingByName[trim((string) ($incomingSpecification['field_name'] ?? ''))] = $incomingSpecification;
        }
        $specifications = [];
        foreach ($definitions as $fieldName => $definition) {
            $incoming = $incomingByName[$fieldName] ?? [];
            $fieldValue = (string) ($incoming['field_value'] ?? $definition['default_value'] ?? '');
            if (!empty($definition['is_required']) && trim($fieldValue) === '') {
                throw new InvalidArgumentException($definition['field_label'] . ' is required.');
            }
            if ($definition['field_type'] === 'number' && $fieldValue !== '' && (float) $fieldValue < 0) {
                throw new InvalidArgumentException($definition['field_label'] . ' cannot be negative.');
            }
            $specifications[] = [
                'category_custom_field_id' => (int) $definition['id'],
                'field_name' => $fieldName,
                'field_label' => $definition['field_label'],
                'field_type' => $definition['field_type'],
                'field_value' => $fieldValue,
            ];
            unset($incomingByName[$fieldName]);
        }
        foreach ($incomingByName as $fieldName => $incoming) {
            if ($fieldName === '' || !isset($legacyDefinitions[$fieldName])) {
                throw new InvalidArgumentException('Unknown specification: ' . ($fieldName ?: '(unnamed)'));
            }
            $specifications[] = [
                'category_custom_field_id' => null,
                'field_name' => $fieldName,
                'field_label' => $legacyDefinitions[$fieldName]['field_label'],
                'field_type' => 'text',
                'field_value' => (string) ($incoming['field_value'] ?? ''),
            ];
        }
        $legacy = [];
        foreach ($specifications as $specification) {
            $fieldName = (string) ($specification['field_name'] ?? '');
            $fieldValue = (string) ($specification['field_value'] ?? '');
            $legacy[$fieldName] = $fieldValue;
            if (($specification['field_type'] ?? '') === 'number' && (float) $fieldValue < 0) {
                throw new InvalidArgumentException('Specification values cannot be negative.');
            }
        }

        $dutyInput = trim((string) ($product['duty_tariff_cost'] ?? '0'));
        $productCost = max(0, (float) ($product['unit_cost'] ?? 0)) * max(0, (int) ($product['units_ordered'] ?? 0));
        $duty = substr($dutyInput, -1) === '%'
            ? $productCost * max(0, (float) substr($dutyInput, 0, -1)) / 100
            : max(0, (float) $dutyInput);

        $values = [
            'stone_name' => $stoneName, 'product_name' => $stoneName,
            'category_id' => $categoryId, 'subcategory_id' => $subcategoryId,
            'material_components' => $legacy['material'] ?? '',
            'color_finish' => $legacy['color_finish'] ?? '',
            'tariff_hs_code' => $legacy['tariff_hs_code'] ?? '',
            'gross_weight_unit' => (float) ($legacy['gross_weight'] ?? 0),
            'net_weight_unit' => (float) ($legacy['net_weight'] ?? 0),
            'units_per_carton' => (int) ($legacy['units_per_carton'] ?? 0),
            'cartons_per_container' => (int) ($legacy['cartons_per_container'] ?? 0),
            'box_dimensions' => $legacy['box_dimensions'] ?? '',
            'cbm_in_container' => (float) ($legacy['cbm_in_container'] ?? 0),
            'declared_customs_value' => (float) ($product['declared_customs_value'] ?? 0),
            'incoterm' => (string) ($product['incoterm'] ?? ''),
            'units_ordered' => (int) ($product['units_ordered'] ?? 0),
            'unit_cost' => (float) ($product['unit_cost'] ?? 0),
            'freight_cost' => (float) ($product['freight_cost'] ?? 0),
            'duty_tariff_cost' => round($duty, 2),
            'other_fees' => (float) ($product['other_fees'] ?? 0),
            'paid_to_vendor' => (string) ($product['paid_to_vendor'] ?? ''),
            'paid_by_whom' => (string) ($product['paid_by_whom'] ?? ''),
            'owed_to' => (string) ($product['owed_to'] ?? ''),
            'reimbursed' => (string) ($product['reimbursed'] ?? ''),
            'reimbursement_date' => !empty($product['reimbursement_date']) ? $product['reimbursement_date'] : null,
            'invoice_number' => (string) ($product['invoice_number'] ?? ''),
            'invoice_link' => (string) ($product['invoice_link'] ?? ''),
            'final_payment_status' => (string) ($product['final_payment_status'] ?? ''),
            'proforma_invoice_link' => (string) ($product['proforma_invoice_link'] ?? ''),
            'stock_id' => !empty($product['stock_id']) ? (int) $product['stock_id'] : null,
        ];
        if ($existingProduct && (int) $existingProduct['inserted_to_stock'] === 1) {
            $values['stock_id'] = $existingProduct['stock_id'] ? (int) $existingProduct['stock_id'] : null;
        }

        if ($values['stock_id']) {
            $stockCheck = $conn->prepare('SELECT id FROM stock WHERE id = ?');
            $stockCheck->bind_param('i', $values['stock_id']);
            $stockCheck->execute();
            if ($stockCheck->get_result()->num_rows === 0) throw new InvalidArgumentException('Linked inventory product no longer exists.');
            $stockCheck->close();
        }

        $fields = array_keys($fieldTypes);
        $types = implode('', array_values($fieldTypes));
        $params = array_values($values);
        if ($dbProductId > 0) {
            $sql = 'UPDATE shipping_freight_products SET ' . implode(', ', array_map(static fn($field) => "`{$field}` = ?", $fields)) . ', updated_at = NOW() WHERE id = ? AND freight_id = ?';
            $params[] = $dbProductId;
            $params[] = $freightId;
            $types .= 'ii';
        } else {
            $sql = 'INSERT INTO shipping_freight_products (freight_id, ' . implode(', ', array_map(static fn($field) => "`{$field}`", $fields)) . ', created_at, updated_at) VALUES (?, ' . implode(', ', array_fill(0, count($fields), '?')) . ', NOW(), NOW())';
            array_unshift($params, $freightId);
            $types = 'i' . $types;
        }
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        if (!$stmt->execute()) throw new RuntimeException($stmt->error);
        if ($dbProductId === 0) $dbProductId = (int) $conn->insert_id;
        $stmt->close();

        $deleteSpecs = $conn->prepare('DELETE FROM shipping_freight_product_spec_values WHERE freight_product_id = ?');
        $deleteSpecs->bind_param('i', $dbProductId);
        $deleteSpecs->execute();
        $deleteSpecs->close();
        $insertSpec = $conn->prepare("INSERT INTO shipping_freight_product_spec_values (freight_product_id, category_custom_field_id, field_name, field_label, field_value) VALUES (?, ?, ?, ?, ?)");
        foreach ($specifications as $specification) {
            $definitionId = !empty($specification['category_custom_field_id']) ? (int) $specification['category_custom_field_id'] : null;
            $fieldName = trim((string) ($specification['field_name'] ?? ''));
            $fieldLabel = trim((string) ($specification['field_label'] ?? $fieldName));
            $fieldValue = (string) ($specification['field_value'] ?? '');
            if ($fieldName === '') continue;
            $insertSpec->bind_param('iisss', $dbProductId, $definitionId, $fieldName, $fieldLabel, $fieldValue);
            if (!$insertSpec->execute()) throw new RuntimeException($insertSpec->error);
        }
        $insertSpec->close();
        $savedIds[(string) $clientIndex] = $dbProductId;
    }

    recalculateFreightProductCostsInDatabase($conn, $freightId);

    foreach ($savedIds as $savedId) {
        $linked = $conn->prepare("SELECT sfp.*,sf.container_number,sf.country_port_origin FROM shipping_freight_products sfp JOIN shipping_freight sf ON sf.id=sfp.freight_id WHERE sfp.id=? AND sfp.inserted_to_stock=1 AND sfp.stock_id IS NOT NULL");
        $linked->bind_param('i', $savedId);
        $linked->execute();
        $linkedProduct = $linked->get_result()->fetch_assoc();
        $linked->close();
        if (!$linkedProduct) continue;

        $linkedSpecsStmt = $conn->prepare('SELECT category_custom_field_id,field_name,field_value FROM shipping_freight_product_spec_values WHERE freight_product_id=?');
        $linkedSpecsStmt->bind_param('i', $savedId);
        $linkedSpecsStmt->execute();
        $linkedSpecs = [];
        $linkedSpecRows = $linkedSpecsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        foreach ($linkedSpecRows as $linkedSpec) $linkedSpecs[$linkedSpec['field_name']] = $linkedSpec['field_value'];
        $linkedSpecsStmt->close();
        $colors = preg_split('/[\/,]/', (string) ($linkedSpecs['color_finish'] ?? ''), 2);
        $primaryColor = trim($colors[0] ?? '');
        $secondaryColor = trim($colors[1] ?? '');
        $stockId = (int) $linkedProduct['stock_id'];
        $stoneName = (string) $linkedProduct['stone_name'];
        $landedCost = max(0, (float) $linkedProduct['final_landed_cost_per_unit']);
        $description = (string) ($linkedSpecs['material'] ?? '');
        $finish = (string) ($linkedSpecs['finish'] ?? '');
        $thickness = (string) ($linkedSpecs['thickness'] ?? '');
        $slabArea = (string) ($linkedSpecs['size'] ?? '');
        $container = (string) $linkedProduct['container_number'];
        $origin = (string) $linkedProduct['country_port_origin'];
        $categoryId = (int) $linkedProduct['category_id'];
        $subcategoryId = null;

        $conn->query('SET @dims_woo_sync_suppress=1');
        try {
            $stockUpdate = $conn->prepare('UPDATE stock SET product_name=?,stone_name=?,landed_cost=?,container=?,primary_color=?,secondary_color=?,description=?,origin=?,category_id=?,subcategory_id=?,finish=?,thickness=?,slab_area=?,updated_at=NOW() WHERE id=?');
            $stockUpdate->bind_param('ssdsssssiisssi', $stoneName, $stoneName, $landedCost, $container, $primaryColor, $secondaryColor, $description, $origin, $categoryId, $subcategoryId, $finish, $thickness, $slabArea, $stockId);
            if (!$stockUpdate->execute()) throw new RuntimeException($stockUpdate->error);
            $stockUpdate->close();
        } finally {
            $conn->query('SET @dims_woo_sync_suppress=0');
        }

        $deleteStockSpecs = $conn->prepare('DELETE FROM product_custom_field_values WHERE product_id=?');
        $deleteStockSpecs->bind_param('i', $stockId);
        $deleteStockSpecs->execute();
        $deleteStockSpecs->close();
        $insertStockSpec = $conn->prepare('INSERT INTO product_custom_field_values(product_id,category_custom_field_id,field_value) VALUES(?,?,?)');
        foreach ($linkedSpecRows as $linkedSpec) {
            if (empty($linkedSpec['category_custom_field_id'])) continue;
            $definitionId = (int) $linkedSpec['category_custom_field_id'];
            $fieldValue = (string) $linkedSpec['field_value'];
            $insertStockSpec->bind_param('iis', $stockId, $definitionId, $fieldValue);
            if (!$insertStockSpec->execute()) throw new RuntimeException($insertStockSpec->error);
        }
        $insertStockSpec->close();
    }

    $savedProducts = [];
    foreach ($savedIds as $clientIndex => $savedId) {
        $stmt = $conn->prepare("SELECT sfp.*, s.sku AS stock_sku, s.woocommerce_product_id FROM shipping_freight_products sfp LEFT JOIN stock s ON s.id = sfp.stock_id WHERE sfp.id = ? AND sfp.freight_id = ?");
        $stmt->bind_param('ii', $savedId, $freightId);
        $stmt->execute();
        $saved = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $saved['client_index'] = $clientIndex;
        $saved['specifications'] = getFreightProductSpecifications($conn, (int) $saved['category_id'], (int) $saved['subcategory_id'], $savedId, (int) ($saved['stock_id'] ?? 0));
        $path = dimsCategoryAncestors($conn, (int) $saved['category_id']);
        $saved['subcategory_id'] = (int) $saved['category_id'];
        $saved['category_id'] = (int) ($path[0]['id'] ?? $saved['category_id']);
        $savedProducts[] = $saved;
    }
    $conn->commit();
    echo json_encode(['success' => true, 'data' => ['products' => $savedProducts]]);
} catch (Throwable $e) {
    $conn->rollback();
    http_response_code($e instanceof InvalidArgumentException ? 400 : 500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
