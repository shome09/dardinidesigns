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
    ]);

    if ($method === 'POST' || $method === 'PUT') {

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

        throw new RuntimeException(
            'WooCommerce connection error: ' . $error
        );
    }

    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    curl_close($ch);

    $decoded = json_decode($response, true);

    if ($status < 200 || $status >= 300) {

        $message = (
            is_array($decoded) &&
            !empty($decoded['message'])
        )
            ? $decoded['message']
            : 'WooCommerce returned an unexpected response.';

        throw new RuntimeException(
            "WooCommerce API error ({$status}): {$message}"
        );
    }

    if (!is_array($decoded)) {
        throw new RuntimeException(
            'WooCommerce returned invalid JSON.'
        );
    }

    return $decoded;
}


/**
 * --------------------------------------------------------
 * WooCommerce API Wrapper
 * --------------------------------------------------------
 */
function wc_api($endpoint, $method = 'GET', $data = [])
{
    try {

        return wc_api_request(
            $endpoint,
            $method,
            $data
        );

    } catch (RuntimeException $e) {

        die(
            htmlspecialchars(
                $e->getMessage(),
                ENT_QUOTES,
                'UTF-8'
            )
        );
    }
}


/**
 * --------------------------------------------------------
 * Get Products
 * --------------------------------------------------------
 */
function get_products($filters = [])
{
    $params = [
        'per_page' => 100
    ];


    /*
     * Search
     */
    if (!empty($filters['search'])) {

        $params['search'] = $filters['search'];
    }


    /*
     * Category
     */
    if (!empty($filters['category'])) {

        $params['category'] = $filters['category'];
    }


    /*
     * Stock Status
     */
    if (!empty($filters['stock_status'])) {

        $params['stock_status'] = $filters['stock_status'];
    }


    /*
     * Get products
     */
    $products = wc_api(
        'products',
        'GET',
        $params
    );


    /*
     * Price Filter
     */
    if (
        !empty($filters['min_price']) ||
        !empty($filters['max_price'])
    ) {

        $products = array_filter(
            $products,
            function ($product) use ($filters) {

                $price = isset($product['regular_price'])
                    ? (float) $product['regular_price']
                    : 0;

                if (
                    !empty($filters['min_price']) &&
                    $price < (float) $filters['min_price']
                ) {
                    return false;
                }

                if (
                    !empty($filters['max_price']) &&
                    $price > (float) $filters['max_price']
                ) {
                    return false;
                }

                return true;
            }
        );
    }


    return prioritize_sales_dashboard_products(
        $products
    );
}


/**
 * --------------------------------------------------------
 * Prioritize Sales Products
 * --------------------------------------------------------
 */
function prioritize_sales_dashboard_products($products)
{
    $decorated = [];

    foreach (
        array_values($products) as $index => $product
    ) {

        $hidden = false;

        foreach (
            ($product['meta_data'] ?? []) as $meta
        ) {

            if (
                ($meta['key'] ?? '') ===
                '_hide_from_gallery'
            ) {

                $hidden =
                    strtolower(
                        trim(
                            (string) (
                                $meta['value'] ?? ''
                            )
                        )
                    ) === 'yes';

                break;
            }
        }


        $priority = $hidden
            ? 2
            : (
                ($product['stock_status'] ?? '') ===
                'outofstock'
                    ? 1
                    : 0
            );


        $decorated[] = [
            'priority' => $priority,
            'index'    => $index,
            'product'  => $product
        ];
    }


    usort(
        $decorated,
        function ($a, $b) {

            return (
                $a['priority'] <=> $b['priority']
            ) ?: (
                $a['index'] <=> $b['index']
            );
        }
    );


    return array_column(
        $decorated,
        'product'
    );
}


/**
 * --------------------------------------------------------
 * Get Single Product
 * --------------------------------------------------------
 */
function get_product($id)
{
    return wc_api(
        "products/" . (int) $id
    );
}


/**
 * --------------------------------------------------------
 * Get Categories
 * --------------------------------------------------------
 */
function get_categories()
{
    return wc_api(
        'products/categories',
        'GET',
        [
            'per_page'   => 100,
            'hide_empty' => false,
            'orderby'    => 'name',
            'order'      => 'asc'
        ]
    );
}


/**
 * --------------------------------------------------------
 * Get Sales Parent Category Scope
 *
 * Returns:
 *
 * parent category
 * all descendant category IDs
 * visible child categories
 * --------------------------------------------------------
 */
function get_sales_category_scope($parent_slug)
{
    $categories = get_categories();

    if (!is_array($categories)) {
        $categories = [];
    }

    /*
     * Find parent category
     */
    $parent_category = null;

    foreach ($categories as $category) {

        if (
            isset($category['slug']) &&
            $category['slug'] === $parent_slug
        ) {
            $parent_category = $category;
            break;
        }
    }

    /*
     * Parent not found
     */
    if (
        !$parent_category ||
        !isset($parent_category['id'])
    ) {

        return [
            'parent_category'    => null,
            'category_ids'       => [],
            'visible_categories' => [],
            'categories'         => $categories
        ];
    }

    $parent_id = (int) $parent_category['id'];

    /*
     * Parent category itself
     */
    $category_ids = [$parent_id];

    /*
     * IMPORTANT:
     * Use a lookup map so we don't repeatedly scan
     * the entire category array.
     */
    $children_map = [];

    foreach ($categories as $category) {

        if (
            !isset(
                $category['id'],
                $category['parent']
            )
        ) {
            continue;
        }

        $category_id = (int) $category['id'];
        $parent_id_for_category = (int) $category['parent'];

        if (!isset($children_map[$parent_id_for_category])) {
            $children_map[$parent_id_for_category] = [];
        }

        $children_map[$parent_id_for_category][] = $category_id;
    }

    /*
     * Walk descendants safely.
     */
    $queue = [$parent_id];
    $visited = [$parent_id => true];

    while (!empty($queue)) {

        $current_parent_id = array_shift($queue);

        if (
            !isset(
                $children_map[$current_parent_id]
            )
        ) {
            continue;
        }

        foreach (
            $children_map[$current_parent_id]
            as $child_id
        ) {

            /*
             * Prevent duplicate/circular traversal.
             */
            if (isset($visited[$child_id])) {
                continue;
            }

            $visited[$child_id] = true;

            $category_ids[] = $child_id;

            $queue[] = $child_id;
        }
    }

    /*
     * Build dropdown categories.
     *
     * Parent itself is excluded.
     */
    $visible_categories = [];

    foreach ($categories as $category) {

        if (!isset($category['id'])) {
            continue;
        }

        $category_id = (int) $category['id'];

        if (
            $category_id !== $parent_id &&
            in_array(
                $category_id,
                $category_ids,
                true
            )
        ) {

            $visible_categories[] = $category;
        }
    }

    return [
        'parent_category'    => $parent_category,
        'category_ids'       => $category_ids,
        'visible_categories' => $visible_categories,
        'categories'         => $categories
    ];
}


/**
 * --------------------------------------------------------
 * Create WooCommerce Order
 * --------------------------------------------------------
 */
function create_order($order_data)
{
    return wc_api_request(
        'orders',
        'POST',
        $order_data
    );
}


/**
 * --------------------------------------------------------
 * Add Order Note
 * --------------------------------------------------------
 */
function create_order_note(
    $order_id,
    $note,
    $customer_note = false
) {

    return wc_api_request(
        'orders/' . (int) $order_id . '/notes',
        'POST',
        [
            'note'          => $note,
            'customer_note' => (bool) $customer_note
        ]
    );
}