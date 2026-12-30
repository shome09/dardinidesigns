<?php

require_once __DIR__ . '/auth.php';
requireLogin();
handleLogout();
require_once __DIR__ . '/sale-dashboard-helpers.php';
require_once __DIR__ . '/includes/sale-invoice.php';
require_once __DIR__ . '/includes/invoice-order.php';
header('Cache-Control: no-store');

$orderId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$error = '';
$notice = '';
$preview = '';
$fields = [];
$ready = false;
$draft = null;
$model = [];
$termsTemplates = [];
$csrf = sale_admin_csrf_token();
$invoiceActor = (string) ($_SESSION['admin_email'] ?? $_SESSION['admin_name'] ?? 'Admin');
try {
    if (!$orderId) throw new InvalidArgumentException('Invalid order number.', 400);
    if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        throw new InvalidArgumentException('Method not allowed.', 405);
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            verify_sale_admin_csrf();
        } catch (InvalidArgumentException $exception) {
            if (function_exists('admin_report_exception')) admin_report_exception($exception);
            throw new InvalidArgumentException($exception->getMessage(), 403);
        }
    }
    session_write_close();
    require_once __DIR__ . '/wc_admin_api.php';
    $order = get_order($orderId);
    $fields = sale_invoice_defaults($order);
    $draft = sale_invoice_load_draft($conn, WC_STORE_URL, $orderId);
    if ($draft) $fields = $draft['fields'];
    $model = sale_invoice_model($order, $fields);
    $preview = sale_invoice_html($order, $fields);
    $ready = true;
    $termsTemplates = sale_invoice_load_terms_templates($conn, WC_STORE_URL);

    $pendingOverwrite = invoice_order_pending($orderId);
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['confirm_order', 'discard_order'], true)) {
        $token = $_POST['confirmation_token'] ?? null;
        if (!$pendingOverwrite || !is_string($token) || !hash_equals($pendingOverwrite['token'], $token)) throw new InvalidArgumentException('Invalid invoice decision.');
        $fields = $pendingOverwrite['fields'];
        sale_invoice_require_balanced($order, $fields);
        $preview = sale_invoice_html($order, $fields);
        $pdf = ($pendingOverwrite['action'] ?? 'save') === 'download' ? sale_invoice_pdf($preview) : null;
        if ($_POST['action'] === 'confirm_order') {
            $fields = invoice_order_confirm($orderId, $token);
            $order = get_order($orderId);
            $notice = 'WooCommerce order financial breakdown overwritten. No payment or refund was performed.';
        } else $notice = 'Invoice saved; original order unchanged. No order note was added.';
        sale_invoice_save_draft($conn, WC_STORE_URL, $orderId, $fields, $invoiceActor, $order);
        invoice_order_pending($orderId, null, true);
        if ($pdf !== null) {
            header('Content-Type: application/pdf'); header('Content-Disposition: attachment; filename="invoice-' . $orderId . '.pdf"');
            header('X-Content-Type-Options: nosniff'); echo $pdf; exit;
        }
        $pendingOverwrite = invoice_order_pending($orderId);
        $model = sale_invoice_model($order, $fields);
        $preview = sale_invoice_html($order, $fields);
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Retain submitted text for correction, while the preview stays valid.
        if (is_array($_POST['invoice'] ?? null)) {
            foreach (array_keys(SALE_INVOICE_FIELDS) as $key) {
                if (is_string($_POST['invoice'][$key] ?? null)) $fields[$key] = $_POST['invoice'][$key];
            }
        }
        if (is_array($_POST['invoice'] ?? null)) {
            foreach (['terms_template', 'amounts'] as $key) {
                if (array_key_exists($key, $_POST['invoice'])) $fields[$key] = $_POST['invoice'][$key];
            }
        }
        $action = $_POST['action'] ?? '';
        if (!is_string($action) || !in_array($action, ['preview', 'save', 'download', 'upload_logo', 'set_logo_mode', 'reset_amounts', 'prepare_order'], true)) {
            throw new InvalidArgumentException('Invalid invoice action.');
        }
        $input = $_POST['invoice'] ?? null;
        if ($action === 'reset_amounts' && is_array($input)) $input['amounts'] = null;
        $fields = sale_invoice_validate_fields($input);
        $model = sale_invoice_model($order, $fields);
        if ($fields['amounts'] !== null) $fields['amounts']['total'] = sale_invoice_decimal($model['total'], $model['precision']);

        if ($action === 'reset_amounts') {
            $notice = 'Invoice amounts reset from the current order. Save the draft to keep this change.';
        } elseif ($action === 'upload_logo') {
            sale_invoice_upload_logo($_FILES['invoice_logo'] ?? null);
            $notice = 'Custom logo uploaded. Review the preview below, then select Custom Logo and apply it when you are ready. The current logo selection has not changed.';
        } elseif ($action === 'set_logo_mode') {
            $requestedMode = $_POST['logo_mode'] ?? 'default';
            if (!is_string($requestedMode) || !in_array($requestedMode, ['default', 'custom'], true)) {
                throw new InvalidArgumentException('Invalid logo selection.');
            }
            sale_invoice_set_logo_mode($requestedMode);
            $notice = $requestedMode === 'default'
                ? 'Default Dardini Designs logo selected.'
                : 'Custom company logo selected.';
        } else {
            if ($action !== 'preview') sale_invoice_require_balanced($order, $fields);
            $preview = sale_invoice_html($order, $fields);
            // Render before saving, so a failed PDF never overwrites a saved draft.
            $pdf = $action === 'download' ? sale_invoice_pdf($preview) : null;
            if ($action !== 'preview') {
                sale_invoice_save_draft($conn, WC_STORE_URL, $orderId, $fields, $invoiceActor, $order);
                $draft = sale_invoice_load_draft($conn, WC_STORE_URL, $orderId);
            }
            $ask = in_array($action, ['save','download'], true) && $model['total'] !== $model['order_total'];
            if ($ask) {
                $fallback = ['status'=>$order['status'] ?? '', 'currency'=>$model['currency'], 'total'=>sale_invoice_decimal($model['order_total'],$model['precision']), 'items'=>[], 'discount'=>$order['discount_total'] ?? '0','shipping'=>$order['shipping_total'] ?? '0','tax'=>$order['total_tax'] ?? '0'];
                foreach ($order['line_items'] ?? [] as $line) $fallback['items'][] = ['type'=>'line_item']+$line;
                foreach ($order['fee_lines'] ?? [] as $line) $fallback['items'][] = ['type'=>'fee']+$line;
                $pendingOverwrite = invoice_order_prepare($orderId,$fields,$invoiceActor,$action,$fallback);
            }
            if ($pdf !== null && !$ask) {
                header('Content-Type: application/pdf');
                header('Content-Disposition: attachment; filename="invoice-' . $orderId . '.pdf"');
                header('X-Content-Type-Options: nosniff');
                echo $pdf;
                exit;
            }
            if ($action === 'prepare_order') $pendingOverwrite = invoice_order_prepare($orderId, $fields, $invoiceActor);
            $notice = $action === 'preview' ? 'Preview updated. These edits have not been saved.' : ($action === 'prepare_order' ? 'Invoice draft saved. Review the order overwrite confirmation below.' : 'Invoice draft saved.');
        }
        // Rebuild after a logo upload or selection change so the iframe reflects it.
        $preview = sale_invoice_html($order, $fields);
    }
} catch (InvalidArgumentException $exception) {
    if (function_exists('admin_report_exception')) admin_report_exception($exception);
    http_response_code(in_array($exception->getCode(), [400, 403, 405, 409], true) ? $exception->getCode() : 400);
    $error = $exception->getMessage();
} catch (InvoiceOrderException $exception) {
    if (function_exists('admin_report_exception')) admin_report_exception($exception);
    http_response_code(503);
    $error = $exception->getMessage();
} catch (WCAdminApiException $exception) {
    if (function_exists('admin_report_exception')) admin_report_exception($exception);
    http_response_code($exception->getCode() === 404 ? 404 : 502);
    $error = $exception->getCode() === 404 ? 'This order could not be found.' : 'The order could not be loaded from WooCommerce. Please try again.';
} catch (mysqli_sql_exception $exception) {
    if (function_exists('admin_report_exception')) admin_report_exception($exception);
    http_response_code(503);
    $error = $exception->getCode() === 1146
        ? 'Invoice storage is not set up. Apply the invoice draft migration and db_migrations/20261218_sale_invoice_terms_templates.sql to the configured Admin database.'
        : 'The invoice draft could not be read or saved. Please try again.';
} catch (Throwable $exception) {
    if (function_exists('admin_report_exception')) admin_report_exception($exception);
    http_response_code(500);
    $error = 'The invoice could not be prepared. Check the bundled PDF library and PHP requirements, then try again.';
}
?>
<!doctype html>
<html lang="en">
<head>
<?php if (function_exists('admin_error_reporter_script')) admin_error_reporter_script(); ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Invoice preview - Dardini Designs</title>
    <script src="js/sale-invoice.js" defer></script>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f2f0eb; color: #333; font: 14px/1.5 Arial, sans-serif; }
        main { max-width: 1600px; margin: auto; padding: 24px; }
        header { display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-bottom: 24px; }
        h1 { margin: 0 0 4px; color: #756653; font-size: 26px; }
        h2 { margin-top: 0; font-size: 18px; }
        p { margin: 4px 0 12px; }
        .layout { display: grid; grid-template-columns: minmax(280px, 420px) minmax(0, 1fr); gap: 24px; align-items: start; }
        .panel { padding: 24px; border: 1px solid #ddd7ce; border-radius: 6px; background: #fff; }
        label { display: block; margin-bottom: 16px; font-weight: 600; }
        input, textarea { display: block; width: 100%; margin-top: 6px; padding: 10px; border: 1px solid #b9b3aa; border-radius: 4px; font: inherit; color: inherit; }
        .logo-radio input[type="radio"]{
            width:15% !important;
        }
        textarea { resize: vertical; min-height: 96px; }
        .actions { display: flex; flex-wrap: wrap; gap: 8px; }
        .button { padding: 10px 14px; border: 1px solid transparent; border-radius: 4px; font: inherit; text-decoration: none; cursor: pointer; background: #0c5a7a; color: #fff; }
        .button.download { background: #218838; }
        .button.secondary { color: #333; background: #eeeae4; border-color: #d8d0c7; }
        :focus-visible { outline: 3px solid #0c5a7a; outline-offset: 3px; }
        .message { padding: 16px; margin-bottom: 20px; border-radius: 4px; }
        .error { color: #842029; background: #f8d7da; }
        .notice { color: #155724; background: #d4edda; }
        .muted { color: #615d55; font-size: 13px; }
        .invoice-document { min-width: 0; }
        .document-scroll { overflow-x: auto; max-width: 100%; }
        .preview-hint { display: none; }
        iframe { display: block; width: 100%; min-width: 816px; min-height: 1056px; border: 1px solid #b9b3aa; background: #e5e3dd; }

        .logo-upload-field {
            margin: 20px 0;
            padding: 16px;
            background: #f8f7f4;
            border: 1px solid #ddd7ce;
            border-radius: 6px;
        }

        .logo-upload-field label {
            margin-bottom: 10px;
        }

        .logo-upload-field input[type="file"] {
            background: #fff;
        }

        .current-logo {
            margin: 10px 0;
            padding: 12px;
            background: #fff;
            border: 1px solid #ddd7ce;
            border-radius: 4px;
        }

        .current-logo img { max-width: 180px; max-height: 80px; object-fit: contain; }
        .logo-choice { margin: 12px 0; }
        .logo-radio { display: flex; align-items: center; gap: 8px; margin: 0 0 6px; font-weight: 600; }
        .logo-radio input[type=\"radio\"] { display: inline-block; width: auto; margin: 0; }
        fieldset { min-width: 0; border: 1px solid #ddd7ce; margin: 0 0 20px; padding: 16px; }
        legend { font-weight: bold; }
        .terms-radio { display: flex; gap: 8px; align-items: center; margin: 0 0 8px; }
        .terms-radio input { width: auto; margin: 0; }
        .invoice-summary { display: flex; justify-content: space-between; gap: 12px; }
        .overwrite-summary { max-width: 100%; overflow-x: auto; }
        .overwrite-summary table { width: 100%; text-align: left; }
        .balance-warning { color: #8a2424; }
        button:disabled { opacity: .55; cursor: not-allowed; }
        :focus-visible { outline: 3px solid #0c5a7a; outline-offset: 2px; }
        @media (max-width: 900px) { .layout { grid-template-columns: 1fr; } .preview-hint { display: block; } }
        @media (max-width: 480px) { main { padding: 16px; } .panel { padding: 16px; } header { align-items: flex-start; flex-direction: column; } }
    </style>
</head>
<body>
<main>
    <header><div><h1>Invoice preview</h1><p>Edit invoice text and amounts. Product quantities stay fixed. The invoice total is calculated automatically.</p></div>
        <a class="button secondary" href="sale-dashboard.php">Back to sales dashboard</a></header>
    <?php if ($error !== ''): ?><div class="message error" role="alert"><?php echo sale_invoice_escape($error); ?></div><?php endif; ?>
    <?php if ($notice !== ''): ?><div class="message notice" role="status"><?php echo sale_invoice_escape($notice); ?></div><?php endif; ?>
    <?php if (!empty($pendingOverwrite)): ?>
    <section class="panel" aria-labelledby="overwrite-heading">
        <h2 id="overwrite-heading">Apply calculated invoice total to WooCommerce order #<?php echo (int) $orderId; ?></h2>
        <p>Status: <?php echo sale_invoice_escape($pendingOverwrite['before']['status']); ?>. This replaces the full financial breakdown, including coupon discounts. Products and quantities stay unchanged. No money will be collected or refunded.</p>
        <?php $newModel = sale_invoice_model($order, $pendingOverwrite['fields']); ?>
        <div class="overwrite-summary"><table><thead><tr><th>Amount</th><th>Existing order</th><th>Invoice to apply</th></tr></thead><tbody>
        <?php foreach (['subtotal'=>'Product subtotal','discount'=>'Discount','fees'=>'Fees','shipping'=>'Shipping','tax'=>'Tax','total'=>'Total'] as $key=>$label): ?>
            <?php $oldValue = $pendingOverwrite['before'][$key] ?? '0';
            if (in_array($key, ['subtotal','fees'], true)) {
                $oldMinor = 0;
                foreach ($pendingOverwrite['before']['items'] as $row) {
                    if (($row['type'] ?? '') === ($key === 'fees' ? 'fee' : 'line_item')) $oldMinor += sale_invoice_minor((string) ($row[$key === 'fees' ? 'total' : 'subtotal'] ?? '0'), $model['precision']);
                }
                $oldValue = sale_invoice_decimal($oldMinor, $model['precision']);
            }
            ?>
            <tr><th><?php echo $label; ?></th><td><?php echo sale_invoice_escape(sale_invoice_money(sale_invoice_minor((string) $oldValue, $model['precision']), $model['currency'], $model['precision'])); ?></td><td><?php echo sale_invoice_escape(sale_invoice_money($newModel[$key], $model['currency'], $model['precision'])); ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <?php if (!empty($pendingOverwrite['unavailable'])): ?><p role="status"><?php echo sale_invoice_escape($pendingOverwrite['unavailable']); ?></p><?php endif; ?>
        <form method="post" action="sale-invoice.php?id=<?php echo (int) $orderId; ?>">
            <input type="hidden" name="csrf_token" value="<?php echo sale_invoice_escape($csrf); ?>">
            <input type="hidden" name="confirmation_token" value="<?php echo sale_invoice_escape($pendingOverwrite['token']); ?>">
            <button class="button" name="action" value="confirm_order" <?php echo !empty($pendingOverwrite['unavailable']) ? 'disabled' : ''; ?>>Confirm overwrite order</button>
            <button class="button secondary" name="action" value="discard_order">Keep original order and continue</button>
        </form>
        <p>If a request timed out, retry this same confirmation. Before discarding an uncertain attempt, check WooCommerce for the operation result.</p>
    </section>
    <?php endif; ?>
    <?php if ($ready): ?>
    <div class="layout">
        <section class="panel" aria-labelledby="edit-heading">
            <h2 id="edit-heading">Invoice details</h2>
            <?php if ($draft): ?><p class="muted">Draft saved <?php echo sale_invoice_escape($draft['updated_at']); ?> by <?php echo sale_invoice_escape($draft['updated_by']); ?>.</p><?php endif; ?>
            <form id="invoiceForm" data-precision="<?php echo $model['precision']; ?>" data-total="<?php echo $model['total']; ?>" data-currency="<?php echo sale_invoice_escape($model['currency']); ?>" data-stale="<?php echo $model['issues'] ? '1' : '0'; ?>" method="POST" enctype="multipart/form-data" action="sale-invoice.php?id=<?php echo (int) $orderId; ?>">
                <input type="hidden" name="csrf_token" value="<?php echo sale_invoice_escape($csrf); ?>">
                <fieldset><legend>Invoice amounts</legend>
                    <p>The total is calculated from these amounts. Save/PDF ask whether to apply a changed total to the order.</p>
                    <input type="hidden" name="invoice[amounts][currency]" value="<?php echo sale_invoice_escape(is_string($fields['amounts']['currency'] ?? null) ? $fields['amounts']['currency'] : $model['currency']); ?>">
                    <?php foreach ($model['items'] as $item): ?>
                        <?php $quantity = $fields['amounts']['quantities'][$item['id']] ?? (string) $item['quantity']; ?>
                        <input type="hidden" name="invoice[amounts][quantities][<?php echo $item['id']; ?>]" value="<?php echo sale_invoice_escape(is_string($quantity) ? $quantity : (string) $item['quantity']); ?>">
                        <label for="invoice-item-<?php echo $item['id']; ?>"><?php echo sale_invoice_escape($item['name']); ?> <span class="muted">(quantity <?php echo sale_invoice_escape($item['quantity']); ?>)</span>
                            <?php $amount = $fields['amounts']['items'][$item['id']] ?? sale_invoice_decimal($item['subtotal'], $model['precision']); ?>
                            <input type="text" inputmode="decimal" id="invoice-item-<?php echo $item['id']; ?>" name="invoice[amounts][items][<?php echo $item['id']; ?>]" data-line-amount required value="<?php echo sale_invoice_escape(is_string($amount) ? $amount : ''); ?>">
                        </label>
                    <?php endforeach; ?>
                    <p class="invoice-summary"><strong>Subtotal</strong><output id="invoiceSubtotal"><?php echo sale_invoice_escape(sale_invoice_money($model['subtotal'], $model['currency'], $model['precision'])); ?></output></p>
                    <?php foreach (['discount'=>'Discount', 'fees'=>'Fees', 'shipping'=>'Shipping', 'tax'=>'Tax'] as $key=>$label): ?>
                        <?php $amount = $fields['amounts'][$key] ?? sale_invoice_decimal($model[$key], $model['precision']); ?>
                        <label for="invoice-amount-<?php echo $key; ?>"><?php echo $label; ?><input type="text" inputmode="decimal" id="invoice-amount-<?php echo $key; ?>" name="invoice[amounts][<?php echo $key; ?>]" data-summary-amount="<?php echo $key; ?>" required value="<?php echo sale_invoice_escape(is_string($amount) ? $amount : ''); ?>"></label>
                    <?php endforeach; ?>
                    <p class="invoice-summary"><strong>Invoice total (calculated)</strong><output id="invoice-total"><?php echo sale_invoice_escape(sale_invoice_money($model['total'],$model['currency'],$model['precision'])); ?></output></p>
                    <p class="invoice-summary"><strong>WooCommerce order total</strong><strong><?php echo sale_invoice_escape(sale_invoice_money($model['order_total'], $model['currency'], $model['precision'])); ?></strong></p>
                    <p id="invoiceBalance" role="status" class="balance-warning"><?php echo sale_invoice_escape($model['issues'] ? implode(' ', $model['issues']) : ($model['difference'] ? 'Adjust the breakdown to match the invoice total. Difference: ' . sale_invoice_money($model['difference'], $model['currency'], $model['precision']) : 'Amounts match the invoice total.')); ?></p>
                    <button class="button secondary" type="submit" name="action" value="reset_amounts" formnovalidate>Reset amounts from order</button>
                    <button class="button secondary" type="submit" name="action" value="prepare_order" data-requires-balance>Overwrite WooCommerce order from invoice…</button>
                </fieldset>
                <fieldset><legend>Terms template</legend>
                    <p><a href="sale-invoice-terms.php" target="_blank" rel="noopener">Manage saved T&amp;C templates</a></p>
                    <?php foreach (['custom'=>'Current / Custom'] + SALE_INVOICE_TERMS_TYPES as $key=>$label): ?>
                        <label class="terms-radio"><input type="radio" name="invoice[terms_template]" value="<?php echo $key; ?>" <?php echo ($fields['terms_template'] ?? 'custom') === $key ? 'checked' : ''; ?> <?php echo $key !== 'custom' && !isset($termsTemplates[$key]) ? 'disabled' : ''; ?>><?php echo $label; ?></label>
                    <?php endforeach; ?>
                    <p>Choosing a template fills Terms below. You can edit that wording for this invoice only.</p>
                </fieldset>
                <script type="application/json" id="invoiceTermsData"><?php echo json_encode($termsTemplates, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE); ?></script>
                <?php foreach (['invoice_number'  => 'Invoice number', 'invoice_date' => 'Invoice date', 'customer_details' => 'Customer details',
                    'business_address' => 'Business address', 'contact_name' => 'Contact name', 'contact_phone' => 'Contact phone', 'notes' => 'Notes', 'terms' => 'Terms'] as $key => $label): ?>
                    <label for="invoice-<?php echo $key; ?>"><?php echo $label; ?>
                    <?php if (in_array($key, ['customer_details', 'business_address', 'notes', 'terms'], true)): ?>
                        <textarea id="invoice-<?php echo $key; ?>" name="invoice[<?php echo $key; ?>]" rows="<?php echo $key === 'terms' ? 7 : 4; ?>" maxlength="<?php echo SALE_INVOICE_FIELDS[$key]; ?>"<?php if ($key === 'customer_details'): ?> required<?php endif; ?>><?php echo sale_invoice_escape($fields[$key]); ?></textarea>
                    <?php else: ?>
                        <input id="invoice-<?php echo $key; ?>" type="<?php echo $key === 'invoice_date' ? 'date' : 'text'; ?>" name="invoice[<?php echo $key; ?>]" value="<?php echo sale_invoice_escape($fields[$key]); ?>" maxlength="<?php echo SALE_INVOICE_FIELDS[$key]; ?>"<?php if (in_array($key, ['invoice_number', 'invoice_date'], true)): ?> required<?php endif; ?>>
                    <?php endif; ?></label>
                    <?php if ($key === 'invoice_date'): ?>
                        <?php $logoMode = sale_invoice_get_logo_mode(); ?>
                        <?php $customLogoPreview = sale_invoice_logo_data_uri(); ?>
                        <div class="logo-upload-field">
                            <strong>Company Invoice Logo</strong>
                            <p class="muted">Choose the emblem displayed beside the DARDINI DESIGNS heading. The heading itself always remains visible.</p>

                            <div class="logo-choice">
                                <label class="logo-radio">
                                    <input type="radio" name="logo_mode" value="default" <?php echo $logoMode === 'default' ? 'checked' : ''; ?>>
                                    <span>Default Logo</span>
                                </label>
                                <div class="current-logo default-logo-preview">
                                    <img src="data:image/svg+xml;base64,<?php echo base64_encode(file_get_contents(__DIR__ . '/assets/invoice-emblem.svg')); ?>" alt="Default Dardini Designs logo">
                                </div>
                            </div>

                            <?php if ($customLogoPreview !== null): ?>
                                <div class="logo-choice">
                                    <label class="logo-radio">
                                        <input type="radio" name="logo_mode" value="custom" <?php echo $logoMode === 'custom' ? 'checked' : ''; ?>>
                                        <span>Custom Logo</span>
                                    </label>
                                    <div class="current-logo">
                                        <img src="<?php echo sale_invoice_escape($customLogoPreview); ?>" alt="Uploaded custom logo preview">
                                    </div>
                                </div>
                            <?php else: ?>
                                <p class="muted">Upload a custom logo below to make the Custom Logo option available.</p>
                            <?php endif; ?>

                            <button type="submit" class="button secondary" name="action" value="set_logo_mode">Apply Logo Selection</button>
                            <hr>
                            <label for="invoice-logo">Upload / Replace Custom Logo</label>
                            <input type="file" id="invoice-logo" name="invoice_logo" accept=".svg,.png,.jpg,.jpeg,.webp,image/svg+xml,image/png,image/jpeg,image/webp">
                            <button type="submit" class="button secondary" name="action" value="upload_logo">Upload Logo</button>
                            <p class="muted">SVG, PNG, JPG or WebP. Maximum 3 MB. Uploading displays a preview but does not automatically select the custom logo.</p>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
                <div class="actions"><button class="button secondary" name="action" value="preview">Update preview</button><button class="button" name="action" value="save" data-requires-balance>Save draft</button><button class="button download" name="action" value="download" data-requires-balance>Download PDF</button></div>
                <p class="muted">Downloading also saves your text draft. The WooCommerce order is unchanged.</p>
            </form>
        </section>
        <section class="invoice-document" aria-label="Invoice document">
            <p class="muted preview-hint">Scroll sideways to view the full invoice on smaller screens.</p>
            <div class="document-scroll" tabindex="0" role="region" aria-label="Scrollable invoice preview"><iframe title="Invoice document preview" sandbox="" srcdoc="<?php echo sale_invoice_escape($preview); ?>"></iframe></div>
        </section>
    </div>
    <?php endif; ?>
</main>
</body>
</html>
