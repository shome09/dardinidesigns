<?php

function dimsCategoryTreeRows($conn, $activeOnly = true) {
    $where = $activeOnly ? 'WHERE is_active = 1' : '';
    $result = $conn->query("SELECT * FROM categories {$where} ORDER BY display_order,name,id");
    return $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
}

function dimsCategoryRequestId($conn, $input) {
    $id = (int) ($input['category_id'] ?? 0);
    $legacyId = (int) ($input['subcategory_id'] ?? 0);
    if ($legacyId > 0) {
        $stmt = $conn->prepare('SELECT category_id FROM legacy_subcategory_category_map WHERE subcategory_id=?');
        $stmt->bind_param('i', $legacyId);
        $stmt->execute();
        $id = (int) ($stmt->get_result()->fetch_assoc()['category_id'] ?? 0);
        $stmt->close();
    }
    if ($id <= 0) return null;
    $stmt = $conn->prepare('SELECT id FROM categories WHERE id=? AND is_active=1');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) throw new InvalidArgumentException('Select an active category.');
    return $id;
}

function dimsValidateWooCategoryTree($rows) {
    $parents = [];
    foreach ($rows as $row) {
        $id = (int) ($row['id'] ?? 0);
        if ($id <= 0 || isset($parents[$id]) || trim((string) ($row['name'] ?? '')) === '') throw new InvalidArgumentException('Invalid WooCommerce category snapshot.');
        $parents[$id] = (int) ($row['parent'] ?? 0);
    }
    foreach (array_keys($parents) as $id) {
        $seen = [];
        while ($id !== 0) {
            if (isset($seen[$id])) throw new InvalidArgumentException('WooCommerce category snapshot contains a cycle.');
            if (!array_key_exists($id, $parents)) throw new InvalidArgumentException('WooCommerce category snapshot is missing a parent. Retry the sync.');
            $seen[$id] = true;
            $id = $parents[$id];
        }
    }
}

function dimsCategoryTreeOptions($rows, $parentId = null, $depth = 0, &$seen = []) {
    $options = [];
    foreach ($rows as $row) {
        $rowParentId = $row['parent_id'] === null ? null : (int) $row['parent_id'];
        if ($rowParentId !== $parentId || isset($seen[$row['id']])) continue;
        $seen[$row['id']] = true;
        $row['depth'] = $depth;
        $options[] = $row;
        $options = array_merge($options, dimsCategoryTreeOptions($rows, (int) $row['id'], $depth + 1, $seen));
    }
    return $options;
}

function dimsCategoryAncestors($conn, $categoryId, $includeSelf = true) {
    $stmt = $conn->prepare("
        WITH RECURSIVE ancestors AS (
            SELECT id,parent_id,name,0 depth FROM categories WHERE id=?
            UNION ALL
            SELECT c.id,c.parent_id,c.name,a.depth+1
            FROM categories c JOIN ancestors a ON a.parent_id=c.id
        )
        SELECT id,parent_id,name,depth FROM ancestors ORDER BY depth DESC
    ");
    $stmt->bind_param('i', $categoryId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    if (!$includeSelf && $rows) array_pop($rows);
    return $rows;
}

function dimsCategoryBreadcrumb($conn, $categoryId) {
    return implode(' / ', array_column(dimsCategoryAncestors($conn, $categoryId), 'name'));
}

function dimsCategoryDescendantIds($conn, $categoryId) {
    $stmt = $conn->prepare("
        WITH RECURSIVE descendants AS (
            SELECT id FROM categories WHERE id=?
            UNION ALL
            SELECT c.id FROM categories c JOIN descendants d ON c.parent_id=d.id
        )
        SELECT id FROM descendants
    ");
    $stmt->bind_param('i', $categoryId);
    $stmt->execute();
    $ids = array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'id'));
    $stmt->close();
    return $ids;
}

function dimsResolveWooCategory($conn, $wooCategories) {
    $ids = [];
    foreach ((array) $wooCategories as $category) {
        $id = (int) ($category['id'] ?? 0);
        if ($id > 0 && !isset($ids[$id])) $ids[$id] = count($ids);
    }
    if (!$ids) return ['resolved' => false, 'category_id' => null];

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $types = str_repeat('i', count($ids));
    $values = array_keys($ids);
    $stmt = $conn->prepare("SELECT wctm.woocommerce_category_id,wctm.category_id,c.parent_id,c.is_active FROM woo_category_taxonomy_map wctm JOIN categories c ON c.id=wctm.category_id WHERE wctm.woocommerce_category_id IN ({$placeholders})");
    $stmt->bind_param($types, ...$values);
    $stmt->execute();
    $mapped = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        if ((int) $row['is_active'] === 1) $mapped[(int) $row['woocommerce_category_id']] = $row;
    }
    $stmt->close();
    if (!$mapped) return ['resolved' => false, 'category_id' => null];

    $assignedNodeIds = array_map(static fn($row) => (int) $row['category_id'], $mapped);
    foreach (array_keys($ids) as $wooId) {
        if (!isset($mapped[$wooId])) continue;
        $candidateId = (int) $mapped[$wooId]['category_id'];
        $hasAssignedDescendant = false;
        foreach ($assignedNodeIds as $otherId) {
            if ($otherId === $candidateId) continue;
            foreach (dimsCategoryAncestors($conn, $otherId, false) as $ancestor) {
                if ((int) $ancestor['id'] === $candidateId) {
                    $hasAssignedDescendant = true;
                    break 2;
                }
            }
        }
        if (!$hasAssignedDescendant) return ['resolved' => true, 'category_id' => $candidateId];
    }
    return ['resolved' => false, 'category_id' => null];
}

function dimsCategoryFields($conn, $categoryId) {
    $ancestors = dimsCategoryAncestors($conn, $categoryId);
    if (!$ancestors) return [];
    $ids = array_map('intval', array_column($ancestors, 'id'));
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $conn->prepare("SELECT * FROM category_custom_fields WHERE category_id IN ({$placeholders}) AND is_active=1 AND subcategory_id IS NULL ORDER BY field_order,field_label");
    $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
    $stmt->execute();
    $byName = [];
    $fields = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    foreach ($ids as $id) {
        foreach ($fields as $field) {
            if ((int) $field['category_id'] === $id) $byName[$field['field_name']] = $field;
        }
    }
    $stmt->close();
    return array_values($byName);
}
