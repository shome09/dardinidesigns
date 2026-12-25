<?php
/**
 * Plugin Name: Dardini Product Batches
 * Description: Independent internal batch prices and stock under one WooCommerce product.
 * Version: 1.2.0
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * WC requires at least: 9.1
 * WC tested up to: 10.4
 */

defined('ABSPATH') || exit;
require_once __DIR__ . '/includes/validation.php';
require_once __DIR__ . '/includes/store.php';
require_once __DIR__ . '/includes/integration.php';
require_once __DIR__ . '/includes/api.php';
require_once __DIR__ . '/includes/manual-sale.php';
require_once __DIR__ . '/includes/invoice-financials.php';

register_activation_hook(__FILE__, ['Dardini_Batch_Store', 'install']);
register_deactivation_hook(__FILE__, ['Dardini_Batch_Store', 'pause']);
add_action('before_woocommerce_init', static function () {
    if (class_exists(Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});
add_action('plugins_loaded', static function () {
    if (!defined('WC_VERSION') || version_compare(WC_VERSION, '9.1', '<')) return;
    if (get_option('dardini_batch_resume_required')) Dardini_Batch_Store::resume();
    Dardini_Batch_Integration::register();
    add_action('rest_api_init', ['Dardini_Batch_API', 'register']);
    add_action('rest_api_init', ['Dardini_Manual_Sale', 'register']);
    add_action('rest_api_init', ['Dardini_Invoice_Financials', 'register']);
});
register_shutdown_function(['Dardini_Batch_Store', 'rollback']);
