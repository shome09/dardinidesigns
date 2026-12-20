<?php

/** Preserve existing clients while accepting an explicit manual payment state. */
function dardini_manual_paid($input) {
    if (!array_key_exists('paid', $input)) return true;
    if (!is_bool($input['paid'])) throw new InvalidArgumentException('Select paid or unpaid.');
    return $input['paid'];
}

/** Validate order-only prices and calculate totals using integer minor units. */
function dardini_manual_lines($rows) {
    if (!is_array($rows) || !$rows || count($rows) > 100) throw new InvalidArgumentException('Add between 1 and 100 products.');
    $lines = [];
    foreach ($rows as $row) {
        if (!is_array($row)) throw new InvalidArgumentException('Invalid product line.');
        $id = dardini_batch_quantity($row['product_id'] ?? null);
        if (isset($lines[$id])) throw new InvalidArgumentException('Combine duplicate products into one line.');
        $quantity = dardini_batch_quantity($row['quantity'] ?? null);
        $price = dardini_batch_price($row['unit_price'] ?? null);
        $minor = (int) str_replace('.', '', $price);
        if ($minor > intdiv(999999999999, $quantity)) throw new InvalidArgumentException('Product line total is too large.');
        $total = $minor * $quantity;
        $lines[$id] = ['product_id' => $id, 'quantity' => $quantity, 'unit_price' => $price,
            'total' => intdiv($total, 100) . '.' . str_pad((string) ($total % 100), 2, '0', STR_PAD_LEFT)];
    }
    return array_values($lines);
}

/** Allocate available quantities across receipt dates without changing stock. */
function dardini_manual_allocate($batches, $quantity) {
    usort($batches, static fn($a, $b) => [$a['added_date'], (int) $a['id']] <=> [$b['added_date'], (int) $b['id']]);
    $plan = [];
    foreach ($batches as $batch) {
        $take = min($quantity, max(0, (int) $batch['available']));
        if ($take) $plan[(int) $batch['id']] = $take;
        $quantity -= $take;
        if (!$quantity) return $plan;
    }
    throw new DomainException('Insufficient combined stock. Refresh availability and reduce the quantity.');
}

/** Authenticated Admin order creation; the existing Sales batch route is unchanged. */
class Dardini_Manual_Sale {
    public static bool $creating = false;

    public static function register() {
        register_rest_route('wc/v3', '/dardini-batches/manual-products', [
            'methods' => 'GET', 'callback' => [self::class, 'search'], 'permission_callback' => [Dardini_Batch_API::class, 'can_write'],
        ]);
        register_rest_route('wc/v3', '/dardini-batches/manual-orders', [
            'methods' => 'POST', 'callback' => [self::class, 'create'], 'permission_callback' => [Dardini_Batch_API::class, 'can_write'],
        ]);
    }

    /** Only this creation context or a committed operation may authorise FIFO pricing. */
    public static function owns($order) {
        if (self::$creating) return true;
        $key = $order->get_meta('_dardini_batch_operation', true);
        if (!is_string($key) || $key === '') return false;
        $rows = Dardini_Batch_Store::rows('SELECT response_json FROM ' . Dardini_Batch_Store::table('operations') . ' WHERE operation_key=%s AND kind=%s', [$key, 'order']);
        $result = $rows ? json_decode($rows[0]['response_json'], true) : [];
        return !empty($result['manual_sale']) && (int) ($result['id'] ?? 0) === $order->get_id();
    }

    public static function availability($product, $excludeOrder = 0) {
        if (Dardini_Batch_Store::tracked($product->get_id())) {
            return array_sum(array_map(static fn($batch) => Dardini_Batch_Store::available($batch, $excludeOrder), Dardini_Batch_Store::stock($product->get_id())));
        }
        if (!$product->managing_stock()) return $product->is_in_stock() ? null : 0;
        return max(0, (int) $product->get_stock_quantity('edit') - (int) wc_get_held_stock_quantity($product, $excludeOrder));
    }

    public static function allocation($productId, $quantity, $excludeOrder = 0) {
        $batches = Dardini_Batch_Store::stock($productId);
        foreach ($batches as &$batch) $batch['available'] = Dardini_Batch_Store::available($batch, $excludeOrder);
        unset($batch);
        return dardini_manual_allocate($batches, $quantity);
    }

    public static function take($item, $quantity) {
        foreach (self::allocation($item->get_product_id(), $quantity, $item->get_order_id()) as $batchId => $take) {
            Dardini_Batch_Store::query('UPDATE ' . Dardini_Batch_Store::table('stock') . ' SET remaining=remaining-%d WHERE id=%d', [$take, $batchId]);
            Dardini_Batch_Store::query('INSERT INTO ' . Dardini_Batch_Store::table('allocations') . ' (item_id,batch_id,quantity) VALUES (%d,%d,%d) ON DUPLICATE KEY UPDATE quantity=quantity+VALUES(quantity)', [$item->get_id(), $batchId, $take]);
        }
    }

    public static function search($request) {
        try {
            $query = $request->get_param('search') ?? '';
            if (!is_string($query) || mb_strlen($query) > 255) throw new InvalidArgumentException('Enter a product name or SKU up to 255 characters.');
            $products = [];
            if (mb_strlen(trim($query)) >= 2) {
                foreach (['search', 'sku'] as $field) {
                    $lookup = new WP_REST_Request('GET', '/wc/v3/products');
                    $lookup->set_query_params(['type' => 'simple', 'per_page' => 20, $field => trim($query)]);
                    $response = (new WC_REST_Products_Controller())->get_items($lookup);
                    if (is_wp_error($response)) throw new RuntimeException($response->get_error_message());
                    foreach ($response->get_data() as $row) {
                        $product = wc_get_product($row['id']);
                        if (!$product || !$product->is_type('simple')) continue;
                        $products[$product->get_id()] = ['id' => $product->get_id(), 'name' => $product->get_name(),
                            'sku' => $product->get_sku(), 'price' => $product->get_price('edit'),
                            'role_prices' => array_intersect_key($row['role_prices'] ?? [], array_flip(['homeowner', 'designer', 'builder', 'fabricator'])),
                            'available' => self::availability($product)];
                    }
                }
            }
            return rest_ensure_response(['manual_sales' => true, 'currency' => get_woocommerce_currency(), 'products' => array_values($products)]);
        } catch (Throwable $error) { return self::error($error); }
    }

    private static function error($error) {
        Dardini_Batch_Store::rollback();
        self::$creating = false;
        $status = $error instanceof InvalidArgumentException ? 400 : ($error instanceof DomainException ? 409 : 503);
        if ($status === 503) wc_get_logger()->error($error->getMessage(), ['source' => 'dardini-manual-sales']);
        return new WP_Error('dardini_manual_sale', $status === 503 ? 'The sale could not be confirmed. Retry the same submission.' : $error->getMessage(), ['status' => $status]);
    }

    public static function create($request) {
        try {
            $input = $request->get_json_params();
            if (!is_array($input)) throw new InvalidArgumentException('Invalid sale.');
            $paid = dardini_manual_paid($input);
            $key = dardini_batch_operation($input['operation_id'] ?? null);
            $lines = dardini_manual_lines($input['items'] ?? null);
            $billing = [];
            foreach (['first_name', 'last_name', 'email', 'phone', 'address_1', 'city', 'state', 'postcode', 'country'] as $field) {
                $value = $input['billing'][$field] ?? null;
                if (!is_string($value) || trim($value) === '' || mb_strlen($value) > 255) throw new InvalidArgumentException('Enter a valid customer ' . str_replace('_', ' ', $field) . '.');
                $billing[$field] = sanitize_text_field($value);
            }
            if (!is_email($billing['email']) || !preg_match('/^[A-Za-z]{2}$/D', $billing['country'])) throw new InvalidArgumentException('Enter a valid email and two-letter country code.');
            $billing['country'] = strtoupper($billing['country']);
            $rep = $input['sale_rep'] ?? null;
            $note = $input['note'] ?? '';
            if (!is_string($rep) || trim($rep) === '' || mb_strlen($rep) > 255 || !is_string($note) || mb_strlen($note) > 5000) throw new InvalidArgumentException('Enter a sale representative and a note of at most 5000 characters.');
            $payload = ['items' => $lines, 'billing' => $billing, 'sale_rep' => sanitize_text_field($rep), 'note' => sanitize_textarea_field($note)];
            if (array_key_exists('paid', $input)) $payload['paid'] = $paid;
            // The operation lock also serialises retries whose submitted product IDs differ.
            Dardini_Batch_Store::beginOperation($key);
            Dardini_Batch_Store::begin(array_column($lines, 'product_id'));
            $existing = Dardini_Batch_Store::replay($key, 'order', $payload);
            if ($existing !== null) { Dardini_Batch_Store::commit(); return rest_ensure_response($existing); }
            $orderLines = [];
            foreach ($lines as $line) {
                $product = wc_get_product($line['product_id']);
                if (!$product || !$product->is_type('simple')) throw new InvalidArgumentException('Select an existing simple product.');
                if (Dardini_Batch_Store::tracked($product->get_id())) Dardini_Batch_Store::product($product->get_id());
                $available = self::availability($product);
                if ($available !== null && $available < $line['quantity']) throw new DomainException('Insufficient available stock for ' . $product->get_name() . '.');
                $orderLines[] = ['product_id' => $line['product_id'], 'quantity' => $line['quantity'],
                    'subtotal' => $line['total'], 'total' => $line['total'],
                    'meta_data' => [['key' => '_dardini_manual_unit_price', 'value' => $line['unit_price']]]];
            }
            $shipping = $billing;
            unset($shipping['email'], $shipping['phone']);
            $create = new WP_REST_Request('POST', '/wc/v3/orders');
            $create->set_body_params(['status' => $paid ? 'processing' : 'on-hold', 'set_paid' => $paid, 'payment_method' => 'manual',
                'payment_method_title' => 'Manual sale', 'billing' => $billing, 'shipping' => $shipping, 'line_items' => $orderLines,
                'meta_data' => [['key' => '_dardini_batch_operation', 'value' => $key],
                    ['key' => '_recorded_by_admin_portal', 'value' => 'yes'], ['key' => '_sale_rep', 'value' => $payload['sale_rep']]]]);
            self::$creating = true;
            Dardini_Batch_Store::$creatingOrder = true;
            $response = (new WC_REST_Orders_Controller())->create_item($create);
            if (is_wp_error($response)) throw new InvalidArgumentException($response->get_error_message());
            $created = $response->get_data();
            if (empty($created['id'])) throw new RuntimeException('WooCommerce did not return an order number.');
            if ($payload['note'] !== '') wc_get_order($created['id'])->add_order_note($payload['note']);
            $result = ['id' => (int) $created['id'], 'total' => $created['total'], 'currency' => $created['currency'], 'manual_sale' => true];
            Dardini_Batch_Store::remember($key, 'order', $payload, $result);
            Dardini_Batch_Store::commit();
            self::$creating = false;
            Dardini_Batch_Store::$creatingOrder = false;
            try {
                foreach (['WC_Email_New_Order', $paid ? 'WC_Email_Customer_Processing_Order' : 'WC_Email_Customer_On_Hold_Order'] as $type) {
                    $emails = WC()->mailer()->get_emails();
                    if (isset($emails[$type])) $emails[$type]->trigger($created['id']);
                }
            } catch (Throwable $error) { wc_get_logger()->error('Manual sale notification failed for order ' . $created['id'], ['source' => 'dardini-manual-sales']); }
            return rest_ensure_response($result);
        } catch (Throwable $error) { return self::error($error); }
    }
}
