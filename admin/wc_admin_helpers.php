<?php

/**
 * --------------------------------------------------------
 * Get Meta Value
 * --------------------------------------------------------
 * Returns the value of a custom field from WooCommerce
 */
function get_meta_value($product, $key)
{
    if (!isset($product['meta_data'])) {
        return '';
    }

    foreach ($product['meta_data'] as $meta) {

        if ($meta['key'] === $key) {
            return $meta['value'];
        }
    }

    return '';
}


/**
 * --------------------------------------------------------
 * Get Product Image
 * --------------------------------------------------------
 */
function get_product_image($product)
{
    if (!empty($product['images'])) {
        return $product['images'][0]['src'];
    }

    return '';
}


/**
 * --------------------------------------------------------
 * Get Product Category
 * --------------------------------------------------------
 */
function get_product_category($product)
{
    if (!empty($product['categories'])) {
        return $product['categories'][0]['name'];
    }

    return '-';
}


/**
 * --------------------------------------------------------
 * Format Price
 * --------------------------------------------------------
 */
function format_price($price)
{
    if ($price == '') {
        return '-';
    }

    return '$' . number_format((float)$price, 2);
}


/**
 * --------------------------------------------------------
 * Format Date
 * --------------------------------------------------------
 */
function format_date($date)
{
    if (!$date) {
        return '-';
    }

    return date('M d, Y', strtotime($date));
}


/**
 * --------------------------------------------------------
 * Hidden Status
 * --------------------------------------------------------
 */
function is_hidden($product)
{
    $value = get_meta_value($product, '_hide_from_gallery');

    return strtolower(trim((string) $value)) === 'yes';
}


/**
 * --------------------------------------------------------
 * Slab Stock Status
 * --------------------------------------------------------
 */
function slab_stock_status($product)
{
    $status = get_meta_value($product, 'slab_stock_status');

    return $status ?: '-';
}