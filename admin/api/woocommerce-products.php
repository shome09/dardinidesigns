<?php

/**
 * /admin/api/woocommerce-products.php
 *
 * WooCommerce product search for Quick Add.
 */

require_once dirname(__DIR__) . '/auth.php';

requireLogin();

require_once dirname(__DIR__) . '/wc_admin_config.php';
require_once dirname(__DIR__) . '/wc_admin_api.php';
require_once dirname(__DIR__) . '/wc_admin_helpers.php';

header('Content-Type: application/json; charset=utf-8');

try {

    $search = isset($_GET['search'])
        ? trim((string) $_GET['search'])
        : '';

    /*
     * Do not search until at least 2 characters
     */
    if ($search === '' || strlen($search) < 2) {

        echo json_encode([
            'success'  => true,
            'products' => []
        ]);

        exit;
    }


    /*
     * -------------------------------------------------------
     * Get products from WooCommerce REST API
     * -------------------------------------------------------
     */

    $products = wc_admin_api_request(
        'products',
        'GET',
        [
            'per_page' => 100,
            'search'   => $search
        ]
    );


    if (!is_array($products)) {
        $products = [];
    }


    /*
     * -------------------------------------------------------
     * Build category lookup
     * -------------------------------------------------------
     */

    $categories = [];

    try {

        $allCategories = wc_admin_api_request(
            'products/categories',
            'GET',
            [
                'per_page'  => 100,
                'hide_empty' => false
            ]
        );

        if (is_array($allCategories)) {

            foreach ($allCategories as $category) {

                if (!isset($category['id'])) {
                    continue;
                }

                $categories[(int) $category['id']] = [
                    'id'     => (int) $category['id'],
                    'name'   => $category['name'] ?? '',
                    'parent' => (int) ($category['parent'] ?? 0)
                ];
            }
        }

    } catch (Throwable $categoryError) {
        if (function_exists('admin_report_exception')) admin_report_exception($categoryError);

        /*
         * Product search should still work even if
         * category lookup fails.
         */
        $categories = [];
    }


    /*
     * -------------------------------------------------------
     * Helper for category full path
     * -------------------------------------------------------
     */

    $getCategoryPath = function ($categoryId) use ($categories) {

        $categoryId = (int) $categoryId;

        if (
            $categoryId <= 0 ||
            !isset($categories[$categoryId])
        ) {
            return '';
        }

        $parts = [];

        $currentId = $categoryId;

        $safety = 0;

        while (
            $currentId > 0 &&
            isset($categories[$currentId]) &&
            $safety < 50
        ) {

            $parts[] =
                $categories[$currentId]['name'];

            $currentId =
                $categories[$currentId]['parent'];

            $safety++;
        }

        $parts = array_reverse($parts);

        return implode(' → ', $parts);
    };


    /*
     * -------------------------------------------------------
     * Filter and format products
     * -------------------------------------------------------
     */

    $matchedProducts = [];

    $searchLower = strtolower($search);

    foreach ($products as $product) {

        $productName =
            (string) ($product['name'] ?? '');

        /*
         * Make sure the product name actually contains
         * the search text.
         */
        if (
            stripos(
                strtolower($productName),
                $searchLower
            ) === false
        ) {
            continue;
        }


        /*
         * First WooCommerce category
         */
        $categoryId = 0;

        $categoryName = '';

        $categoryFullName = '';


        if (
            !empty($product['categories']) &&
            is_array($product['categories'])
        ) {

            $firstCategory =
                $product['categories'][0];

            $categoryId =
                (int) ($firstCategory['id'] ?? 0);

            $categoryName =
                (string) ($firstCategory['name'] ?? '');

            $categoryFullName =
                $getCategoryPath($categoryId);

            if ($categoryFullName === '') {
                $categoryFullName =
                    $categoryName;
            }
        }


        /*
         * Add product
         */
        $matchedProducts[] = [

            'id' =>
                (int) ($product['id'] ?? 0),

            'name' =>
                $productName,

            'sku' =>
                (string) ($product['sku'] ?? ''),

            'price' =>
                (string) ($product['price'] ?? ''),

            'regular_price' =>
                (string) ($product['regular_price'] ?? ''),

            'sale_price' =>
                (string) ($product['sale_price'] ?? ''),

            'stock_quantity' =>
                $product['stock_quantity'] ?? null,

            'stock_status' =>
                (string) ($product['stock_status'] ?? ''),

            'manage_stock' =>
                !empty($product['manage_stock']),

            'category_id' =>
                $categoryId,

            'category_name' =>
                $categoryName,

            'category_full_name' =>
                $categoryFullName
        ];


        /*
         * Limit dropdown results
         */
        if (count($matchedProducts) >= 50) {
            break;
        }
    }


    /*
     * -------------------------------------------------------
     * Success
     * -------------------------------------------------------
     */

    echo json_encode([
        'success'  => true,
        'products' => array_values($matchedProducts)
    ]);

    exit;


} catch (Throwable $e) {
    if (function_exists('admin_report_exception')) admin_report_exception($e);

    /*
     * -------------------------------------------------------
     * Always return JSON on error
     * -------------------------------------------------------
     */

    $statusCode = 500;

    if ($e instanceof WCAdminApiException) {

        $exceptionCode =
            (int) $e->getCode();

        if (
            $exceptionCode >= 400 &&
            $exceptionCode <= 599
        ) {
            $statusCode =
                $exceptionCode;
        }
    }

    http_response_code($statusCode);

    echo json_encode([
        'success' => false,
        'error'   => $e->getMessage()
    ]);

    exit;
}