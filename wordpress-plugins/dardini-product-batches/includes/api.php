<?php

class Dardini_Batch_API {
    public static function register() {
        register_rest_route('wc/v3', '/dardini-batches', [
            'methods' => 'GET', 'callback' => [self::class, 'listing'], 'permission_callback' => [self::class, 'can_read'],
        ]);
        foreach (['receipts' => 'receipt', 'orders' => 'order', 'adjustments' => 'adjust'] as $path => $method) {
            register_rest_route('wc/v3', '/dardini-batches/' . $path, [
                'methods' => 'POST', 'callback' => [self::class, $method], 'permission_callback' => [self::class, 'can_write'],
            ]);
        }
    }

    public static function can_read() {
        return current_user_can('edit_products');
    }

    public static function can_write() {
        return current_user_can('edit_products') && current_user_can('edit_shop_orders');
    }

    private static function error($error) {
        Dardini_Batch_Store::rollback();
        $status = $error instanceof InvalidArgumentException ? 400 : ($error instanceof DomainException ? 409 : 503);
        if ($status === 503) wc_get_logger()->error($error->getMessage(), ['source' => 'dardini-batches']);
        return new WP_Error('dardini_batch_error', $status === 503 ? 'Batch inventory is unavailable. Retry with the same operation identifier.' : $error->getMessage(), ['status' => $status]);
    }

    public static function listing($request) {
        try {
            $ids = $request->get_param('product_ids');
            if (!is_string($ids) || !preg_match('/^\d+(?:,\d+){0,99}$/D', $ids)) throw new InvalidArgumentException('Provide between 1 and 100 product IDs.');
            $result = [];
            foreach (array_unique(explode(',', $ids)) as $id) {
                $id = dardini_batch_quantity($id);
                $result[$id] = Dardini_Batch_Store::summary($id);
            }
            return rest_ensure_response(['version' => '1.0.1', 'products' => $result]);
        } catch (Throwable $error) { return self::error($error); }
    }

    public static function receipt($request) {
        try { return rest_ensure_response(Dardini_Batch_Store::receipt($request->get_json_params() ?? [])); }
        catch (Throwable $error) { return self::error($error); }
    }

    public static function adjust($request) {
        try { return rest_ensure_response(Dardini_Batch_Store::adjust($request->get_json_params() ?? [])); }
        catch (Throwable $error) { return self::error($error); }
    }

    /** Create through WooCommerce's existing order controller, enforcing the saved batch price. */
    public static function order($request) {
        try {
            $input = $request->get_json_params() ?? [];
            $id = dardini_batch_quantity($input['product_id'] ?? null);
            $batchId = dardini_batch_quantity($input['batch_id'] ?? null);
            $quantity = dardini_batch_quantity($input['quantity'] ?? null);
            $key = dardini_batch_operation($input['operation_id'] ?? null);
            $data = $input['order'] ?? null;
            if (!is_array($data) || count($data['line_items'] ?? []) !== 1) throw new InvalidArgumentException('A batch sale must contain exactly one product line.');
            $payload = ['product_id' => $id, 'batch_id' => $batchId, 'quantity' => $quantity, 'order' => $data];
            Dardini_Batch_Store::begin([$id]);
            $existing = Dardini_Batch_Store::replay($key, 'order', $payload);
            if ($existing !== null) { Dardini_Batch_Store::commit(); return rest_ensure_response($existing); }
            Dardini_Batch_Store::product($id);
            $batch = Dardini_Batch_Store::batch($batchId, $id);
            if (Dardini_Batch_Store::available($batch) < $quantity) throw new DomainException('Insufficient stock in the selected batch.');
            $line = $data['line_items'][0];
            if ((int) ($line['product_id'] ?? 0) !== $id || (int) ($line['quantity'] ?? 0) !== $quantity) throw new InvalidArgumentException('Batch and order line do not match.');
            if ($batch['kind'] === 'fixed') {
                $total = wc_format_decimal((float) $batch['unit_price'] * $quantity, 2);
                $line['subtotal'] = $total;
                $line['total'] = $total;
            } elseif (!is_numeric($line['total'] ?? null) || (float) $line['total'] <= 0) {
                throw new InvalidArgumentException('Select a valid standard-stock selling price.');
            }
            $line['meta_data'] = [
                ['key' => '_dardini_batch_id', 'value' => $batchId],
                ['key' => '_dardini_batch_unit_price', 'value' => $batch['kind'] === 'fixed' ? $batch['unit_price'] : wc_format_decimal((float) $line['total'] / $quantity, 2)],
                ['key' => 'Batch', 'value' => '#' . $batchId . ($batch['container'] !== '' ? ' / ' . $batch['container'] : '')],
            ];
            $data['line_items'] = [$line];
            $data['status'] = 'processing';
            $data['set_paid'] = true;
            $data['meta_data'][] = ['key' => '_dardini_batch_operation', 'value' => $key];
            $create = new WP_REST_Request('POST', '/wc/v3/orders');
            $create->set_body_params($data);
            Dardini_Batch_Store::$creatingOrder = true;
            $response = (new WC_REST_Orders_Controller())->create_item($create);
            if (is_wp_error($response)) throw new InvalidArgumentException($response->get_error_message());
            $created = $response->get_data();
            if (empty($created['id'])) throw new RuntimeException('WooCommerce did not return an order ID.');
            $result = ['id' => (int) $created['id'], 'batch_id' => $batchId, 'quantity' => $quantity, 'total' => $created['total'], 'currency' => $created['currency']];
            Dardini_Batch_Store::remember($key, 'order', $payload, $result);
            Dardini_Batch_Store::commit();
            Dardini_Batch_Store::$creatingOrder = false;
            try {
                foreach (['WC_Email_New_Order', 'WC_Email_Customer_Processing_Order'] as $type) {
                    $emails = WC()->mailer()->get_emails();
                    if (isset($emails[$type])) $emails[$type]->trigger($created['id']);
                }
            } catch (Throwable $error) { wc_get_logger()->error('Batch order notification failed for order ' . $created['id'], ['source' => 'dardini-batches']); }
            return rest_ensure_response($result);
        } catch (Throwable $error) { return self::error($error); }
    }
}
