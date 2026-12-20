<?php
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/includes/category_tree.php';
requireLogin();
header('Content-Type: application/json');
$nodes = dimsCategoryTreeOptions(dimsCategoryTreeRows($conn));
foreach ($nodes as &$node) {
    $node = [
        'id'=>(int) $node['id'],
        'parent_id'=>$node['parent_id'] === null ? null : (int) $node['parent_id'],
        'name'=>$node['name'],
        'depth'=>(int) $node['depth'],
        'path'=>dimsCategoryBreadcrumb($conn, (int) $node['id']),
        'is_woo_managed'=>(bool) $node['is_woo_managed'],
    ];
}
unset($node);
echo json_encode(['success'=>true,'nodes'=>$nodes]);
