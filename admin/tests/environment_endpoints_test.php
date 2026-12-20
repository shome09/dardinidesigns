<?php
/** Exercise actual endpoint pages with stubbed configuration, database and cURL. */
$source = realpath($argv[1] ?? __DIR__ . '/..');
if (!$source || !is_file($source . '/pricing-leads.php')) throw new RuntimeException('Pass an Admin directory.');
$temporary = sys_get_temp_dir() . '/admin-endpoints-' . bin2hex(random_bytes(6));
mkdir($temporary, 0700);
mkdir($temporary . '/api');
try {
    foreach (['pricing-leads.php', 'api/upload-image.php'] as $file) {
        file_put_contents($temporary . '/' . $file, preg_replace('/^<\?php/', '<?php namespace EndpointFixture;', file_get_contents($source . '/' . $file), 1));
    }
    file_put_contents($temporary . '/auth.php', '<?php namespace EndpointFixture; function requireLogin() {} function handleLogout() {}');
    file_put_contents($temporary . '/wc_admin_config.php', <<<'FIXTURE'
<?php namespace EndpointFixture;
define('WC_STORE_URL', $argv[2]);
$conn = new class { public function query($sql) { return new class { public $num_rows = 0; }; } };
FIXTURE);
    file_put_contents($temporary . '/wc_admin_api.php', '<?php');
    file_put_contents($temporary . '/wc_admin_helpers.php', '<?php');
    file_put_contents($temporary . '/wp_media_config.php', '<?php define("WP_API_USERNAME", "fixture"); define("WP_API_APP_PASSWORD", "fixture");');
    file_put_contents($temporary . '/pixel.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aJVkAAAAASUVORK5CYII='));
    file_put_contents($temporary . '/run.php', <<<'FIXTURE'
<?php namespace EndpointFixture;
function curl_init($url) { $GLOBALS['requested_url'] = $url; return new \stdClass(); }
function curl_setopt_array($handle, $options) {}
function curl_exec($handle) {
    if ($GLOBALS['argv'][1] === 'media') return json_encode(['id'=>1,'source_url'=>'https://media.invalid/pixel.png']);
    return json_encode(['success'=>true,'leads'=>[],'stats'=>array_fill_keys(['total_leads','email_verified','phone_verified','homeowners','trade_professionals','pending_trade'],0)]);
}
function curl_getinfo($handle, $key) { return $GLOBALS['argv'][1] === 'media' ? 201 : 200; }
function curl_error($handle) { return ''; }
function curl_close($handle) {}
register_shutdown_function(static function () { file_put_contents(__DIR__ . '/requested-url', $GLOBALS['requested_url'] ?? ''); });
$_SERVER['REQUEST_METHOD'] = 'POST';
$_FILES = ['file'=>['name'=>'pixel.png','tmp_name'=>__DIR__ . '/pixel.png','error'=>UPLOAD_ERR_OK]];
require __DIR__ . ($argv[1] === 'media' ? '/api/upload-image.php' : '/pricing-leads.php');
FIXTURE);
    foreach (['https://local.invalid', 'https://sandbox.invalid/', 'https://production.invalid/wordpress'] as $store) {
        foreach (['leads', 'media'] as $page) {
            $process = proc_open([PHP_BINARY, $temporary . '/run.php', $page, $store], [1=>['pipe','w'],2=>['pipe','w']], $pipes, $temporary);
            $html = stream_get_contents($pipes[1]); $errors = stream_get_contents($pipes[2]);
            fclose($pipes[1]); fclose($pipes[2]);
            if (proc_close($process) !== 0 || $errors !== '') throw new RuntimeException($page . ': ' . $errors . substr($html, -1500));
            $expected = rtrim($store, '/') . ($page === 'media' ? '/wp-json/wp/v2/media' : '/wp-json/dardini/v1/pricing-leads');
            if (file_get_contents($temporary . '/requested-url') !== $expected) throw new RuntimeException($page . ' must use the configured WooCommerce store.');
            if ($page === 'media') {
                if (empty(json_decode($html, true)['success'])) throw new RuntimeException('The media upload fixture did not succeed.');
            } else {
                if (!preg_match('/const pricingLeadsApiUrl\s*=\s*("[^;]+")\s*;/', $html, $match) || json_decode($match[1], true) !== $expected) throw new RuntimeException('Browser pricing lead actions must use the same environment URL.');
                if (str_contains($html, 'https://devtest.dardinidesigns.com/wp-json/dardini')) throw new RuntimeException('A pricing action still points at the development site.');
            }
        }
    }
    echo "Admin server/browser pricing URLs and media upload environment tests passed.\n";
} finally {
    foreach (glob($temporary . '/api/*') as $file) unlink($file);
    rmdir($temporary . '/api');
    foreach (glob($temporary . '/*') as $file) unlink($file);
    rmdir($temporary);
}
