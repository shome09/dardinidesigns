<?php

/** WooCommerce lifecycle integration; order allocations follow native stock events. */
class Dardini_Batch_Integration {
    private static array $orders = [];
    private static array $refundItems = [];
    private static $refund = null;

    public static function register() {
        require_once __DIR__ . '/product-data-store.php';
        add_filter('woocommerce_data_stores', [self::class, 'data_store']);
        add_filter('woocommerce_can_reduce_order_stock', [self::class, 'before_reduce'], 100, 2);
        add_action('woocommerce_reduce_order_item_stock', [self::class, 'reduced'], 10, 3);
        add_action('woocommerce_reduce_order_stock', [self::class, 'finish_reduce'], 100);
        add_filter('woocommerce_can_restore_order_stock', [self::class, 'before_restore'], 100, 2);
        add_action('woocommerce_restore_order_item_stock', [self::class, 'restored'], 10, 4);
        add_action('woocommerce_restore_order_stock', [self::class, 'finish_restore'], 100);
        add_action('woocommerce_create_refund', [self::class, 'refund_context'], 10, 2);
        add_filter('woocommerce_can_restock_refunded_items', [self::class, 'before_refund'], 100, 3);
        add_action('woocommerce_restock_refunded_item', [self::class, 'refunded'], 10, 5);
        add_filter('woocommerce_prevent_adjust_line_item_product_stock', [self::class, 'adjust_item'], 100, 3);
        add_action('woocommerce_product_before_set_stock', [self::class, 'guard_stock']);
        add_action('woocommerce_before_product_object_save', [self::class, 'guard_product']);
        add_filter('woocommerce_product_get_stock_quantity', [self::class, 'public_quantity'], 100, 2);
        add_filter('woocommerce_product_is_in_stock', [self::class, 'public_in_stock'], 100, 2);
        add_filter('woocommerce_product_backorders_allowed', [self::class, 'public_backorders'], 100, 2);
        add_filter('woocommerce_quantity_input_max', [self::class, 'public_maximum'], 100, 2);
        add_filter('woocommerce_add_to_cart_validation', [self::class, 'cart_validation'], 100, 3);
        add_filter('woocommerce_rest_prepare_product_object', [self::class, 'product_response'], 100, 3);
        add_action('woocommerce_rest_set_order_item', [self::class, 'guard_item_product'], 100);
        add_filter('woocommerce_email_enabled_new_order', [self::class, 'email_enabled']);
        add_filter('woocommerce_email_enabled_customer_processing_order', [self::class, 'email_enabled']);
        add_filter('woocommerce_email_enabled_customer_on_hold_order', [self::class, 'email_enabled']);
        add_action('woocommerce_product_options_inventory_product_data', [self::class, 'inventory_panel']);
        add_action('woocommerce_process_product_meta', [self::class, 'save_adjustment'], 30);
    }

    public static function data_store($stores) {
        if (($stores['product'] ?? '') === 'WC_Product_Data_Store_CPT') $stores['product'] = Dardini_Batch_Product_Data_Store::class;
        return $stores;
    }

    public static function guard_item_product($item) {
        if (!$item->is_type('line_item')) return;
        $batchId = (int) $item->get_meta('_dardini_batch_id', true);
        if ($batchId) Dardini_Batch_Store::batch($batchId, $item->get_product_id());
    }

    private static function product_ids($order) {
        $ids = [];
        foreach ($order->get_items() as $item) {
            if (Dardini_Batch_Store::tracked($item->get_product_id())) $ids[] = $item->get_product_id();
        }
        return array_unique($ids);
    }

    public static function before_reduce($can, $order) {
        if (!$can || isset(self::$orders['reduce:' . $order->get_id()])) return $can;
        $ids = self::product_ids($order);
        if (!$ids) return $can;
        Dardini_Batch_Store::begin($ids);
        try {
            $needed = [];
            foreach ($order->get_items() as $item) {
                if (in_array($item->get_product_id(), $ids, true)) $item->read_meta_data(true);
                if (!in_array($item->get_product_id(), $ids, true) || $item->get_meta('_reduced_stock', true)) continue;
                $batchId = (int) $item->get_meta('_dardini_batch_id', true);
                $batch = $batchId ? Dardini_Batch_Store::batch($batchId, $item->get_product_id()) : Dardini_Batch_Store::standard($item->get_product_id());
                $quantity = dardini_batch_quantity($item->get_quantity());
                if (Dardini_Manual_Sale::owns($order)) {
                    Dardini_Manual_Sale::allocation($item->get_product_id(), $quantity, $order->get_id());
                    continue;
                }
                if ($batch['kind'] === 'fixed' && !self::internal_order($order)) throw new DomainException('Override batches must be selected through the internal Sales portal.');
                $needed[$batch['id']] = ($needed[$batch['id']] ?? 0) + $quantity;
                if (Dardini_Batch_Store::available($batch, $order->get_id()) < $needed[$batch['id']]) {
                    throw new DomainException('Insufficient stock in the selected batch. Choose a different batch or quantity.');
                }
                if ($batch['kind'] === 'fixed' && wc_format_decimal($item->get_subtotal() / $quantity, 2) !== $batch['unit_price']) {
                    throw new DomainException('This order does not use the saved batch selling price.');
                }
            }
            self::$orders['reduce:' . $order->get_id()] = true;
            return true;
        } catch (Throwable $error) { Dardini_Batch_Store::rollback(); throw $error; }
    }

    public static function reduced($item, $change, $order) {
        if (!Dardini_Batch_Store::tracked($item->get_product_id())) return;
        try {
            Dardini_Batch_Store::take($item, dardini_batch_quantity($change['from'] - $change['to']));
        } catch (Throwable $error) { Dardini_Batch_Store::rollback(); throw $error; }
    }

    public static function finish_reduce($order) {
        if (isset(self::$orders['reduce:' . $order->get_id()])) {
            unset(self::$orders['reduce:' . $order->get_id()]);
            Dardini_Batch_Store::commit();
        }
    }

    private static function internal_order($order) {
        if (Dardini_Batch_Store::$creatingOrder) return true;
        $key = $order->get_meta('_dardini_batch_operation', true);
        if (!is_string($key) || $key === '') return false;
        $rows = Dardini_Batch_Store::rows('SELECT response_json FROM ' . Dardini_Batch_Store::table('operations') . ' WHERE operation_key=%s AND kind=%s', [$key, 'order']);
        return $rows && (int) (json_decode($rows[0]['response_json'], true)['id'] ?? 0) === $order->get_id();
    }

    public static function before_restore($can, $order) {
        if (!$can || isset(self::$orders['restore:' . $order->get_id()])) return $can;
        $ids = self::product_ids($order);
        if ($ids) {
            Dardini_Batch_Store::begin($ids);
            foreach ($order->get_items() as $item) {
                if (in_array($item->get_product_id(), $ids, true)) $item->read_meta_data(true);
            }
            self::$orders['restore:' . $order->get_id()] = true;
        }
        return $can;
    }

    public static function restored($item, $newStock, $oldStock, $order) {
        if (!Dardini_Batch_Store::tracked($item->get_product_id())) return;
        try { Dardini_Batch_Store::restore($item, dardini_batch_quantity($newStock - $oldStock)); }
        catch (Throwable $error) { Dardini_Batch_Store::rollback(); throw $error; }
    }

    public static function finish_restore($order) {
        if (isset(self::$orders['restore:' . $order->get_id()])) {
            unset(self::$orders['restore:' . $order->get_id()]);
            Dardini_Batch_Store::commit();
        }
    }

    public static function refund_context($refund, $args) {
        self::$refund = $refund;
    }

    public static function before_refund($can, $order, $lines) {
        if (!$can) return false;
        $ids = self::product_ids($order);
        if (!$ids) return true;
        $items = [];
        foreach ($order->get_items() as $itemId => $item) {
            if (!in_array($item->get_product_id(), $ids, true) || empty($lines[$itemId]['qty']) || !$item->get_meta('_reduced_stock', true)) continue;
            $quantity = dardini_batch_quantity($lines[$itemId]['qty']);
            if ($quantity > (int) $item->get_meta('_reduced_stock', true)) throw new DomainException('Cannot restock more than the outstanding batch allocation.');
            $items[] = ['item_id' => $itemId, 'product_id' => $item->get_product_id(), 'quantity' => $quantity];
        }
        if (!$items) return true;
        Dardini_Batch_Store::begin($ids);
        try {
            if (self::$refund && self::$refund->get_id()) {
                $key = 'refund-restock:' . self::$refund->get_id();
                if (Dardini_Batch_Store::replay($key, 'refund', $items) !== null) {
                    Dardini_Batch_Store::commit();
                    return false;
                }
            }
            self::$refundItems = $items;
            self::$orders['refund:' . $order->get_id()] = $items;
            return true;
        } catch (Throwable $error) { Dardini_Batch_Store::rollback(); throw $error; }
    }

    public static function refunded($productId, $oldStock, $newStock, $order, $product) {
        if (!Dardini_Batch_Store::tracked($productId)) return;
        try {
            foreach (self::$refundItems as $index => $allocation) {
                if ($allocation['product_id'] !== $productId) continue;
                if ($allocation['quantity'] !== (int) ($newStock - $oldStock)) throw new DomainException('Unexpected refund stock adjustment.');
                Dardini_Batch_Store::restore($order->get_item($allocation['item_id']), $allocation['quantity']);
                unset(self::$refundItems[$index]);
                break;
            }
            if (!self::$refundItems && isset(self::$orders['refund:' . $order->get_id()])) {
                if (self::$refund && self::$refund->get_id()) Dardini_Batch_Store::remember('refund-restock:' . self::$refund->get_id(), 'refund', self::$orders['refund:' . $order->get_id()], ['restocked' => true]);
                unset(self::$orders['refund:' . $order->get_id()]);
                Dardini_Batch_Store::commit();
            }
        } catch (Throwable $error) { Dardini_Batch_Store::rollback(); throw $error; }
    }

    public static function adjust_item($prevent, $item, $itemQuantity) {
        if ($prevent || !Dardini_Batch_Store::tracked($item->get_product_id())) return $prevent;
        if ($item->get_meta('_reduced_stock', true) === '') return true;
        $target = $itemQuantity >= 0 ? $itemQuantity : $item->get_quantity();
        $reduced = (int) $item->get_meta('_reduced_stock', true);
        $refunded = (int) $item->get_meta('_restock_refunded_items', true);
        $delta = $target === 0 ? -$reduced : $target - $refunded - $reduced;
        if (!$delta) return true;
        Dardini_Batch_Store::begin([$item->get_product_id()]);
        try {
            $batch = $item->get_meta('_dardini_batch_id', true)
                ? Dardini_Batch_Store::batch((int) $item->get_meta('_dardini_batch_id', true), $item->get_product_id())
                : Dardini_Batch_Store::standard($item->get_product_id());
            if ($delta > 0) {
                if (!Dardini_Manual_Sale::owns($item->get_order())) {
                    if ($batch['kind'] === 'fixed' && !self::internal_order($item->get_order())) throw new DomainException('Override stock must belong to an internal batch sale.');
                    if (Dardini_Batch_Store::available($batch, $item->get_order_id()) < $delta) throw new DomainException('Insufficient batch stock for this quantity change.');
                }
                Dardini_Batch_Store::take($item, dardini_batch_quantity($delta));
            } else {
                Dardini_Batch_Store::restore($item, abs($delta));
            }
            $stock = wc_update_product_stock($item->get_product(), abs($delta), $delta > 0 ? 'decrease' : 'increase');
            if (is_wp_error($stock)) throw new RuntimeException($stock->get_error_message());
            $item->update_meta_data('_reduced_stock', max(0, $reduced + $delta));
            $item->save();
            Dardini_Batch_Store::commit();
            return true;
        } catch (Throwable $error) { Dardini_Batch_Store::rollback(); throw $error; }
    }

    public static function guard_stock($product) {
        if (Dardini_Batch_Store::tracked($product->get_id()) && Dardini_Batch_Store::$depth === 0) {
            throw new WC_Data_Exception('dardini_batch_stock', 'This product has batch-managed stock. Use Quick Add, a batch sale or the batch stock adjustment panel.');
        }
    }

    public static function guard_product($product) {
        if (Dardini_Batch_Store::tracked($product->get_id()) && Dardini_Batch_Store::$depth === 0 && array_key_exists('stock_quantity', $product->get_changes())) {
            throw new WC_Data_Exception('dardini_batch_stock', 'Use a batch receipt or adjustment to change this product stock.');
        }
        if (Dardini_Batch_Store::tracked($product->get_id()) && (!$product->is_type('simple') || !$product->get_manage_stock('edit'))) {
            throw new WC_Data_Exception('dardini_batch_product', 'Batch-tracked products must remain simple products with managed stock.');
        }
    }

    public static function public_context() {
        if (Dardini_Batch_Store::$depth > 0) return false;
        $route = (string) ($_SERVER['REQUEST_URI'] ?? '');
        if (str_contains($route, '/wc/store/')) return true;
        if (str_contains($route, '/wc/v')) return false;
        return PHP_SAPI !== 'cli' && !is_admin();
    }

    public static function public_quantity($quantity, $product) {
        if (self::public_context() && $product && Dardini_Batch_Store::tracked($product->get_id())) {
            return (int) Dardini_Batch_Store::standard($product->get_id())['remaining'];
        }
        return $quantity;
    }

    public static function public_in_stock($inStock, $product) {
        if (self::public_context() && Dardini_Batch_Store::tracked($product->get_id())) return self::public_quantity(0, $product) > 0;
        return $inStock;
    }

    public static function public_maximum($maximum, $product) {
        if (!self::public_context() || !$product || !Dardini_Batch_Store::tracked($product->get_id())) return $maximum;
        $orderId = WC()->session ? (int) (WC()->session->get('store_api_draft_order') ?: WC()->session->get('order_awaiting_payment')) : 0;
        return Dardini_Batch_Store::available(Dardini_Batch_Store::standard($product->get_id()), $orderId);
    }

    public static function public_backorders($allowed, $productId) {
        return self::public_context() && Dardini_Batch_Store::tracked($productId) ? false : $allowed;
    }

    public static function cart_validation($valid, $productId, $quantity) {
        if (!Dardini_Batch_Store::tracked($productId)) return $valid;
        $inCart = 0;
        if (WC()->cart) foreach (WC()->cart->get_cart() as $line) if ((int) $line['product_id'] === (int) $productId) $inCart += $line['quantity'];
        if ($inCart + $quantity > Dardini_Batch_Store::available(Dardini_Batch_Store::standard($productId))) {
            wc_add_notice('Only standard-price stock can be purchased on the website. Please reduce the quantity.', 'error');
            return false;
        }
        return $valid;
    }

    public static function product_response($response, $product, $request) {
        if (!Dardini_Batch_Store::tracked($product->get_id()) || !current_user_can('edit_products')) return $response;
        $data = $response->get_data();
        $data['dardini_batches'] = Dardini_Batch_Store::summary($product->get_id());
        $response->set_data($data);
        return $response;
    }

    public static function email_enabled($enabled) {
        return Dardini_Batch_Store::$creatingOrder ? false : $enabled;
    }

    public static function inventory_panel() {
        global $product_object;
        if (!$product_object || !Dardini_Batch_Store::tracked($product_object->get_id())) return;
        echo '<div class="options_group"><p class="form-field"><strong>Batch-managed inventory</strong><br>Product prices remain standard prices. Adjust quantities by batch below.</p>';
        wp_nonce_field('dardini_batch_adjust', 'dardini_batch_adjust_nonce');
        echo '<p class="form-field"><label for="dardini_batch_adjust_id">Batch</label><select id="dardini_batch_adjust_id" name="dardini_batch_adjust_id"><option value="">Choose a batch</option>';
        foreach (Dardini_Batch_Store::stock($product_object->get_id()) as $batch) {
            echo '<option value="' . esc_attr($batch['id']) . '">#' . esc_html($batch['id'] . ' ' . $batch['kind'] . ' / ' . $batch['container'] . ' / available ' . Dardini_Batch_Store::available($batch)) . '</option>';
        }
        echo '</select></p><p class="form-field"><label for="dardini_batch_delta">Quantity change</label><input id="dardini_batch_delta" name="dardini_batch_delta" type="number" step="1" placeholder="+3 or -2"></p><p class="form-field"><label for="dardini_batch_reason">Reason</label><input id="dardini_batch_reason" name="dardini_batch_reason" maxlength="500"></p>';
        echo '<input type="hidden" name="dardini_batch_operation" value="' . esc_attr(wp_generate_uuid4()) . '"></div>';
    }

    public static function save_adjustment($productId) {
        if (empty($_POST['dardini_batch_delta']) || !Dardini_Batch_Store::tracked($productId)) return;
        try {
            if (!current_user_can('edit_product', $productId) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['dardini_batch_adjust_nonce'] ?? '')), 'dardini_batch_adjust')) throw new InvalidArgumentException('Invalid batch adjustment permission or session.');
            Dardini_Batch_Store::adjust(['product_id' => $productId,
                'batch_id' => wp_unslash($_POST['dardini_batch_adjust_id'] ?? ''), 'delta' => wp_unslash($_POST['dardini_batch_delta']),
                'reason' => wp_unslash($_POST['dardini_batch_reason'] ?? ''), 'operation_id' => wp_unslash($_POST['dardini_batch_operation'] ?? '')]);
        } catch (Throwable $error) { WC_Admin_Meta_Boxes::add_error($error->getMessage()); }
    }
}
