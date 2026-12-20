<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/category_tree.php';
require_once __DIR__ . '/../pricing_helpers.php';

function checkCategoryDatabase($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}

$sourceDatabase = $conn->query('SELECT DATABASE()')->fetch_row()[0];
$testDatabase = 'dims_taxonomy_test_' . bin2hex(random_bytes(6));
$conn->query('CREATE DATABASE `' . $testDatabase . '`');
try {
    foreach (['subcategories','stock','shipping_freight_products','category_custom_fields','woo_category_taxonomy_map','woo_product_taxonomy_map'] as $table) {
        $conn->query('CREATE TABLE `' . $testDatabase . '`.`' . $table . '` LIKE `' . $sourceDatabase . '`.`' . $table . '`');
    }
    $conn->select_db($testDatabase);
    $conn->query("CREATE TABLE categories(id INT AUTO_INCREMENT PRIMARY KEY,name VARCHAR(255) NOT NULL,description TEXT,display_order INT DEFAULT 0,is_active TINYINT DEFAULT 1,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,wholesale_margin_percent DECIMAL(5,2) DEFAULT 150,builder_markup_percent DECIMAL(5,2) DEFAULT 50,designer_markup_percent DECIMAL(5,2) DEFAULT 80,homeowner_markup_percent DECIMAL(5,2) DEFAULT 250,UNIQUE KEY name(name)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $conn->query("INSERT INTO categories(id,name,wholesale_margin_percent) VALUES(1,'Root',60),(2,'Other',80)");
    $conn->query("INSERT INTO subcategories(id,category_id,name) VALUES(7,1,'Child')");
    $conn->query("INSERT INTO stock(id,sku,product_name,category_id,subcategory_id) VALUES(1,'TEST','Product',1,7)");
    $conn->query("INSERT INTO shipping_freight_products(id,freight_id,product_name,category_id,subcategory_id) VALUES(1,1,'Product',1,7)");
    $conn->query("INSERT INTO category_custom_fields(category_id,subcategory_id,field_name,field_label) VALUES(1,7,'finish','Child finish'),(1,NULL,'finish','Root finish')");
    $conn->query("INSERT INTO woo_category_taxonomy_map(woocommerce_category_id,category_id,is_woo_managed,last_woo_name) VALUES(10,1,1,'Root'),(20,2,1,'Other')");
    $conn->multi_query(file_get_contents(__DIR__ . '/../migrations/20261111_recursive_category_tree.sql'));
    do {
        if ($result = $conn->store_result()) $result->free();
    } while ($conn->more_results() && $conn->next_result());
    $childId = (int) $conn->query('SELECT category_id FROM legacy_subcategory_category_map WHERE subcategory_id=7')->fetch_row()[0];
    checkCategoryDatabase((int) $conn->query('SELECT category_id FROM stock WHERE id=1')->fetch_row()[0] === $childId, 'Stock migration lost the child assignment.');
    checkCategoryDatabase((int) $conn->query('SELECT category_id FROM shipping_freight_products WHERE id=1')->fetch_row()[0] === $childId, 'Freight migration lost the child assignment.');
    checkCategoryDatabase(dimsCategoryFields($conn, $childId)[0]['field_label'] === 'Child finish', 'Child field should override ancestor field.');
    checkCategoryDatabase((float) getCategoryPricingAssumptions($conn, $childId)['wholesale_margin_percent'] === 60.0, 'Child pricing should inherit root margin.');
    $conn->query("INSERT INTO categories(parent_id,name) VALUES($childId,'Grandchild')");
    $grandchildId = (int) $conn->insert_id;
    $conn->query("INSERT INTO woo_category_taxonomy_map(woocommerce_category_id,category_id,is_woo_managed,last_woo_name) VALUES(11,$childId,1,'Child'),(12,$grandchildId,1,'Grandchild')");
    checkCategoryDatabase(dimsResolveWooCategory($conn, [['id'=>10],['id'=>20],['id'=>12]])['category_id'] === 2, 'First most-specific path should win.');
    checkCategoryDatabase(dimsResolveWooCategory($conn, [['id'=>10],['id'=>12]])['category_id'] === $grandchildId, 'Assigned descendant should replace ancestor.');
    checkCategoryDatabase(!dimsResolveWooCategory($conn, [['id'=>999]])['resolved'], 'Unknown category should remain unresolved.');
    checkCategoryDatabase(count(dimsCategoryDescendantIds($conn, 1)) === 3, 'Subtree traversal should include all depths.');
    checkCategoryDatabase(dimsCategoryBreadcrumb($conn, $grandchildId) === 'Root / Child / Grandchild', 'Breadcrumb should preserve every level.');
    $conn->query("UPDATE categories SET is_active=0 WHERE id=$grandchildId");
    checkCategoryDatabase(!dimsResolveWooCategory($conn, [['id'=>12]])['resolved'], 'Inactive node should not be selected.');
    echo "Category database migration and inheritance tests passed.\n";
} finally {
    $conn->select_db($sourceDatabase);
    $conn->query('DROP DATABASE `' . $testDatabase . '`');
}
