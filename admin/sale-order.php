<?php

require_once 'auth.php';
requireLogin();
handleLogout();
require_once 'wc_admin_api.php';
require_once 'sale-dashboard-helpers.php';

$order_id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$order_id) {
    header('Location: sale-dashboard.php');
    exit;
}

function order_edit_text($value)
{
    return trim((string) $value);
}

function order_edit_amount($value, $label, $allow_negative = false)
{
    $pattern = $allow_negative ? '/^-?\d+(?:\.\d{1,2})?$/' : '/^\d+(?:\.\d{1,2})?$/' ;
    $value = order_edit_text($value);
    if (!preg_match($pattern, $value)) {
        throw new InvalidArgumentException($label . ' must be a valid amount with no more than two decimal places.');
    }
    return number_format((float) $value, 2, '.', '');
}

function order_edit_items($rows, $type)
{
    $result = [];
    foreach (($rows ?? []) as $row) {
        $id = (int) ($row['id'] ?? 0);
        if (!empty($row['delete'])) {
            if ($id > 0) {
                $result[] = ['id' => $id, 'quantity' => 0];
            }
            continue;
        }

        if ($type === 'line_items') {
            $product_id = (int) ($row['product_id'] ?? 0);
            if ($id <= 0 && $product_id <= 0) continue;
            $quantity = filter_var($row['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$quantity) throw new InvalidArgumentException('Product quantities must be whole numbers greater than zero.');
            $item = ['quantity' => $quantity, 'subtotal' => order_edit_amount($row['subtotal'] ?? '', 'Product subtotal'), 'total' => order_edit_amount($row['total'] ?? '', 'Product total')];
            $id > 0 ? $item['id'] = $id : $item['product_id'] = $product_id;
        } elseif ($type === 'shipping_lines') {
            if ($id <= 0 && order_edit_text($row['method_title'] ?? '') === '') continue;
            $item = ['method_title' => order_edit_text($row['method_title'] ?? ''), 'method_id' => order_edit_text($row['method_id'] ?? 'flat_rate'), 'total' => order_edit_amount($row['total'] ?? '', 'Shipping total')];
            if ($id > 0) $item['id'] = $id;
        } elseif ($type === 'fee_lines') {
            if ($id <= 0 && order_edit_text($row['name'] ?? '') === '') continue;
            $item = ['name' => order_edit_text($row['name'] ?? ''), 'tax_status' => in_array($row['tax_status'] ?? '', ['taxable', 'none'], true) ? $row['tax_status'] : 'none', 'total' => order_edit_amount($row['total'] ?? '', 'Fee total', true)];
            if ($id > 0) $item['id'] = $id;
        } elseif ($type === 'coupon_lines') {
            if ($id <= 0 && order_edit_text($row['code'] ?? '') === '') continue;
            $item = ['code' => order_edit_text($row['code'] ?? ''), 'discount' => order_edit_amount($row['discount'] ?? '0', 'Coupon discount')];
            if ($id > 0) $item['id'] = $id;
        } else {
            if ($id <= 0 && order_edit_text($row['label'] ?? '') === '') continue;
            $item = ['rate_id' => (int) ($row['rate_id'] ?? 0), 'label' => order_edit_text($row['label'] ?? ''), 'tax_total' => order_edit_amount($row['tax_total'] ?? '0', 'Tax total'), 'shipping_tax_total' => order_edit_amount($row['shipping_tax_total'] ?? '0', 'Shipping tax total')];
            if ($id > 0) $item['id'] = $id;
        }
        $result[] = $item;
    }
    return $result;
}

$message = $_SESSION['sale_order_message'][$order_id] ?? null;
unset($_SESSION['sale_order_message'][$order_id]);
$order = ['id' => $order_id, 'number' => $order_id];

try {
    $order = get_order($order_id);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_sale_admin_csrf();
        $action = $_POST['action'] ?? '';

        if ($action === 'update_order') {
            $allowed_statuses = ['pending', 'processing', 'on-hold', 'completed', 'cancelled', 'refunded', 'failed'];
            $status = order_edit_text($_POST['status'] ?? '');
            if (!in_array($status, $allowed_statuses, true)) throw new InvalidArgumentException('Invalid order status.');

            $address_fields = ['first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country'];
            $billing = [];
            $shipping = [];
            foreach ($address_fields as $field) {
                $billing[$field] = order_edit_text($_POST['billing'][$field] ?? '');
                $shipping[$field] = order_edit_text($_POST['shipping'][$field] ?? '');
            }
            $billing['email'] = order_edit_text($_POST['billing']['email'] ?? '');
            $billing['phone'] = order_edit_text($_POST['billing']['phone'] ?? '');
            if ($billing['email'] !== '' && !filter_var($billing['email'], FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Enter a valid billing email.');

            $sale_rep_meta = ['key' => '_sale_rep', 'value' => order_edit_text($_POST['sale_rep'] ?? '')];
            foreach (($order['meta_data'] ?? []) as $meta) {
                if (($meta['key'] ?? '') === '_sale_rep' && !empty($meta['id'])) $sale_rep_meta['id'] = (int) $meta['id'];
            }

            $customer_id = filter_var($_POST['customer_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            $payload = [
                'status' => $status, 'customer_id' => $customer_id === false ? 0 : $customer_id,
                'billing' => $billing, 'shipping' => $shipping,
                'customer_note' => order_edit_text($_POST['customer_note'] ?? ''),
                'payment_method' => order_edit_text($_POST['payment_method'] ?? ''),
                'payment_method_title' => order_edit_text($_POST['payment_method_title'] ?? ''),
                'transaction_id' => order_edit_text($_POST['transaction_id'] ?? ''),
                'meta_data' => [$sale_rep_meta],
                'line_items' => order_edit_items($_POST['line_items'] ?? [], 'line_items'),
                'shipping_lines' => order_edit_items($_POST['shipping_lines'] ?? [], 'shipping_lines'),
                'fee_lines' => order_edit_items($_POST['fee_lines'] ?? [], 'fee_lines'),
                'coupon_lines' => order_edit_items($_POST['coupon_lines'] ?? [], 'coupon_lines'),
            ];
            update_order($order_id, $payload);
            $_SESSION['sale_order_message'][$order_id] = ['type' => 'success', 'text' => 'Order updated successfully.'];
        } elseif ($action === 'add_note') {
            $note = order_edit_text($_POST['note'] ?? '');
            if ($note === '') throw new InvalidArgumentException('Enter an order note.');
            create_order_note($order_id, ['note' => $note, 'customer_note' => !empty($_POST['customer_note'])]);
            $_SESSION['sale_order_message'][$order_id] = ['type' => 'success', 'text' => 'Order note added.'];
        } elseif ($action === 'refund_order') {
            $amount = order_edit_amount($_POST['amount'] ?? '', 'Refund amount');
            $remaining_refundable = max(0, (float) $order['total'] - abs((float) ($order['total_refunded'] ?? 0)));
            if ((float) $amount <= 0 || (float) $amount > $remaining_refundable) throw new InvalidArgumentException('Refund amount must be greater than zero and cannot exceed the remaining refundable total.');
            $line_items = [];
            foreach (($_POST['refund_items'] ?? []) as $item_id => $row) {
                $quantity = (int) ($row['quantity'] ?? 0);
                $refund_total = (float) ($row['refund_total'] ?? 0);
                if ($quantity > 0 || $refund_total > 0) {
                    $line_items[] = ['id' => (int) $item_id, 'quantity' => $quantity, 'refund_total' => number_format($refund_total, 2, '.', '')];
                }
            }
            create_order_refund($order_id, ['amount' => $amount, 'reason' => order_edit_text($_POST['reason'] ?? ''), 'api_refund' => false, 'restock_items' => !empty($_POST['restock_items']), 'line_items' => $line_items]);
            $_SESSION['sale_order_message'][$order_id] = ['type' => 'success', 'text' => 'Manual refund recorded.'];
        } else {
            throw new InvalidArgumentException('Invalid order action.');
        }

        header('Location: sale-order.php?id=' . $order_id);
        exit;
    }

    $notes = get_order_notes($order_id);
    $refunds = get_order_refunds($order_id);
    $products = get_products();
    $customers = get_customers();
} catch (InvalidArgumentException | WCAdminApiException $e) {
    if (function_exists('admin_report_exception')) admin_report_exception($e);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $_SESSION['sale_order_message'][$order_id] = ['type' => 'error', 'text' => $e->getMessage()];
        header('Location: sale-order.php?id=' . $order_id);
        exit;
    }
    $load_error = $e->getMessage();
    $notes = $refunds = $products = $customers = [];
}

$address_labels = ['first_name'=>'First Name','last_name'=>'Last Name','company'=>'Company','address_1'=>'Address 1','address_2'=>'Address 2','city'=>'City','state'=>'State','postcode'=>'Postal Code','country'=>'Country Code'];
?>
<!DOCTYPE html>
<html lang="en"><head>
<?php if (function_exists('admin_error_reporter_script')) admin_error_reporter_script(); ?><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Edit Order #<?php echo (int) $order_id; ?></title>
<style>
*{box-sizing:border-box}body{margin:0;font-family:'Athena Light',Arial,sans-serif;background:#f2f0eb;color:#333}.container{max-width:1300px;margin:auto;padding:30px 20px}.header,.panel{background:#fff;border-radius:8px;padding:20px;box-shadow:0 2px 8px rgba(0,0,0,.1);margin-bottom:20px}.header{display:flex;justify-content:space-between;align-items:center}.grid{display:grid;grid-template-columns:1fr 1fr;gap:15px}.grid.three{grid-template-columns:repeat(3,1fr)}h1,h2{color:#b3a08e;margin-top:0}label{display:block;font-weight:600;margin:0 0 6px}.field{margin-bottom:14px}input,select,textarea{width:100%;padding:10px;border:1px solid #ccc;border-radius:5px;font:inherit}textarea{min-height:90px}.btn{display:inline-block;border:0;border-radius:5px;padding:10px 15px;background:#0c5a7a;color:#fff;text-decoration:none;cursor:pointer;font:inherit}.secondary{background:#6c757d}.success{background:#28a745}.danger{background:#dc3545}.message{padding:14px;border-radius:5px;margin-bottom:20px}.message.success{background:#d4edda;color:#155724}.message.error{background:#f8d7da;color:#721c24}.table-wrap{overflow-x:auto}table{width:100%;border-collapse:collapse;min-width:850px}th,td{padding:9px;border-bottom:1px solid #eee;text-align:left;vertical-align:top}th{background:#b3a08e;color:#fff}td input,td select{min-width:90px}.summary{display:flex;gap:25px;flex-wrap:wrap}.summary strong{display:block}.note{padding:12px;background:#f8f8f8;border-left:4px solid #0c5a7a;margin-bottom:10px}.actions{display:flex;gap:10px;flex-wrap:wrap}.delete-label{color:#a00;white-space:nowrap}.delete-label input,.panel label input[type=checkbox]{width:auto}@media(max-width:760px){.grid,.grid.three{grid-template-columns:1fr}.header{align-items:flex-start;flex-direction:column;gap:15px}}
</style></head><body><div class="container">
<div class="header"><div><h1>Edit Order #<?php echo htmlspecialchars($order['number'] ?? $order_id, ENT_QUOTES, 'UTF-8'); ?></h1><div class="summary"><span><strong>Created</strong><?php echo htmlspecialchars($order['date_created'] ?? '', ENT_QUOTES, 'UTF-8'); ?></span><span><strong>Currency</strong><?php echo htmlspecialchars($order['currency'] ?? '', ENT_QUOTES, 'UTF-8'); ?></span><span><strong>Paid</strong><?php echo htmlspecialchars($order['date_paid'] ?? 'Not recorded', ENT_QUOTES, 'UTF-8'); ?></span><span><strong>Total</strong><?php echo htmlspecialchars($order['total'] ?? '0.00', ENT_QUOTES, 'UTF-8'); ?></span></div></div><a class="btn secondary" href="sale-dashboard.php">← Sale Dashboard</a></div>
<?php if ($message): ?><div class="message <?php echo $message['type']; ?>"><?php echo htmlspecialchars($message['text'], ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
<?php if (!empty($load_error)): ?><div class="message error"><?php echo htmlspecialchars($load_error, ENT_QUOTES, 'UTF-8'); ?></div><?php else: ?>
<form method="POST"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(sale_admin_csrf_token(), ENT_QUOTES, 'UTF-8'); ?>"><input type="hidden" name="action" value="update_order">
<div class="panel"><h2>Order and Payment</h2><div class="grid three">
<div class="field"><label>Status</label><select name="status"><?php foreach(['pending','processing','on-hold','completed','cancelled','refunded','failed'] as $status): ?><option value="<?php echo $status; ?>" <?php echo ($order['status']??'')===$status?'selected':''; ?>><?php echo ucwords(str_replace('-',' ',$status)); ?></option><?php endforeach; ?></select></div>
<div class="field"><label>Customer ID (0 = guest)</label><input type="number" min="0" name="customer_id" list="customerChoices" value="<?php echo (int)($order['customer_id']??0); ?>"><datalist id="customerChoices"><?php foreach($customers as $customer): ?><option value="<?php echo (int)$customer['id']; ?>"><?php echo htmlspecialchars(trim(($customer['first_name']??'').' '.($customer['last_name']??'')).' — '.($customer['email']??''),ENT_QUOTES,'UTF-8'); ?></option><?php endforeach; ?></datalist></div><div class="field"><label>Sale Rep</label><input name="sale_rep" value="<?php echo htmlspecialchars((string)sale_order_meta($order,'_sale_rep'),ENT_QUOTES,'UTF-8'); ?>"></div>
<div class="field"><label>Payment Method ID</label><input name="payment_method" value="<?php echo htmlspecialchars($order['payment_method']??'',ENT_QUOTES,'UTF-8'); ?>"></div><div class="field"><label>Payment Method Title</label><input name="payment_method_title" value="<?php echo htmlspecialchars($order['payment_method_title']??'',ENT_QUOTES,'UTF-8'); ?>"></div><div class="field"><label>Transaction ID</label><input name="transaction_id" value="<?php echo htmlspecialchars($order['transaction_id']??'',ENT_QUOTES,'UTF-8'); ?>"></div></div><div class="field"><label>Customer Note</label><textarea name="customer_note"><?php echo htmlspecialchars($order['customer_note']??'',ENT_QUOTES,'UTF-8'); ?></textarea></div></div>
<div class="grid"><div class="panel"><h2>Billing</h2><?php foreach($address_labels as $field=>$label): ?><div class="field"><label><?php echo $label; ?></label><input name="billing[<?php echo $field; ?>]" value="<?php echo htmlspecialchars($order['billing'][$field]??'',ENT_QUOTES,'UTF-8'); ?>"></div><?php endforeach; ?><div class="field"><label>Email</label><input type="email" name="billing[email]" value="<?php echo htmlspecialchars($order['billing']['email']??'',ENT_QUOTES,'UTF-8'); ?>"></div><div class="field"><label>Phone</label><input name="billing[phone]" value="<?php echo htmlspecialchars($order['billing']['phone']??'',ENT_QUOTES,'UTF-8'); ?>"></div></div>
<div class="panel"><h2>Shipping</h2><?php foreach($address_labels as $field=>$label): ?><div class="field"><label><?php echo $label; ?></label><input name="shipping[<?php echo $field; ?>]" value="<?php echo htmlspecialchars($order['shipping'][$field]??'',ENT_QUOTES,'UTF-8'); ?>"></div><?php endforeach; ?></div></div>
<?php
$sections=[
 'line_items'=>['Products',['Product ID','Name','Quantity','Subtotal','Total'],['product_id','name','quantity','subtotal','total']],
 'shipping_lines'=>['Shipping Lines',['Method Title','Method ID','Total'],['method_title','method_id','total']],
 'fee_lines'=>['Fees',['Name','Tax Status','Total'],['name','tax_status','total']],
 'coupon_lines'=>['Coupons',['Code','Discount'],['code','discount']],
];
foreach($sections as $key=>$section): ?>
<div class="panel"><h2><?php echo $section[0]; ?></h2><div class="table-wrap"><table data-section="<?php echo $key; ?>"><thead><tr><?php foreach($section[1] as $heading): ?><th><?php echo $heading; ?></th><?php endforeach; ?><th>Remove</th></tr></thead><tbody>
<?php foreach(($order[$key]??[]) as $index=>$item): ?><tr><input type="hidden" name="<?php echo $key; ?>[<?php echo $index; ?>][id]" value="<?php echo (int)$item['id']; ?>"><?php foreach($section[2] as $field): ?><td><?php if($field==='name' && $key==='line_items'): ?><?php echo htmlspecialchars($item['name']??'',ENT_QUOTES,'UTF-8'); ?><input type="hidden" name="<?php echo $key; ?>[<?php echo $index; ?>][name]" value="<?php echo htmlspecialchars($item['name']??'',ENT_QUOTES,'UTF-8'); ?>"><?php elseif($field==='tax_status'): ?><select name="<?php echo $key; ?>[<?php echo $index; ?>][tax_status]"><option value="none" <?php echo ($item[$field]??'')==='none'?'selected':''; ?>>None</option><option value="taxable" <?php echo ($item[$field]??'')==='taxable'?'selected':''; ?>>Taxable</option></select><?php else: ?><input name="<?php echo $key; ?>[<?php echo $index; ?>][<?php echo $field; ?>]" value="<?php echo htmlspecialchars($item[$field]??($field==='product_id'?$item['product_id']??'':''),ENT_QUOTES,'UTF-8'); ?>" <?php echo in_array($field,['quantity','product_id','rate_id'],true)?'type="number"':'type="text"'; ?> <?php echo $field==='product_id'?'list="productChoices"':''; ?>><?php endif; ?></td><?php endforeach; ?><td><label class="delete-label"><input type="checkbox" name="<?php echo $key; ?>[<?php echo $index; ?>][delete]" value="1"> Remove</label></td></tr><?php endforeach; ?>
</tbody></table></div><button type="button" class="btn secondary add-row" data-section="<?php echo $key; ?>" data-fields="<?php echo htmlspecialchars(implode(',',$section[2]),ENT_QUOTES,'UTF-8'); ?>">+ Add <?php echo rtrim($section[0],'s'); ?></button></div>
<?php endforeach; ?><datalist id="productChoices"><?php foreach($products as $product): ?><option value="<?php echo (int)$product['id']; ?>"><?php echo htmlspecialchars($product['name']??'',ENT_QUOTES,'UTF-8'); ?></option><?php endforeach; ?></datalist>
<div class="panel"><h2>Taxes</h2><p>WooCommerce tax lines are shown for reference because the REST API does not expose them as directly writable order fields.</p><div class="table-wrap"><table><thead><tr><th>Rate ID</th><th>Label</th><th>Tax Total</th><th>Shipping Tax</th></tr></thead><tbody><?php foreach($order['tax_lines']??[] as $tax): ?><tr><td><?php echo (int)($tax['rate_id']??0); ?></td><td><?php echo htmlspecialchars($tax['label']??'',ENT_QUOTES,'UTF-8'); ?></td><td><?php echo htmlspecialchars($tax['tax_total']??'0.00',ENT_QUOTES,'UTF-8'); ?></td><td><?php echo htmlspecialchars($tax['shipping_tax_total']??'0.00',ENT_QUOTES,'UTF-8'); ?></td></tr><?php endforeach; ?></tbody></table></div></div>
<div class="panel"><button class="btn success" type="submit">Save Order Changes</button></div></form>

<div class="grid"><div class="panel"><h2>Order Notes</h2><?php foreach($notes as $note): ?><div class="note"><strong><?php echo !empty($note['customer_note'])?'Customer note':'Private note'; ?></strong> · <?php echo htmlspecialchars($note['date_created']??'',ENT_QUOTES,'UTF-8'); ?><div><?php echo nl2br(htmlspecialchars(html_entity_decode(strip_tags($note['note']??''),ENT_QUOTES | ENT_HTML5,'UTF-8'),ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8')); ?></div></div><?php endforeach; ?><form method="POST"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(sale_admin_csrf_token(),ENT_QUOTES,'UTF-8'); ?>"><input type="hidden" name="action" value="add_note"><div class="field"><label>New Note</label><textarea name="note" required></textarea></div><label><input type="checkbox" name="customer_note" value="1" style="width:auto"> Visible to customer</label><br><br><button class="btn" type="submit">Add Note</button></form></div>
<div class="panel"><h2>Manual Refund</h2><?php foreach($refunds as $refund): ?><div class="note"><strong><?php echo htmlspecialchars($refund['amount']??'0.00',ENT_QUOTES,'UTF-8'); ?></strong> · <?php echo htmlspecialchars($refund['reason']??'No reason',ENT_QUOTES,'UTF-8'); ?></div><?php endforeach; ?><form method="POST" onsubmit="return confirm('Record this manual refund? No payment gateway will be contacted.');"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(sale_admin_csrf_token(),ENT_QUOTES,'UTF-8'); ?>"><input type="hidden" name="action" value="refund_order"><div class="field"><label>Refund Amount</label><input name="amount" inputmode="decimal" required></div><div class="field"><label>Reason</label><input name="reason"></div><h3>Optional Item Refunds</h3><?php foreach($order['line_items']??[] as $item): ?><div class="grid"><div class="field"><label><?php echo htmlspecialchars($item['name']??'Product',ENT_QUOTES,'UTF-8'); ?> quantity</label><input type="number" min="0" max="<?php echo (int)$item['quantity']; ?>" name="refund_items[<?php echo (int)$item['id']; ?>][quantity]" value="0"></div><div class="field"><label>Item refund total</label><input name="refund_items[<?php echo (int)$item['id']; ?>][refund_total]" value="0.00"></div></div><?php endforeach; ?><label><input type="checkbox" name="restock_items" value="1" style="width:auto"> Restock refunded items</label><br><br><button class="btn danger" type="submit">Record Manual Refund</button></form></div></div>
<?php endif; ?></div>
<script>document.querySelectorAll('.add-row').forEach(function(button){button.addEventListener('click',function(){const table=document.querySelector('table[data-section="'+button.dataset.section+'"] tbody');const index='new_'+Date.now();const fields=button.dataset.fields.split(',');const row=document.createElement('tr');fields.forEach(function(field){const cell=document.createElement('td');const input=document.createElement(field==='tax_status'?'select':'input');input.name=button.dataset.section+'['+index+']['+field+']';if(field==='tax_status'){input.innerHTML='<option value="none">None</option><option value="taxable">Taxable</option>';}else if(['quantity','product_id','rate_id'].includes(field)){input.type='number';if(field==='quantity')input.value='1';if(field==='product_id')input.setAttribute('list','productChoices');}cell.appendChild(input);row.appendChild(cell);});const remove=document.createElement('td');const removeButton=document.createElement('button');removeButton.type='button';removeButton.className='btn danger';removeButton.textContent='Remove';removeButton.addEventListener('click',function(){row.remove();});remove.appendChild(removeButton);row.appendChild(remove);table.appendChild(row);});});</script>
</body></html>
