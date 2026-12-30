<?php
require_once dirname(__DIR__).'/auth.php';
requireLogin(true);
require_once dirname(__DIR__).'/sale-dashboard-helpers.php';
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
try {
    $method=$_SERVER['REQUEST_METHOD'];
    if(!in_array($method,['GET','POST'],true)) { header('Allow: GET, POST'); throw new InvalidArgumentException('Method not allowed.',405); }
    if($method==='POST') { try { verify_sale_admin_csrf(); } catch(Throwable $e) { throw new InvalidArgumentException('Your session expired. Reload the label builder.',403); } }
    $actor=(string)($_SESSION['admin_email'] ?? $_SESSION['admin_name'] ?? 'Admin');
    session_write_close();
    require_once dirname(__DIR__).'/includes/labels.php';
    $action=$method==='GET'?($_GET['action'] ?? ''):($_POST['action'] ?? '');
    if($method==='POST' && in_array($action,['preview','pdf'],true)) {
        if(strlen($_POST['payload'] ?? '')>100000) throw new InvalidArgumentException('Label request too large.');
        $input=json_decode($_POST['payload'] ?? '',true,32,JSON_THROW_ON_ERROR);
        $copies=filter_var($_POST['copies'] ?? 1,FILTER_VALIDATE_INT);
        $out=label_render($input,$action==='pdf'?'pdf':'png',$copies===false?0:$copies);
        if($action==='pdf') { header('Content-Type: application/pdf'); header('Content-Disposition: inline; filename="product-labels.pdf"'); echo $out['bytes']; exit; }
        $result=['image'=>'data:image/png;base64,'.base64_encode($out['bytes']),'zpl'=>$out['zpl']];
    } elseif($method==='GET' && $action==='products') {
        require_once dirname(__DIR__).'/wc_admin_api.php';
        $search=trim(label_text($_GET['search'] ?? '',255)); $found=[];
        if(mb_strlen($search)>=2) foreach(['search','sku'] as $field) {
            foreach(wc_admin_api_request('products','GET',[$field=>$search,'per_page'=>20,'status'=>'publish']) as $p) {
                $found[$p['id']]=['id'=>$p['id'],'name'=>html_entity_decode(strip_tags($p['name']),ENT_QUOTES|ENT_HTML5,'UTF-8'),'sku'=>$p['sku'],'price'=>$p['price']];
            }
        }
        $currency=wc_admin_api_request('settings/general/woocommerce_currency');
        $result=['products'=>array_values($found),'currency'=>$currency['value'] ?? ''];
    } elseif(($method==='GET' && $action==='templates') || ($method==='POST' && in_array($action,['save','delete'],true))) {
        require_once dirname(__DIR__).'/wc_admin_config.php'; $store=label_store_key(WC_STORE_URL);
        if($method==='POST') { $input=json_decode($_POST['payload'] ?? '',true,32,JSON_THROW_ON_ERROR); if(!is_array($input)) throw new InvalidArgumentException('Invalid template.'); $input['action']=$action; label_template_write($conn,$store,$input,$actor); }
        $result=label_templates($conn,$store);
    } else throw new InvalidArgumentException('Unknown label action.');
    header('Content-Type: application/json; charset=utf-8'); echo json_encode(['success'=>true,'data'=>$result],JSON_THROW_ON_ERROR);
} catch(Throwable $e) {
    $expected=$e instanceof InvalidArgumentException || $e instanceof JsonException || $e instanceof \Stilling\ZplRenderer\Exceptions\ZplException;
    $status=$e->getCode()===409?409:($expected?(in_array($e->getCode(),[403,405],true)?$e->getCode():400):503);
    http_response_code($status); header('Content-Type: application/json; charset=utf-8');
    // Deliberately omit exception/request contents: they can contain label data.
    if(!$expected && $status!==409 && function_exists('admin_report_exception')) admin_report_exception(new RuntimeException('Label service failed; inspect local service health and template migration.'));
    $message=$status===409?'Template changed. Reload templates before editing again.':($expected?'Invalid label: '.$e->getMessage():'Label service unavailable. Check PHP requirements and apply the label-template migration.');
    // Renderer exceptions can quote label contents: expose a fixed diagnostic instead.
    if($e instanceof \Stilling\ZplRenderer\Exceptions\ZplException) $message='Label could not render. Check barcode values and supported ZPL syntax.';
    echo json_encode(['success'=>false,'message'=>$message]);
}
