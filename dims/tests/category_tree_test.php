<?php
require_once __DIR__ . '/../includes/category_tree.php';

function expectCategoryTree($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}

$rows = [
    ['id'=>4,'parent_id'=>2,'name'=>'Level three'],
    ['id'=>2,'parent_id'=>1,'name'=>'Level two'],
    ['id'=>3,'parent_id'=>1,'name'=>'Second branch'],
    ['id'=>1,'parent_id'=>null,'name'=>'Root'],
];
$tree = dimsCategoryTreeOptions($rows);
expectCategoryTree(array_column($tree, 'id') === [1,2,4,3], 'Tree nodes were not ordered parent before child.');
expectCategoryTree(array_column($tree, 'depth') === [0,1,2,1], 'Tree depths were not calculated correctly.');

$cyclicRows = [
    ['id'=>1,'parent_id'=>null,'name'=>'Root'],
    ['id'=>2,'parent_id'=>1,'name'=>'Child'],
    ['id'=>3,'parent_id'=>2,'name'=>'Grandchild'],
];
$seen = [2=>true];
$tree = dimsCategoryTreeOptions($cyclicRows, null, 0, $seen);
expectCategoryTree(array_column($tree, 'id') === [1], 'Previously visited nodes should not be traversed.');
echo "Category tree tests passed.\n";
foreach ([
    [['id'=>1,'parent'=>1,'name'=>'Cycle']],
    [['id'=>1,'parent'=>2,'name'=>'Missing parent']],
] as $invalidTree) {
    try {
        dimsValidateWooCategoryTree($invalidTree);
        throw new RuntimeException('An invalid WooCommerce snapshot was accepted.');
    } catch (InvalidArgumentException $expected) {
        // Invalid snapshots must be rejected before any database writes.
    }
}
dimsValidateWooCategoryTree([['id'=>2,'parent'=>1,'name'=>'Child'],['id'=>1,'parent'=>0,'name'=>'Root']]);
