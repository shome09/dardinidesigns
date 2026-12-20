<?php
// Copy to wc_sales_config.php and configure your environment locally.
/**
 * --------------------------------------------------------
 * Sales Portal Configuration
 * --------------------------------------------------------
 */

define('SITE_NAME', 'Dardini Sales Portal');

define('BASE_URL', 'https://dardinidesigns.com/sales');

/**
 * --------------------------------------------------------
 * WooCommerce API
 * --------------------------------------------------------
 */

define('WC_STORE_URL', 'https://devtest.dardinidesigns.com');

define('WC_CONSUMER_KEY', 'your_woocommerce_consumer_key');

define('WC_CONSUMER_SECRET', 'your_woocommerce_consumer_secret');

/**
 * --------------------------------------------------------
 * API Settings
 * --------------------------------------------------------
 */

define('WC_API_VERSION', 'wc/v3');

define('TIMEZONE', 'America/Toronto');

date_default_timezone_set(TIMEZONE);