<?php

$adminRoot = getenv('DARDINI_ADMIN_TEST_ROOT') ?: dirname(__DIR__);
require_once $adminRoot . '/includes/sale-invoice.php';
$environment = parse_ini_file(__DIR__ . '/../.env', false, INI_SCANNER_RAW);
if (($environment['ADMIN_ENV'] ?? '') !== 'local'
    || !in_array($environment['LOCAL_DB_HOST'], ['localhost', '127.0.0.1'], true)) {
    throw new RuntimeException('HTTP invoice tests require the local Admin database.');
}
$temporary = sys_get_temp_dir() . '/sale-invoice-http-' . bin2hex(random_bytes(6));
mkdir($temporary, 0700);
$server = null;
$connection = null;
$store = 'https://invoice-http-test.invalid/' . bin2hex(random_bytes(6));
try {
    foreach (['sale-invoice.php', 'sale-invoice-terms.php', 'sale-dashboard-helpers.php', 'includes/sale-invoice.php', 'includes/invoice-order.php', 'templates/sale-invoice.php'] as $file) {
        if (!is_dir(dirname($temporary . '/' . $file))) mkdir(dirname($temporary . '/' . $file), 0700, true);
        copy($file === 'sale-invoice.php' && getenv('DARDINI_INVOICE_PAGE') ? getenv('DARDINI_INVOICE_PAGE') : $adminRoot . '/' . $file, $temporary . '/' . $file);
    }
    symlink(realpath($adminRoot . '/assets'), $temporary . '/assets');
    symlink(realpath($adminRoot . '/lib'), $temporary . '/lib');
    copy(__DIR__ . '/fixtures/sale-invoice-order.php', $temporary . '/order.php');
    file_put_contents($temporary . '/test-db.php', '<?php return ' . var_export([
        'host' => $environment['LOCAL_DB_HOST'], 'user' => $environment['LOCAL_DB_USER'],
        'password' => $environment['LOCAL_DB_PASS'], 'database' => $environment['LOCAL_DB_NAME'],
        'port' => (int) $environment['LOCAL_DB_PORT'], 'store' => $store,
    ], true) . ';');
    file_put_contents($temporary . '/auth.php', <<<'PHP'
<?php
session_start();
$_SESSION['admin_email'] = 'invoice-http-test@example.invalid';
function requireLogin() {
    if (($_SERVER['HTTP_X_INVOICE_TEST_AUTH'] ?? '') !== 'yes') {
        header('Location: login.php'); exit;
    }
}
function handleLogout() {}
PHP);
    file_put_contents($temporary . '/wc_admin_api.php', <<<'PHP'
<?php
$settings = require __DIR__ . '/test-db.php';
define('WC_STORE_URL', $settings['store']);
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = new mysqli($settings['host'], $settings['user'], $settings['password'], $settings['database'], $settings['port']);
$conn->set_charset('utf8mb4');
class WCAdminApiException extends RuntimeException {}
function get_order($id) {
    if ($id !== 123) throw new WCAdminApiException('Missing order', 404);
    $order = is_file(__DIR__ . '/written-order.json') ? json_decode(file_get_contents(__DIR__ . '/written-order.json'), true) : require __DIR__ . '/order.php';
    if (isset($_GET['latest'])) $order['total'] = '999.99';
    return $order;
}
function update_order($id, $data) { throw new LogicException('Invoices must not write to WooCommerce.'); }
function wc_admin_api_request($endpoint, $method='GET', $payload=[]) {
    if ($method === 'GET') {
        if (isset($_GET['missing_plugin'])) throw new WCAdminApiException('Missing endpoint',404);
        $order=get_order(123); $items=[];
        foreach ($order['line_items'] as $line) $items[]=['type'=>'line_item']+$line;
        return ['version'=>'fixture-v1','snapshot'=>['id'=>123,'status'=>'processing','refunded'=>'0','currency'=>'USD','discount'=>$order['discount_total'],'shipping'=>$order['shipping_total'],'tax'=>$order['total_tax'],'total'=>$order['total'],'items'=>$items]];
    }
    $path=__DIR__.'/overwrite-result.json';
    if (is_file($path)) { $cached=json_decode(file_get_contents($path),true); if ($cached['operation_id']===$payload['operation_id']) return $cached['result']; }
    $order=get_order(123);$amounts=$payload['amounts'];
    foreach ($order['line_items'] as &$line) $line['subtotal']=$amounts['items'][$line['id']];unset($line);
    foreach (['discount'=>'discount_total','shipping'=>'shipping_total','tax'=>'total_tax','total'=>'total'] as $key=>$field) $order[$field]=$amounts[$key];
    $order['fee_lines']=[['name'=>'Invoice fees','total'=>$amounts['fees']]];$order['refunds']=[];
    file_put_contents(__DIR__.'/written-order.json',json_encode($order));
    $result=['id'=>123,'after'=>['total'=>$amounts['total']]];
    file_put_contents($path,json_encode(['operation_id'=>$payload['operation_id'],'result'=>$result]));
    if (isset($_GET['timeout'])) throw new WCAdminApiException('Simulated uncertain response',503);
    return $result;
}

PHP);
    file_put_contents($temporary . '/wc_admin_config.php', '<?php require_once __DIR__ . "/wc_admin_api.php";');
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errorNumber, $errorMessage);
    if (!$socket) throw new RuntimeException('Could not allocate the test server port.');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $server = proc_open([PHP_BINARY, '-S', $address, '-t', $temporary],
        [0 => ['file', '/dev/null', 'r'], 1 => ['file', $temporary . '/server.log', 'a'], 2 => ['file', $temporary . '/server.log', 'a']], $pipes);
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $socket = @stream_socket_client('tcp://' . $address, $errorNumber, $errorMessage, .1);
        if ($socket) { fclose($socket); break; }
        if ($attempt === 49) throw new RuntimeException('The invoice HTTP test server did not start.');
        usleep(50000);
    }
    $request = static function ($query, $post = null, $authenticated = true, $method = null, $endpoint = 'sale-invoice.php') use ($address, $temporary) {
        $curl = curl_init('http://' . $address . '/' . $endpoint . '?' . $query);
        $headers = [];
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
            CURLOPT_COOKIEJAR => $temporary . '/cookies', CURLOPT_COOKIEFILE => $temporary . '/cookies',
            CURLOPT_HTTPHEADER => $authenticated ? ['X-Invoice-Test-Auth: yes'] : [],
            CURLOPT_HEADERFUNCTION => static function ($curl, $header) use (&$headers) {
                if (str_contains($header, ':')) { [$key, $value] = explode(':', $header, 2); $headers[strtolower($key)] = trim($value); }
                return strlen($header);
            }]);
        if ($post !== null) curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post));
        if ($method !== null) curl_setopt($curl, CURLOPT_CUSTOMREQUEST, $method);
        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        return ['body' => $body, 'status' => $status, 'headers' => $headers];
    };
    foreach ([['id=123', false, 302, 'GET'], ['id=invalid', true, 400, 'GET'], ['id=999', true, 404, 'GET'], ['id=123', true, 405, 'PUT']] as [$query, $auth, $status, $method]) {
        if ($request($query, null, $auth, $method)['status'] !== $status) throw new RuntimeException('Invoice auth or order validation failed.');
    }
    $page = $request('id=123');
    if ($page['status'] !== 200 || !preg_match('/name="csrf_token" value="([^"]+)"/', $page['body'], $match)) throw new RuntimeException('Invoice preview did not load.');
    if (!str_contains($page['body'], 'invoice[amounts][items][101]') || !str_contains($page['body'], 'invoice[terms_template]')) throw new RuntimeException('Invoice amount/template controls missing.');
    $fields = sale_invoice_defaults(require __DIR__ . '/fixtures/sale-invoice-order.php');
    $fields['notes'] = 'Saved HTTP draft';
    $post = ['csrf_token' => $match[1], 'invoice' => $fields, 'action' => 'save'];
    if ($request('id=123', array_replace($post, ['csrf_token' => 'invalid']))['status'] !== 403) throw new RuntimeException('Invalid CSRF must be rejected.');
    if ($request('id=123', $post)['status'] !== 200 || !str_contains($request('id=123')['body'], 'Saved HTTP draft')) throw new RuntimeException('Saved draft did not reload.');
    $invalid = $post;
    $invalid['invoice']['invoice_date'] = '2026-02-30';
    if ($request('id=123', $invalid)['status'] !== 400) throw new RuntimeException('Invalid draft date must be rejected.');
    $post['invoice']['notes'] = 'Preview only';
    $post['action'] = 'preview';
    if (!str_contains($request('id=123', $post)['body'], 'Preview only') || !str_contains($request('id=123')['body'], 'Saved HTTP draft')) throw new RuntimeException('Updating a preview must not save it.');
    $amountFields = $fields;
    $amountFields['amounts'] = ['currency'=>'USD','items'=>['101'=>'95.10','102'=>'20.20'],'discount'=>'10.00','fees'=>'2.00','shipping'=>'5.00','tax'=>'13.03'];
    $amountFields['terms_template'] = 'builder'; $amountFields['terms'] = 'Builder invoice snapshot';
    $amountPost = ['csrf_token'=>$match[1], 'invoice'=>$amountFields, 'action'=>'save'];
    if ($request('id=123',$amountPost)['status'] !== 200 || !str_contains($request('id=123')['body'], 'value="95.10"')) throw new RuntimeException('Financial overrides did not save/reload.');
    foreach (['malformed', ['amounts'=>['currency'=>[],'items'=>['101'=>[]],'quantities'=>['101'=>[]]]]] as $badFields) {
        $bad = $request('id=123', ['csrf_token'=>$match[1],'invoice'=>$badFields,'action'=>'save']);
        if ($bad['status'] !== 400 || str_contains($bad['body'],'Warning:')) throw new RuntimeException('Malformed invoice input must fail safely.');
    }
    $unbalanced = $amountPost; $unbalanced['invoice']['amounts']['tax']='1.00';
    $decision=$request('id=123',$unbalanced);
    if ($decision['status']!==200 || !preg_match('/name="confirmation_token" value="([^"]+)"/',$decision['body'],$choice)) throw new RuntimeException('Changed save did not prompt.');
    $kept=$request('id=123',['action'=>'discard_order','csrf_token'=>$match[1],'confirmation_token'=>$choice[1]]);
    if ($kept['status']!==200 || !str_contains($kept['body'],'original order unchanged') || is_file($temporary.'/written-order.json')) throw new RuntimeException('Keep-original wrote the order.');
    $unbalanced['action']='preview';
    if ($request('id=123',$unbalanced)['status'] !== 200) throw new RuntimeException('Unbalanced preview must remain available.');
    $termsPage = $request('',null,true,null,'sale-invoice-terms.php');
    if ($termsPage['status'] !== 200) throw new RuntimeException('Terms manager did not load.');
    $templates = ['builder'=>'Updated shared builder', 'fabricator'=>'Fabricator <script>alert(1)</script>', 'homeowner'=>'Homeowner terms'];
    if ($request('', ['csrf_token'=>'bad','templates'=>$templates],true,null,'sale-invoice-terms.php')['status'] !== 403) throw new RuntimeException('Terms manager accepted invalid CSRF.');
    if ($request('', ['csrf_token'=>$match[1],'templates'=>$templates],true,null,'sale-invoice-terms.php')['status'] !== 200) throw new RuntimeException('Terms manager could not save.');
    if (!str_contains($request('id=123')['body'], 'Builder invoice snapshot')) throw new RuntimeException('Shared template save changed the invoice snapshot.');
    $reset = $amountPost; $reset['action']='reset_amounts'; $reset['invoice']['amounts']['tax']='invalid';
    if ($request('id=123',$reset)['status'] !== 200) throw new RuntimeException('Reset amounts must recover invalid entries.');
    $post['invoice']['notes'] = 'Downloaded invoice draft';
    $post['invoice']['total'] = '0.01';
    $post['action'] = 'download';
    $decision=$request('id=123&latest=1',$post);
    if ($decision['status']!==200 || !preg_match('/name="confirmation_token" value="([^"]+)"/',$decision['body'],$choice)) throw new RuntimeException('Download did not prompt.');
    $kept=$request('id=123&latest=1',['action'=>'discard_order','csrf_token'=>$match[1],'confirmation_token'=>$choice[1]]);
    if (!str_starts_with($kept['body'],'%PDF-') || is_file($temporary.'/written-order.json')) throw new RuntimeException('Declined overwrite failed PDF or wrote order.');
    $post['invoice']['amounts'] = ['currency'=>'USD','items'=>['101'=>'100.10','102'=>'20.20'],'discount'=>'10.00','fees'=>'876.66','shipping'=>'5.00','tax'=>'8.03'];
    $download = $request('id=123&latest=1', $post);
    if ($download['status'] !== 200 || !str_starts_with($download['body'], '%PDF-')
        || ($download['headers']['content-type'] ?? '') !== 'application/pdf'
        || !str_contains($download['headers']['content-disposition'] ?? '', 'invoice-123.pdf')) throw new RuntimeException('PDF download failed.');
    if (!str_contains($request('id=123')['body'], 'Downloaded invoice draft')) throw new RuntimeException('Downloading must save the draft.');
    unlink($temporary . '/lib');
    mkdir($temporary . '/lib');
    $failedDownload = $post;
    $failedDownload['invoice']['notes'] = 'Must not replace the saved draft';
    if ($request('id=123&latest=1', $failedDownload)['status'] !== 500
        || !str_contains($request('id=123')['body'], 'Downloaded invoice draft')) throw new RuntimeException('A PDF failure must preserve the previously saved draft.');
    rmdir($temporary . '/lib');
    symlink(realpath($adminRoot . '/lib'), $temporary . '/lib');
    $artifacts = sys_get_temp_dir() . '/dardini-invoice-preview';
    if (!is_dir($artifacts)) mkdir($artifacts, 0700);
    file_put_contents($artifacts . '/download.pdf', $download['body']);
    file_put_contents($artifacts . '/preview.html', $request('id=123')['body']);
    $order = require __DIR__ . '/fixtures/sale-invoice-order.php';
    $order['line_items'][0]['name'] = '2cm White Calacatta Quartzite';
    $order['line_items'][1]['name'] = 'Honed marble sample';
    $fields['notes'] = 'Inspect all stone before pickup.';
    file_put_contents($artifacts . '/sample.pdf', sale_invoice_pdf(sale_invoice_html($order, $fields)));
    for ($index = 0; $index < 75; $index++) $order['line_items'][] = ['name' => 'Slab ' . $index . ' — ' . str_repeat('Natural quartzite with long descriptive name ', 5), 'quantity' => 1, 'subtotal' => '12.34'];
    $order['total'] = '1050.83';
    file_put_contents($artifacts . '/multi-page.pdf', sale_invoice_pdf(sale_invoice_html($order, $fields)));
    $overwrite=$amountPost;$overwrite['action']='prepare_order';
    $overwrite['invoice']['amounts']['quantities']=['101'=>'2','102'=>'1'];
    $overwrite['invoice']['amounts']['tax']='38.03';$overwrite['invoice']['amounts']['total']='150.33';
    $prepared=$request('id=123',$overwrite);
    if ($prepared['status']!==200 || !preg_match('/name="confirmation_token" value="([^"]+)"/', $prepared['body'],$confirmation)) throw new RuntimeException('Order overwrite confirmation was not prepared.');
    if (is_file($temporary.'/written-order.json')) throw new RuntimeException('Preparing confirmation wrote to the order.');
    $confirm=['action'=>'confirm_order','csrf_token'=>$post['csrf_token'],'confirmation_token'=>'bad'];
    if ($request('id=123',$confirm)['status']!==400) throw new RuntimeException('Bad confirmation accepted.');
    $confirm['confirmation_token']=$confirmation[1];
    $uncertain=$request('id=123&timeout=1',$confirm);
    if ($uncertain['status']!==503 || !str_contains($uncertain['body'],'Retry the same confirmation')) throw new RuntimeException('Uncertain overwrite did not retain retry state.');
    $confirmed=$request('id=123',$confirm);
    if ($confirmed['status']!==200 || !str_contains($confirmed['body'],'financial breakdown overwritten') || !str_contains($confirmed['body'],'USD 150.33')) throw new RuntimeException('Confirmed overwrite/retry failed.');
    if ($request('id=123',$confirm)['status']!==400) throw new RuntimeException('Consumed confirmation accepted.');
    $auto=$overwrite;$auto['action']='download';$auto['invoice']['amounts']['tax']='48.03';$auto['invoice']['amounts']['total']='tampered';
    $prompt=$request('id=123',$auto);
    if (!preg_match('/name="confirmation_token" value="([^"]+)"/',$prompt['body'],$choice)) throw new RuntimeException('Calculated download did not ask for overwrite.');
    $autoConfirmed=$request('id=123',['action'=>'confirm_order','csrf_token'=>$match[1],'confirmation_token'=>$choice[1]]);
    if (!str_starts_with($autoConfirmed['body'],'%PDF-') || json_decode(file_get_contents($temporary.'/written-order.json'),true)['total']!=='160.33') throw new RuntimeException('Confirmed download did not resume PDF/write calculated total.');
    $auto['action']='save';$auto['invoice']['amounts']['tax']='58.03';
    $prompt=$request('id=123&missing_plugin=1',$auto);
    if (!str_contains($prompt['body'],'disabled') || !preg_match('/name="confirmation_token" value="([^"]+)"/',$prompt['body'],$choice)) throw new RuntimeException('Unavailable overwrite lost invoice-only option.');
    $kept=$request('id=123&missing_plugin=1',['action'=>'discard_order','csrf_token'=>$match[1],'confirmation_token'=>$choice[1]]);
    if ($kept['status']!==200 || json_decode(file_get_contents($temporary.'/written-order.json'),true)['total']!=='160.33') throw new RuntimeException('Invoice-only save failed without plugin.');
    echo "Invoice overwrite confirmation, uncertain response and retry tests passed.\n";
    echo "Invoice HTTP preview, draft, CSRF and PDF download tests passed.\nArtifacts: $artifacts\n";
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    $connection = new mysqli($environment['LOCAL_DB_HOST'], $environment['LOCAL_DB_USER'], $environment['LOCAL_DB_PASS'], $environment['LOCAL_DB_NAME'], (int) $environment['LOCAL_DB_PORT']);
    $cleanup = $connection->prepare('DELETE FROM dd_sale_invoice_drafts WHERE store_key = ?');
    $cleanup->execute([hash('sha256', $store)]);
    $cleanup = $connection->prepare('DELETE FROM dd_sale_invoice_terms_templates WHERE store_key = ?');
    $cleanup->execute([hash('sha256', $store)]);
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temporary, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $file) {
        if ($file->isLink() || !$file->isDir()) unlink($file->getPathname());
        else rmdir($file->getPathname());
    }
    rmdir($temporary);
}
