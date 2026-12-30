<?php
$root=getenv('DARDINI_ADMIN_TEST_ROOT') ?: dirname(__DIR__);
require_once $root.'/includes/labels.php';
function check($ok,$message){if(!$ok)throw new RuntimeException($message);}
function rejects($fn){try{$fn();}catch(InvalidArgumentException $e){return;}throw new RuntimeException('Invalid label was accepted.');}
$d=['width'=>101.6,'height'=>50.8,'dpmm'=>8,'elements'=>[
 ['type'=>'text','value'=>'{{name}}','x'=>5,'y'=>5,'width'=>80,'size'=>4],
 ['type'=>'code128','value'=>'{{barcode}}','x'=>5,'y'=>15,'height'=>12],
 ['type'=>'qr','value'=>'{{qr}}','x'=>70,'y'=>15,'size'=>3],
 ['type'=>'box','x'=>2,'y'=>2,'width'=>95,'height'=>45]
]];
$v=['name'=>'Renée ^XZ ~JS <script>','barcode'=>'SKU-123','qr'=>'https://fixture.invalid/product'];
$png=label_render(['design'=>$d,'values'=>$v],'png');check(str_starts_with($png['bytes'],"\x89PNG"),'PNG signature');
check(str_contains($png['zpl'],'{{name}}'),'Reusable source lost placeholders');check(!str_contains($png['zpl'],'Renée'),'Product content leaked into template source');
file_put_contents('/tmp/label-fixture.png',$png['bytes']);
$pdf=label_render(['design'=>$d,'values'=>$v],'pdf',3);check(str_starts_with($pdf['bytes'],'%PDF-'),'PDF signature');check(preg_match_all('/\/Type\s*\/Page\b/',$pdf['bytes'])===3,'Copy count');
file_put_contents('/tmp/label-fixture.pdf',$pdf['bytes']);
$advanced=label_design($d);$advanced['mode']='zpl';$advanced['zpl']=$png['zpl'];check(str_starts_with(label_render(['design'=>$advanced,'values'=>$v],'png')['bytes'],"\x89PNG"),'Advanced round trip');
foreach([['width'=>0],['dpmm'=>4],['width'=>200,'height'=>200,'dpmm'=>24],['elements'=>array_fill(0,41,['type'=>'text'])]] as $bad) rejects(fn()=>label_design(array_replace($d,$bad)));
foreach(['^XA^FO999999,1^FDx^FS^XZ','^XA~DGdata^XZ','^XA^ZZanything^XZ','^XA^PQ99999^XZ','^XA^CI27^XZ','^XA^XZ^XA^XZ','^XA^A@N,1^FDx^FS^XZ','^XA^FDx^!^XZ'] as $z) rejects(fn()=>label_validate_zpl($z));
rejects(fn()=>label_text('Emoji 😀'));rejects(fn()=>label_render(['design'=>$d,'values'=>$v],'pdf',101));
foreach([0,90,180,270] as $r){$rot=$d;$rot['elements'][0]['rotation']=$r;check(strlen(label_render(['design'=>$rot,'values'=>$v],'png')['bytes'])>500,'Rotation');}
foreach([0=>'N',90=>'R',180=>'I',270=>'B'] as $degrees=>$orientation){
 $rot=label_design($d);foreach($rot['elements'] as &$e)$e['rotation']=$degrees;unset($e);
 $model=\Stilling\ZplRenderer\ZplRenderer::parse(label_zpl($rot,$v));
 check($model[0]->elements[2]->orientation->value===$orientation,'QR rotation was ignored');
 $expected=in_array($degrees,[90,270],true)?45*8:95*8;
 check($model[0]->elements[3]->width===$expected,'Box rotation was ignored');
}
echo "Offline PNG/PDF, copies, reusable placeholders, injection escaping, rotations and limits passed.\n";
if(in_array('--database',$argv,true)){
 $settings=parse_ini_file(dirname(__DIR__).'/.env',false,INI_SCANNER_RAW);
 if(($settings['ADMIN_ENV']??'')!=='local'||!in_array($settings['LOCAL_DB_HOST'],['localhost','127.0.0.1'],true)) throw new RuntimeException('Local database fixtures only.');
 mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
 $db=new mysqli($settings['LOCAL_DB_HOST'],$settings['LOCAL_DB_USER'],$settings['LOCAL_DB_PASS'],$settings['LOCAL_DB_NAME'],(int)$settings['LOCAL_DB_PORT']);$db->set_charset('utf8mb4');
 $sql=file_get_contents($root.'/db_migrations/20261230_label_templates.sql');$db->query(str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE IF NOT EXISTS',$sql));$db->query(str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE IF NOT EXISTS',$sql));
 $store=label_store_key('https://fixture.invalid');label_template_write($db,$store,['name'=>'Fixture','design'=>$d],'test');$rows=label_templates($db,$store);check(count($rows)===1,'Template create');check(label_templates($db,label_store_key('https://other.invalid'))===[],'Store isolation');$id=$rows[0]['id'];
 label_template_write($db,$store,['id'=>$id,'revision'=>1,'name'=>'Updated','design'=>$d],'test');
 try{label_template_write($db,$store,['id'=>$id,'revision'=>1,'name'=>'Stale','design'=>$d],'test');throw new Exception('Stale save accepted');}catch(RuntimeException $e){check($e->getCode()===409,'Conflict code');}
 label_template_write($db,$store,['name'=>'Copy','design'=>$d],'test');check(count(label_templates($db,$store))===2,'Duplicate');
 label_template_write($db,$store,['id'=>$id,'revision'=>2,'action'=>'delete'],'test');check(count(label_templates($db,$store))===1,'Delete');
 echo "Temporary-table template CRUD, repeat-safe migration, store isolation and conflict checks passed.\n";
}
