<?php

require_once 'auth.php';
requireLogin();
handleLogout();
require_once 'wc_admin_api.php';
require_once 'sale-dashboard-helpers.php';

$selected_rep = trim((string) ($_GET['sale_rep'] ?? ''));
$analytics = build_sale_analytics([]);
$sale_reps = [];
$load_error = '';

try {
    $orders = fetch_all_sale_orders(sale_analytics_date_range());
    $sale_reps = sale_order_reps($orders);
    if ($selected_rep !== '' && !in_array($selected_rep, $sale_reps, true)) {
        $selected_rep = '';
    }
    $analytics = build_sale_analytics($orders, $selected_rep);
} catch (WCAdminApiException $e) {
    if (function_exists('admin_report_exception')) admin_report_exception($e);
    $load_error = $e->getMessage();
}

function analytics_money($amount, $currency)
{
    return htmlspecialchars($currency . ' ' . number_format((float) $amount, 2), ENT_QUOTES, 'UTF-8');
}

$currencies = $analytics['currencies'] ?: ['USD'];
?>
<!DOCTYPE html>
<html lang="en"><head>
<?php if (function_exists('admin_error_reporter_script')) admin_error_reporter_script(); ?><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>WooCommerce Analytics - Dardini Designs</title>
<style>
*{box-sizing:border-box}body{margin:0;font-family:'Athena Light',Arial,sans-serif;background:#f2f0eb;color:#333}.container{max-width:1450px;margin:auto;padding:30px 20px}.header,.panel,.kpi{background:#fff;border-radius:8px;padding:20px;box-shadow:0 2px 8px rgba(0,0,0,.1);margin-bottom:20px}.header{display:flex;justify-content:space-between;align-items:center;gap:15px}h1{margin:0;color:#b3a08e}h2{color:#b3a08e}.header p{margin:7px 0 0;color:#666}.actions{display:flex;gap:10px;flex-wrap:wrap}.btn{display:inline-block;padding:10px 15px;border:0;border-radius:5px;text-decoration:none;cursor:pointer;font:inherit;color:#fff;background:#0c5a7a}.btn.secondary{background:#6c757d}.filter{display:flex;gap:12px;align-items:end;flex-wrap:wrap}.filter div{min-width:220px}.filter label{display:block;font-weight:600;margin-bottom:6px}.filter select{width:100%;padding:10px;border:1px solid #ccc;border-radius:5px;font:inherit}.message{padding:14px;border-radius:5px;margin-bottom:20px;background:#f8d7da;color:#721c24}.kpi-grid{display:grid;grid-template-columns:repeat(4,minmax(170px,1fr));gap:15px;margin-bottom:20px}.kpi{border-top:4px solid #0c5a7a}.kpi-label{color:#666;font-size:.9rem}.kpi-value{display:block;font-size:1.65rem;margin:7px 0}.kpi-change{font-size:.85rem;color:#666}.analytics-grid{display:grid;grid-template-columns:2fr 1fr;gap:20px}.chart-scroll,.table-wrap{overflow-x:auto}.trend-chart{width:100%;min-width:760px;height:auto}.trend-line{fill:none;stroke:#0c5a7a;stroke-width:4}.trend-dot{fill:#b3a08e;stroke:#fff;stroke-width:2}.chart-label{font-size:12px;fill:#666;text-anchor:middle}.status-row{margin-bottom:14px}.status-heading{display:flex;justify-content:space-between;margin-bottom:5px;text-transform:capitalize}.status-track{height:12px;border-radius:8px;background:#eee;overflow:hidden}.status-fill{height:100%;background:#0c5a7a;border-radius:8px}table{width:100%;border-collapse:collapse;min-width:650px}th{background:#b3a08e;color:#fff;text-align:left;padding:12px}td{padding:12px;border-bottom:1px solid #eee;vertical-align:top}.currency-block+.currency-block{border-top:1px solid #ddd;padding-top:20px;margin-top:20px}@media(max-width:900px){.header{align-items:flex-start;flex-direction:column}.kpi-grid{grid-template-columns:1fr 1fr}.analytics-grid{grid-template-columns:1fr}}@media(max-width:520px){.kpi-grid{grid-template-columns:1fr}}
</style></head><body><div class="container">
<div class="header"><div><h1>Analytics</h1><p>Rolling 12 months · processing and completed orders · monthly comparison</p></div><div class="actions"><a class="btn" href="sale-dashboard.php">Sale Dashboard</a><a class="btn secondary" href="products.php">← Products</a></div></div>
<div class="panel"><form method="GET" class="filter"><div><label for="sale_rep">Sale Rep</label><select id="sale_rep" name="sale_rep"><option value="">All reps</option><?php foreach($sale_reps as $rep): ?><option value="<?php echo htmlspecialchars($rep,ENT_QUOTES,'UTF-8'); ?>" <?php echo $selected_rep===$rep?'selected':''; ?>><?php echo htmlspecialchars($rep,ENT_QUOTES,'UTF-8'); ?></option><?php endforeach; ?></select></div><div class="actions"><button class="btn" type="submit">Apply</button><a class="btn secondary" href="sale-analytics.php">Clear</a></div></form></div>
<?php if($load_error): ?><div class="message"><?php echo htmlspecialchars($load_error,ENT_QUOTES,'UTF-8'); ?></div><?php else: ?>
<?php foreach($currencies as $currency): $current=$analytics['current'][$currency]??sale_analytics_empty_money();$previous=$analytics['previous'][$currency]??sale_analytics_empty_money(); ?>
<div class="currency-block"><?php if(count($currencies)>1): ?><h2><?php echo htmlspecialchars($currency,ENT_QUOTES,'UTF-8'); ?> Analytics</h2><?php endif; ?><div class="kpi-grid">
<div class="kpi"><span class="kpi-label">Net Revenue</span><strong class="kpi-value"><?php echo analytics_money($current['net'],$currency); ?></strong><span class="kpi-change"><?php echo sale_analytics_change($current['net'],$previous['net']); ?> vs previous month-to-date</span></div>
<div class="kpi"><span class="kpi-label">Paid Orders</span><strong class="kpi-value"><?php echo (int)$current['orders']; ?></strong><span class="kpi-change"><?php echo sale_analytics_change($current['orders'],$previous['orders']); ?> vs previous month-to-date</span></div>
<div class="kpi"><span class="kpi-label">Average Order Value</span><strong class="kpi-value"><?php echo analytics_money($current['aov'],$currency); ?></strong><span class="kpi-change"><?php echo sale_analytics_change($current['aov'],$previous['aov']); ?> vs previous month-to-date</span></div>
<div class="kpi"><span class="kpi-label">Refunds</span><strong class="kpi-value"><?php echo analytics_money($current['refunds'],$currency); ?></strong><span class="kpi-change"><?php echo sale_analytics_change($current['refunds'],$previous['refunds']); ?> vs previous month-to-date</span></div>
</div></div><?php endforeach; ?>
<div class="analytics-grid"><div class="panel"><h2>Monthly Net Revenue</h2><?php foreach($currencies as $currency): $values=[];foreach($analytics['months'] as $month)$values[]=(float)($month['currencies'][$currency]['net']??0);$max=max(1,max($values));$points=[];foreach($values as $index=>$value)$points[]=(40+$index*100).','.(215-($value/$max*170)); ?><?php if(count($currencies)>1): ?><h3><?php echo htmlspecialchars($currency,ENT_QUOTES,'UTF-8'); ?></h3><?php endif; ?><div class="chart-scroll"><svg class="trend-chart" viewBox="0 0 1180 260" role="img" aria-label="<?php echo htmlspecialchars($currency,ENT_QUOTES,'UTF-8'); ?> monthly net revenue"><line x1="40" y1="215" x2="1140" y2="215" stroke="#ddd"></line><polyline class="trend-line" points="<?php echo implode(' ',$points); ?>"></polyline><?php $index=0;foreach($analytics['months'] as $month):$value=$values[$index];$x=40+$index*100;$y=215-($value/$max*170); ?><circle class="trend-dot" cx="<?php echo $x; ?>" cy="<?php echo $y; ?>" r="6"><title><?php echo htmlspecialchars($month['label'].': '.$currency.' '.number_format($value,2),ENT_QUOTES,'UTF-8'); ?></title></circle><text class="chart-label" x="<?php echo $x; ?>" y="242"><?php echo htmlspecialchars(substr($month['label'],0,3),ENT_QUOTES,'UTF-8'); ?></text><?php $index++;endforeach; ?></svg></div><?php endforeach; ?></div>
<div class="panel"><h2>Order Status Mix</h2><?php $status_max=max(1,$analytics['statuses']?max($analytics['statuses']):1);if(!$analytics['statuses']): ?><p>No orders in this period.</p><?php endif;foreach($analytics['statuses'] as $status=>$count): ?><div class="status-row"><div class="status-heading"><span><?php echo htmlspecialchars(str_replace('-',' ',$status),ENT_QUOTES,'UTF-8'); ?></span><strong><?php echo (int)$count; ?></strong></div><div class="status-track"><div class="status-fill" style="width:<?php echo round($count/$status_max*100,1); ?>%"></div></div></div><?php endforeach; ?></div></div>
<div class="analytics-grid"><div class="panel table-wrap"><h2>Top Products</h2><table><thead><tr><th>Product</th><th>Units</th><?php foreach($currencies as $currency): ?><th>Gross <?php echo htmlspecialchars($currency,ENT_QUOTES,'UTF-8'); ?></th><?php endforeach; ?></tr></thead><tbody><?php foreach(array_slice($analytics['products'],0,10) as $product): ?><tr><td><?php echo htmlspecialchars($product['name'],ENT_QUOTES,'UTF-8'); ?></td><td><?php echo (int)$product['quantity']; ?></td><?php foreach($currencies as $currency): ?><td><?php echo analytics_money($product['currencies'][$currency]??0,$currency); ?></td><?php endforeach; ?></tr><?php endforeach;if(!$analytics['products']): ?><tr><td colspan="<?php echo 2+count($currencies); ?>">No paid product sales.</td></tr><?php endif; ?></tbody></table></div>
<div class="panel table-wrap"><h2>Sale Rep Leaderboard</h2><table><thead><tr><th>Sale Rep</th><th>Currency</th><th>Orders</th><th>Gross</th><th>Refunds</th><th>Net</th><th>AOV</th></tr></thead><tbody><?php foreach($analytics['reps'] as $rep):foreach($rep['currencies'] as $currency=>$metrics): ?><tr><td><?php echo htmlspecialchars($rep['name'],ENT_QUOTES,'UTF-8'); ?></td><td><?php echo htmlspecialchars($currency,ENT_QUOTES,'UTF-8'); ?></td><td><?php echo (int)$metrics['orders']; ?></td><td><?php echo analytics_money($metrics['gross'],$currency); ?></td><td><?php echo analytics_money($metrics['refunds'],$currency); ?></td><td><?php echo analytics_money($metrics['net'],$currency); ?></td><td><?php echo analytics_money($metrics['aov'],$currency); ?></td></tr><?php endforeach;endforeach;if(!$analytics['reps']): ?><tr><td colspan="7">No paid sales.</td></tr><?php endif; ?></tbody></table></div></div>
<?php endif; ?></div></body></html>
