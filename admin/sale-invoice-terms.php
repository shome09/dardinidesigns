<?php
require_once __DIR__ . '/auth.php';
requireLogin();
handleLogout();
require_once __DIR__ . '/sale-dashboard-helpers.php';
require_once __DIR__ . '/includes/sale-invoice.php';
header('Cache-Control: no-store');
$csrf = sale_admin_csrf_token();
$actor = (string) ($_SESSION['admin_email'] ?? $_SESSION['admin_name'] ?? 'Admin');
$error = '';
$notice = '';
$templates = array_fill_keys(array_keys(SALE_INVOICE_TERMS_TYPES), sale_invoice_defaults(['id'=>0])['terms']);
try {
    if (!in_array($_SERVER['REQUEST_METHOD'], ['GET','POST'], true)) {
        header('Allow: GET, POST');
        throw new InvalidArgumentException('Method not allowed.', 405);
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try { verify_sale_admin_csrf(); }
        catch (InvalidArgumentException $exception) { throw new InvalidArgumentException($exception->getMessage(), 403); }
    }
    session_write_close();
    require_once __DIR__ . '/wc_admin_config.php';
    $templates = sale_invoice_load_terms_templates($conn, WC_STORE_URL);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (is_array($_POST['templates'] ?? null)) {
            foreach (SALE_INVOICE_TERMS_TYPES as $key=>$label) {
                if (is_string($_POST['templates'][$key] ?? null)) $templates[$key] = $_POST['templates'][$key];
            }
        }
        sale_invoice_save_terms_templates($conn, WC_STORE_URL, $_POST['templates'] ?? null, $actor);
        $templates = sale_invoice_load_terms_templates($conn, WC_STORE_URL);
        $notice = 'Templates saved. Existing invoice drafts keep their own wording. Reload an open invoice editor to use these updated templates.';
    }
} catch (InvalidArgumentException $exception) {
    http_response_code(in_array($exception->getCode(), [403, 405], true) ? $exception->getCode() : 400);
    $error = $exception->getMessage();
} catch (Throwable $exception) {
    if (function_exists('admin_report_exception')) admin_report_exception($exception);
    http_response_code(503);
    $error = $exception instanceof mysqli_sql_exception && $exception->getCode() === 1146
        ? 'Apply db_migrations/20261218_sale_invoice_terms_templates.sql to the configured Admin database first.'
        : 'Terms templates could not be loaded or saved. Please try again.';
}
?>
<!doctype html>
<html lang="en">
<head>
<?php if (function_exists('admin_error_reporter_script')) admin_error_reporter_script(); ?>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Invoice terms templates - Dardini Designs</title>
<style>
* { box-sizing: border-box; } body { margin: 0; background: #f2f0eb; color: #333; font: 14px/1.5 Arial, sans-serif; }
main { max-width: 1000px; margin: auto; padding: 24px; } header { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 16px; align-items: center; }
h1 { color: #756653; } .panel { background: #fff; padding: 24px; border: 1px solid #ddd7ce; border-radius: 6px; margin: 16px 0; }
label { display: block; font-weight: bold; margin-bottom: 6px; } textarea { width: 100%; resize: vertical; padding: 12px; font: inherit; border: 1px solid #b9b3aa; border-radius: 4px; }
.button { display: inline-block; background: #0c5a7a; color: #fff; border: 0; border-radius: 4px; padding: 10px 14px; text-decoration: none; font: inherit; cursor: pointer; }
.error { color: #8a2424; } .notice { color: #245832; } :focus-visible { outline: 3px solid #0c5a7a; outline-offset: 2px; }
@media(max-width:480px) { main { padding: 16px; } .panel { padding: 16px; } }
</style>
</head>
<body><main>
<header><h1>Invoice T&amp;C templates</h1><a class="button" href="sale-dashboard.php">Back to sales dashboard</a></header>
<p>These templates are shared by Admin users for this store. They initially use the existing terms wording. Replace it with your approved Builder, Fabricator and Homeowner terms.</p>
<p>Saving a template does not change terms already saved on an invoice.</p>
<?php if ($error !== ''): ?><p class="error" role="alert"><?php echo sale_invoice_escape($error); ?></p><?php endif; ?>
<?php if ($notice !== ''): ?><p class="notice" role="status"><?php echo sale_invoice_escape($notice); ?></p><?php endif; ?>
<form method="POST"><input type="hidden" name="csrf_token" value="<?php echo sale_invoice_escape($csrf); ?>">
<?php foreach (SALE_INVOICE_TERMS_TYPES as $key=>$label): ?>
<section class="panel"><label for="terms-<?php echo $key; ?>"><?php echo $label; ?> terms</label>
<textarea id="terms-<?php echo $key; ?>" name="templates[<?php echo $key; ?>]" maxlength="4000" rows="8" required><?php echo sale_invoice_escape($templates[$key]); ?></textarea></section>
<?php endforeach; ?>
<button class="button" type="submit">Save shared templates</button>
</form>
</main></body></html>
