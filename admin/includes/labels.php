<?php
/** Offline product labels. No network or product mutation occurs in this module. */
require_once __DIR__ . '/../lib/labels/vendor/autoload.php';

function label_number($v, float $min, float $max): float {
    if (!is_scalar($v) || !is_numeric($v) || !is_finite((float)$v) || $v < $min || $v > $max) throw new InvalidArgumentException('A label dimension or position is outside its allowed range.');
    return (float)$v;
}
function label_text($v, int $max = 500): string {
    if (!is_string($v) || mb_strlen($v) > $max || !mb_check_encoding($v, 'UTF-8')) throw new InvalidArgumentException('Invalid or oversized label text.');
    $encoded = @iconv('UTF-8', 'Windows-1252', $v);
    if ($encoded === false || iconv('Windows-1252', 'UTF-8', $encoded) !== $v || preg_match('/[\x00-\x08\x0B-\x1F\x7F]/', $v)) throw new InvalidArgumentException('Use Windows-1252 compatible text; this renderer cannot print these characters.');
    return $v;
}
function label_hex(string $text): string {
    $bytes = label_text($text);
    return implode('', array_map(fn($c) => '_' . strtoupper(bin2hex($c)), str_split($bytes)));
}
function label_design($input): array {
    if (!is_array($input)) throw new InvalidArgumentException('Invalid label design.');
    $d = ['width'=>label_number($input['width'] ?? 101.6, 10, 200), 'height'=>label_number($input['height'] ?? 50.8, 10, 200)];
    $d['dpmm'] = (int)($input['dpmm'] ?? 8);
    if (!in_array($d['dpmm'], [8,12,24], true)) throw new InvalidArgumentException('Choose 203, 300 or 600 DPI.');
    if ($d['width']*$d['height']*$d['dpmm']**2 > 12000000) throw new InvalidArgumentException('Reduce label size or DPI (maximum 12 million dots).');
    $d['mode'] = $input['mode'] ?? 'builder';
    if (!in_array($d['mode'], ['builder','zpl'], true)) throw new InvalidArgumentException('Invalid editor mode.');
    $d['zpl'] = $input['zpl'] ?? '';
    if (!is_string($d['zpl']) || strlen($d['zpl']) > 65536) throw new InvalidArgumentException('ZPL must be at most 64 KB.');
    $elements = $input['elements'] ?? [];
    if (!is_array($elements) || count($elements)>40) throw new InvalidArgumentException('Use at most 40 elements.');
    $d['elements'] = [];
    foreach ($elements as $e) {
        if (!is_array($e) || !in_array($e['type'] ?? '', ['text','code128','qr','box'], true)) throw new InvalidArgumentException('Invalid label element.');
        $item = ['type'=>$e['type'], 'value'=>label_text($e['value'] ?? ''), 'x'=>label_number($e['x'] ?? 0,0,$d['width']), 'y'=>label_number($e['y'] ?? 0,0,$d['height']), 'width'=>label_number($e['width'] ?? 30,0.5,200), 'height'=>label_number($e['height'] ?? 5,0.5,200), 'size'=>label_number($e['size'] ?? 4,1,30), 'rotation'=>(int)($e['rotation'] ?? 0), 'align'=>$e['align'] ?? 'L'];
        if (!in_array($item['rotation'], [0,90,180,270], true) || !in_array($item['align'], ['L','C','R'], true)) throw new InvalidArgumentException('Invalid rotation or alignment.');
        $d['elements'][]=$item;
    }
    return $d;
}
function label_substitute(string $value, array $values): string {
    return preg_replace_callback('/\{\{(name|sku|price|barcode|qr|notes)\}\}/', fn($m)=>label_text($values[$m[1]] ?? ''), $value);
}
function label_zpl(array $d, array $values): string {
    if ($d['mode']==='zpl') {
        foreach (preg_split('/\^FS/', $d['zpl']) as $field) if (str_contains($field, '{{') && !preg_match('/\^FH_\^FD[^\^]*\{\{/', $field)) throw new InvalidArgumentException('Use ^FH_^FD before product placeholders.');
        // Values inside ^FD must be hex escaped, so product text cannot become commands.
        return preg_replace_callback('/\{\{(name|sku|price|barcode|qr|notes)\}\}/', fn($m)=>label_hex(label_text($values[$m[1]] ?? '')), $d['zpl']);
    }
    $p=$d['dpmm']; $z="^XA^CI28\n";
    foreach($d['elements'] as $e) {
        $x=(int)round($e['x']*$p); $y=(int)round($e['y']*$p); $w=(int)round($e['width']*$p); $h=(int)round($e['height']*$p); $s=(int)round($e['size']*$p);
        $r=[0=>'N',90=>'R',180=>'I',270=>'B'][$e['rotation']];
        $v=label_substitute($e['value'],$values);
        if ($e['type']==='box') { if(in_array($e['rotation'],[90,270],true)) [$w,$h]=[$h,$w]; $z.="^FO$x,$y^GB$w,$h,2^FS\n"; continue; }
        if ($v==='' && in_array($e['type'],['code128','qr'],true)) throw new InvalidArgumentException('Enter a barcode/QR value or remove that element.');
        if ($v==='') continue;
        $z.="^FO$x,$y";
        if ($e['type']==='text') $z.="^A0$r,$s,$s^FB$w,10,0,{$e['align']},0";
        if ($e['type']==='code128') {
            if (str_contains($v,'>') || !preg_match('/^[\x20-\x7E]+$/D',$v)) throw new InvalidArgumentException('Code 128 needs printable ASCII without > invocation characters.');
            $z.="^BY2^BC$r,$h,Y,N,N";
        }
        if ($e['type']==='qr') $z.="^BQ$r,2," . max(1,min(10,(int)round($e['size'])));
        $z.='^FH_^FD'.($e['type']==='qr'?'LA,':'').label_hex($v)."^FS\n";
    }
    return $z.'^XZ';
}
function label_source(array $d): string {
    $tokens=[]; foreach(['name','sku','price','barcode','qr','notes'] as $k) $tokens[$k]='DDPLACEHOLDER'.strtoupper($k);
    $z=label_zpl($d,$tokens);
    foreach($tokens as $k=>$v) $z=str_replace(label_hex($v),'{{'.$k.'}}',$z);
    return $z;
}
function label_validate_zpl(string $z): void {
    if (strlen($z)>65536 || !preg_match('/^\s*\^XA.*\^XZ\s*$/sD',$z) || substr_count($z,'^XA')!==1 || substr_count($z,'^XZ')!==1 || str_contains($z,'~')) throw new InvalidArgumentException('Use one ^XA…^XZ label, at most 64 KB, without printer or download commands.');
    preg_match_all('/\^([A-Z0-9]{2})([^\^]*)/s',$z,$matches,PREG_SET_ORDER);
    if (count($matches)>500) throw new InvalidArgumentException('Too many ZPL commands.');
    $allowed=['XA','XZ','CI','FO','FT','FS','FD','FH','A0','CF','FB','FW','GB','BY','BC','BQ','PW','LL','LH','PO','FX'];
    foreach($matches as $m) {
        if (!in_array($m[1],$allowed,true)) throw new InvalidArgumentException('Unsupported ZPL command: ^'.$m[1]);
        if ($m[1]==='CI' && trim($m[2])!=='28') throw new InvalidArgumentException('Only ^CI28 encoding is supported.');
        if (in_array($m[1],['FO','FT','LH','PW','LL','A0','CF','FB','GB','BY','BC','BQ'],true)) {
            preg_match_all('/-?\d+(?:\.\d+)?/',$m[2],$numbers);
            foreach($numbers[0] as $n) if(abs((float)$n)>5000) throw new InvalidArgumentException('ZPL numeric parameters must be within 5000 dots.');
        }
    }
    // Do not permit malformed carets to be silently skipped by the renderer.
    if (preg_match('/\^(?![A-Z0-9]{2})/',$z)) throw new InvalidArgumentException('Malformed ZPL command.');
    label_text($z,65536);
}
function label_render(array $input, string $format, int $copies = 1): array {
    $d=label_design($input['design'] ?? null); $values=$input['values'] ?? [];
    if (!is_array($values) || $copies<1 || $copies>100) throw new InvalidArgumentException('Choose 1–100 copies.');
    $z=label_zpl($d,$values); label_validate_zpl($z);
    $options=new \Stilling\ZplRenderer\Options(dpmm:$d['dpmm'], widthMm:$d['width'], heightMm:$d['height'], honorLabelSize:false, honorQuantity:true,maxPages:100,maxLabelDots:5000,maxPngPixels:12000000,maxGraphicBytes:1024,maxTotalGraphicBytes:1024);
    if ($format==='pdf') {
        $z=str_replace('^XZ','^PQ'.$copies.'^XZ',$z);
        return ['bytes'=>\Stilling\ZplRenderer\ZplRenderer::toPdf($z,$options),'mime'=>'application/pdf'];
    }
    return ['bytes'=>\Stilling\ZplRenderer\ZplRenderer::toPng($z,$options),'mime'=>'image/png','zpl'=>label_source($d)];
}
function label_store_key(string $url): string { return hash('sha256',rtrim(strtolower($url),'/')); }
function label_templates($db, string $store): array {
    $q=$db->prepare('SELECT id,name,design_json,revision,updated_at FROM dd_label_templates WHERE store_key=? ORDER BY name,id'); $q->bind_param('s',$store); $q->execute(); $rows=$q->get_result()->fetch_all(MYSQLI_ASSOC);
    foreach($rows as &$row) { $row['design']=json_decode($row['design_json'],true); unset($row['design_json']); }
    return $rows;
}
function label_template_write($db,string $store,array $input,string $actor): void {
    $id=filter_var($input['id'] ?? 0,FILTER_VALIDATE_INT); $rev=filter_var($input['revision'] ?? 0,FILTER_VALIDATE_INT);
    if ($id===false || $rev===false || $id<0 || $rev<0) throw new InvalidArgumentException('Invalid template identity.');
    if (($input['action'] ?? '')==='delete') {
        $q=$db->prepare('DELETE FROM dd_label_templates WHERE id=? AND store_key=? AND revision=?'); $q->bind_param('isi',$id,$store,$rev);
    } else {
        $name=trim(label_text($input['name'] ?? '',100)); if($name==='') throw new InvalidArgumentException('Enter a template name.');
        $d=label_design($input['design'] ?? null);
        // Check the template without persisting the selected product values.
        if($d['mode']==='zpl') label_validate_zpl(label_zpl($d,array_fill_keys(['name','sku','price','barcode','qr','notes'],'Sample')));
        $json=json_encode($d,JSON_THROW_ON_ERROR);
        if($id) { $q=$db->prepare('UPDATE dd_label_templates SET name=?,design_json=?,updated_by=?,revision=revision+1 WHERE id=? AND store_key=? AND revision=?'); $q->bind_param('sssisi',$name,$json,$actor,$id,$store,$rev); }
        else { $q=$db->prepare('INSERT INTO dd_label_templates(store_key,name,design_json,updated_by) VALUES(?,?,?,?)'); $q->bind_param('ssss',$store,$name,$json,$actor); }
    }
    $q->execute(); if($id && $q->affected_rows!==1) throw new RuntimeException('This template changed or was deleted. Reload templates before editing again.',409);
}
