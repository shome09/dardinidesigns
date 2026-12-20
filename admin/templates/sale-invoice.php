<!doctype html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Invoice <?php echo sale_invoice_escape($fields['invoice_number']); ?></title>
<style>
    @page { margin: 32pt 32pt 82pt; background-color: #e5e3dd; }
    body { margin: 0; background: #e5e3dd; color: #686d60; font-family: 'DejaVu Sans', sans-serif; font-size: 9pt; line-height: 1.3; }
    .page-background { position: fixed; top: -32pt; left: -32pt; width: 612pt; height: 792pt; background: #e5e3dd; z-index: -1; }
    .brand { text-align: center; margin-bottom: 26pt; }
    /*.emblem { width: 34pt; height: 34pt; }*/
    .company-logo {
        display: block;
        max-width: 190pt;
        max-height: 75pt;
        width: auto;
        height: auto;
        object-fit: contain;
        margin: 0 auto;
    }
    /*.brand {
        display: flex;
        align-items: center;
        gap: 12px;
    }*/
    .brand .emblem {
        display: block;
        width: 55px;
        height: 55px;
        max-width: 190pt;
        max-height: 75pt;
        object-fit: contain;
        margin: 0 auto;
    }
    .logo-radio input[type="radio"]{
        width:15% !important;
    }

    .brand h1 {
        margin: 0;
    }
    h1 { margin: 8pt 0 0; font-family: 'DejaVu Serif', serif; font-weight: normal; font-size: 29pt; letter-spacing: 1pt; }
    table { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .heading { margin-bottom: 20pt; }
    .heading td { vertical-align: top; width: 50%; overflow-wrap: anywhere; word-wrap: break-word; }
    .reference { text-align: right; }
    .document-title { font-size: 12pt; font-weight: bold; }
    .small { font-size: 8pt; }
    .items thead { display: table-header-group; }
    .items th { padding: 9pt 8pt; border-top: 1pt solid #92978b; border-bottom: 1pt solid #92978b; text-align: left; font-size: 9pt; }
    .items th.description { width: 60%; }
    .items th.quantity { width: 12%; text-align: center; }
    .items th.amount { width: 28%; text-align: right; }
    .items td { padding: 10pt 8pt; vertical-align: top; border-bottom: .5pt solid #babdb4; word-wrap: break-word; }
    .items tr { page-break-inside: avoid; }
    .items td.quantity { text-align: center; }
    .items td.amount { text-align: right; white-space: nowrap; }
    .totals { width: 60%; margin: 12pt 0 16pt auto; page-break-inside: avoid; }
    .totals th, .totals td { padding: 2pt 0; font-weight: normal; text-align: right; }
    .totals td { width: 55%; }
    .grand-total th, .grand-total td { border-top: 1pt solid #92978b; padding-top: 7pt; font-weight: bold; font-size: 11pt; }
    .notes, .terms { font-size: 8pt; word-wrap: break-word; }
    .terms { margin-top: 18pt; border-top: .8pt solid #92978b; padding-top: 8pt; }
    .signature { width: 65%; margin-top: 24pt; page-break-inside: avoid; }
    .signature td { border-top: 1pt solid #92978b; padding-top: 5pt; font-family: 'DejaVu Serif', serif; font-size: 11pt; letter-spacing: 2pt; }
    .signature .date { text-align: right; }
    .footer { position: fixed; bottom: -82pt; left: -32pt; right: -32pt; height: 44pt; padding: 10pt 18pt; background: #aab4ad; color: #fff; }
    .footer td { vertical-align: middle; text-align: center; font-size: 8pt; word-wrap: break-word; }
    .footer td:first-child { width: 24%; text-align: left; font-family: 'DejaVu Serif', serif; font-style: italic; font-size: 13pt; }
    .footer td:last-child { width: 32%; text-align: right; }
    @media screen {
        body { padding: 32pt; }
        .page-background { display: none; }
        .footer { position: static; margin: 36pt -32pt -32pt; height: auto; }
    }
</style>
</head>
<body>
<div class="page-background"></div>
<div class="brand">
    <?php
    $customLogo = sale_invoice_selected_logo_data_uri();

    if ($customLogo) :
    ?>
        <img class="emblem"
             src="<?php echo htmlspecialchars($customLogo, ENT_QUOTES, 'UTF-8'); ?>"
             alt="Dardini Designs emblem">
    <?php else : ?>
        <img class="emblem"
             alt=""
             src="data:image/svg+xml;base64,<?php
                echo base64_encode(
                    file_get_contents(__DIR__ . '/../assets/invoice-emblem.svg')
                );
             ?>">
    <?php endif; ?>

    <h1>DARDINI DESIGNS</h1>
</div>
<table class="heading"><tr>
    <td><?php echo nl2br(sale_invoice_escape($fields['customer_details'])); ?></td>
    <td class="reference"><div class="document-title">INVOICE</div>
        <div><?php echo sale_invoice_escape($fields['invoice_number']); ?></div>
        <div><?php echo sale_invoice_escape(DateTimeImmutable::createFromFormat('!Y-m-d', $fields['invoice_date'])->format('n/j/Y')); ?></div>
        <div class="small">Order #<?php echo sale_invoice_escape($order['number'] ?? $order['id']); ?></div>
        <div class="small"><?php echo sale_invoice_escape(ucwords(str_replace('-', ' ', $order['status'] ?? ''))); ?></div>
    </td>
</tr></table>
<table class="items">
    <thead><tr><th class="description">DESCRIPTION</th><th class="quantity">QUANTITY</th><th class="amount">TOTAL</th></tr></thead>
    <tbody>
    <?php foreach ($model['items'] as $item): ?>
        <tr><td><?php echo sale_invoice_escape($item['name']); ?></td>
            <td class="quantity"><?php echo sale_invoice_escape($item['quantity']); ?></td>
            <td class="amount"><?php echo sale_invoice_escape(sale_invoice_money($item['subtotal'], $model['currency'], $model['precision'])); ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$model['items']): ?><tr><td colspan="3">No product items on this order.</td></tr><?php endif; ?>
    </tbody>
</table>
<table class="totals">
    <?php foreach (['subtotal' => 'Subtotal', 'discount' => 'Discount', 'fees' => 'Fees', 'shipping' => 'Shipping', 'tax' => 'Tax', 'total' => 'Order total'] as $key => $label): ?>
        <tr<?php if ($key === 'total'): ?> class="grand-total"<?php endif; ?>><th><?php echo $label; ?></th><td><?php echo sale_invoice_escape(sale_invoice_money(($key === 'discount' ? -1 : 1) * $model[$key], $model['currency'], $model['precision'])); ?></td></tr>
    <?php endforeach; ?>
    <?php if ($model['refunded']): ?><tr><th>Refunded</th><td><?php echo sale_invoice_escape(sale_invoice_money($model['refunded'], $model['currency'], $model['precision'])); ?></td></tr><?php endif; ?>
</table>
<?php if ($fields['notes'] !== ''): ?><div class="notes"><strong>Notes</strong><br><?php echo nl2br(sale_invoice_escape($fields['notes'])); ?></div><?php endif; ?>
<?php if ($fields['terms'] !== ''): ?><div class="terms"><?php echo nl2br(sale_invoice_escape($fields['terms'])); ?></div><?php endif; ?>
<table class="signature"><tr><td>SIGNATURE</td><td class="date">DATE</td></tr></table>
<div class="footer"><table><tr><td>Dardini<br>Designs</td><td><?php echo nl2br(sale_invoice_escape($fields['business_address'])); ?></td><td><?php echo sale_invoice_escape($fields['contact_name']); ?><br><?php echo sale_invoice_escape($fields['contact_phone']); ?></td></tr></table></div>
</body>
</html>
