<?php

/** Financial-only order writes. No stock, payment or status transitions. */
final class Dardini_Invoice_Financials {
    private static array $touchedCoupons = [];
    public static function register() {
        register_rest_route('wc/v3', '/dardini-invoices/orders/(?P<id>\d+)/financials', [
            ['methods'=>'GET', 'callback'=>[self::class,'read'], 'permission_callback'=>[self::class,'allowed']],
            ['methods'=>'POST', 'callback'=>[self::class,'write'], 'permission_callback'=>[self::class,'allowed']],
        ]);
    }

    public static function allowed() { return current_user_can('edit_shop_orders'); }

    public static function minor($value, $precision, $signed = false) {
        if (!is_string($value) || !preg_match('/^' . ($signed ? '-?' : '') . '\d{1,10}' . ($precision ? '(?:\.\d{1,' . $precision . '})?' : '') . '$/D', $value)) {
            throw new InvalidArgumentException('Enter valid invoice amounts using the order currency precision.');
        }
        $parts = explode('.', ltrim($value, '-'));
        $minor = (int) $parts[0] * (10 ** $precision) + (int) str_pad($parts[1] ?? '', $precision, '0');
        return str_starts_with($value, '-') ? -$minor : $minor;
    }

    public static function decimal($value, $precision) {
        $digits = str_pad((string) abs($value), $precision + 1, '0', STR_PAD_LEFT);
        return ($value < 0 ? '-' : '') . ($precision ? substr($digits, 0, -$precision) . '.' . substr($digits, -$precision) : $digits);
    }

    /** Largest-remainder allocation, including large values without float multiplication. */
    public static function allocate($amount, $weights) {
        $sum = array_sum($weights);
        if (!$weights || $sum === 0) {
            if ($amount !== 0) throw new InvalidArgumentException('This amount has no financial lines to allocate to.');
            return array_fill_keys(array_keys($weights), 0);
        }
        $result = []; $remainders = []; $remaining = abs($amount);
        foreach ($weights as $id=>$weight) {
            $quotient = 0; $remainder = 0;
            foreach (str_split(decbin($weight)) as $bit) {
                $quotient *= 2; $remainder = $remainder * 2 + ($bit === '1' ? abs($amount) : 0);
                $quotient += intdiv($remainder, $sum); $remainder %= $sum;
            }
            $result[$id] = $quotient; $remainders[$id] = $remainder; $remaining -= $quotient;
        }
        arsort($remainders, SORT_NUMERIC);
        foreach (array_keys($remainders) as $id) { if ($remaining-- <= 0) break; $result[$id]++; }
        if ($amount < 0) foreach ($result as &$value) $value = -$value;
        return $result;
    }

    public static function snapshot($order) {
        $data = ['id'=>$order->get_id(), 'currency'=>$order->get_currency(), 'status'=>$order->get_status(),
            'total'=>$order->get_total(), 'refunded'=>(string) $order->get_total_refunded(),
            'payment_method'=>$order->get_payment_method(), 'transaction_id'=>$order->get_transaction_id(),
            'paid'=>$order->get_date_paid() ? $order->get_date_paid()->getTimestamp() : null,
            'modified'=>$order->get_date_modified() ? $order->get_date_modified()->getTimestamp() : null,
            'discount'=>$order->get_discount_total(), 'shipping'=>$order->get_shipping_total(), 'tax'=>$order->get_total_tax(), 'items'=>[]];
        foreach ($order->get_items(['line_item','fee','shipping','tax','coupon']) as $id=>$item) $data['items'][$id] = ['type'=>$item->get_type()] + $item->get_data();
        return json_decode(wp_json_encode($data), true, 512, JSON_THROW_ON_ERROR);
    }

    private static function fresh($id) {
        clean_post_cache($id);
        if (class_exists(Automattic\WooCommerce\Caches\OrderCache::class)) wc_get_container()->get(Automattic\WooCommerce\Caches\OrderCache::class)->remove($id);
        $order = wc_get_order($id);
        if (!$order) throw new InvalidArgumentException('Order not found.');
        $store = $order->get_data_store();
        if (method_exists($store->get_current_class_name(), 'clear_cached_data')) { $store->clear_cached_data([$id]); $order = new WC_Order($id); }
        return $order;
    }

    public static function read($request) {
        try {
            $order = self::fresh((int) $request['id']);
            $snapshot = self::snapshot($order);
            return rest_ensure_response(['snapshot'=>$snapshot, 'version'=>hash('sha256', wp_json_encode($snapshot))]);
        } catch (Throwable $error) { return self::error($error); }
    }

    private static function error($error) {
        Dardini_Batch_Store::rollback();
        $status = $error instanceof InvalidArgumentException ? 400 : ($error instanceof DomainException ? 409 : 503);
        if ($status === 503) wc_get_logger()->error($error->getMessage(), ['source'=>'dardini-invoice']);
        return new WP_Error('dardini_invoice', $status === 503 ? 'Order overwrite could not be confirmed. Retry the same confirmation.' : $error->getMessage(), ['status'=>$status]);
    }

    public static function write($request) {
        global $wpdb;
        $id = (int) $request['id'];
        // WooCommerce versions may log and swallow save exceptions; keep this transaction fail-closed.
        $saveFailure = static function ($message, $level, $context) use ($id) {
            if (isset($context['order'], $context['error']) && $context['order'] instanceof WC_Order
                && $context['order']->get_id() === $id && $context['error'] instanceof Throwable) {
                throw new RuntimeException('WooCommerce could not persist the order.', 0, $context['error']);
            }
            return $message;
        };
        add_filter('woocommerce_logger_log_message', $saveFailure, PHP_INT_MAX, 3);
        $pricePrecision = null;
        try {
            $payload = $request->get_json_params();
            if (!is_array($payload) || !is_array($payload['amounts'] ?? null) || !is_string($payload['version'] ?? null)
                || !is_string($payload['actor'] ?? null) || strlen($payload['actor']) > 255) throw new InvalidArgumentException('Invalid invoice overwrite.');
            $invoiceNumber = $payload['invoice_number'] ?? '';
            if (!is_string($invoiceNumber) || mb_strlen($invoiceNumber)>100 || preg_match('/[\x00-\x1F\x7F]/', $invoiceNumber)) throw new InvalidArgumentException('Invalid invoice number.');
            $key = dardini_batch_operation($payload['operation_id'] ?? null);
            $operation = ['order_id'=>$id, 'request'=>$payload];
            foreach ([$wpdb->posts, $wpdb->postmeta, $wpdb->comments, $wpdb->commentmeta, $wpdb->prefix . 'woocommerce_order_items', $wpdb->prefix . 'woocommerce_order_itemmeta', Dardini_Batch_Store::table('operations')] as $table) {
                $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name=%s', $table));
                if (!$status || strcasecmp($status->Engine, 'InnoDB') !== 0) throw new RuntimeException('Invoice overwrites require transactional order, audit and operation tables.');
            }
            Dardini_Batch_Store::beginOperation('invoice-order-' . $id);
            $existing = Dardini_Batch_Store::replay($key, 'invoice', $operation);
            $hpos = Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
            Dardini_Batch_Store::begin([]);
            if ($existing !== null) { Dardini_Batch_Store::commit(); return rest_ensure_response($existing); }
            // Lock the parent, item rows and item metadata for both supported order stores.
            $parent = $hpos ? $wpdb->prefix . 'wc_orders' : $wpdb->posts;
            Dardini_Batch_Store::rows("SELECT id FROM {$parent} WHERE id=%d FOR UPDATE", [$id]);
            $parentColumn = $hpos ? 'parent_order_id' : 'post_parent';
            Dardini_Batch_Store::rows("SELECT id FROM {$parent} WHERE {$parentColumn}=%d FOR UPDATE", [$id]);
            $items = $wpdb->prefix . 'woocommerce_order_items'; $meta = $wpdb->prefix . 'woocommerce_order_itemmeta';
            Dardini_Batch_Store::rows("SELECT order_item_id FROM {$items} WHERE order_id=%d FOR UPDATE", [$id]);
            Dardini_Batch_Store::rows("SELECT m.meta_id FROM {$meta} m JOIN {$items} i ON i.order_item_id=m.order_item_id WHERE i.order_id=%d FOR UPDATE", [$id]);
            if ($hpos) {
                foreach (['wc_orders_meta'=>'order_id','wc_order_operational_data'=>'order_id'] as $suffix=>$column) {
                    Dardini_Batch_Store::rows('SELECT ' . $column . ' FROM ' . $wpdb->prefix . $suffix . ' WHERE ' . $column . '=%d FOR UPDATE', [$id]);
                }
            } else Dardini_Batch_Store::rows("SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id=%d FOR UPDATE", [$id]);
            $order = self::fresh($id);
            if ($order->has_status(['cancelled','refunded','trash']) || $order->get_refunds() || $order->get_total_refunded() != 0) throw new DomainException('Cancelled or refunded orders cannot be overwritten.');
            if ($hpos) {
                foreach (['wc_orders','wc_orders_meta','wc_order_operational_data'] as $suffix) {
                    $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name=%s', $wpdb->prefix . $suffix));
                    if (!$status || strcasecmp($status->Engine, 'InnoDB') !== 0) throw new RuntimeException('HPOS tables must be transactional.');
                }
            }
            $before = self::snapshot($order);
            if (!hash_equals(hash('sha256', wp_json_encode($before)), $payload['version'])) throw new DomainException('The order changed. Review it and prepare a new confirmation.');
            $digits = self::precision($order);
            $pricePrecision = static fn() => $digits;
            add_filter('wc_get_price_decimals', $pricePrecision, PHP_INT_MAX);
            self::apply($order, $payload['amounts']);
            $order->update_meta_data('_dardini_invoice_financial_audit', ['operation'=>$key,'actor'=>$payload['actor'], 'before'=>$before]);
            $order->save();
            if ($wpdb->last_error) throw new RuntimeException('Order save failed.');
            $order = self::fresh($id);
            $after = self::snapshot($order);
            self::verify($before, $after, $payload['amounts']);
            $note = $order->add_order_note('Invoice ' . sanitize_text_field($invoiceNumber !== '' ? $invoiceNumber : $order->get_order_number()) . ' financial overwrite by ' . sanitize_text_field($payload['actor']) . ': ' . $before['currency'] . ' ' . $before['total'] . ' → ' . $after['total'] . '. Operation ' . $key . '. No payment or refund was performed.');
            if (!$note || $wpdb->last_error) throw new RuntimeException('Order audit note failed.');
            $result = ['id'=>$id,'before'=>$before,'after'=>$after];
            Dardini_Batch_Store::remember($key, 'invoice', $operation, $result);
            Dardini_Batch_Store::commit();
            return rest_ensure_response($result);
        } catch (Throwable $error) { self::freshAfterFailure($id); return self::error($error); }
        finally {
            remove_filter('woocommerce_logger_log_message', $saveFailure, PHP_INT_MAX);
            if ($pricePrecision !== null) remove_filter('wc_get_price_decimals', $pricePrecision, PHP_INT_MAX);
            self::$touchedCoupons = [];
        }
    }

    private static function freshAfterFailure($id) {
        Dardini_Batch_Store::rollback();
        foreach (self::$touchedCoupons as $couponId) clean_post_cache($couponId);
        WC_Cache_Helper::invalidate_cache_group('coupons');
        try { self::fresh($id); } catch (Throwable $ignored) {}
    }

    private static function verify($before, $after, $amounts) {
        foreach (['status','currency','payment_method','transaction_id','paid','refunded'] as $key) {
            if ($before[$key] !== $after[$key]) throw new RuntimeException('A protected order field changed.');
        }
        foreach (['discount','shipping','tax','total'] as $key) {
            $digits = max(strlen(explode('.', (string) $after[$key])[1] ?? ''), strlen(explode('.', $amounts[$key])[1] ?? ''));
            if (self::minor((string) $after[$key], $digits) !== self::minor($amounts[$key], $digits)) throw new RuntimeException('Stored order amounts do not match the invoice.');
        }
        $precision = strlen(explode('.', $after['total'])[1] ?? '');
        $fees = 0; $subtotal = 0; $lineTotal = 0; $itemTax = 0; $taxRows = 0; $shipping = 0;
        foreach ($after['items'] as $id=>$item) {
            if ($item['type'] === 'tax') $taxRows += self::minor((string) $item['tax_total'], $precision) + self::minor((string) $item['shipping_tax_total'], $precision);
            if ($item['type'] === 'shipping') $shipping += self::minor((string) $item['total'], $precision);
            if (in_array($item['type'], ['line_item','fee','shipping'], true)) $itemTax += self::minor((string) $item['total_tax'], $precision, true);
            if ($item['type'] === 'fee') $fees += self::minor((string) $item['total'], $precision, true);
            if ($item['type'] !== 'line_item') continue;
            if (!isset($before['items'][$id])) throw new RuntimeException('Unexpected product line.');
            $subtotal += self::minor((string) $item['subtotal'], $precision);
            $lineTotal += self::minor((string) $item['total'], $precision);
            foreach (['product_id','variation_id','quantity','meta_data'] as $key) {
                if (wp_json_encode($before['items'][$id][$key]) !== wp_json_encode($item[$key])) throw new RuntimeException('Protected product data changed.');
            }
            if (self::minor((string) $item['subtotal'], $precision) !== self::minor($amounts['items'][$id], $precision)) throw new RuntimeException('Stored line subtotal does not match.');
        }
        if ($subtotal - $lineTotal !== self::minor($amounts['discount'], $precision)
            || $shipping !== self::minor($amounts['shipping'], $precision)
            || $taxRows !== self::minor($amounts['tax'], $precision) || $itemTax !== $taxRows) throw new RuntimeException('Stored financial rows do not reconcile.');
        if ($fees !== self::minor($amounts['fees'], $precision, true)) throw new RuntimeException('Stored fees do not match.');
    }

    private static function precision($order) {
        $precision = wc_get_price_decimals();
        if (class_exists('NumberFormatter')) {
            $format = new NumberFormatter('en_US', NumberFormatter::CURRENCY);
            $format->setTextAttribute(NumberFormatter::CURRENCY_CODE, $order->get_currency());
            $precision = $format->getAttribute(NumberFormatter::FRACTION_DIGITS);
        }
        if ($precision < 0 || $precision > 4) throw new InvalidArgumentException('Unsupported currency precision.');
        return $precision;
    }

    private static function apply($order, $amounts) {
        if (($amounts['currency'] ?? null) !== $order->get_currency()) throw new DomainException('Order currency changed.');
        $precision = self::precision($order);
        $values = [];
        foreach (['discount','fees','shipping','tax','total'] as $key) $values[$key] = self::minor($amounts[$key] ?? null, $precision, $key === 'fees');
        $lines = $order->get_items(); ksort($lines, SORT_NUMERIC); $weights = [];
        if (!is_array($amounts['items'] ?? null) || !is_array($amounts['quantities'] ?? null)
            || array_diff(array_keys($amounts['items']), array_keys($lines)) || array_diff(array_keys($lines), array_keys($amounts['items']))) throw new DomainException('Order products changed.');
        foreach ($lines as $id=>$line) {
            if (($amounts['quantities'][$id] ?? null) !== (string) $line->get_quantity()) throw new DomainException('Order quantities changed.');
            $weights[$id] = self::minor($amounts['items'][$id], $precision);
        }
        if ($values['discount'] > array_sum($weights)) throw new InvalidArgumentException('Invoice discount cannot exceed the product subtotal when overwriting an order.');
        if (array_sum($weights) - $values['discount'] + $values['fees'] + $values['shipping'] + $values['tax'] !== $values['total']) throw new InvalidArgumentException('Invoice breakdown does not match its total.');
        // Remove coupon-derived calculations before applying the explicit manual breakdown.
        foreach ($order->get_items('coupon') as $coupon) {
            self::$touchedCoupons[] = (new WC_Coupon($coupon->get_code()))->get_id();
            $order->remove_coupon($coupon->get_code());
        }
        $discounts = self::allocate($values['discount'], $weights);
        foreach ($lines as $id=>$line) { $line->set_subtotal(self::decimal($weights[$id], $precision)); $line->set_total(self::decimal($weights[$id] - $discounts[$id], $precision)); }
        foreach (['fee'=>'fees','shipping'=>'shipping'] as $type=>$key) {
            $group = $order->get_items($type);
            if (!$group && $values[$key] !== 0) {
                $item = $type === 'fee' ? new WC_Order_Item_Fee() : new WC_Order_Item_Shipping();
                $item->set_name($type === 'fee' ? 'Invoice fees' : 'Invoice shipping');
                $item->set_total('0');
                if ($type === 'fee') $item->set_tax_status('none'); else $item->set_method_id('other');
                $order->add_item($item); $group = [$item];
            }
            $parts = [];
            foreach ($group as $id=>$item) $parts[$id] = abs(self::minor((string) $item->get_total(), $precision, true));
            if ($parts && array_sum($parts) === 0) $parts = array_fill_keys(array_keys($parts), 1);
            foreach (self::allocate($values[$key], $parts) as $id=>$value) $group[$id]->set_total(self::decimal($value, $precision));
        }
        // Preserve existing rate/component proportions; fall back to a labelled manual tax.
        $targets = []; $taxWeights = []; $taxes = $order->get_items('tax');
        foreach ($order->get_items(['line_item','fee','shipping']) as $item) {
            $index = count($targets); $targets[] = $item;
            foreach ($item->get_taxes()['total'] ?? [] as $rate=>$value) $taxWeights[$index . ':' . $rate] = abs(self::minor((string) $value, $precision, true));
        }
        if (!array_sum($taxWeights)) {
            $rate = $taxes ? (int) reset($taxes)->get_rate_id() : 0;
            foreach ($targets as $index=>$item) $taxWeights[$index . ':' . $rate] = abs(self::minor((string) $item->get_total(), $precision, true));
            if ($targets && !array_sum($taxWeights)) $taxWeights['0:' . $rate] = 1;
        }
        $allocated = self::allocate($values['tax'], $taxWeights); $byItem = []; $byRate = [];
        foreach ($allocated as $key=>$value) {
            [$index,$rate] = explode(':', $key);
            $byItem[$index][$rate] = self::decimal($value, $precision);
            $kind = $targets[$index]->get_type() === 'shipping' ? 'shipping' : 'cart';
            $byRate[$rate][$kind] = ($byRate[$rate][$kind] ?? 0) + $value;
        }
        foreach ($targets as $index=>$item) {
            $tax = $byItem[$index] ?? [];
            $item->set_taxes($item->get_type() === 'line_item' ? ['subtotal'=>$tax,'total'=>$tax] : ['total'=>$tax]);
        }
        foreach ($taxes as $tax) $order->remove_item($tax->get_id());
        $shippingTax = 0;
        foreach ($byRate as $rate=>$parts) {
            $tax = new WC_Order_Item_Tax(); $tax->set_rate_id((int) $rate);
            if ((int) $rate > 0) $tax->set_rate((int) $rate);
            else { $tax->set_rate_code('INVOICE-MANUAL'); $tax->set_label('Manual invoice tax'); }
            $tax->set_tax_total(self::decimal($parts['cart'] ?? 0, $precision));
            $tax->set_shipping_tax_total(self::decimal($parts['shipping'] ?? 0, $precision));
            $shippingTax += $parts['shipping'] ?? 0; $order->add_item($tax);
        }
        $order->set_discount_total(self::decimal($values['discount'], $precision)); $order->set_discount_tax('0');
        $order->set_shipping_total(self::decimal($values['shipping'], $precision));
        $order->set_cart_tax(self::decimal($values['tax'] - $shippingTax, $precision));
        $order->set_shipping_tax(self::decimal($shippingTax, $precision));
        $order->set_total(self::decimal($values['total'], $precision));
        // Explicit taxes/fees are authoritative: calculate_totals() would recalculate/cap them.
        $order->save();
        if (self::minor((string) $order->get_total(), $precision) !== $values['total']) throw new RuntimeException('Order total could not be verified.');
    }
}
