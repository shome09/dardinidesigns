<?php
$adminTestRoot = getenv('DARDINI_ADMIN_TEST_ROOT') ?: dirname(__DIR__);
/** Render and save the real editor with synthetic WooCommerce responses. */
$temporary = sys_get_temp_dir() . '/edit-product-batches-' . bin2hex(random_bytes(6));
mkdir($temporary, 0700);
try {
    copy($adminTestRoot . '/edit-product.php', $temporary . '/edit-product.php');
    copy($adminTestRoot . '/wc_admin_helpers.php', $temporary . '/wc_admin_helpers.php');
    mkdir($temporary . '/includes');
    copy($adminTestRoot . '/includes/product-batches.php', $temporary . '/includes/product-batches.php');
    file_put_contents($temporary . '/auth.php', '<?php function requireLogin() {} function handleLogout() {}');
    file_put_contents($temporary . '/wc_admin_config.php', '<?php');
    file_put_contents($temporary . '/wc_admin_api.php', <<<'FIXTURE'
<?php
function get_product($id) {
    return ['id'=>$id,'name'=>'Test stone','price'=>'100.00','regular_price'=>'100.00','stock_quantity'=>8,'stock_status'=>'instock','categories'=>[],'images'=>[],
        'meta_data'=>str_contains($GLOBALS['case'], 'legacy') ? [] : [['key'=>'_dardini_batch_managed','value'=>'yes']]];
}
function get_categories() { return []; }
function wc_admin_api_request($endpoint, $method, $payload) {
    if ($endpoint !== 'dardini-batches' || $method !== 'GET' || $payload['product_ids'] !== '123') throw new LogicException('Wrong batch request.');
    if ($GLOBALS['case'] === 'outage') throw new RuntimeException('Offline');
    return ['products'=>[123=>['tracked'=>true,'currency'=>'USD','total_remaining'=>8,'batches'=>[
        ['id'=>1,'kind'=>'standard','unit_price'=>'100.00','received'=>5,'remaining'=>5,'available'=>4,'container'=>'','added_date'=>'2026-12-03'],
        ['id'=>9,'kind'=>'fixed','unit_price'=>'120.00','received'=>4,'remaining'=>3,'available'=>3,'container'=>'C<&','added_date'=>'2026-12-04']]]]];
}
function update_product($id, $data) { echo json_encode($data); exit; }
FIXTURE);
    file_put_contents($temporary . '/run.php', <<<'FIXTURE'
<?php
$case = $argv[1];
$_GET=['id'=>123];
$_SERVER['REQUEST_METHOD']=str_starts_with($case,'save') ? 'POST' : 'GET';
$_POST=['name'=>'Test stone','price'=>'100.00','stock_quantity'=>'999','stock_status'=>'instock'];
require __DIR__ . '/edit-product.php';
FIXTURE);
    foreach (['tracked', 'legacy', 'outage', 'save-tracked', 'save-legacy'] as $case) {
        $process = proc_open([PHP_BINARY, $temporary . '/run.php', $case], [1=>['pipe','w'],2=>['pipe','w']], $pipes, $temporary);
        $html = stream_get_contents($pipes[1]); $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || str_contains($errors, 'Warning:') || str_contains($errors, 'Fatal error:')) throw new RuntimeException($errors);
        if (str_starts_with($case, 'save')) {
            $payload = json_decode($html, true, 512, JSON_THROW_ON_ERROR);
            if ($case === 'save-tracked' && (isset($payload['stock_quantity']) || isset($payload['manage_stock']) || isset($payload['stock_status']))) throw new RuntimeException('Tracked product edits must not send aggregate stock fields.');
            if ($case === 'save-legacy' && $payload['stock_quantity'] !== 999) throw new RuntimeException('Legacy stock edits should keep working.');
            continue;
        }
        $document = new DOMDocument();
        libxml_use_internal_errors(true); $document->loadHTML($html); libxml_clear_errors();
        $xpath = new DOMXPath($document);
        $table = $xpath->query('//*[@id="product-batches"]');
        if ($case === 'legacy') {
            if ($table->length) throw new RuntimeException('Untracked products must not show batch records.');
            if ($xpath->query('//input[@id="stock_quantity"]')->item(0)->getAttribute('type') !== 'number') throw new RuntimeException('Untracked stock should remain a number input.');
        } elseif ($case === 'outage') {
            if (!str_contains($html, 'Batch details are unavailable')) throw new RuntimeException('An outage must be visible instead of showing zero stock.');
        } else {
            if (!$table->length || !str_contains($table->item(0)->textContent, 'USD 120.00') || !str_contains($table->item(0)->textContent, 'C<&')) throw new RuntimeException('The editor must show the saved batch price and container.');
            $row = $xpath->query('//*[@data-batch-id="9"]/*[self::td or self::th]');
            if ($row->length !== 7 || trim($row->item(3)->textContent) !== '4' || trim($row->item(4)->textContent) !== '3') throw new RuntimeException('The editor must distinguish received and remaining batch quantities.');
            if (!$xpath->query('//input[@id="stock_quantity"]')->item(0)->hasAttribute('readonly')) throw new RuntimeException('Tracked aggregate stock should be read-only.');
            if (!str_contains($html, 'C&lt;&amp;')) throw new RuntimeException('Batch text must be escaped.');
        }
        if ($case !== 'legacy') {
            $quantity = $xpath->query('//input[@id="stock_quantity"]')->item(0);
            if ($quantity->getAttribute('type') !== 'text' || !$quantity->hasAttribute('readonly') || $quantity->getAttribute('aria-readonly') !== 'true') throw new RuntimeException('Batch totals must be read-only text without number controls, including during outages.');
        }
        if (($argv[1] ?? '') === '--render' && $case === 'tracked') file_put_contents($argv[2], $html);
    }
    echo "Edit product batch display, outage, escaping and stock-save tests passed.\n";
} finally {
    foreach (glob($temporary . '/includes/*') as $file) unlink($file);
    rmdir($temporary . '/includes');
    foreach (glob($temporary . '/*') as $file) unlink($file);
    rmdir($temporary);
}
