<?php
require_once 'config.php';
require_once 'auth.php';
require_once __DIR__ . '/includes/woo_taxonomy.php';
requireRole('admin');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: manage_categories.php'); exit; }
if (!hash_equals((string) ($_SESSION['woo_taxonomy_sync_csrf'] ?? ''), (string) ($_POST['csrf_token'] ?? ''))) {
    header('Location: manage_categories.php?taxonomy_sync_error=' . rawurlencode('Session expired. Please try again.'));
    exit;
}
try {
    dimsRequireTaxonomySchema($conn);
    $result = dimsApplyWooTaxonomy($conn, dimsFetchWooTaxonomy('products/categories?hide_empty=false'));
    $counts = ['created'=>0,'renamed'=>0,'moved'=>0,'reactivated'=>0,'deactivated'=>0,'assigned'=>0,'conflicts'=>0];
    $keys = ['create'=>'created','rename'=>'renamed','move'=>'moved','reactivate'=>'reactivated','deactivate'=>'deactivated'];
    foreach ($result['actions'] as $action) $counts[$keys[$action['action']]]++;
    try {
        $assignments = dimsReassignWooTaxonomy($conn, dimsFetchWooTaxonomy('products?status=any'), true);
        $counts['assigned'] = count($assignments['changes']);
        $counts['conflicts'] = count($assignments['unresolved_product_ids']);
        $counts['unresolved_product_ids'] = $assignments['unresolved_product_ids'];
    } catch (Throwable $error) {
        $counts['assignment_error'] = $error->getMessage();
    }
    logActivity('woocommerce_taxonomy_sync', 'categories', null, null, json_encode($counts));
    header('Location: manage_categories.php?taxonomy_sync=' . rawurlencode(json_encode($counts)));
} catch (Throwable $error) {
    error_log('WooCommerce taxonomy sync: ' . $error->getMessage());
    header('Location: manage_categories.php?taxonomy_sync_error=' . rawurlencode($error->getMessage()));
}
exit;
