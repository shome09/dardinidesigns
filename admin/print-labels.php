<?php
require_once __DIR__.'/auth.php'; requireLogin();
require_once __DIR__.'/sale-dashboard-helpers.php';
$csrf=sale_admin_csrf_token(); session_write_close();
header('Cache-Control: private, no-store');
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<?php if(function_exists('admin_error_reporter_script')) admin_error_reporter_script(); ?>
<title>Print Labels — Dardini Designs</title><link rel="stylesheet" href="css/print-labels.css"><script src="js/print-labels.js" defer></script></head>
<body><main id="labelApp" data-csrf="<?=htmlspecialchars($csrf,ENT_QUOTES,'UTF-8')?>">
<header><div><p class="eyebrow">DARDINI DESIGNS / ADMIN</p><h1>Print Labels</h1><p>Build product labels, preview at print size, and export.</p></div><a href="products.php">Back to products</a></header>
<div class="workspace"><section class="panel controls"><h2>Product details</h2>
<label>Find a product<input id="search" type="search" placeholder="Search by product name or SKU" autocomplete="off"></label><div id="results" aria-live="polite"></div>
<div class="grid" id="values"><?php foreach(['name'=>'Product name','sku'=>'SKU','price'=>'Price (include currency)','barcode'=>'Code 128 value','qr'=>'QR content','notes'=>'Optional notes'] as $key=>$label): ?><label><?= $label ?><input data-value="<?=$key?>" maxlength="500"></label><?php endforeach; ?></div>
<p class="hint">Edits apply to this label only. Empty values are omitted.</p>
<h2>Label settings</h2><label>Size preset<select id="preset"><option value="101.6,50.8">4 × 2 inches</option><option value="50.8,25.4">2 × 1 inches</option><option value="101.6,152.4">4 × 6 inches</option><option value="">Custom</option></select></label>
<div class="grid"><label>Units<select id="units"><option value="mm">Millimetres</option><option value="in">Inches</option></select></label><label>Density<select id="dpmm"><option value="8">203 DPI / 8 dpmm</option><option value="12">300 DPI / 12 dpmm</option><option value="24">600 DPI / 24 dpmm</option></select></label><label>Width<input id="width" type="number" min="0.1" step="any" value="101.6"></label><label>Height<input id="height" type="number" min="0.1" step="any" value="50.8"></label></div>
<h2>Shared templates</h2><label>Saved design<select id="templates"><option value="">Choose a template</option></select></label><div class="actions"><button type="button" id="load">Load</button><button type="button" id="refresh">Reload list</button></div><label>Template name<input id="templateName" maxlength="100" placeholder="e.g. Slab product label"></label><div class="actions"><button type="button" id="save">Save template</button><button type="button" id="duplicate">Save as new</button><button type="button" id="delete" class="secondary">Delete</button></div><p id="templateStatus" role="status"></p>
</section><section class="panel editor"><div class="actions tabs"><button type="button" id="builderTab" aria-pressed="true">Form builder</button><button type="button" id="zplTab" aria-pressed="false">Advanced ZPL</button></div>
<div id="builder"><p class="hint">Positions and sizes below are in mm. Elements print in list order.</p><div id="elements"></div><div class="actions"><select id="newType" aria-label="New element type"><option value="text">Text</option><option value="code128">Code 128</option><option value="qr">QR code</option><option value="box">Box / line</option></select><button type="button" id="add">Add element</button></div></div>
<div id="advanced" hidden><label>ZPL source<textarea id="zpl" spellcheck="false" rows="18"></textarea></label><p class="hint">One ^XA…^XZ label. Supported: ^CI28, ^FO, ^FT, ^FS, ^FD, ^FH_, ^A0, ^CF, ^FB, ^FW, ^GB, ^BY, ^BC, ^BQ, ^PW, ^LL, ^LH, ^PO, ^FX. Size controls determine output page size; ^PW/^LL do not override it. Use ^FH_ before ^FD with placeholders: {{name}}, {{sku}}, {{price}}, {{barcode}}, {{qr}}, {{notes}}. Returning to the form replaces advanced changes.</p></div>
<div class="previewHeader"><h2>Preview</h2><button type="button" id="redraw">Refresh preview</button></div><p id="status" role="status" aria-live="polite">Preparing preview…</p><div class="preview"><img id="preview" alt="Rendered product label" hidden></div>
<div class="actions export"><label>Copies<input id="copies" type="number" min="1" max="100" step="1" value="1"></label><button type="button" id="download" disabled>Download PDF</button><button type="button" id="print" disabled>Print</button></div><p class="hint">Print at 100% / Actual size, choose matching label paper, and disable browser headers and footers. The PDF opens for printing; use its Print control if your browser does not open the dialog.</p>
</section></div></main></body></html>
