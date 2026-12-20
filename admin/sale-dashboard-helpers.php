<?php

function sale_admin_csrf_token()
{
    if (empty($_SESSION['sale_admin_csrf'])) {
        $_SESSION['sale_admin_csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['sale_admin_csrf'];
}

function verify_sale_admin_csrf()
{
    $token = (string) ($_POST['csrf_token'] ?? '');
    if ($token === '' || !hash_equals(sale_admin_csrf_token(), $token)) {
        throw new InvalidArgumentException('Your session expired. Please try again.');
    }
}

function sale_order_meta($order, $key, $default = '')
{
    foreach (($order['meta_data'] ?? []) as $meta) {
        if (($meta['key'] ?? '') === $key) {
            return $meta['value'] ?? $default;
        }
    }

    return $default;
}

function sale_order_customer_name($order)
{
    $billing = $order['billing'] ?? [];
    $name = trim(($billing['first_name'] ?? '') . ' ' . ($billing['last_name'] ?? ''));

    return $name !== '' ? $name : 'Guest';
}

function fetch_all_sale_orders($filters)
{
    $params = [
        'per_page' => 100,
        'page'     => 1,
        'orderby'  => 'date',
        'order'    => 'desc',
    ];

    if (!empty($filters['date_from'])) {
        $params['after'] = $filters['date_from'] . 'T00:00:00';
    }
    if (!empty($filters['date_to'])) {
        $params['before'] = $filters['date_to'] . 'T23:59:59';
    }
    if (!empty($filters['status'])) {
        $params['status'] = $filters['status'];
    }

    $orders = [];
    $total_pages = 1;
    do {
        $response = get_orders_page($params);
        $orders = array_merge($orders, $response['data']);
        $total_pages = max(1, (int) ($response['headers']['x-wp-totalpages'] ?? 1));
        $params['page']++;
    } while ($params['page'] <= $total_pages);

    return $orders;
}

function filter_sale_orders($orders, $filters)
{
    $search = strtolower(trim((string) ($filters['search'] ?? '')));
    $sale_rep = strtolower(trim((string) ($filters['sale_rep'] ?? '')));

    return array_values(array_filter($orders, function ($order) use ($search, $sale_rep) {
        $order_sale_rep = strtolower((string) sale_order_meta($order, '_sale_rep'));
        if ($sale_rep !== '' && $order_sale_rep !== $sale_rep) {
            return false;
        }

        if ($search === '') {
            return true;
        }

        $billing = $order['billing'] ?? [];
        $total = (string) ($order['total'] ?? '');
        $haystack = [
            $order['id'] ?? '', $order['number'] ?? '', sale_order_customer_name($order),
            $billing['company'] ?? '', $billing['email'] ?? '', $billing['phone'] ?? '',
            $total, number_format((float) $total, 2), $order_sale_rep,
        ];

        foreach ($haystack as $value) {
            if (strpos(strtolower((string) $value), $search) !== false) {
                return true;
            }
        }

        return false;
    }));
}

function sale_order_reps($orders)
{
    $reps = [];
    foreach ($orders as $order) {
        $rep = trim((string) sale_order_meta($order, '_sale_rep'));
        if ($rep !== '') {
            $reps[$rep] = $rep;
        }
    }
    natcasesort($reps);

    return array_values($reps);
}

function sale_analytics_date_range()
{
    return [
        'date_from' => date('Y-m-01', strtotime('first day of this month -12 months')),
        'date_to'   => date('Y-m-d'),
        'status'    => '',
    ];
}

function sale_analytics_empty_money()
{
    return ['gross' => 0.0, 'refunds' => 0.0, 'net' => 0.0, 'orders' => 0, 'aov' => 0.0];
}

function sale_order_refunded_total($order)
{
    if (isset($order['total_refunded'])) {
        return abs((float) $order['total_refunded']);
    }

    $total = 0.0;
    foreach (($order['refunds'] ?? []) as $refund) {
        $total += abs((float) ($refund['total'] ?? $refund['amount'] ?? 0));
    }

    return $total;
}

function sale_analytics_add_order(&$bucket, $order)
{
    $gross = (float) ($order['total'] ?? 0);
    $refunds = sale_order_refunded_total($order);
    $bucket['gross'] += $gross;
    $bucket['refunds'] += $refunds;
    $bucket['net'] += $gross - $refunds;
    $bucket['orders']++;
    $bucket['aov'] = $bucket['orders'] > 0 ? $bucket['net'] / $bucket['orders'] : 0;
}

function build_sale_analytics($orders, $selected_rep = '')
{
    $paid_statuses = ['processing', 'completed'];
    $selected_rep = strtolower(trim((string) $selected_rep));
    $display_start = date('Y-m-01', strtotime('first day of this month -11 months'));
    $current_month = date('Y-m');
    $previous_month = date('Y-m', strtotime('first day of previous month'));
    $previous_cutoff_day = min((int) date('j'), (int) date('t', strtotime($previous_month . '-01')));
    $previous_cutoff = $previous_month . '-' . str_pad((string) $previous_cutoff_day, 2, '0', STR_PAD_LEFT);

    $months = [];
    for ($i = 11; $i >= 0; $i--) {
        $key = date('Y-m', strtotime('first day of this month -' . $i . ' months'));
        $months[$key] = ['label' => date('M Y', strtotime($key . '-01')), 'currencies' => []];
    }

    $analytics = [
        'months' => $months,
        'current' => [],
        'previous' => [],
        'statuses' => [],
        'products' => [],
        'reps' => [],
        'currencies' => [],
    ];

    foreach ($orders as $order) {
        $rep = trim((string) sale_order_meta($order, '_sale_rep', ''));
        $rep_key = $rep !== '' ? $rep : 'Unassigned';
        if ($selected_rep !== '' && strtolower($rep) !== $selected_rep) {
            continue;
        }

        $created = substr((string) ($order['date_created'] ?? ''), 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $created)) {
            continue;
        }
        $month = substr($created, 0, 7);
        $status = (string) ($order['status'] ?? 'unknown');
        $currency = strtoupper((string) ($order['currency'] ?? 'USD'));
        $analytics['currencies'][$currency] = true;

        if ($created >= $display_start) {
            $analytics['statuses'][$status] = ($analytics['statuses'][$status] ?? 0) + 1;
        }

        if (!in_array($status, $paid_statuses, true)) {
            continue;
        }

        if (isset($analytics['months'][$month])) {
            if (!isset($analytics['months'][$month]['currencies'][$currency])) {
                $analytics['months'][$month]['currencies'][$currency] = sale_analytics_empty_money();
            }
            sale_analytics_add_order($analytics['months'][$month]['currencies'][$currency], $order);
        }

        if ($month === $current_month) {
            if (!isset($analytics['current'][$currency])) $analytics['current'][$currency] = sale_analytics_empty_money();
            sale_analytics_add_order($analytics['current'][$currency], $order);
        } elseif ($month === $previous_month && $created <= $previous_cutoff) {
            if (!isset($analytics['previous'][$currency])) $analytics['previous'][$currency] = sale_analytics_empty_money();
            sale_analytics_add_order($analytics['previous'][$currency], $order);
        }

        if ($created < $display_start) {
            continue;
        }

        if (!isset($analytics['reps'][$rep_key])) {
            $analytics['reps'][$rep_key] = ['name' => $rep_key, 'currencies' => []];
        }
        if (!isset($analytics['reps'][$rep_key]['currencies'][$currency])) {
            $analytics['reps'][$rep_key]['currencies'][$currency] = sale_analytics_empty_money();
        }
        sale_analytics_add_order($analytics['reps'][$rep_key]['currencies'][$currency], $order);

        foreach (($order['line_items'] ?? []) as $item) {
            $product_id = (int) ($item['product_id'] ?? 0);
            $product_key = $product_id . ':' . ($item['name'] ?? 'Product');
            if (!isset($analytics['products'][$product_key])) {
                $analytics['products'][$product_key] = [
                    'name' => $item['name'] ?? 'Product', 'quantity' => 0, 'currencies' => [],
                ];
            }
            $analytics['products'][$product_key]['quantity'] += (int) ($item['quantity'] ?? 0);
            $analytics['products'][$product_key]['currencies'][$currency] =
                ($analytics['products'][$product_key]['currencies'][$currency] ?? 0) + (float) ($item['total'] ?? 0);
        }
    }

    $analytics['currencies'] = array_keys($analytics['currencies']);
    sort($analytics['currencies']);
    uasort($analytics['products'], function ($a, $b) {
        return $b['quantity'] <=> $a['quantity'];
    });
    uasort($analytics['reps'], function ($a, $b) {
        return array_sum(array_column($b['currencies'], 'orders')) <=> array_sum(array_column($a['currencies'], 'orders'));
    });
    arsort($analytics['statuses']);

    return $analytics;
}

function sale_analytics_change($current, $previous)
{
    if ((float) $previous === 0.0) {
        return (float) $current === 0.0 ? '0%' : 'New';
    }
    $change = (((float) $current - (float) $previous) / abs((float) $previous)) * 100;

    return ($change > 0 ? '+' : '') . number_format($change, 1) . '%';
}

function sale_csv_cell($value)
{
    $value = (string) $value;
    if ($value !== '' && in_array($value[0], ['=', '+', '-', '@'], true)) {
        return "'" . $value;
    }

    return $value;
}

function sale_order_address($address)
{
    return implode(', ', array_filter([
        trim(($address['first_name'] ?? '') . ' ' . ($address['last_name'] ?? '')),
        $address['company'] ?? '', $address['address_1'] ?? '', $address['address_2'] ?? '',
        $address['city'] ?? '', $address['state'] ?? '', $address['postcode'] ?? '',
        $address['country'] ?? '',
    ], function ($value) {
        return trim((string) $value) !== '';
    }));
}

function stream_sale_orders_csv($orders, $filters)
{
    $from = $filters['date_from'] ?: 'all';
    $to = $filters['date_to'] ?: 'all';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="sales-' . $from . '-to-' . $to . '.csv"');
    echo "\xEF\xBB\xBF";
    $output = fopen('php://output', 'w');
    fputcsv($output, [
        'Order Number', 'Date', 'Status', 'Customer', 'Company', 'Email', 'Phone',
        'Billing Address', 'Shipping Address', 'Products', 'Subtotal', 'Discount',
        'Fees', 'Shipping', 'Tax', 'Refunded', 'Total', 'Currency', 'Payment Method',
        'Transaction ID', 'Sale Rep',
    ]);

    foreach ($orders as $order) {
        $products = [];
        $subtotal = 0;
        foreach (($order['line_items'] ?? []) as $item) {
            $products[] = ($item['name'] ?? 'Product') . ' × ' . ($item['quantity'] ?? 0);
            $subtotal += (float) ($item['subtotal'] ?? 0);
        }
        $fees = array_sum(array_map(function ($item) {
            return (float) ($item['total'] ?? 0);
        }, $order['fee_lines'] ?? []));
        $refunded = sale_order_refunded_total($order);
        $billing = $order['billing'] ?? [];
        $row = [
            $order['number'] ?? $order['id'], $order['date_created'] ?? '', $order['status'] ?? '',
            sale_order_customer_name($order), $billing['company'] ?? '', $billing['email'] ?? '',
            $billing['phone'] ?? '', sale_order_address($billing), sale_order_address($order['shipping'] ?? []),
            implode('; ', $products), number_format($subtotal, 2, '.', ''),
            $order['discount_total'] ?? '0.00', number_format($fees, 2, '.', ''),
            $order['shipping_total'] ?? '0.00', $order['total_tax'] ?? '0.00',
            number_format($refunded, 2, '.', ''), $order['total'] ?? '0.00',
            $order['currency'] ?? '', $order['payment_method_title'] ?? '',
            $order['transaction_id'] ?? '', sale_order_meta($order, '_sale_rep'),
        ];
        fputcsv($output, array_map('sale_csv_cell', $row));
    }

    fclose($output);
    exit;
}
