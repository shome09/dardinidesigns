<?php
require_once dirname(__DIR__) . '/woocommerce_sync.php';

function dimsRequireTaxonomySchema($conn) {
    foreach (['parent_id','parent_scope_id','is_woo_managed'] as $column) {
        $result = $conn->query("SHOW COLUMNS FROM categories LIKE '" . $column . "'");
        if ($result->num_rows === 0) throw new RuntimeException('Run php run_migrations.php --only=20261111_recursive_category_tree.sql before syncing categories.');
    }
}

function dimsFetchWooTaxonomy($resource) {
    $records = [];
    for ($page = 1; ; $page++) {
        $separator = str_contains($resource, '?') ? '&' : '?';
        $batch = dimsWooRequest($resource . $separator . 'per_page=100&page=' . $page, 'GET');
        if (!array_is_list($batch)) throw new RuntimeException('Invalid WooCommerce collection response.');
        $records = array_merge($records, $batch);
        if (count($batch) < 100) return $records;
    }
}

function dimsPlanWooTaxonomy($conn, $categories) {
    dimsRequireTaxonomySchema($conn);
    dimsValidateWooCategoryTree($categories);
    if (!$categories) throw new RuntimeException('WooCommerce returned no categories. Existing categories were preserved.');
    $mapped = [];
    foreach ($conn->query('SELECT m.woocommerce_category_id,m.category_id,c.parent_id,c.name,c.description,c.is_active FROM woo_category_taxonomy_map m JOIN categories c ON c.id=m.category_id') as $row) $mapped[(int) $row['woocommerce_category_id']] = $row;
    $pending = [];
    foreach ($categories as $category) $pending[(int) $category['id']] = $category;
    $nodes = [];
    $actions = [];
    while ($pending) {
        foreach ($pending as $wooId => $category) {
            $wooParent = (int) ($category['parent'] ?? 0);
            if ($wooParent && !isset($nodes[$wooParent])) continue;
            $existing = $mapped[$wooId] ?? null;
            $parentId = $wooParent ? $nodes[$wooParent]['category_id'] : null;
            $node = ['woo_id'=>$wooId,'woo_parent_id'=>$wooParent,'category_id'=>$existing ? (int) $existing['category_id'] : -$wooId,'parent_id'=>$parentId,'name'=>(string) $category['name'],'description'=>(string) ($category['description'] ?? '')];
            $nodes[$wooId] = $node;
            if (!$existing) {
                $actions[] = ['action'=>'create'] + $node;
            } else {
                if ($existing['name'] !== $node['name']) $actions[] = ['action'=>'rename'] + $node;
                if (($existing['parent_id'] === null ? null : (int) $existing['parent_id']) !== $parentId) $actions[] = ['action'=>'move'] + $node;
                if (!(int) $existing['is_active']) $actions[] = ['action'=>'reactivate'] + $node;
            }
            unset($pending[$wooId]);
        }
    }
    foreach ($mapped as $wooId => $row) {
        if (!isset($nodes[$wooId]) && (int) $row['is_active']) $actions[] = ['action'=>'deactivate','woo_id'=>$wooId,'category_id'=>(int) $row['category_id'],'name'=>$row['name']];
    }
    return ['nodes'=>$nodes,'actions'=>$actions];
}

function dimsApplyWooTaxonomy($conn, $categories) {
    $lock = $conn->query("SELECT GET_LOCK('dims_woo_taxonomy',5) acquired")->fetch_assoc();
    if (!(int) $lock['acquired']) throw new RuntimeException('Another category sync is running. Please retry.');
    try {
        $conn->begin_transaction();
        $plan = dimsPlanWooTaxonomy($conn, $categories);
        $ids = [];
        // Remove the sibling-name constraint during moves by using unique temporary names.
        foreach ($plan['nodes'] as $node) {
            if ($node['category_id'] < 0) continue;
            $temporaryName = '__dims_sync_' . bin2hex(random_bytes(16));
            $stmt = $conn->prepare('UPDATE categories SET name=? WHERE id=?');
            $stmt->bind_param('si', $temporaryName, $node['category_id']);
            $stmt->execute();
            $stmt->close();
        }
        foreach ($plan['nodes'] as $wooId => $node) {
            $parentId = $node['woo_parent_id'] ? $ids[$node['woo_parent_id']] : null;
            if ($node['category_id'] > 0) {
                $categoryId = $node['category_id'];
                $stmt = $conn->prepare('UPDATE categories SET name=?,parent_id=?,description=?,is_active=1,is_woo_managed=1 WHERE id=?');
                $stmt->bind_param('sisi', $node['name'], $parentId, $node['description'], $categoryId);
            } else {
                $stmt = $conn->prepare('INSERT INTO categories(name,parent_id,description,is_active,is_woo_managed,wholesale_margin_percent,builder_markup_percent,designer_markup_percent,homeowner_markup_percent) VALUES(?,?,?,1,1,NULL,NULL,NULL,NULL)');
                $stmt->bind_param('sis', $node['name'], $parentId, $node['description']);
            }
            $stmt->execute();
            if ($node['category_id'] < 0) $categoryId = (int) $conn->insert_id;
            $stmt->close();
            $ids[$wooId] = $categoryId;
            $stmt = $conn->prepare('INSERT INTO woo_category_taxonomy_map(woocommerce_category_id,category_id,is_woo_managed,last_woo_name) VALUES(?,?,1,?) ON DUPLICATE KEY UPDATE is_woo_managed=1,last_woo_name=VALUES(last_woo_name)');
            $stmt->bind_param('iis', $wooId, $categoryId, $node['name']);
            $stmt->execute();
            $stmt->close();
        }
        foreach ($plan['actions'] as $action) {
            if ($action['action'] !== 'deactivate') continue;
            $stmt = $conn->prepare('UPDATE categories SET is_active=0 WHERE id=?');
            $stmt->bind_param('i', $action['category_id']);
            $stmt->execute();
            $stmt->close();
        }
        $verification = dimsPlanWooTaxonomy($conn, $categories);
        if ($verification['actions']) throw new RuntimeException('Category verification failed. The hierarchy changes were rolled back.');
        $conn->commit();
        return $plan;
    } catch (Throwable $error) {
        $conn->rollback();
        throw $error;
    } finally {
        $conn->query("SELECT RELEASE_LOCK('dims_woo_taxonomy')");
    }
}

function dimsReassignWooTaxonomy($conn, $products, $apply = false) {
    $changes = [];
    $unresolved = [];
    $conn->begin_transaction();
    try {
        if ($apply) $conn->query('SET @dims_woo_sync_suppress=1');
        foreach ($products as $product) {
            $wooId = (int) ($product['id'] ?? 0);
            $stock = $conn->prepare('SELECT id,category_id FROM stock WHERE woocommerce_product_id=?');
            $stock->bind_param('i', $wooId);
            $stock->execute();
            $linked = $stock->get_result()->fetch_assoc();
            $stock->close();
            if (!$linked) continue;
            $resolved = dimsResolveWooCategory($conn, $product['categories'] ?? []);
            if (!$resolved['resolved']) { $unresolved[] = $wooId; continue; }
            $id = (int) $resolved['category_id'];
            if ((int) $linked['category_id'] !== $id) $changes[] = ['stock_id'=>(int) $linked['id'],'woo_id'=>$wooId,'from'=>$linked['category_id'],'to'=>$id];
            if (!$apply) continue;
            if ((int) $linked['category_id'] !== $id) dimsPreserveCategoryValues($conn, (int) $linked['id'], $id);
            $path = dimsCategoryBreadcrumb($conn, $id);
            $stmt = $conn->prepare('UPDATE stock SET category_id=?,subcategory_id=NULL,category=? WHERE id=?');
            $stmt->bind_param('isi', $id, $path, $linked['id']);
            $stmt->execute();
            $stmt->close();
            $stmt = $conn->prepare('UPDATE shipping_freight_products SET category_id=?,subcategory_id=NULL WHERE stock_id=?');
            $stmt->bind_param('ii', $id, $linked['id']);
            $stmt->execute();
            $stmt->close();
        }
        $conn->commit();
    } catch (Throwable $error) {
        $conn->rollback();
        throw $error;
    } finally {
        if ($apply) $conn->query('SET @dims_woo_sync_suppress=0');
    }
    return ['changes'=>$changes,'unresolved_product_ids'=>$unresolved];
}

function dimsPreserveCategoryValues($conn, $stockId, $categoryId) {
    $fields = $conn->prepare('SELECT DISTINCT f.* FROM category_custom_fields f JOIN product_custom_field_values v ON v.category_custom_field_id=f.id WHERE v.product_id=? UNION SELECT DISTINCT f.* FROM category_custom_fields f JOIN shipping_freight_product_spec_values v ON v.category_custom_field_id=f.id JOIN shipping_freight_products p ON p.id=v.freight_product_id WHERE p.stock_id=?');
    $fields->bind_param('ii', $stockId, $stockId);
    $fields->execute();
    $rows = $fields->get_result()->fetch_all(MYSQLI_ASSOC);
    $fields->close();
    foreach ($rows as $field) {
        $definitions = [];
        foreach (dimsCategoryFields($conn, $categoryId) as $definition) $definitions[$definition['field_name']] = (int) $definition['id'];
        $fieldId = $definitions[$field['field_name']] ?? null;
        if (!$fieldId) {
            $stmt = $conn->prepare('INSERT INTO category_custom_fields(category_id,subcategory_id,field_name,field_label,field_type,field_options,default_value,field_order,is_required,is_active) VALUES(?,NULL,?,?,?,?,?,?,?,1)');
            $stmt->bind_param('isssssii', $categoryId, $field['field_name'], $field['field_label'], $field['field_type'], $field['field_options'], $field['default_value'], $field['field_order'], $field['is_required']);
            $stmt->execute();
            $fieldId = (int) $conn->insert_id;
            $stmt->close();
        }
        if ($fieldId === (int) $field['id']) continue;
        $stmt = $conn->prepare('INSERT INTO product_custom_field_values(product_id,category_custom_field_id,field_value) SELECT product_id,?,field_value FROM product_custom_field_values WHERE product_id=? AND category_custom_field_id=? ON DUPLICATE KEY UPDATE field_value=VALUES(field_value)');
        $stmt->bind_param('iii', $fieldId, $stockId, $field['id']);
        $stmt->execute();
        $stmt->close();
        $stmt = $conn->prepare('UPDATE shipping_freight_product_spec_values v JOIN shipping_freight_products p ON p.id=v.freight_product_id SET v.category_custom_field_id=? WHERE p.stock_id=? AND v.category_custom_field_id=?');
        $stmt->bind_param('iii', $fieldId, $stockId, $field['id']);
        $stmt->execute();
        $stmt->close();
    }
}
