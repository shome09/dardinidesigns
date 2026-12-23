<?php
/** Child of the disposable WordPress integration suite. */
require $argv[1] . '/wp-load.php';
require_once dirname(__DIR__) . '/dardini-product-batches.php';
wp_set_current_user((int) $argv[3]);
Dardini_Invoice_Financials::register();
$request = new WP_REST_Request('POST', '/wc/v3/dardini-invoices/orders/' . (int) $argv[2] . '/financials');
$request->set_header('Content-Type','application/json');
$request->set_body(base64_decode($argv[4], true));
$response = rest_do_request($request);
echo json_encode(['status'=>$response->get_status()]);
