<?php

require_once 'wc_sales_config.php';

/**
 * --------------------------------------------------------
 * Generic WooCommerce API Request
 * --------------------------------------------------------
 */
function wc_api_request($endpoint, $method = 'GET', $data = [])
{
    $url = rtrim(WC_STORE_URL, '/') . '/wp-json/' . WC_API_VERSION . '/' . ltrim($endpoint, '/');

    if ($method == 'GET' && !empty($data)) {
        $url .= '?' . http_build_query($data);
    }

    $ch = curl_init();

    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD        => WC_CONSUMER_KEY . ':' . WC_CONSUMER_SECRET,
        CURLOPT_HTTPAUTH       => CURLAUTH_BASIC,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json'
        ],
        CURLOPT_TIMEOUT        => 60,
    ]);

    if ($method == 'POST' || $method == 'PUT') {

        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);

        curl_setopt(
            $ch,
            CURLOPT_POSTFIELDS,
            json_encode($data)
        );
    }

    $response = curl_exec($ch);

    if ($response === false) {
        $error = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException('WooCommerce connection error: ' . $error);
    }

    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    curl_close($ch);

    $decoded = json_decode($response, true);

    if ($status < 200 || $status >= 300) {
        $message = is_array($decoded) && !empty($decoded['message'])
            ? $decoded['message']
            : 'WooCommerce returned an unexpected response.';
        throw new RuntimeException("WooCommerce API error ({$status}): {$message}");
    }

    if (!is_array($decoded)) {
        throw new RuntimeException('WooCommerce returned invalid JSON.');
    }

    return $decoded;
}

function wc_api($endpoint, $method = 'GET', $data = [])
{
    try {
        return wc_api_request($endpoint, $method, $data);
    } catch (RuntimeException $e) {
        die(htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
    }
}


/**
 * --------------------------------------------------------
 * Get All Products
 * --------------------------------------------------------
 */

function get_products($filters = [])
{
    $params = [
        'per_page' => 100
    ];

    // Search
    if (!empty($filters['search'])) {
        $params['search'] = $filters['search'];
    }

    // Category
    if (!empty($filters['category'])) {
        $params['category'] = $filters['category'];
    }

    // Stock Status
    if (!empty($filters['stock_status'])) {
        $params['stock_status'] = $filters['stock_status'];
    }

    // Get products from WooCommerce
    $products = wc_api('products', 'GET', $params);

    // Filter by price
    if (!empty($filters['min_price']) || !empty($filters['max_price'])) {

        $products = array_filter($products, function ($product) use ($filters) {

            $price = (float) $product['regular_price'];

            if (!empty($filters['min_price']) && $price < (float)$filters['min_price']) {
                return false;
            }

            if (!empty($filters['max_price']) && $price > (float)$filters['max_price']) {
                return false;
            }

            return true;

        });

    }

    return prioritize_sales_dashboard_products($products);
}

function prioritize_sales_dashboard_products($products)
{
    $decorated = [];
    foreach (array_values($products) as $index => $product) {
        $hidden = false;
        foreach (($product['meta_data'] ?? []) as $meta) {
            if (($meta['key'] ?? '') === '_hide_from_gallery') {
                $hidden = strtolower(trim((string) ($meta['value'] ?? ''))) === 'yes';
                break;
            }
        }

        $priority = $hidden
            ? 2
            : (($product['stock_status'] ?? '') === 'outofstock' ? 1 : 0);
        $decorated[] = ['priority' => $priority, 'index' => $index, 'product' => $product];
    }

    usort($decorated, function ($a, $b) {
        return ($a['priority'] <=> $b['priority']) ?: ($a['index'] <=> $b['index']);
    });

    return array_column($decorated, 'product');
}




/**
 * --------------------------------------------------------
 * Get Single Product
 * --------------------------------------------------------
 */
function get_product($id)
{
    return wc_api("products/{$id}");
}


/**
 * --------------------------------------------------------
 * Get Categories
 * --------------------------------------------------------
 */
// function get_categories()
// {
//     return wc_api('products/categories');
// }

function get_categories()
{
    return wc_api('products/categories', 'GET', [
        'per_page'  => 100,
        'hide_empty' => false,
        'orderby'   => 'name',
        'order'     => 'asc'
    ]);
}

/**
 * Create a WooCommerce order while allowing the caller to handle API errors.
 */
function create_order($order_data)
{
    return wc_api_request('orders', 'POST', $order_data);
}

/**
 * Add a private or customer-visible note to an order.
 */
function create_order_note($order_id, $note, $customer_note = false)
{
    return wc_api_request('orders/' . (int) $order_id . '/notes', 'POST', [
        'note'          => $note,
        'customer_note' => (bool) $customer_note,
    ]);
}
