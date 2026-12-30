<?php

require_once 'auth.php';

requireLogin();
handleLogout();


require_once 'wc_admin_config.php';
require_once 'wc_admin_api.php';
require_once 'wc_admin_helpers.php';


/*
|--------------------------------------------------------------------------
| SAVE PRODUCT ORDER
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['action']) &&
    $_POST['action'] === 'save_product_order'
) {

    header('Content-Type: application/json');

    try {

        /*
        |--------------------------------------------------------------------------
        | GET ORDER
        |--------------------------------------------------------------------------
        */

        $productOrderJson =
            $_POST['product_order'] ?? '';


        $productOrder =
            json_decode(
                $productOrderJson,
                true
            );


        /*
        |--------------------------------------------------------------------------
        | VALIDATE ORDER
        |--------------------------------------------------------------------------
        */

        if (
            !is_array($productOrder) ||
            empty($productOrder)
        ) {

            echo json_encode([
                'success' => false,
                'message' =>
                    'Invalid product order.'
            ]);

            exit;

        }



        /*
        |--------------------------------------------------------------------------
        | PREPARE BATCH UPDATE
        |--------------------------------------------------------------------------
        */

        $updates = [];

        foreach ($productOrder as $position => $productId) {

            $productId = (int) $productId;

            if (!$productId) {
                continue;
            }

            $updates[] = [
                'id' => $productId,
                'menu_order' => (int) ($position + 1)
            ];
        }


        /*
        |--------------------------------------------------------------------------
        | NOTHING TO UPDATE
        |--------------------------------------------------------------------------
        */

        if (empty($updates)) {

            echo json_encode([
                'success' => false,
                'message' => 'No valid products were supplied.'
            ]);

            exit;
        }


        /*
        |--------------------------------------------------------------------------
        | UPDATE ALL PRODUCTS IN ONE REQUEST
        |--------------------------------------------------------------------------
        */

        $result = wc_api(
            'products/batch',
            'POST',
            [
                'update' => $updates
            ]
        );


        /*
        |--------------------------------------------------------------------------
        | SUCCESS
        |--------------------------------------------------------------------------
        */

        echo json_encode([

            'success' => true,

            'message' =>
                'Product order saved successfully.'

        ]);

        exit;


    } catch (Throwable $e) {

        if (function_exists('admin_report_exception')) {
            admin_report_exception($e);
        }

        echo json_encode([

            'success' => false,

            'message' =>
                $e->getMessage()

        ]);

        exit;

    }

}

/*
|--------------------------------------------------------------------------
| Fetch Products by Admin Tab
|--------------------------------------------------------------------------
*/

// This admin dashboard uses the WooCommerce REST API helpers, so use the
// category arrays returned by get_categories() instead of WordPress functions.
$categories = get_categories();
if (!is_array($categories)) {
    $categories = [];
}

$current_tab = isset($_GET['product_group'])
    ? (string) $_GET['product_group']
    : 'slab-products';

if (!in_array($current_tab, ['slab-products', 'bath-plumbing'], true)) {
    $current_tab = 'slab-products';
}

$parent_slug = ($current_tab === 'bath-plumbing')
    ? 'bath-plumbing'
    : 'slab-products';

$parent_category = null;
foreach ($categories as $category) {
    if (isset($category['slug']) && $category['slug'] === $parent_slug) {
        $parent_category = $category;
        break;
    }
}

$category_ids = [];
$visible_categories = [];
$category_setup_error = false;

if ($parent_category && isset($parent_category['id'])) {
    $parent_id = (int) $parent_category['id'];
    $category_ids = [$parent_id];

    // Include all descendants, including nested subcategories.
    $found_new_category = true;
    while ($found_new_category) {
        $found_new_category = false;
        foreach ($categories as $category) {
            if (!isset($category['id'], $category['parent'])) {
                continue;
            }

            $category_id = (int) $category['id'];
            $category_parent_id = (int) $category['parent'];

            if (in_array($category_parent_id, $category_ids, true)
                && !in_array($category_id, $category_ids, true)) {
                $category_ids[] = $category_id;
                $found_new_category = true;
            }
        }
    }

    // Keep the category dropdown limited to this tab's subcategories.
    foreach ($categories as $category) {
        if (!isset($category['id'])) {
            continue;
        }
        if ((int) $category['id'] !== $parent_id
            && in_array((int) $category['id'], $category_ids, true)) {
            $visible_categories[] = $category;
        }
    }

    $filters = ['category' => implode(',', $category_ids)];
    $products = get_products($filters);
} else {
    // Avoid accidentally showing every product if a parent slug is incorrect.
    $products = [];
    $filters = [];
    $category_setup_error = true;
}


?>

<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists('admin_error_reporter_script')) admin_error_reporter_script(); ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Countertops Dashboard - Dardini Designs</title>
    <link rel="stylesheet" href="/admin/css/filters.css">
    <link rel="stylesheet" href="/admin/css/admin.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Athena Light', Arial, sans-serif;
            background: #f2f0eb;
            color: #333;
        }

        .admin-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 30px 20px;
        }

        .admin-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        .admin-header h1 {
            font-size: 2rem;
            color: #b3a08e;
        }

        .admin-header a {
            display: inline-block;
            padding: 10px 20px;
            background: #b3a08e;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            transition: all 0.3s ease;
        }

        .admin-header a:hover {
            background: #a58877;
        }

        .message {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 5px;
            font-weight: 500;
        }

        .message.success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .message.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .table-wrapper {
            overflow-x: auto;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        table {
            width: 100%;
            background: white;
            border-collapse: collapse;
            min-width: 1000px;
        }

        table thead {
            background: #b3a08e;
            color: white;
        }

        table th {
            padding: 15px;
            text-align: left;
            font-weight: 600;
        }

        table td {
            padding: 15px;
            border-bottom: 1px solid #eee;
        }

        table tbody tr:hover {
            background: #f9f9f9;
        }

        .actions {
            display: flex;
            gap: 10px;
        }

        .btn {
            padding: 8px 15px;
            text-decoration: none;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 0.9rem;
            transition: all 0.3s ease;
            text-align: center;
        }

        .btn-view {
            background: #0c5a7a;
            color: white;
        }

        .btn-view:hover {
            background: #093f52;
        }

        .empty-state {
            text-align: center;
            padding: 40px;
            background: white;
            border-radius: 8px;
        }

        .empty-state p {
            color: #666;
            margin-bottom: 20px;
        }

        .image-thumb {
            width: 50px;
            height: 50px;
            object-fit: cover;
            border-radius: 4px;
        }

        .category-badge {
            display: inline-block;
            padding: 5px 10px;
            background: #b3a08e;
            color: white;
            border-radius: 20px;
            font-size: 0.85rem;
        }

        .stock-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 4px;
            font-size: 0.85rem;
            font-weight: 500;
        }

        .stock-badge.in-stock {
            background: #d4edda;
            color: #155724;
        }

        .stock-badge.out-of-stock {
            background: #f8d7da;
            color: #721c24;
        }

        .hidden-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 4px;
            font-size: 0.85rem;
            font-weight: 500;
        }

        .hidden-badge.visible {
            background: #d4edda;
            color: #155724;
        }

        .hidden-badge.hidden {
            background: #cfe2ff;
            color: #084298;
        }

        .read-only-info {
            background: #e7f3ff;
            color: #004085;
            padding: 12px;
            border-radius: 5px;
            margin-bottom: 20px;
            border-left: 4px solid #0c5a7a;
            font-size: 0.95rem;
        }

        .product-order-actions {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 15px;
        }

        #saveProductOrder {
            cursor: pointer;
        }

        #saveProductOrder:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        #productOrderMessage {
            font-size: 14px;
        }
        .product-category-tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            border-bottom: 1px solid #ddd;
        }

        .product-category-tabs a {
            padding: 12px 20px;
            text-decoration: none;
            color: #444;
            font-weight: 600;
            border-bottom: 3px solid transparent;
        }

        .product-category-tabs a.active {
            color: #2271b1;
            border-bottom-color: #2271b1;
        }

        /* Mobile dashboard redesign */
        .mobile-tools-toggle, .mobile-tools-menu, .mobile-filter-toggle, .mobile-primary-actions { display:none; }
        .admin-tools { display:flex; gap:10px; margin-bottom:20px; flex-wrap:wrap; }

        @media (max-width: 768px) {
            body { background:#f2f0eb; }
            .admin-container { width:100%; padding:20px 16px 32px; }
            .admin-header { position:relative; display:flex; align-items:center; justify-content:space-between; gap:10px; margin:0 0 16px; padding:0; background:transparent; box-shadow:none; border-radius:0; }
            .admin-header h1 { color:#725d4b; font-size:1.8rem; line-height:1.2; }
            .admin-header > div { display:none !important; }
            .mobile-primary-actions { display:grid; grid-template-columns:1.35fr 1fr; gap:8px; margin:0 0 16px; }
            .mobile-primary-actions a { display:flex; align-items:center; justify-content:center; min-height:48px; padding:9px 10px; border:1px solid #a58d78; border-radius:12px; background:#8f7763; color:#fff; font-size:13px; font-weight:700; text-align:center; text-decoration:none; }
            .mobile-primary-actions a:nth-child(2) { background:#fff; color:#725d4b; }
            .mobile-tools-toggle { display:flex; align-items:center; justify-content:center; width:44px; height:44px; border:1px solid #ddd8d1; border-radius:13px; background:#fff; color:#333; font-size:24px; cursor:pointer; }
            .mobile-tools-menu { position:absolute; z-index:20; top:50px; right:0; min-width:190px; padding:8px; background:#fff; border:1px solid #e5e0da; border-radius:12px; box-shadow:0 8px 24px rgba(0,0,0,.12); }
            .mobile-tools-menu.open { display:grid; gap:5px; }
            .mobile-tools-menu a { display:block; padding:11px 12px; color:#51483f; text-decoration:none; border-radius:8px; font-size:14px; }
            .mobile-tools-menu a:hover { background:#f5f1ec; }
            .admin-tools { display:grid !important; grid-template-columns:repeat(2,minmax(0,1fr)); gap:8px; margin:0 0 16px !important; }
            .admin-tools a { display:flex; align-items:center; min-height:44px; padding:9px 11px !important; background:#fff !important; border:1px solid #dedbd6; border-radius:12px !important; color:#333 !important; font-size:13px !important; line-height:1.2; text-decoration:none; white-space:normal; }
            .admin-tools a:hover { background:#faf8f5 !important; }
            .admin-tools a:nth-child(1), .admin-tools a:nth-child(2) { color:#333 !important; }
            .product-category-tabs { display:grid; grid-template-columns:1fr 1fr; gap:4px; padding:4px; margin:0 0 15px; background:#e8e3db; border:0; border-radius:13px; }
            .product-category-tabs a { display:flex; justify-content:center; align-items:center; min-height:40px; padding:8px 5px; border:0 !important; border-radius:9px; color:#4c4741; font-size:14px; }
            .product-category-tabs a.active { background:#fff; color:#725d4b; box-shadow:0 1px 4px rgba(0,0,0,.08); }
            .filters-container { position:relative; margin:0 0 14px; padding:0; background:transparent; box-shadow:none; border-radius:0; }
            .filters-header { display:none; }
            #filterForm { display:contents; }
            .filters-row { display:grid; grid-template-columns:78px minmax(0,1fr); gap:8px; max-height:none; overflow:visible; margin:0; }
            .mobile-filter-toggle { grid-column:1; grid-row:1; }
            .filter-group.filter-search { grid-column:2; grid-row:1; min-width:0; }
            .filter-search label { display:none !important; }
            .filter-search input[type="text"] { width:100%; height:48px; padding:0 14px; border:1px solid #ddd8d1; border-radius:12px; background:#fff; font-size:14px; }
            .mobile-filter-toggle { display:flex; align-items:center; justify-content:center; gap:7px; min-height:48px; padding:0 10px; border:1px solid #ddd8d1; border-radius:12px; background:#fff; color:#333; font-size:14px; font-weight:600; cursor:pointer; }
            .filter-group:not(.filter-search) { display:none; grid-column:1/-1; }
            .filters-container.filters-open .filter-group:not(.filter-search) { display:flex; }
            
            .filter-group label { margin-bottom:6px; }
            .filter-group input[type="number"], .filter-group select { min-height:42px; background:#fff; }
            .filter-group.filter-price { display:none; }
            .filters-container.filters-open .filter-group.filter-price { display:grid; }
            .filters-container.filters-open .filter-group.filter-price span { display:block; }
            .filter-results { display:none; }
            .product-order-actions { justify-content:flex-end; margin:0 0 10px; }
            #saveProductOrder { font-size:12px !important; padding:8px 10px !important; }
            .table-wrapper { overflow:visible; box-shadow:none; border-radius:0; }
            .table-wrapper table { display:block; width:100%; min-width:0; background:transparent; border:0; }
            .table-wrapper thead { display:none; }
            .table-wrapper tbody { display:grid; gap:9px; }
            .table-wrapper tbody tr.sortable-product-row { display:grid; grid-template-columns:64px minmax(0,1fr) auto; grid-template-rows:auto auto auto auto; align-items:center; column-gap:12px; row-gap:3px; min-width:0; padding:12px; background:#fff; border-radius:14px; box-shadow:none; }
            .table-wrapper tbody tr.sortable-product-row td { display:none; padding:0; border:0; min-width:0; }
            .table-wrapper tbody tr.sortable-product-row td:nth-child(2) { display:block; grid-column:1; grid-row:1/5; }
            .table-wrapper tbody tr.sortable-product-row td:nth-child(3) { display:block; grid-column:2; grid-row:1; align-self:end; overflow:hidden; }
            .table-wrapper tbody tr.sortable-product-row td:nth-child(4) { display:block; grid-column:2; grid-row:2; overflow:hidden; }
            .table-wrapper tbody tr.sortable-product-row td:nth-child(5) { display:block; grid-column:3; grid-row:1/5; align-self:center; color:#0c5a7a; font-weight:700; white-space:nowrap; font-size:13px; }
            .table-wrapper tbody tr.sortable-product-row td:nth-child(6) { display:block; grid-column:2; grid-row:3; font-size:11px; color:#666; }
            .table-wrapper tbody tr.sortable-product-row td:nth-child(7) { display:block; grid-column:2; grid-row:4; font-size:11px; color:#666; }
            .image-thumb { display:block; width:64px; height:64px; border-radius:10px; object-fit:cover; background:#e8e2d9; }
            .category-badge { display:inline; padding:0; background:none; color:#68615a; border-radius:0; font-size:12px; white-space:normal; }
            .table-wrapper tbody tr.sortable-product-row td:nth-child(4)::after { content:' · '; color:#999; }
            .table-wrapper tbody tr.sortable-product-row td:nth-child(3) strong { display:block; font-size:14px; line-height:1.3; white-space:nowrap; text-overflow:ellipsis; overflow:hidden; }
            .actions { display:none; }
            .empty-state { padding:28px 18px; }
        }
        @media (max-width:380px) {
            .admin-container { padding-left:12px; padding-right:12px; }
            .admin-tools a { font-size:12px !important; padding:8px !important; }
            .table-wrapper tbody tr.sortable-product-row { grid-template-columns:56px minmax(0,1fr) auto; column-gap:9px; }
            .image-thumb { width:56px; height:56px; }
        }


        /* Desktop dashboard refresh: keep mobile rules below this breakpoint unchanged. */
        @media (min-width: 769px) {
            body { background:#f3f1ed; color:#38332f; }
            .admin-container { width:min(100% - 48px, 1320px); max-width:1320px; padding:28px 0 48px; }
            .admin-header {
                min-height:88px; margin-bottom:26px; padding:18px 22px;
                border:1px solid #ebe6e0; border-radius:13px;
                box-shadow:0 3px 12px rgba(48,39,30,.07);
            }
            .admin-header h1 { color:#a99582; font-size:2.15rem; font-weight:700; letter-spacing:-.5px; }
            .admin-header > div { gap:12px !important; }
            .admin-header a {
                padding:11px 18px; border-radius:7px; background:#a99582;
                font-size:14px; font-weight:600; box-shadow:none;
            }
            .admin-header a:hover { background:#88735f; transform:translateY(-1px); }
            .admin-header a[href="product-categories.php"] { background:#0c607d !important; }
            .admin-header a[href="?logout=1"] { background:#a58a78 !important; }
            .admin-tools { gap:9px !important; margin-bottom:22px !important; }
            .admin-tools a {
                display:inline-flex; align-items:center; min-height:42px;
                padding:10px 15px !important; border:1px solid #e7e1da;
                border-radius:8px !important; background:#fff !important;
                color:#51483f !important; font-size:13px !important; font-weight:600;
                text-decoration:none; box-shadow:0 1px 3px rgba(48,39,30,.04);
                transition:background .2s ease, border-color .2s ease, transform .2s ease;
            }
            .admin-tools a:hover { background:#f8f5f1 !important; border-color:#cbbbab; transform:translateY(-1px); }
            .product-category-tabs { gap:8px; margin:0 0 20px; border-bottom:1px solid #e1dcd5; }
            .product-category-tabs a {
                min-width:110px; padding:13px 20px; border-bottom-width:3px;
                color:#625950; font-size:15px; text-align:center;
            }
            .product-category-tabs a.active { color:#176b9a; border-bottom-color:#176b9a; }
            .filters-container {
                margin:0 0 20px; padding:20px 22px 16px;
                border:1px solid #ebe6e0; border-radius:13px;
                box-shadow:0 3px 12px rgba(48,39,30,.06);
            }
            .filters-header { margin-bottom:16px; }
            .filters-header h3 { color:#a99582; font-size:17px; }
            .toggle-filters { gap:12px; }
            .btn-clear-filters { padding:8px 14px; border-radius:7px; color:#5d554d; background:#faf9f7; }
            .toggle-icon { color:#a99582; }
            .filters-row {
                grid-template-columns:minmax(260px,2fr) minmax(170px,1fr) minmax(170px,1fr) minmax(250px,1.35fr);
                align-items:end; gap:16px; margin-bottom:14px; max-height:500px;
            }
            .filter-group.filter-search { grid-column:auto; }
            .filter-group label { color:#625a52; font-size:12px; margin-bottom:7px; }
            .filter-group input[type="text"],
            .filter-group input[type="number"],
            .filter-group select {
                min-height:43px; padding:10px 12px; border:1px solid #dedbd6;
                border-radius:7px; background:#fff; color:#38332f; font-size:14px;
            }
            .filter-group input:focus, .filter-group select:focus {
                border-color:#a99582; box-shadow:0 0 0 3px rgba(169,149,130,.13);
            }
            .filter-group.filter-price { grid-template-columns:minmax(0,1fr) 18px minmax(0,1fr); gap:8px; }
            .filter-group.filter-price label { margin-bottom:7px; }
            .filter-results { padding-top:12px; color:#756b62; }
            .filter-results #recordCount { color:#a18b77; }
            .product-order-actions { justify-content:flex-end; margin:0 0 12px; }
            #saveProductOrder {
                padding:10px 16px !important; border:0; border-radius:7px;
                background:#9655ad !important; font-size:13px !important; font-weight:600;
                box-shadow:0 2px 5px rgba(90,45,110,.14);
            }
            #saveProductOrder:hover { background:#804696 !important; }
            .table-wrapper {
                overflow:hidden; border:1px solid #e8e2db; border-radius:12px;
                box-shadow:0 3px 12px rgba(48,39,30,.06);
            }
            .table-wrapper table { min-width:100%; table-layout:auto; }
            .table-wrapper table thead { background:#a99582; }
            .table-wrapper table th { padding:15px 13px; font-size:13px; font-weight:650; white-space:nowrap; }
            .table-wrapper table td { padding:14px 13px; border-bottom:1px solid #eeeae5; vertical-align:middle; font-size:14px; }
            .table-wrapper table tbody tr { background:#fff; transition:background .15s ease; }
            .table-wrapper table tbody tr:hover { background:#faf8f5; }
            .image-thumb { width:58px; height:58px; border-radius:8px; object-fit:cover; }
            .category-badge { background:#ad9986; padding:5px 11px; font-size:12px; }
            .stock-badge, .hidden-badge { padding:6px 10px; border-radius:5px; font-size:12px; }
            .actions { gap:7px; white-space:nowrap; }
            .actions .btn { padding:8px 13px; border-radius:6px; font-size:13px; font-weight:600; }
            .empty-state { border:1px solid #ebe6e0; border-radius:12px; box-shadow:0 2px 8px rgba(48,39,30,.04); }
        }

    </style>
</head>
<body>
    <div class="admin-container">
        <div class="admin-header">
            <h1><?= $current_tab === 'slab-products' ? 'Slabs' : 'Bath Plumbing'; ?></h1>
            <div style="display: flex; gap: 15px; align-items: center; flex-wrap: wrap;">
                <a href="add-product.php">+ Add New Countertop</a>
                <a href="quick_add.php">+ Quick Add </a>
                <a href="product-categories.php" style="background: #0c5a7a;">Manage Categories</a>
                <a href="?logout=1" style="background: #a58877;">Logout</a>
            </div>
            <button type="button" class="mobile-tools-toggle" id="mobileToolsToggle" aria-label="More options" aria-expanded="false">•••</button>
            <nav class="mobile-tools-menu" id="mobileToolsMenu" aria-label="More admin options">
                <a href="product-categories.php">Manage Categories</a>
                <a href="?logout=1">Logout</a>
            </nav>
        </div>
        <div class="mobile-primary-actions" aria-label="Primary actions">
            <a href="add-product.php">+ Add New Countertop</a>
            <a href="quick_add.php">Quick Add</a>
        </div>

        <!-- Admin Tools -->
        <p><a href="print-labels.php" class="btn">Print Labels</a></p>
        <div class="admin-tools" style="display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap;">
            <!-- <a href="reorder-gallery.php" style="padding: 10px 15px; background: #9b59b6; color: white; text-decoration: none; border-radius: 5px; font-size: 0.9rem; transition: all 0.3s ease;" onmouseover="this.style.background='#8e44ad'" onmouseout="this.style.background='#9b59b6'">🎨 Reorder Gallery</a> -->
            <!-- <a href="add-specs.php" style="padding: 10px 15px; background: #17a2b8; color: white; text-decoration: none; border-radius: 5px; font-size: 0.9rem; transition: all 0.3s ease;" onmouseover="this.style.background='#138496'" onmouseout="this.style.background='#17a2b8'">📋 Add Specifications</a> -->
            <!-- <a href="migrate-images-videos.php" style="padding: 10px 15px; background: #6f42c1; color: white; text-decoration: none; border-radius: 5px; font-size: 0.9rem; transition: all 0.3s ease;" onmouseover="this.style.background='#5a32a3'" onmouseout="this.style.background='#6f42c1'">🎬 Migrate Images/Videos</a> -->
            <a href="pricing-leads.php" style="padding: 10px 15px; background: #fd7e14; color: white; text-decoration: none; border-radius: 5px; font-size: 0.9rem; transition: all 0.3s ease;" onmouseover="this.style.background='#e56a00'" onmouseout="this.style.background='#fd7e14'">👥 Leads Dashboard</a>
            <a href="wp-pricing-matrix.php" style="padding: 10px 15px; background: #20c997; color: white; text-decoration: none; border-radius: 5px; font-size: 0.9rem; transition: all 0.3s ease;" onmouseover="this.style.background='#1aa179'" onmouseout="this.style.background='#20c997'">💰 Pricing Matrix</a>
            <a href="sale-dashboard.php" style="padding: 10px 15px; background: #0c5a7a; color: white; text-decoration: none; border-radius: 5px; font-size: 0.9rem; transition: all 0.3s ease;" onmouseover="this.style.background='#093f52'" onmouseout="this.style.background='#0c5a7a'">🧾 Sale Dashboard</a>
            <a href="/dims/woo_reconciliation.php" style="padding: 10px 15px; background: #b5962f; color: white; text-decoration: none; border-radius: 5px; font-size: 0.9rem; transition: all 0.3s ease;">🔄 DIMS Sync</a>
            <a href="https://dardinidesigns.com/wp-admin/post.php?post=281&action=elementor" style="padding: 10px 15px; background: #17a2b8; color: white; text-decoration: none; border-radius: 5px; font-size: 0.9rem; transition: all 0.3s ease;" onmouseover="this.style.background='#138496'" onmouseout="this.style.background='#17a2b8'" target="_blank">📋 Edit Homepage</a>
            <a href="https://dardinidesigns.com/wp-admin/edit.php" style="padding: 10px 15px; background: #6f42c1; color: white; text-decoration: none; border-radius: 5px; font-size: 0.9rem; transition: all 0.3s ease;" onmouseover="this.style.background='#5a32a3'" onmouseout="this.style.background='#6f42c1'">📋 Edit Blog</a>
            <a href="https://dardinidesigns.com/dims" target="_blank" rel="noopener noreferrer" style="padding: 10px 15px; background: #b5962f; color: white; text-decoration: none; border-radius: 5px; font-size: 0.9rem; transition: all 0.3s ease;" onmouseover="this.style.background='#947820'" onmouseout="this.style.background='#b5962f'">DIMS</a>
        </div>

        <?php //if ($message): ?>
            <!-- <div class="message <?php //echo $messageType; ?>">
                <?php //echo htmlspecialchars($message); ?>
            </div> -->
        <?php //endif; ?>

        <!-- Product group tabs -->
        <div class="product-category-tabs" role="tablist" aria-label="Product categories">
            <a href="?product_group=slab-products"
               class="<?= $current_tab === 'slab-products' ? 'active' : ''; ?>"
               aria-current="<?= $current_tab === 'slab-products' ? 'page' : 'false'; ?>">Slabs</a>
            <a href="?product_group=bath-plumbing"
               class="<?= $current_tab === 'bath-plumbing' ? 'active' : ''; ?>"
               aria-current="<?= $current_tab === 'bath-plumbing' ? 'page' : 'false'; ?>">Bath Plumbing</a>
        </div>

        <?php if ($category_setup_error): ?>
            <div class="message error">
                Could not find the WooCommerce parent category "<?= htmlspecialchars($parent_slug, ENT_QUOTES, 'UTF-8'); ?>".
                Check that its slug is correct in WooCommerce Products → Categories.
            </div>
        <?php endif; ?>

        <!-- Filter Bar -->
        <?php //if (!empty($countertops)): ?>
         <div class="filters-container" id="filtersContainer">
            <div class="filters-header" onclick="toggleFilters(event)">
                <h3>Filters</h3>
                <div class="toggle-filters">
                    <button id="resetFilters" type="button" class="btn-clear-filters" onclick="event.stopPropagation();">Clear All</button>
                    <span class="toggle-icon">▼</span>
                </div>
            </div>
            <form method="GET" id="filterForm">
            <input type="hidden" name="product_group" value="<?= htmlspecialchars($current_tab, ENT_QUOTES, 'UTF-8'); ?>">
            <div class="filters-row">
                <button type="button" class="mobile-filter-toggle" id="mobileFilterToggle" aria-expanded="false">☷ <span>Filters</span></button>
                <div class="filter-group filter-search">
                    <label for="searchName">Search</label>
                    <input type="text" id="searchName" name="search" value="<?= htmlspecialchars($_GET['search'] ?? '') ?>"
                      placeholder="Search by name">
                </div>
                <div class="filter-group">
                    <label for="filterCategory">Category</label>
                    <select id="filterCategory" name="category">
                        <option value="">All Categories</option>
                        <?php foreach($visible_categories as $category): ?>
                        <option value="<?= $category['id']; ?>"
                            <?= ($_GET['category'] ?? '') == $category['id'] ? 'selected' : ''; ?>>
                            <?= htmlspecialchars($category['name']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label for="filterStock">Stock Status</label>
                    <select id="filterStock" name="stock_status">
                        <option value="">All</option>
                        <option value="instock">In Stock</option>
                        <option value="outofstock">Out of Stock</option>
                    </select>
                </div>
                <div class="filter-group filter-price">
                    <label>Price Range</label>
                    <input type="number" id="priceMin" placeholder="Min" min="0">
                    <span>to</span>
                    <input type="number" id="priceMax" placeholder="Max" min="0">
                </div>
            </div>
            </form>
            <div class="filter-results">
                <span id="recordCount">Showing all records</span>
            </div>
        </div> 
        <?php //endif; ?>

        <?php if (empty($products)): ?>

            <div class="empty-state">
                <p>No countertops available.</p>
                <a href="add.php" class="btn" style="background: #b3a08e; color: white; display: inline-block;">Add First Countertop</a>
            </div>
        <?php else: ?>
            <div class="product-order-actions">

                <button type="button" id="saveProductOrder" class="btn" style="padding: 10px 15px; background: #9b59b6; color: white; text-decoration: none; border-radius: 5px; font-size: 0.9rem; transition: all 0.3s ease;" onmouseover="this.style.background='#8e44ad'" onmouseout="this.style.background='#9b59b6'">
                    Save Product Order
                </button>

                <span id="productOrderMessage" style="display:none;"></span>

            </div>
            
            <div class="table-wrapper">
                <table>
                    <thead>
                    <tr>
                        <th class="drag-column"></th>
                        <th>Image</th>
                        <th class="sortable" data-sort-column="name">Name <span class="sort-indicator"></span></th>
                        <th class="sortable" data-sort-column="category">Category <span class="sort-indicator"></span></th>
                        <th class="sortable" data-sort-column="price">Price <span class="sort-indicator"></span></th>
                        <th class="sortable" data-sort-column="in_stock">Stock Status <span class="sort-indicator"></span></th>
                        <th>Quantity</th>
                        <th class="sortable" data-sort-column="is_hidden">Hidden <span class="sort-indicator"></span></th>
                        <th class="sortable" data-sort-column="created_at">Added <span class="sort-indicator"></span></th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="productTableBody">
                    <?php foreach ($products as $product): ?>
                        <?php include 'includes/product-row.php'; ?>
                    <?php endforeach; ?>
                </tbody>
                </table>


            </div>
        <?php endif; ?>
    </div>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const menuButton = document.getElementById('mobileToolsToggle');
        const menu = document.getElementById('mobileToolsMenu');
        if (menuButton && menu) {
            menuButton.addEventListener('click', function () {
                const open = menu.classList.toggle('open');
                menuButton.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
            document.addEventListener('click', function (event) {
                if (!menu.contains(event.target) && !menuButton.contains(event.target)) {
                    menu.classList.remove('open');
                    menuButton.setAttribute('aria-expanded', 'false');
                }
            });
        }
        const filterButton = document.getElementById('mobileFilterToggle');
        const filters = document.getElementById('filtersContainer');
        if (filterButton && filters) {
            filterButton.addEventListener('click', function () {
                const open = filters.classList.toggle('filters-open');
                filterButton.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
        }
    });
    </script>
    <script src="js/wc-admin-filters.js?v=<?php echo time(); ?>"></script>
    <script src="js/product-sort.js?v=<?php echo time(); ?>"></script>
</body>
</html>
