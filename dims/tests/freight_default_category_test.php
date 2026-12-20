<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../freight_product_helpers.php';

function expectFreightCategory($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}

$default = resolveFreightProductCategory($conn, []);
expectFreightCategory($default[0] > 0 && $default[0] === $default[1], 'Unselected classification should use Uncategorized for both controls.');
expectFreightCategory(resolveFreightProductCategory($conn, ['category_id'=>'','category_node_id'=>'','subcategory_id'=>'']) === $default, 'Empty form values should use Uncategorized.');
expectFreightCategory(resolveFreightProductCategory($conn, ['category_id'=>$default[0],'category_node_id'=>'']) === $default, 'A selected root should remain selected when the child is blank.');
expectFreightCategory(resolveFreightProductCategory($conn, ['category_id'=>51,'category_node_id'=>54]) === [51,54], 'Explicit selections must not be replaced by the default.');
$product = ['stone_name'=>'Quartzite'];
resolveFreightProductCategory($conn, $product);
expectFreightCategory($product['stone_name'] === 'Quartzite', 'Default classification must not replace the stone name.');
echo "Freight default category tests passed.\n";
