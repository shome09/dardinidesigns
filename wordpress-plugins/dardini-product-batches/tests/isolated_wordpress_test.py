"""Exercise the plugin in temporary WordPress tables, never existing site data."""
import base64
import json
from pathlib import Path
import secrets
import subprocess
import sys
import tempfile

root = Path(sys.argv[1]).resolve()
test = Path(__file__).with_name('wordpress_test.php')
read_settings = r'''
define('SHORTINIT', true);
require $argv[1] . '/wp-load.php';
if (!in_array(DB_HOST, ['localhost', '127.0.0.1', 'localhost:3306'], true)) throw new RuntimeException('Local database required.');
echo json_encode(['DB_NAME'=>DB_NAME,'DB_USER'=>DB_USER,'DB_PASSWORD'=>DB_PASSWORD,'DB_HOST'=>DB_HOST]);
'''
result = subprocess.run(['php', '-r', read_settings, str(root)], capture_output=True, text=True, check=True)
settings = json.loads(result.stdout)
prefix = 'dbt_' + secrets.token_hex(4) + '_'
with tempfile.TemporaryDirectory(prefix='dardini-wordpress-test-') as temporary:
    folder = Path(temporary)
    (folder/'mu').mkdir()
    (folder/'settings.php').write_text("<?php return json_decode(base64_decode('" + base64.b64encode(json.dumps(settings).encode()).decode() + "'), true);")
    (folder/'settings.php').chmod(0o600)
    (folder/'wp-load.php').write_text("""<?php
$settings = require __DIR__ . '/settings.php';
foreach ($settings as $key => $value) define($key, $value);
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');
define('ABSPATH', %s);
define('WPMU_PLUGIN_DIR', __DIR__ . '/mu');
define('WP_HOME', 'http://127.0.0.1/dardini-isolated-test');
define('WP_SITEURL', 'http://127.0.0.1/dardini-isolated-test');
define('WP_HTTP_BLOCK_EXTERNAL', true);
if (!defined('DISABLE_WP_CRON')) define('DISABLE_WP_CRON', true);
define('AUTOMATIC_UPDATER_DISABLED', true);
define('WP_DISABLE_FATAL_ERROR_HANDLER', true);
define('WP_DEBUG', true);
define('WP_DEBUG_DISPLAY', false);
define('WP_DEBUG_LOG', __DIR__ . '/debug.log');
define('WC_LOG_HANDLER', 'WC_Log_Handler_DB');
if (!defined('WP_INSTALLING')) define('WP_INSTALLING', !is_file(__DIR__ . '/installed'));
$table_prefix = %s;
require ABSPATH . 'wp-settings.php';
""" % ("'" + str(root).replace("'", "\\'") + "/'", "'" + prefix + "'"))
    (folder/'mu'/'test-isolation.php').write_text("""<?php
add_filter('pre_wp_mail', '__return_true');
add_filter('flush_rewrite_rules_hard', '__return_false');
add_filter('woocommerce_webhook_should_deliver', '__return_false');
add_filter('upload_dir', static function ($paths) {
    $paths['basedir'] = dirname(__DIR__) . '/uploads';
    $paths['path'] = $paths['basedir'];
    return $paths;
});
""")
    (folder/'install.php').write_text("""<?php
require __DIR__ . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$result = wp_install('Isolated batch tests', 'batch-test-admin', 'batch-test@example.invalid', false, '', bin2hex(random_bytes(16)));
if (is_wp_error($result)) throw new RuntimeException($result->get_error_message());
$result = activate_plugin('woocommerce/woocommerce.php');
if (is_wp_error($result)) throw new RuntimeException($result->get_error_message());
if (getenv('DARDINI_TEST_HPOS') === 'yes') update_option('woocommerce_custom_orders_table_enabled', 'yes');
file_put_contents(__DIR__ . '/installed', 'yes');
echo "Isolated WooCommerce test site prepared.\\n";
""")
    try:
        installed = subprocess.run(['php', str(folder/'install.php')], capture_output=True, text=True)
        if installed.returncode or not (folder/'installed').exists():
            debug = (folder/'debug.log').read_text()[-4000:] if (folder/'debug.log').exists() else ''
            raise RuntimeError(installed.stdout[-1000:] + installed.stderr[-1000:] + debug)
        print('Isolated WooCommerce test site prepared.')
        checked = subprocess.run(['php', str(test), str(folder)], capture_output=True, text=True)
        print(checked.stdout[-7000:])
        if checked.stderr:
            print(checked.stderr[-3000:], file=sys.stderr)
        if checked.returncode or 'WordPress batch receipt, sale, retry' not in checked.stdout:
            if (folder/'debug.log').exists():
                print((folder/'debug.log').read_text()[-5000:], file=sys.stderr)
            raise RuntimeError('WordPress batch integration tests failed.')
    finally:
        cleanup = r'''
define('SHORTINIT', true);
require $argv[1] . '/wp-load.php';
global $wpdb;
$prefix = $argv[2];
if (!preg_match('/^dbt_[a-f0-9]{8}_$/D', $prefix)) throw new RuntimeException('Invalid test prefix.');
$tables = $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($prefix) . '%'));
foreach ($tables as $table) {
    if (str_starts_with($table, $prefix)) $wpdb->query('DROP TABLE `' . str_replace('`', '``', $table) . '`');
}
'''
        subprocess.run(['php', '-r', cleanup, str(root), prefix], capture_output=True, text=True, check=True)
