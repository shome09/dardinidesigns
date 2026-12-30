<?php

const SALE_INVOICE_FIELDS = [
    'invoice_number' => 100, 'invoice_date' => 10, 'customer_details' => 2000,
    'business_address' => 1000, 'contact_name' => 150, 'contact_phone' => 80,
    'terms' => 4000, 'notes' => 4000,
];

const SALE_INVOICE_TERMS_TYPES = ['builder' => 'Builder', 'fabricator' => 'Fabricator', 'homeowner' => 'Homeowner'];

/** Invoice display defaults; financial overrides never modify the order. */
function sale_invoice_defaults($order) {
    $billing = $order['billing'] ?? [];
    $name = trim(($billing['first_name'] ?? '') . ' ' . ($billing['last_name'] ?? ''));
    return [
        'invoice_number' => (string) ($order['number'] ?? $order['id']),
        'invoice_date' => substr($order['date_created'] ?? date('Y-m-d'), 0, 10),
        'customer_details' => implode("\n", array_filter([
            $billing['company'] ?? '', $name !== '' ? $name : 'Guest',
            $billing['address_1'] ?? '', $billing['address_2'] ?? '',
            trim(implode(' ', array_filter([$billing['city'] ?? '', $billing['state'] ?? '', $billing['postcode'] ?? '']))),
            $billing['country'] ?? '', $billing['phone'] ?? '', $billing['email'] ?? '',
        ], static fn($value) => $value !== '')),
        'business_address' => "Scottsdale\n7845 E Redfield Rd",
        'contact_name' => 'Olivia Bakeman', 'contact_phone' => '(480) 978-2650',
        'terms' => 'Once the stone has been picked up from the yard, it cannot be returned. The individual receiving the stone will be held fully responsible for any damages that may occur during handling, transportation, or installation. It is crucial to inspect the stone upon receipt to ensure it is in good condition, as any damage after pickup will be the responsibility of the receiver. Please handle the stone with care to avoid any issues.',
        'notes' => '', 'terms_template' => 'custom', 'amounts' => null,
    ];
}

function sale_invoice_validate_fields($input) {
    if (!is_array($input)) throw new InvalidArgumentException('Invalid invoice fields.');
    $fields = [];
    foreach (SALE_INVOICE_FIELDS as $key => $limit) {
        $value = $input[$key] ?? '';
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')
            || mb_strlen($value) > $limit || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
            throw new InvalidArgumentException('Enter valid ' . str_replace('_', ' ', $key) . " text (maximum $limit characters).");
        }
        $fields[$key] = trim(str_replace("\r\n", "\n", $value));
    }
    if ($fields['invoice_number'] === '' || $fields['customer_details'] === '') {
        throw new InvalidArgumentException('Invoice number and customer details are required.');
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $fields['invoice_date']);
    if (!$date || $date->format('Y-m-d') !== $fields['invoice_date']) {
        throw new InvalidArgumentException('Enter a valid invoice date.');
    }
    foreach (['invoice_number', 'contact_name', 'contact_phone'] as $key) {
        if (strpbrk($fields[$key], "\r\n\t") !== false) {
            throw new InvalidArgumentException('Enter ' . str_replace('_', ' ', $key) . ' on a single line.');
        }
    }
    $template = $input['terms_template'] ?? 'custom';
    if (!is_string($template) || ($template !== 'custom' && !isset(SALE_INVOICE_TERMS_TYPES[$template]))) {
        throw new InvalidArgumentException('Select a valid terms template.');
    }
    $fields['terms_template'] = $template;
    $fields['amounts'] = sale_invoice_validate_amounts($input['amounts'] ?? null);
    return $fields;
}

/** Normalise optional draft overrides; currency-specific precision is checked against the order. */
function sale_invoice_validate_amounts($input) {
    if ($input === null) return null;
    if (!is_array($input) || !is_string($input['currency'] ?? null) || !preg_match('/^[A-Z]{3}$/D', $input['currency'])
        || !is_array($input['items'] ?? null) || count($input['items']) > 1000) {
        throw new InvalidArgumentException('Invalid invoice amounts.');
    }
    $amounts = ['currency' => $input['currency'], 'items' => []];
    foreach ($input['items'] as $id => $amount) {
        if (!preg_match('/^[1-9]\d{0,18}$/D', (string) $id)) throw new InvalidArgumentException('Invalid invoice product line.');
        if (!is_string($amount) || !preg_match('/^\d{1,10}(?:\.\d{1,4})?$/D', $amount)) throw new InvalidArgumentException('Enter a valid non-negative product total.');
        $amounts['items'][$id] = $amount;
    }
    if (isset($input['quantities'])) {
        if (!is_array($input['quantities']) || array_diff(array_keys($input['quantities']), array_keys($amounts['items'])) || array_diff(array_keys($amounts['items']), array_keys($input['quantities']))) throw new InvalidArgumentException('Invalid invoice quantity snapshot.');
        $amounts['quantities'] = [];
        foreach ($input['quantities'] as $id => $quantity) {
            if (!is_string($quantity) || !preg_match('/^\d{1,10}(?:\.\d{1,4})?$/D', $quantity)) throw new InvalidArgumentException('Invalid invoice quantity snapshot.');
            $amounts['quantities'][$id] = $quantity;
        }
    }
    foreach (['discount', 'fees', 'shipping', 'tax'] as $key) {
        $amount = $input[$key] ?? null;
        if (!is_string($amount) || !preg_match($key === 'fees' ? '/^-?\d{1,10}(?:\.\d{1,4})?$/D' : '/^\d{1,10}(?:\.\d{1,4})?$/D', $amount)) {
            throw new InvalidArgumentException('Enter valid invoice ' . $key . '.');
        }
        $amounts[$key] = $amount;
    }
    return $amounts;
}

/** Format an integer minor-unit amount for an editable decimal input. */
function sale_invoice_decimal($minor, $precision) {
    $digits = str_pad((string) abs($minor), $precision + 1, '0', STR_PAD_LEFT);
    return ($minor < 0 ? '-' : '') . ($precision ? substr($digits, 0, -$precision) . '.' . substr($digits, -$precision) : $digits);
}

/** Convert a WooCommerce decimal string to currency minor units without floats. */
function sale_invoice_minor($amount, $precision) {
    if (!preg_match('/^(-?)(\d{1,12})(?:\.(\d+))?$/D', (string) $amount, $parts)) {
        throw new UnexpectedValueException('The order contains an invalid monetary amount.');
    }
    $fraction = str_pad($parts[3] ?? '', $precision + 1, '0');
    $minor = (int) $parts[2] * (10 ** $precision)
        + ($precision > 0 ? (int) substr($fraction, 0, $precision) : 0)
        + ((int) $fraction[$precision] >= 5 ? 1 : 0);
    return ($parts[1] === '-' ? -1 : 1) * $minor;
}

function sale_invoice_money($minor, $currency, $precision) {
    $digits = str_pad((string) abs($minor), $precision + 1, '0', STR_PAD_LEFT);
    $whole = $precision ? substr($digits, 0, -$precision) : $digits;
    $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole);
    return $currency . ' ' . ($minor < 0 ? '-' : '') . $whole . ($precision ? '.' . substr($digits, -$precision) : '');
}

/** Overlay invoice amounts and calculate the total independently of the order. */
function sale_invoice_model($order, $fields = []) {
    $currency = strtoupper((string) ($order['currency'] ?? 'USD'));
    if (!preg_match('/^[A-Z]{3}$/D', $currency)) throw new UnexpectedValueException('Invalid order currency.');
    if (class_exists('NumberFormatter')) {
        $format = new NumberFormatter('en_US', NumberFormatter::CURRENCY);
        $format->setTextAttribute(NumberFormatter::CURRENCY_CODE, $currency);
        $precision = $format->getAttribute(NumberFormatter::FRACTION_DIGITS);
    } else {
        // WooCommerce stores decimals as strings; preserve their precision if intl is unavailable.
        $precision = 2;
        foreach (array_merge([$order], $order['line_items'] ?? []) as $row) {
            foreach (['total', 'subtotal'] as $key) {
                $precision = max($precision, strlen(explode('.', (string) ($row[$key] ?? '0'))[1] ?? ''));
            }
        }
    }
    if ($precision < 0 || $precision > 4) throw new UnexpectedValueException('Unsupported currency precision.');
    $model = ['currency' => $currency, 'precision' => $precision, 'items' => [], 'subtotal' => 0, 'fees' => 0, 'refunded' => 0];
    foreach ($order['line_items'] ?? [] as $item) {
        $subtotal = sale_invoice_minor($item['subtotal'] ?? '0', $precision);
        $model['subtotal'] += $subtotal;
        $model['items'][] = ['id' => (int) ($item['id'] ?? 0), 'name' => $item['name'] ?? 'Product', 'quantity' => $item['quantity'] ?? 0, 'subtotal' => $subtotal];
    }
    foreach ($order['fee_lines'] ?? [] as $fee) $model['fees'] += sale_invoice_minor($fee['total'] ?? '0', $precision);
    foreach (['discount' => 'discount_total', 'shipping' => 'shipping_total', 'tax' => 'total_tax', 'total' => 'total'] as $key => $source) {
        $model[$key] = sale_invoice_minor($order[$source] ?? '0', $precision);
    }
    if (isset($order['total_refunded'])) {
        $model['refunded'] = abs(sale_invoice_minor($order['total_refunded'], $precision));
    } else {
        foreach ($order['refunds'] ?? [] as $refund) $model['refunded'] += abs(sale_invoice_minor($refund['total'] ?? '0', $precision));
    }
    $model['order_total'] = $model['total'];
    $model['issues'] = [];
    $amounts = sale_invoice_validate_amounts($fields['amounts'] ?? null);
    if ($amounts !== null) {
        $ids = array_column($model['items'], 'id');
        $quantityChanged = false;
        foreach ($model['items'] as $item) {
            if (isset($amounts['quantities']) && ($amounts['quantities'][$item['id']] ?? null) !== (string) $item['quantity']) $quantityChanged = true;
        }
        if ($quantityChanged || $amounts['currency'] !== $currency || in_array(0, $ids, true)
            || array_diff(array_keys($amounts['items']), $ids) || array_diff($ids, array_keys($amounts['items']))) {
            $model['issues'][] = 'The order products, quantities or currency changed. Reset amounts from the order and review the invoice.';
        }
        if ($amounts['currency'] === $currency) {
            foreach (array_merge(array_values($amounts['items']), array_map(static fn($key) => $amounts[$key], array_values(array_intersect(['discount', 'fees', 'shipping', 'tax'], array_keys($amounts))))) as $amount) {
                if (strlen(explode('.', $amount)[1] ?? '') > $precision) throw new InvalidArgumentException('Invoice amounts must use the order currency precision.');
            }
            $model['subtotal'] = 0;
            foreach ($model['items'] as &$item) {
                if (isset($amounts['items'][$item['id']])) $item['subtotal'] = sale_invoice_minor($amounts['items'][$item['id']], $precision);
                $model['subtotal'] += $item['subtotal'];
            }
            unset($item);
            foreach (['discount', 'fees', 'shipping', 'tax'] as $key) {
                if (array_key_exists($key, $amounts)) $model[$key] = sale_invoice_minor($amounts[$key], $precision);
            }
        }
    }
    $model['total'] = $model['subtotal'] - $model['discount'] + $model['fees'] + $model['shipping'] + $model['tax'];
    $model['difference'] = 0;
    return $model;
}

/** Validate calculated total and stale-order safeguards before save/export. */
function sale_invoice_require_balanced($order, $fields) {
    $model = sale_invoice_model($order, $fields);
    if ($model['issues']) throw new InvalidArgumentException(implode(' ', $model['issues']));
    if ($model['total'] < 0 || $model['total'] >= 10000000000 * (10 ** $model['precision'])) throw new InvalidArgumentException('Enter amounts producing a non-negative invoice total within the supported limit: ' . sale_invoice_money($model['total'], $model['currency'], $model['precision']) . '.');
    return $model;
}

function sale_invoice_escape($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/* Shared invoice logo selection and upload helpers. */

/** Missing or invalid setting always means the original default logo. */
function sale_invoice_get_logo_mode() {
    $setting = __DIR__ . '/../assets/invoice-logo-mode.txt';
    if (!is_file($setting) || !is_readable($setting)) return 'default';
    $mode = trim((string) file_get_contents($setting));
    if (!in_array($mode, ['default', 'custom'], true)) return 'default';
    if ($mode === 'custom' && sale_invoice_logo_data_uri() === null) return 'default';
    return $mode;
}

/** Save the shared logo choice. This never removes the uploaded custom image. */
function sale_invoice_set_logo_mode($mode) {
    if (!in_array($mode, ['default', 'custom'], true)) {
        throw new InvalidArgumentException('Invalid logo selection.');
    }
    if ($mode === 'custom' && sale_invoice_logo_data_uri() === null) {
        throw new InvalidArgumentException('Upload a custom logo before selecting Custom Logo.');
    }
    $directory = __DIR__ . '/../assets';
    if (!is_dir($directory) || !is_writable($directory)) {
        throw new RuntimeException('The invoice assets directory is not writable.');
    }
    $temporary = $directory . '/invoice-logo-mode-' . bin2hex(random_bytes(8)) . '.tmp';
    if (file_put_contents($temporary, $mode, LOCK_EX) === false ||
        !rename($temporary, $directory . '/invoice-logo-mode.txt')) {
        @unlink($temporary);
        throw new RuntimeException('Unable to save the logo selection.');
    }
}

/**
 * Upload a shared custom logo (SVG, PNG, JPG or WebP), maximum 3 MB.
 * SVG files are restricted to passive vector markup with no active scripts
 * or external references. The existing selected mode is not changed.
 */
function sale_invoice_upload_logo($file) {
    $maxSize = 3 * 1024 * 1024;
    if (!is_array($file) || !isset($file['error'])) {
        throw new InvalidArgumentException('Please select a logo image.');
    }
    if ((int) $file['error'] !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException('Logo upload failed. Check the file size and try again.');
    }
    if (!isset($file['tmp_name'], $file['size']) || !is_uploaded_file($file['tmp_name']) ||
        (int) $file['size'] <= 0 || (int) $file['size'] > $maxSize) {
        throw new InvalidArgumentException('Logo must be a valid image up to 3 MB.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/svg+xml' => 'svg'];
    $extension = $allowed[$mime] ?? null;

    // Some shared hosts identify SVG as XML or plain text. Validate its root before accepting.
    if ($extension === null && in_array($mime, ['text/xml', 'application/xml', 'text/plain'], true)) {
        $sample = file_get_contents($file['tmp_name']);
        if (is_string($sample) && preg_match('/<svg\b/i', $sample)) {
            $extension = 'svg';
            $mime = 'image/svg+xml';
        }
    }
    if ($extension === null) {
        throw new InvalidArgumentException('Only SVG, PNG, JPG and WebP logo images are allowed.');
    }

    if ($extension === 'svg') {
        $svg = file_get_contents($file['tmp_name']);
        if (!is_string($svg) || !preg_match('/^\s*(?:<\?xml[^>]*>\s*)?(?:<!--.*?-->\s*)*<svg\b/i', $svg) ||
            preg_match('/<!DOCTYPE|<!ENTITY|<\s*(script|foreignObject)\b/i', $svg) ||
            preg_match('/\bon[a-z][a-z0-9_-]*\s*=/i', $svg) ||
            preg_match('/(?:href|src)\s*=\s*["\']\s*(?:https?:|javascript:|data:|\/\/)/i', $svg) ||
            preg_match('/url\s*\(\s*["\']?\s*(?:https?:|javascript:|\/\/)/i', $svg)) {
            throw new InvalidArgumentException('The SVG logo is invalid or contains active or external content.');
        }
    } else {
        $imageInfo = @getimagesize($file['tmp_name']);
        if (!$imageInfo || $imageInfo['mime'] !== $mime) {
            throw new InvalidArgumentException('Invalid image file.');
        }
        if ($imageInfo[0] > 4000 || $imageInfo[1] > 4000) {
            throw new InvalidArgumentException('Logo dimensions must not exceed 4000 x 4000 pixels.');
        }
    }

    $directory = __DIR__ . '/../assets';
    if (!is_dir($directory) || !is_writable($directory)) {
        throw new RuntimeException('The invoice assets directory is not writable.');
    }
    $destination = $directory . '/invoice-logo.' . $extension;
    $temporary = $directory . '/invoice-logo-' . bin2hex(random_bytes(8)) . '.tmp';
    if (!move_uploaded_file($file['tmp_name'], $temporary)) {
        throw new RuntimeException('Unable to store the uploaded logo.');
    }
    if (!rename($temporary, $destination)) {
        @unlink($temporary);
        throw new RuntimeException('Unable to replace the invoice logo.');
    }
    // Keep one current custom logo; the bundled invoice-emblem.svg is untouched.
    foreach (['svg', 'png', 'jpg', 'webp'] as $oldExtension) {
        if ($oldExtension !== $extension) {
            $oldFile = $directory . '/invoice-logo.' . $oldExtension;
            if (is_file($oldFile)) @unlink($oldFile);
        }
    }
}

/** Return the stored custom logo as a data URI for the form preview. */
function sale_invoice_logo_data_uri() {
    $directory = __DIR__ . '/../assets';
    foreach (['svg', 'png', 'jpg', 'webp'] as $extension) {
        $path = $directory . '/invoice-logo.' . $extension;
        if (!is_file($path) || !is_readable($path)) continue;
        $mime = ['svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][$extension];
        $contents = file_get_contents($path);
        if ($contents !== false) return 'data:' . $mime . ';base64,' . base64_encode($contents);
    }
    return null;
}

/** Return the custom logo only when the client explicitly selected it. */
function sale_invoice_selected_logo_data_uri() {
    return sale_invoice_get_logo_mode() === 'custom' ? sale_invoice_logo_data_uri() : null;
}

/** Render one shared document for the browser preview and PDF engine. */
function sale_invoice_html($order, $fields) {
    $model = sale_invoice_model($order, $fields);
    ob_start();
    try {
        require __DIR__ . '/../templates/sale-invoice.php';
        return ob_get_clean();
    } catch (Throwable $error) {
        if (function_exists('admin_report_exception')) admin_report_exception($error);
        ob_end_clean();
        throw $error;
    }
}

/** Use the bundled release autoloader; no Composer or runtime downloads. */
function sale_invoice_pdf($html) {
    $autoload = __DIR__ . '/../lib/dompdf/autoload.inc.php';
    if (!is_file($autoload)) throw new RuntimeException('Upload the bundled admin/lib/dompdf directory to enable PDF downloads.');
    require_once $autoload;
    $options = new Dompdf\Options();
    $options->setIsRemoteEnabled(false);
    $options->setIsPhpEnabled(false);
    $options->setIsJavascriptEnabled(false);
    $options->setChroot(__DIR__ . '/../assets');
    $options->setDefaultFont('DejaVu Sans');
    $options->setDefaultMediaType('print');
    $pdf = new Dompdf\Dompdf($options);
    $pdf->setPaper('letter', 'portrait');
    $pdf->loadHtml($html, 'UTF-8');
    $pdf->render();
    return $pdf->output();
}

function sale_invoice_load_draft($conn, $storeUrl, $orderId) {
    $statement = $conn->prepare('SELECT fields_json, updated_at, updated_by FROM dd_sale_invoice_drafts WHERE store_key = ? AND order_id = ?');
    $statement->execute([hash('sha256', rtrim($storeUrl, '/')), $orderId]);
    $draft = $statement->get_result()->fetch_assoc();
    $statement->close();
    if (!$draft) return null;
    $draft['fields'] = sale_invoice_validate_fields(json_decode($draft['fields_json'], true, 512, JSON_THROW_ON_ERROR));
    unset($draft['fields_json']);
    return $draft;
}

/** Save invoice-only fields; financial overrides require the current matching order. */
function sale_invoice_save_draft($conn, $storeUrl, $orderId, $fields, $actor, $order = null) {
    $fields = sale_invoice_validate_fields($fields);
    if ($fields['amounts'] !== null && $order === null) throw new InvalidArgumentException('The current order is required to save invoice amounts.');
    if ($order !== null) {
        if ((int) ($order['id'] ?? 0) !== (int) $orderId) throw new InvalidArgumentException('The invoice order does not match.');
        $calculated = sale_invoice_require_balanced($order, $fields);
        if ($fields['amounts'] !== null) $fields['amounts']['total'] = sale_invoice_decimal($calculated['total'], $calculated['precision']);
    }
    $statement = $conn->prepare('INSERT INTO dd_sale_invoice_drafts (store_key, order_id, fields_json, updated_by) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE fields_json = VALUES(fields_json), updated_by = VALUES(updated_by), updated_at = CURRENT_TIMESTAMP');
    $statement->execute([hash('sha256', rtrim($storeUrl, '/')), $orderId,
        json_encode($fields, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), mb_substr($actor, 0, 255)]);
    $statement->close();
}

/** Load shared store-specific templates; missing role rows use the existing wording. */
function sale_invoice_load_terms_templates($conn, $storeUrl) {
    $templates = array_fill_keys(array_keys(SALE_INVOICE_TERMS_TYPES), sale_invoice_defaults(['id' => 0])['terms']);
    $statement = $conn->prepare('SELECT template_key, terms_text FROM dd_sale_invoice_terms_templates WHERE store_key = ?');
    $statement->execute([hash('sha256', rtrim($storeUrl, '/'))]);
    foreach ($statement->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        if (isset(SALE_INVOICE_TERMS_TYPES[$row['template_key']])) $templates[$row['template_key']] = $row['terms_text'];
    }
    $statement->close();
    return $templates;
}

/** Validate and atomically save the three shared template texts, independently of invoice drafts. */
function sale_invoice_save_terms_templates($conn, $storeUrl, $input, $actor) {
    if (!is_array($input)) throw new InvalidArgumentException('Invalid terms templates.');
    $templates = [];
    foreach (SALE_INVOICE_TERMS_TYPES as $key => $label) {
        $fields = sale_invoice_validate_fields(array_replace(sale_invoice_defaults(['id' => 0]), ['terms' => $input[$key] ?? null]));
        if ($fields['terms'] === '') throw new InvalidArgumentException($label . ' terms cannot be empty.');
        $templates[$key] = $fields['terms'];
    }
    $conn->begin_transaction();
    try {
        $statement = $conn->prepare('INSERT INTO dd_sale_invoice_terms_templates (store_key, template_key, terms_text, updated_by) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE terms_text = VALUES(terms_text), updated_by = VALUES(updated_by), updated_at = CURRENT_TIMESTAMP');
        foreach ($templates as $key => $text) $statement->execute([hash('sha256', rtrim($storeUrl, '/')), $key, $text, mb_substr($actor, 0, 255)]);
        $statement->close();
        $conn->commit();
    } catch (Throwable $error) {
        $conn->rollback();
        throw $error;
    }
}
