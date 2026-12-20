<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/woo_taxonomy.php';

function checkWooRepair($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}

$source = $conn->query('SELECT DATABASE()')->fetch_row()[0];
$database = 'dims_repair_test_' . bin2hex(random_bytes(6));
$categories = dimsFetchWooTaxonomy('products/categories?hide_empty=false');
$products = dimsFetchWooTaxonomy('products?status=any');
$conn->query('CREATE DATABASE `' . $database . '`');
try {
    foreach (['categories','subcategories','stock','shipping_freight_products','category_custom_fields','woo_category_taxonomy_map','woo_product_taxonomy_map','product_custom_field_values','shipping_freight_product_spec_values'] as $table) {
        $conn->query('CREATE TABLE `' . $database . '`.`' . $table . '` LIKE `' . $source . '`.`' . $table . '`');
        $columns = [];
        foreach ($conn->query('SHOW COLUMNS FROM `' . $source . '`.`' . $table . '`') as $column) {
            if (!str_contains($column['Extra'], 'GENERATED') || str_contains($column['Extra'], 'DEFAULT_GENERATED')) $columns[] = '`' . $column['Field'] . '`';
        }
        $fields = implode(',', $columns);
        $conn->query('INSERT INTO `' . $database . '`.`' . $table . '` (' . $fields . ') SELECT ' . $fields . ' FROM `' . $source . '`.`' . $table . '`');
    }
    $conn->select_db($database);
    if ($conn->query("SHOW COLUMNS FROM categories LIKE 'parent_id'")->num_rows === 0) {
        $conn->multi_query(file_get_contents(__DIR__ . '/../migrations/20261111_recursive_category_tree.sql'));
        do { if ($result = $conn->store_result()) $result->free(); } while ($conn->more_results() && $conn->next_result());
    }
    $before = (int) $conn->query('SELECT COUNT(*) FROM categories')->fetch_row()[0];
    $preview = dimsPlanWooTaxonomy($conn, $categories);
    checkWooRepair((int) $conn->query('SELECT COUNT(*) FROM categories')->fetch_row()[0] === $before, 'Preview must not write.');
    $applied = dimsApplyWooTaxonomy($conn, $categories);
    checkWooRepair(dimsPlanWooTaxonomy($conn, $categories)['actions'] === [], 'Repeat sync must be idempotent.');
    $assignments = dimsReassignWooTaxonomy($conn, $products, true);
    checkWooRepair(!$assignments['unresolved_product_ids'], 'Existing Woo products must resolve.');
    checkWooRepair(!dimsReassignWooTaxonomy($conn, $products)['changes'], 'Repeat reassignment must be idempotent.');
    $changed = $categories;
    $changed[0]['name'] .= ' renamed';
    dimsApplyWooTaxonomy($conn, $changed);
    checkWooRepair(!dimsPlanWooTaxonomy($conn, $changed)['actions'], 'Rename must converge.');
    dimsApplyWooTaxonomy($conn, $categories);
    $removed = array_values(array_filter($categories, static fn($node) => (int) $node['id'] !== 23));
    dimsApplyWooTaxonomy($conn, $removed);
    checkWooRepair(in_array('reactivate', array_column(dimsPlanWooTaxonomy($conn, $categories)['actions'], 'action')), 'Removed nodes must reactivate on return.');
    dimsApplyWooTaxonomy($conn, $categories);
    $localCount = (int) $conn->query('SELECT COUNT(*) FROM categories WHERE is_woo_managed=0')->fetch_row()[0];
    checkWooRepair($localCount > 0, 'Local categories must be preserved.');
    echo json_encode(['preview_actions'=>$preview['actions'],'assignments'=>$assignments,'woo_node_count'=>count($categories),'local_nodes_preserved'=>$localCount], JSON_PRETTY_PRINT), "\nRepair rehearsal passed.\n";
} finally {
    $conn->select_db($source);
    $conn->query('DROP DATABASE `' . $database . '`');
}
