<?php

require_once __DIR__ . '/includes/error-reporter.php';

require_once 'wc_admin_config.php';

/**
 * --------------------------------------------------------
 * Generic WooCommerce API Request
 * --------------------------------------------------------
 */
class WCAdminApiException extends RuntimeException
{
}

function wc_admin_api_request($endpoint, $method = 'GET', $data = [], $include_headers = false)
{
    $url = rtrim(WC_STORE_URL, '/') . '/wp-json/' . WC_API_VERSION . '/' . ltrim($endpoint, '/');

    if ($method === 'GET' && !empty($data)) {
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
        CURLOPT_HEADER         => $include_headers,
    ]);

   if (
        $method === 'POST' ||
        $method === 'PUT' ||
        $method === 'DELETE'
    ) {

        curl_setopt(
            $ch,
            CURLOPT_CUSTOMREQUEST,
            $method
        );

        if (!empty($data)) {

            curl_setopt(
                $ch,
                CURLOPT_POSTFIELDS,
                json_encode($data)
            );
        }
    }

    $response = curl_exec($ch);

    if ($response === false) {
        $error = curl_error($ch);
        curl_close($ch);
        throw new WCAdminApiException('WooCommerce connection error: ' . $error);
    }

    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $header_size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);

    curl_close($ch);

    $raw_headers = $include_headers ? substr($response, 0, $header_size) : '';
    $body = $include_headers ? substr($response, $header_size) : $response;
    $decoded = json_decode($body, true);

    if ($status < 200 || $status >= 300) {
        $message = is_array($decoded) && !empty($decoded['message'])
            ? $decoded['message']
            : 'WooCommerce returned an unexpected response.';
        throw new WCAdminApiException("WooCommerce API error ({$status}): {$message}", $status);
    }

    if (!is_array($decoded)) {
        throw new WCAdminApiException('WooCommerce returned invalid JSON.');
    }

    if (!$include_headers) {
        return $decoded;
    }

    $headers = [];
    foreach (preg_split('/\r\n|\r|\n/', trim($raw_headers)) as $header) {
        if (strpos($header, ':') === false) {
            continue;
        }
        [$name, $value] = explode(':', $header, 2);
        $headers[strtolower(trim($name))] = trim($value);
    }

    return ['data' => $decoded, 'headers' => $headers, 'status' => $status];
}

function wc_api($endpoint, $method = 'GET', $data = [])
{
    try {
        return wc_admin_api_request($endpoint, $method, $data);
    } catch (WCAdminApiException $e) {
        if (function_exists('admin_report_exception')) admin_report_exception($e);
        die(htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
    }
}


function get_dashboard_category_ids($parent_slug) {

    $parent = get_term_by(
        'slug',
        $parent_slug,
        'product_cat'
    );

    if (!$parent || is_wp_error($parent)) {
        return [];
    }

    $child_ids = get_terms([
        'taxonomy'   => 'product_cat',
        'hide_empty' => false,
        'child_of'   => $parent->term_id,
        'fields'     => 'ids',
    ]);

    if (is_wp_error($child_ids)) {
        $child_ids = [];
    }

    return array_merge(
        [(int) $parent->term_id],
        array_map('intval', $child_ids)
    );
}


/**
 * --------------------------------------------------------
 * Get All Products
 * --------------------------------------------------------
 */

function get_products($filters = [])
{
    // $params = [
    //     'per_page' => 100
    // ];

    $params = [
        'per_page' => 100,
        'orderby'  => 'menu_order',
        'order'    => 'asc'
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

    return prioritize_dashboard_products($products);
}

function prioritize_dashboard_products($products)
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
 * Update Single Product
 * --------------------------------------------------------
 */
function update_product($id, $data)
{
    return wc_api("products/{$id}", 'PUT', $data);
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
    // Request up to 100 categories so parent selectors and hierarchy lists
    // are not limited to WooCommerce REST API's default page size.
    return wc_api('products/categories', 'GET', [
        'per_page' => 100,
        'hide_empty' => false,
        'orderby' => 'name',
        'order' => 'asc'
    ]);
}

function get_orders_page($filters = [])
{
    return wc_admin_api_request('orders', 'GET', $filters, true);
}

function get_order($id)
{
    return wc_admin_api_request('orders/' . (int) $id);
}

function update_order($id, $data)
{
    return wc_admin_api_request('orders/' . (int) $id, 'PUT', $data);
}

function trash_order($id)
{
    return wc_admin_api_request('orders/' . (int) $id, 'DELETE', ['force' => false]);
}

function get_order_notes($id)
{
    return wc_admin_api_request('orders/' . (int) $id . '/notes', 'GET', ['per_page' => 100]);
}

function create_order_note($id, $data)
{
    return wc_admin_api_request('orders/' . (int) $id . '/notes', 'POST', $data);
}

function create_order_refund($id, $data)
{
    return wc_admin_api_request('orders/' . (int) $id . '/refunds', 'POST', $data);
}

function get_order_refunds($id)
{
    return wc_admin_api_request('orders/' . (int) $id . '/refunds');
}

function get_customers($filters = [])
{
    return wc_admin_api_request('customers', 'GET', array_merge(['per_page' => 100], $filters));
}
