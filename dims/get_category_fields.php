<?php
require_once 'config.php';
require_once __DIR__ . '/includes/category_tree.php';

header('Content-Type: application/json');
$categoryId = (int) ($_GET['category_id'] ?? 0);
$legacySubcategoryId = (int) ($_GET['subcategory_id'] ?? 0);
$productId = (int) ($_GET['product_id'] ?? 0);
$freightProductId = (int) ($_GET['freight_product_id'] ?? 0);
if ($legacySubcategoryId > 0) {
    $legacy = $conn->prepare('SELECT category_id FROM legacy_subcategory_category_map WHERE subcategory_id=?');
    $legacy->bind_param('i', $legacySubcategoryId);
    $legacy->execute();
    $categoryId = (int) ($legacy->get_result()->fetch_assoc()['category_id'] ?? $categoryId);
    $legacy->close();
}
if ($categoryId <= 0) {
    http_response_code(400);
    echo json_encode(['success'=>false,'message'=>'Invalid category ID']);
    exit;
}

$fields = dimsCategoryFields($conn, $categoryId);
foreach ($fields as &$field) {
    $field['field_options'] = !empty($field['field_options']) ? json_decode($field['field_options'], true) : [];
    $field['field_value'] = (string) ($field['default_value'] ?? '');
    if ($productId > 0) {
        $value = $conn->prepare('SELECT field_value FROM product_custom_field_values WHERE product_id=? AND category_custom_field_id=?');
        $value->bind_param('ii', $productId, $field['id']);
        $value->execute();
        if ($row = $value->get_result()->fetch_assoc()) $field['field_value'] = $row['field_value'];
        $value->close();
    }
    if ($freightProductId > 0) {
        $value = $conn->prepare('SELECT field_value FROM shipping_freight_product_spec_values WHERE freight_product_id=? AND field_name=?');
        $value->bind_param('is', $freightProductId, $field['field_name']);
        $value->execute();
        if ($row = $value->get_result()->fetch_assoc()) $field['field_value'] = $row['field_value'];
        $value->close();
    }
}
unset($field);
echo json_encode(['success'=>true,'fields'=>$fields]);
