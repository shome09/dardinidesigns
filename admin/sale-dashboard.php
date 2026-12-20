<?php

require_once 'auth.php';
requireLogin();
handleLogout();
require_once 'wc_admin_api.php';
require_once 'sale-dashboard-helpers.php';

$statuses = ['pending', 'processing', 'on-hold', 'completed', 'cancelled', 'refunded', 'failed', 'trash'];
$default_from = date('Y-m-d', strtotime('-29 days'));
$filters = [
    'date_from' => trim((string) ($_GET['date_from'] ?? $default_from)),
    'date_to'   => trim((string) ($_GET['date_to'] ?? date('Y-m-d'))),
    'status'    => trim((string) ($_GET['status'] ?? '')),
    'sale_rep'  => trim((string) ($_GET['sale_rep'] ?? '')),
    'search'    => trim((string) ($_GET['search'] ?? '')),
];

if ($filters['status'] !== '' && !in_array($filters['status'], $statuses, true)) {
    $filters['status'] = '';
}

$message = $_SESSION['sale_dashboard_message'] ?? null;
unset($_SESSION['sale_dashboard_message']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'trash_order') {
    try {
        verify_sale_admin_csrf();
        $order_id = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$order_id) {
            throw new InvalidArgumentException('Invalid order number.');
        }
        trash_order($order_id);
        $_SESSION['sale_dashboard_message'] = ['type' => 'success', 'text' => 'Order #' . $order_id . ' moved to trash.'];
    } catch (InvalidArgumentException | WCAdminApiException $e) {
        if (function_exists('admin_report_exception')) admin_report_exception($e);
        $_SESSION['sale_dashboard_message'] = ['type' => 'error', 'text' => $e->getMessage()];
    }
    header('Location: sale-dashboard.php');
    exit;
}

$orders = [];
$load_error = '';
try {
    $orders = fetch_all_sale_orders($filters);
    $sale_reps = sale_order_reps($orders);
    $orders = filter_sale_orders($orders, $filters);
} catch (WCAdminApiException $e) {
    if (function_exists('admin_report_exception')) admin_report_exception($e);
    $sale_reps = [];
    $load_error = $e->getMessage();
}

if (isset($_GET['export']) && $_GET['export'] === 'csv' && $load_error === '') {
    stream_sale_orders_csv($orders, $filters);
}

$per_page = 25;
$total_orders = count($orders);
$total_pages = max(1, (int) ceil($total_orders / $per_page));
$page = min($total_pages, max(1, (int) ($_GET['page'] ?? 1)));
$visible_orders = array_slice($orders, ($page - 1) * $per_page, $per_page);
$filter_query = $filters;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php if (function_exists('admin_error_reporter_script')) admin_error_reporter_script(); ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sale Dashboard - Dardini Designs</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: 'Athena Light', Arial, sans-serif; background: #f2f0eb; color: #333; }
        .container { max-width: 1450px; margin: 0 auto; padding: 30px 20px; }
        .header, .panel { background: #fff; border-radius: 8px; padding: 20px; box-shadow: 0 2px 8px rgba(0,0,0,.1); margin-bottom: 20px; }
        .header { display: flex; justify-content: space-between; align-items: center; gap: 15px; }
        h1 { margin: 0; color: #b3a08e; }
        .actions { display: flex; gap: 10px; flex-wrap: wrap; }
        .btn { display: inline-block; padding: 10px 15px; border: 0; border-radius: 5px; text-decoration: none; cursor: pointer; font: inherit; color: #fff; background: #0c5a7a; }
        .btn.secondary { background: #6c757d; }
        .btn.success { background: #28a745; }
        .btn.danger { background: #dc3545; padding: 7px 10px; }
        .btn.print { display: block; width: fit-content; margin-top: 10px; background: #218838; color: #fff; }
        .btn.print:hover { background: #19692c; }
        .btn.print:focus-visible { outline: 3px solid #0c5a7a; outline-offset: 3px; }
        .filters { display: grid; grid-template-columns: repeat(5, minmax(150px, 1fr)); gap: 12px; align-items: end; }
        label { display: block; font-weight: 600; margin-bottom: 6px; }
        input, select { width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 5px; font: inherit; }
        .message { padding: 14px; border-radius: 5px; margin-bottom: 20px; }
        .success { background-color: #d4edda; color: #155724; }
        .error { background-color: #f8d7da; color: #721c24; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 1050px; }
        th { background: #b3a08e; color: #fff; text-align: left; padding: 12px; }
        td { padding: 12px; border-bottom: 1px solid #eee; vertical-align: top; }
        .status { text-transform: capitalize; white-space: nowrap; }
        .pagination { display: flex; gap: 6px; justify-content: center; margin-top: 20px; flex-wrap: wrap; }
        .pagination a, .pagination span { padding: 7px 11px; border-radius: 4px; text-decoration: none; background: #eee; color: #333; }
        .pagination .current { background: #0c5a7a; color: #fff; }
        @media (max-width: 900px) { .filters { grid-template-columns: 1fr 1fr; } .header { align-items: flex-start; flex-direction: column; } }
        @media (max-width: 520px) { .filters { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <div><h1>Sale Dashboard</h1><p><?php echo $total_orders; ?> matching WooCommerce order<?php echo $total_orders === 1 ? '' : 's'; ?></p></div>
        <div class="actions">
            <a class="btn" href="sale-create.php">Make a Sale</a>
            <a class="btn" href="sale-analytics.php">Analytics</a>
            <a class="btn success" href="?<?php echo htmlspecialchars(http_build_query(array_merge($filters, ['export' => 'csv'])), ENT_QUOTES, 'UTF-8'); ?>">Export CSV</a>
            <a class="btn secondary" href="products.php">← Products</a>
        </div>
    </div>

    <?php if ($message): ?><div class="message <?php echo $message['type']; ?>"><?php echo htmlspecialchars($message['text'], ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
    <?php if ($load_error): ?><div class="message error"><?php echo htmlspecialchars($load_error, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>

    <div class="panel">
        <form method="GET" class="filters">
            <div><label for="date_from">From</label><input type="date" id="date_from" name="date_from" value="<?php echo htmlspecialchars($filters['date_from'], ENT_QUOTES, 'UTF-8'); ?>"></div>
            <div><label for="date_to">To</label><input type="date" id="date_to" name="date_to" value="<?php echo htmlspecialchars($filters['date_to'], ENT_QUOTES, 'UTF-8'); ?>"></div>
            <div><label for="status">Status</label><select id="status" name="status"><option value="">All statuses</option><?php foreach ($statuses as $status): ?><option value="<?php echo $status; ?>" <?php echo $filters['status'] === $status ? 'selected' : ''; ?>><?php echo ucwords(str_replace('-', ' ', $status)); ?></option><?php endforeach; ?></select></div>
            <div><label for="sale_rep">Sale Rep</label><select id="sale_rep" name="sale_rep"><option value="">All reps</option><?php foreach ($sale_reps as $rep): ?><option value="<?php echo htmlspecialchars($rep, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $filters['sale_rep'] === $rep ? 'selected' : ''; ?>><?php echo htmlspecialchars($rep, ENT_QUOTES, 'UTF-8'); ?></option><?php endforeach; ?></select></div>
            <div><label for="search">Search</label><input type="search" id="search" name="search" value="<?php echo htmlspecialchars($filters['search'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="Order, customer, price"></div>
            <div class="actions"><button class="btn" type="submit">Apply Filters</button><a class="btn secondary" href="sale-dashboard.php">Clear</a></div>
        </form>
    </div>

    <div class="panel table-wrap">
        <table>
            <thead><tr><th>Order</th><th>Date</th><th>Status</th><th>Customer</th><th>Products</th><th>Total</th><th>Payment</th><th>Sale Rep</th><th>Actions</th></tr></thead>
            <tbody>
            <?php if (!$visible_orders): ?><tr><td colspan="9">No matching orders found.</td></tr><?php endif; ?>
            <?php foreach ($visible_orders as $order): ?>
                <tr>
                    <td><strong>#<?php echo htmlspecialchars($order['number'] ?? $order['id'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                    <td><?php echo htmlspecialchars(date('M j, Y g:i a', strtotime($order['date_created'])), ENT_QUOTES, 'UTF-8'); ?></td>
                    <td class="status"><?php echo htmlspecialchars(str_replace('-', ' ', $order['status']), ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars(sale_order_customer_name($order), ENT_QUOTES, 'UTF-8'); ?><br><small><?php echo htmlspecialchars($order['billing']['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?></small></td>
                    <td><?php echo htmlspecialchars(implode(', ', array_map(function ($item) { return ($item['name'] ?? 'Product') . ' × ' . ($item['quantity'] ?? 0); }, $order['line_items'] ?? [])), ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars(($order['currency_symbol'] ?? '$') . number_format((float) $order['total'], 2), ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars($order['payment_method_title'] ?? '—', ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars((string) sale_order_meta($order, '_sale_rep', '—'), ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><div class="actions"><a class="btn" href="sale-order.php?id=<?php echo (int) $order['id']; ?>">Edit</a><form method="POST" onsubmit="return confirm('Move order #<?php echo htmlspecialchars($order['number'] ?? $order['id'], ENT_QUOTES, 'UTF-8'); ?> to trash?');"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(sale_admin_csrf_token(), ENT_QUOTES, 'UTF-8'); ?>"><input type="hidden" name="action" value="trash_order"><input type="hidden" name="order_id" value="<?php echo (int) $order['id']; ?>"><button class="btn danger" type="submit">Trash</button></form></div><a class="btn print" href="sale-invoice.php?id=<?php echo (int) $order['id']; ?>" aria-label="Print invoice for order <?php echo htmlspecialchars($order['number'] ?? $order['id'], ENT_QUOTES, 'UTF-8'); ?>">Print</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php if ($total_pages > 1): ?><div class="pagination"><?php for ($i = 1; $i <= $total_pages; $i++): ?><?php if ($i === $page): ?><span class="current"><?php echo $i; ?></span><?php else: ?><a href="?<?php echo htmlspecialchars(http_build_query(array_merge($filter_query, ['page' => $i])), ENT_QUOTES, 'UTF-8'); ?>"><?php echo $i; ?></a><?php endif; ?><?php endfor; ?></div><?php endif; ?>
    </div>
</div>
</body>
</html>
