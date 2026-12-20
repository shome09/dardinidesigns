<?php

require_once dirname(__DIR__) . '/auth.php';

requireLogin();

require_once dirname(__DIR__) . '/wc_admin_config.php';
require_once dirname(__DIR__) . '/wc_admin_api.php';
require_once dirname(__DIR__) . '/wc_admin_helpers.php';

header('Content-Type: application/json; charset=utf-8');

try {

    /*
     * Get categories through the existing WooCommerce API layer.
     */
    $categories = get_categories();

    if (!is_array($categories)) {
        $categories = [];
    }

    /*
     * Build a lookup table.
     */
    $category_map = [];

    foreach ($categories as $category) {

        if (!isset($category['id'])) {
            continue;
        }

        $category_map[(int) $category['id']] = [
            'id'        => (int) $category['id'],
            'name'      => $category['name'] ?? '',
            'parent_id' => (int) ($category['parent'] ?? 0),
        ];
    }

    /*
     * Calculate hierarchy information.
     */
    $result = [];

    foreach ($category_map as $id => $category) {

        $parents = [];
        $parent_id = $category['parent_id'];

        $safety = 0;

        while (
            $parent_id > 0 &&
            isset($category_map[$parent_id]) &&
            $safety < 50
        ) {

            $parents[] = $category_map[$parent_id]['name'];

            $parent_id = $category_map[$parent_id]['parent_id'];

            $safety++;
        }

        $parents = array_reverse($parents);

        $full_path = array_merge(
            $parents,
            [$category['name']]
        );

        $level = count($parents);

        $result[] = [
            'id'        => $category['id'],
            'name'      => $category['name'],
            'parent_id' => $category['parent_id'],
            'level'     => $level,
            'full_name' => implode(' → ', $full_path)
        ];
    }

    /*
     * Sort hierarchically.
     *
     * Parent categories first, followed by their children.
     */
    usort($result, function ($a, $b) {

        /*
         * Build comparison using full path.
         */
        return strcasecmp(
            $a['full_name'],
            $b['full_name']
        );
    });

    echo json_encode([
        'success'    => true,
        'categories' => $result
    ]);

} catch (Throwable $e) {
    if (function_exists('admin_report_exception')) admin_report_exception($e);

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}

exit;