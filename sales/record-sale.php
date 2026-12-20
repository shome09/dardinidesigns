<?php

function record_sale_csrf_token()
{
    if (empty($_SESSION['record_sale_csrf'])) {
        $_SESSION['record_sale_csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['record_sale_csrf'];
}

function record_sale_flash($product_id)
{
    $flash = $_SESSION['record_sale_flash'][$product_id] ?? null;
    unset($_SESSION['record_sale_flash'][$product_id]);

    return $flash;
}

function record_sale_redirect($product_id, $flash)
{
    $_SESSION['record_sale_flash'][$product_id] = $flash;
    header('Location: product-details.php?id=' . $product_id . '#record-sale');
    exit;
}

function record_sale_price_options($role_prices)
{
    $allowed_roles = ['homeowner', 'designer', 'builder', 'fabricator'];
    $options = [];

    foreach ($allowed_roles as $role) {
        if (!isset($role_prices[$role]['price']) || !is_numeric($role_prices[$role]['price'])) {
            continue;
        }

        $price = (float) $role_prices[$role]['price'];
        if ($price <= 0) {
            continue;
        }

        $options[$role] = [
            'label' => $role_prices[$role]['label'] ?? ucfirst($role),
            'price' => $price,
        ];
    }

    return $options;
}

function record_sale_clean_text($value)
{
    return trim((string) $value);
}

function handle_record_sale($product, $role_prices, $batch_state = null)
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_POST['action'] ?? '') !== 'record_sale') {
        return;
    }

    $product_id = (int) ($product['id'] ?? 0);
    $values = [];
    $fields = [
        'price_source', 'custom_price', 'quantity', 'first_name', 'last_name',
        'email', 'phone', 'address_1', 'city', 'state', 'postcode', 'country', 'sale_rep',
        'order_note', 'batch_id', 'operation_id',
    ];

    foreach ($fields as $field) {
        $values[$field] = record_sale_clean_text($_POST[$field] ?? '');
    }

    try {
        $token = (string) ($_POST['csrf_token'] ?? '');
        if ($token === '' || !hash_equals(record_sale_csrf_token(), $token)) {
            throw new InvalidArgumentException('Your session expired. Please try again.');
        }

        unset($_SESSION['record_sale_csrf']);

        if (empty($batch_state['tracked']) && ($product['stock_status'] ?? '') !== 'instock') {
            throw new InvalidArgumentException('This product is not currently in stock.');
        }

        $quantity = filter_var($values['quantity'], FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($quantity === false) {
            throw new InvalidArgumentException('Quantity must be a whole number greater than zero.');
        }

        // The endpoint checks retries before stock, so a confirmed sale can be recovered after selling the last unit.
        $batch = !empty($batch_state['tracked']) ? sales_select_batch($batch_state, $values['batch_id'], $quantity, false) : null;
        $price_options = record_sale_price_options($role_prices);
        $price_source = $values['price_source'];

        if ($batch && $batch['kind'] === 'fixed') {
            $unit_price = (float) $batch['unit_price'];
            $price_source = 'batch';
            $price_label = 'Batch #' . $batch['id'];
        } elseif ($price_source === 'custom') {
            if (!preg_match('/^\d+(?:\.\d{1,2})?$/', $values['custom_price'])) {
                throw new InvalidArgumentException('Enter a valid custom price with no more than two decimal places.');
            }
            $unit_price = (float) $values['custom_price'];
            $price_label = 'Custom price';
        } elseif (isset($price_options[$price_source])) {
            $unit_price = $price_options[$price_source]['price'];
            $price_label = $price_options[$price_source]['label'];
        } else {
            throw new InvalidArgumentException('Select a valid selling price.');
        }

        if ($unit_price <= 0) {
            throw new InvalidArgumentException('The selling price must be greater than zero.');
        }

        if ($values['sale_rep'] === '') {
            throw new InvalidArgumentException('Sale Rep is required.');
        }

        $required = [
            'first_name' => 'First name', 'last_name' => 'Last name', 'email' => 'Email',
            'phone' => 'Phone', 'address_1' => 'Street address', 'city' => 'City',
            'state' => 'Province/state', 'postcode' => 'Postal code', 'country' => 'Country',
        ];
        foreach ($required as $field => $label) {
            if ($values[$field] === '') {
                throw new InvalidArgumentException($label . ' is required.');
            }
        }

        if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Enter a valid email address.');
        }

        if (!preg_match('/^[A-Za-z]{2}$/', $values['country'])) {
            throw new InvalidArgumentException('Country must be a two-letter country code.');
        }

        $line_total = round($unit_price * $quantity, 2);
        $billing = [
            'first_name' => $values['first_name'],
            'last_name'  => $values['last_name'],
            'address_1'  => $values['address_1'],
            'city'       => $values['city'],
            'state'      => $values['state'],
            'postcode'   => $values['postcode'],
            'country'    => strtoupper($values['country']),
            'email'      => $values['email'],
            'phone'      => $values['phone'],
        ];
        $shipping = $billing;
        unset($shipping['email'], $shipping['phone']);

        $order_payload = [
            'status'               => 'processing',
            'set_paid'             => true,
            'payment_method'       => 'manual',
            'payment_method_title' => 'Manual sale',
            'billing'              => $billing,
            'shipping'             => $shipping,
            'line_items'           => [[
                'product_id' => $product_id,
                'quantity'   => $quantity,
                'subtotal'   => number_format($line_total, 2, '.', ''),
                'total'      => number_format($line_total, 2, '.', ''),
            ]],
            'meta_data'            => [
                ['key' => '_record_sale_price_source', 'value' => $price_source],
                ['key' => '_record_sale_price_label', 'value' => $price_label],
                ['key' => '_recorded_by_sales_portal', 'value' => 'yes'],
                ['key' => '_sale_rep', 'value' => $values['sale_rep']],
            ],
        ];
        if ($batch) {
            if (!preg_match('/^[a-f0-9]{32}$/D', $values['operation_id'])) throw new InvalidArgumentException('Reload the sale form to obtain a valid operation identifier.');
            $order = wc_api_request('dardini-batches/orders', 'POST', [
                'product_id' => $product_id, 'batch_id' => (int) $batch['id'], 'quantity' => $quantity,
                'operation_id' => $values['operation_id'], 'order' => $order_payload,
            ]);
        } else {
            $order = create_order($order_payload);
        }

        if (empty($order['id'])) {
            throw new RuntimeException('WooCommerce did not return an order number.');
        }

        $note_warning = '';
        if ($values['order_note'] !== '') {
            try {
                create_order_note((int) $order['id'], $values['order_note'], false);
            } catch (RuntimeException $e) {
                error_log('Record Sale private note failed for order ' . (int) $order['id'] . ': ' . $e->getMessage());
                $note_warning = ' The order was created, but its private note could not be saved.';
            }
        }

        record_sale_redirect($product_id, [
            'type'       => 'success',
            'order_id'   => (int) $order['id'],
            'quantity'   => $quantity,
            'unit_price' => $unit_price,
            'total'      => $line_total,
            'warning'    => $note_warning,
        ]);
    } catch (InvalidArgumentException $e) {
        record_sale_redirect($product_id, [
            'type' => 'error', 'message' => $e->getMessage(), 'values' => $values,
        ]);
    } catch (RuntimeException $e) {
        error_log('Record Sale failed: ' . $e->getMessage());
        record_sale_redirect($product_id, [
            'type' => 'error',
            'message' => !empty($batch_state['tracked'])
                ? 'The batch sale could not be confirmed. Retry the same submission before starting another sale. ' . $e->getMessage()
                : 'WooCommerce could not create the order. Please try again.',
            'values' => $values,
        ]);
    }
}
