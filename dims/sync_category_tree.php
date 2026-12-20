<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/woo_taxonomy.php';
try {
    dimsRequireTaxonomySchema($conn);
    $apply = in_array('--apply', $argv, true);
    $categories = dimsFetchWooTaxonomy('products/categories?hide_empty=false');
    $result = $apply ? dimsApplyWooTaxonomy($conn, $categories) : dimsPlanWooTaxonomy($conn, $categories);
    $result['mode'] = $apply ? 'apply' : 'preview';
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), "\n";
    if (in_array('--reassign', $argv, true)) {
        $products = dimsFetchWooTaxonomy('products?status=any');
        echo json_encode(dimsReassignWooTaxonomy($conn, $products, $apply), JSON_PRETTY_PRINT), "\n";
    }
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
