<?php

/** Transactional batch inventory. Public product prices are never written here. */
class Dardini_Batch_Store {
    public static int $depth = 0;
    public static bool $creatingOrder = false;
    private static array $locks = [];
    private static ?string $operationLock = null;

    public static function table($name) {
        global $wpdb;
        return $wpdb->prefix . 'dardini_batch_' . $name;
    }

    public static function install() {
        global $wpdb;
        if (!defined('WC_VERSION') || version_compare(WC_VERSION, '9.1', '<')) {
            wp_die('Dardini Product Batches requires WooCommerce 9.1 or later.');
        }
        foreach (['posts', 'postmeta', 'woocommerce_order_items', 'woocommerce_order_itemmeta', 'wc_product_meta_lookup', 'wc_reserved_stock', 'wc_orders', 'wc_order_addresses', 'wc_order_operational_data', 'wc_orders_meta'] as $table) {
            $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s', $wpdb->prefix . $table));
            if ($status && strcasecmp($status->Engine, 'InnoDB') !== 0) wp_die('Batch inventory requires InnoDB tables. Convert ' . esc_html($status->Name) . ' before activating.');
        }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        dbDelta('CREATE TABLE ' . self::table('stock') . " (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            product_id bigint unsigned NOT NULL,
            standard_product_id bigint unsigned DEFAULT NULL,
            kind varchar(16) NOT NULL,
            unit_price decimal(12,2) NOT NULL,
            received bigint unsigned NOT NULL,
            remaining bigint unsigned NOT NULL,
            container varchar(255) NOT NULL DEFAULT '',
            added_date date NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY standard_product (standard_product_id),
            KEY product (product_id,id)
        ) ENGINE=InnoDB $charset;");
        dbDelta('CREATE TABLE ' . self::table('allocations') . " (
            item_id bigint unsigned NOT NULL,
            batch_id bigint unsigned NOT NULL,
            quantity bigint unsigned NOT NULL,
            PRIMARY KEY  (item_id,batch_id)
        ) ENGINE=InnoDB $charset;");
        dbDelta('CREATE TABLE ' . self::table('operations') . " (
            operation_key varchar(100) NOT NULL,
            kind varchar(16) NOT NULL,
            payload_hash char(64) NOT NULL,
            response_json longtext NOT NULL,
            actor_id bigint unsigned NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (operation_key)
        ) ENGINE=InnoDB $charset;");
        update_option('dardini_batch_schema_version', '1.0.0', false);
        update_option('dardini_batch_resume_required', true, false);
    }

    /** Deactivation pauses tracked listings rather than exposing private stock at the public price. */
    public static function pause() {
        self::listing_statuses(true);
    }

    public static function resume() {
        self::listing_statuses(false);
        delete_option('dardini_batch_resume_required');
    }

    private static function listing_statuses($pause) {
        for ($offset = 0; ; $offset += 100) {
            $ids = get_posts(['post_type' => 'product', 'post_status' => 'any', 'numberposts' => 100, 'offset' => $offset,
                'orderby' => 'ID', 'order' => 'ASC', 'fields' => 'ids', 'meta_key' => '_dardini_batch_managed', 'meta_value' => 'yes']);
            foreach ($ids as $id) {
                $product = wc_get_product($id);
                if (!$product) continue;
                $previous = $product->get_meta('_dardini_batch_paused_status', true);
                if ($pause && !$previous) {
                    $product->update_meta_data('_dardini_batch_paused_status', $product->get_status('edit'));
                    $product->set_status('draft');
                    $product->save();
                } elseif (!$pause && $previous) {
                    $product->set_status($previous);
                    $product->delete_meta_data('_dardini_batch_paused_status');
                    $product->save();
                }
            }
            if (count($ids) < 100) break;
        }
    }

    public static function query($sql, $args = []) {
        global $wpdb;
        $result = $wpdb->query($args ? $wpdb->prepare($sql, ...$args) : $sql);
        if ($result === false) throw new RuntimeException('The batch inventory database could not be updated.');
        return $result;
    }

    public static function rows($sql, $args = []) {
        global $wpdb;
        $rows = $wpdb->get_results($args ? $wpdb->prepare($sql, ...$args) : $sql, ARRAY_A);
        if ($wpdb->last_error) throw new RuntimeException('The batch inventory database could not be read.');
        return $rows;
    }

    public static function tracked($productId) {
        return get_post_meta($productId, '_dardini_batch_managed', true) === 'yes';
    }

    /** Serialise one manual order identifier before acquiring product locks. */
    public static function beginOperation($key) {
        global $wpdb;
        $lock = 'dd-sale-' . substr(hash('sha256', $wpdb->prefix . ':' . $key), 0, 48);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', $lock)) !== 1) {
            throw new RuntimeException('This sale is being processed. Retry the same submission.');
        }
        self::$operationLock = $lock;
    }

    public static function begin($productIds) {
        global $wpdb;
        $productIds = array_unique(array_map('intval', $productIds));
        sort($productIds, SORT_NUMERIC);
        try {
            foreach ($productIds as $id) {
                if (isset(self::$locks[$id])) continue;
                $key = 'dd-batch-' . substr(hash('sha256', $wpdb->prefix), 0, 10) . '-' . $id;
                if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', $key)) !== 1) {
                    throw new RuntimeException('This product is being updated. Please retry with the same operation identifier.');
                }
                self::$locks[$id] = $key;
                clean_post_cache($id);
            }
            if (self::$depth === 0) self::query('START TRANSACTION');
            self::$depth++;
        } catch (Throwable $error) {
            self::rollback();
            throw $error;
        }
    }

    public static function commit() {
        if (self::$depth <= 0) return;
        if (self::$depth > 1) { self::$depth--; return; }
        try {
            foreach (array_keys(self::$locks) as $id) {
                if (!self::tracked($id)) continue;
                clean_post_cache($id);
                $product = wc_get_product($id);
                $remaining = array_sum(array_column(self::stock($id), 'remaining'));
                if (!$product || (int) $product->get_stock_quantity('edit') !== $remaining) throw new RuntimeException('Batch and product stock do not agree. The transaction was rolled back.');
                update_post_meta($id, '_dardini_batch_revision', (int) get_post_meta($id, '_dardini_batch_revision', true) + 1);
            }
            self::query('COMMIT');
            self::$depth = 0;
            self::release();
        } catch (Throwable $error) { self::rollback(); throw $error; }
    }

    public static function rollback() {
        global $wpdb;
        if (self::$depth > 0 && isset($wpdb)) $wpdb->query('ROLLBACK');
        self::$depth = 0;
        self::$creatingOrder = false;
        self::release();
    }

    private static function release() {
        global $wpdb;
        foreach (self::$locks as $id => $key) {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $key));
            clean_post_cache($id);
            wc_delete_product_transients($id);
        }
        self::$locks = [];
        if (self::$operationLock !== null) {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', self::$operationLock));
            self::$operationLock = null;
        }
    }

    public static function product($id) {
        $product = wc_get_product($id);
        if (!$product || !$product->is_type('simple') || !$product->managing_stock()
            || $product->get_stock_quantity('edit') === null || $product->get_stock_quantity('edit') < 0
            || floor((float) $product->get_stock_quantity('edit')) !== (float) $product->get_stock_quantity('edit')) {
            throw new InvalidArgumentException('Batch tracking requires a simple product with known, non-negative, whole-number managed stock.');
        }
        if ($product->get_data_store()->get_current_class_name() !== Dardini_Batch_Product_Data_Store::class) {
            throw new InvalidArgumentException('This product uses an unsupported custom product data store.');
        }
        return $product;
    }

    public static function stock($productId) {
        return self::rows('SELECT * FROM ' . self::table('stock') . ' WHERE product_id = %d ORDER BY id', [$productId]);
    }

    public static function batch($batchId, $productId) {
        $rows = self::rows('SELECT * FROM ' . self::table('stock') . ' WHERE id = %d AND product_id = %d' . (self::$depth > 0 ? ' FOR UPDATE' : ''), [$batchId, $productId]);
        if (!$rows) throw new InvalidArgumentException('The selected batch does not belong to this product.');
        return $rows[0];
    }

    public static function standard($productId) {
        $rows = self::rows('SELECT * FROM ' . self::table('stock') . ' WHERE standard_product_id = %d' . (self::$depth > 0 ? ' FOR UPDATE' : ''), [$productId]);
        if (!$rows) throw new RuntimeException('The standard-stock batch is missing.');
        return $rows[0];
    }

    public static function available($batch, $excludeOrder = 0) {
        if (self::$depth > 0) add_filter('woocommerce_query_for_reserved_stock', [self::class, 'lock_reserved_query'], PHP_INT_MAX);
        try {
            $held = $batch['kind'] === 'standard'
                ? (int) wc_get_held_stock_quantity(wc_get_product((int) $batch['product_id']), $excludeOrder) : 0;
        } finally {
            if (self::$depth > 0) remove_filter('woocommerce_query_for_reserved_stock', [self::class, 'lock_reserved_query'], PHP_INT_MAX);
        }
        return max(0, (int) $batch['remaining'] - $held);
    }

    public static function lock_reserved_query($query) {
        return preg_match('/FOR\s+UPDATE\s*$/i', $query) ? $query : $query . ' FOR UPDATE';
    }

    public static function summary($productId) {
        $product = wc_get_product($productId);
        if (!$product) throw new InvalidArgumentException('Product not found.');
        $batches = [];
        if (self::tracked($productId)) {
            foreach (self::stock($productId) as $row) {
                $batches[] = [
                    'id' => (int) $row['id'], 'kind' => $row['kind'], 'unit_price' => $row['unit_price'],
                    'received' => (int) $row['received'], 'remaining' => (int) $row['remaining'],
                    'available' => self::available($row), 'container' => $row['container'], 'added_date' => $row['added_date'],
                ];
            }
        }
        return ['product_id' => (int) $productId, 'tracked' => self::tracked($productId),
            'supports_batches' => $product->is_type('simple') && $product->managing_stock() && $product->get_stock_quantity('edit') !== null && $product->get_stock_quantity('edit') >= 0 && floor((float) $product->get_stock_quantity('edit')) === (float) $product->get_stock_quantity('edit') && $product->get_data_store()->get_current_class_name() === Dardini_Batch_Product_Data_Store::class,
            'currency' => get_woocommerce_currency(), 'product_price' => $product->get_price('edit'),
            'total_remaining' => (int) $product->get_stock_quantity('edit'), 'batches' => $batches];
    }

    public static function replay($key, $kind, $payload) {
        $rows = self::rows('SELECT * FROM ' . self::table('operations') . ' WHERE operation_key = %s', [$key]);
        if (!$rows) return null;
        if ($rows[0]['kind'] !== $kind || !hash_equals($rows[0]['payload_hash'], hash('sha256', wp_json_encode($payload)))) {
            throw new DomainException('This operation identifier was already used with different data.');
        }
        return json_decode($rows[0]['response_json'], true, 512, JSON_THROW_ON_ERROR);
    }

    public static function remember($key, $kind, $payload, $response) {
        self::query('INSERT INTO ' . self::table('operations') . ' (operation_key,kind,payload_hash,response_json,actor_id,created_at) VALUES (%s,%s,%s,%s,%d,UTC_TIMESTAMP())',
            [$key, $kind, hash('sha256', wp_json_encode($payload)), wp_json_encode($response), get_current_user_id()]);
    }

    public static function initialise($product) {
        if (self::tracked($product->get_id())) return;
        self::query('INSERT INTO ' . self::table('stock') . ' (product_id,standard_product_id,kind,unit_price,received,remaining,added_date,created_at) VALUES (%d,%d,%s,%s,%d,%d,%s,UTC_TIMESTAMP())',
            [$product->get_id(), $product->get_id(), 'standard', wc_format_decimal($product->get_price('edit') ?: '0', 2),
                (int) $product->get_stock_quantity('edit'), (int) $product->get_stock_quantity('edit'), current_time('Y-m-d')]);
        $product->update_meta_data('_dardini_batch_managed', 'yes');
        $product->save();
    }

    public static function receipt($input) {
        global $wpdb;
        $id = dardini_batch_quantity($input['product_id'] ?? null);
        $quantity = dardini_batch_quantity($input['quantity'] ?? null);
        $key = dardini_batch_operation($input['operation_id'] ?? null);
        $mode = $input['mode'] ?? '';
        if (!in_array($mode, ['new_batch', 'standard'], true)) throw new InvalidArgumentException('Invalid receipt mode.');
        $price = $mode === 'new_batch' ? dardini_batch_price($input['price'] ?? null) : null;
        $date = dardini_batch_date($input['added_date'] ?? null);
        $container = $input['container'] ?? '';
        if (!is_string($container) || mb_strlen($container) > 255) throw new InvalidArgumentException('Invalid container number.');
        $payload = ['product_id' => $id, 'quantity' => $quantity, 'mode' => $mode, 'price' => $price, 'added_date' => $date, 'container' => $container];
        self::begin([$id]);
        try {
            $existing = self::replay($key, 'receipt', $payload);
            if ($existing !== null) { self::commit(); return $existing; }
            $product = self::product($id);
            self::initialise($product);
            if ($mode === 'new_batch') {
                self::query('INSERT INTO ' . self::table('stock') . ' (product_id,kind,unit_price,received,remaining,container,added_date,created_at) VALUES (%d,%s,%s,%d,%d,%s,%s,UTC_TIMESTAMP())',
                    [$id, 'fixed', $price, $quantity, $quantity, $container, $date]);
                $batchId = (int) $wpdb->insert_id;
            } else {
                $batchId = (int) self::standard($id)['id'];
                self::query('UPDATE ' . self::table('stock') . ' SET received=received+%d, remaining=remaining+%d WHERE id=%d', [$quantity, $quantity, $batchId]);
            }
            $stock = wc_update_product_stock($product, $quantity, 'increase');
            if (is_wp_error($stock)) throw new RuntimeException($stock->get_error_message());
            $response = ['product_id' => $id, 'batch_id' => $batchId, 'quantity' => $quantity, 'new_stock' => (int) $stock, 'mode' => $mode];
            self::remember($key, 'receipt', $payload, $response);
            self::commit();
            return $response;
        } catch (Throwable $error) { self::rollback(); throw $error; }
    }

    public static function take($item, $quantity) {
        if (Dardini_Manual_Sale::owns($item->get_order())) {
            Dardini_Manual_Sale::take($item, $quantity);
            return;
        }
        $id = $item->get_product_id();
        $batchId = (int) $item->get_meta('_dardini_batch_id', true);
        $batch = $batchId ? self::batch($batchId, $id) : self::standard($id);
        if ((int) $batch['remaining'] < $quantity) throw new DomainException('Insufficient stock in the selected batch.');
        self::query('UPDATE ' . self::table('stock') . ' SET remaining=remaining-%d WHERE id=%d', [$quantity, $batch['id']]);
        self::query('INSERT INTO ' . self::table('allocations') . ' (item_id,batch_id,quantity) VALUES (%d,%d,%d) ON DUPLICATE KEY UPDATE quantity=quantity+VALUES(quantity)', [$item->get_id(), $batch['id'], $quantity]);
        $item->update_meta_data('_dardini_batch_id', (int) $batch['id']);
        if (!$item->get_meta('_dardini_batch_unit_price', true)) $item->update_meta_data('_dardini_batch_unit_price', $batch['unit_price']);
        $item->save();
    }

    public static function restore($item, $quantity) {
        $allocations = self::rows('SELECT * FROM ' . self::table('allocations') . ' WHERE item_id=%d AND quantity>0 ORDER BY batch_id', [$item->get_id()]);
        if (!$allocations) {
            // Orders reduced before batch tracking belong to the initial standard-stock batch.
            if ($item->get_meta('_dardini_batch_id', true)) throw new DomainException('This batch allocation has already been restored.');
            $batch = self::standard($item->get_product_id());
            self::query('UPDATE ' . self::table('stock') . ' SET remaining=remaining+%d WHERE id=%d', [$quantity, $batch['id']]);
            return;
        }
        if (array_sum(array_column($allocations, 'quantity')) < $quantity) throw new DomainException('Cannot restore more than the allocated batch quantity.');
        foreach ($allocations as $allocation) {
            $restore = min($quantity, (int) $allocation['quantity']);
            self::query('UPDATE ' . self::table('stock') . ' SET remaining=remaining+%d WHERE id=%d', [$restore, $allocation['batch_id']]);
            self::query('UPDATE ' . self::table('allocations') . ' SET quantity=quantity-%d WHERE item_id=%d AND batch_id=%d', [$restore, $item->get_id(), $allocation['batch_id']]);
            $quantity -= $restore;
            if (!$quantity) break;
        }
    }

    public static function adjust($input) {
        $productId = dardini_batch_quantity($input['product_id'] ?? null);
        $batchId = dardini_batch_quantity($input['batch_id'] ?? null);
        $delta = filter_var($input['delta'] ?? null, FILTER_VALIDATE_INT);
        $reason = $input['reason'] ?? '';
        if ($delta === false || !$delta || abs($delta) > 2147483647 || !is_string($reason) || trim($reason) === '' || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Enter a non-zero whole-number adjustment and a reason (maximum 500 characters).');
        }
        $key = dardini_batch_operation($input['operation_id'] ?? null);
        $payload = ['product_id' => $productId, 'batch_id' => $batchId, 'delta' => $delta, 'reason' => trim($reason)];
        self::begin([$productId]);
        try {
            $existing = self::replay($key, 'adjust', $payload);
            if ($existing !== null) { self::commit(); return $existing; }
            $batch = self::batch($batchId, $productId);
            if ($delta < 0 && self::available($batch) < abs($delta)) throw new DomainException('This adjustment would consume unavailable or reserved stock.');
            self::query('UPDATE ' . self::table('stock') . ' SET remaining=remaining+%d WHERE id=%d', [$delta, $batchId]);
            $stock = wc_update_product_stock(self::product($productId), abs($delta), $delta > 0 ? 'increase' : 'decrease');
            if (is_wp_error($stock)) throw new RuntimeException($stock->get_error_message());
            $response = ['batch_id' => $batchId, 'new_stock' => (int) $stock, 'remaining' => (int) $batch['remaining'] + $delta];
            self::remember($key, 'adjust', $payload, $response);
            self::commit();
            return $response;
        } catch (Throwable $error) { self::rollback(); throw $error; }
    }
}
