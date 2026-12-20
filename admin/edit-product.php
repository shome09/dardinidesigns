<?php

require_once 'auth.php';

requireLogin();
handleLogout();


require_once 'wc_admin_config.php';
require_once 'wc_admin_api.php';
require_once 'wc_admin_helpers.php';
require_once __DIR__ . '/includes/product-batches.php';

$message = '';
$messageType = '';

if (!isset($_GET['id']) || empty($_GET['id'])) {
    header('Location: products.php');
    exit;
}

$product_id = (int) $_GET['id']; 

$product = get_product($product_id);
$batch_managed = quick_add_product_batch_managed($product);



/*
|--------------------------------------------------------------------------
| Prepare complete product gallery
| Includes images + videos
|--------------------------------------------------------------------------
*/

$images = [];

/*
 * First try our custom mixed gallery metadata.
 *
 * This contains:
 * image
 * video
 * order
 */
$galleryMedia = [];

if (
    !empty($product['meta_data']) &&
    is_array($product['meta_data'])
) {

    foreach ($product['meta_data'] as $meta) {

        if (
            isset($meta['key']) &&
            $meta['key'] === '_product_gallery_media'
        ) {

            $rawGalleryMedia = $meta['value'] ?? '';

            if (is_string($rawGalleryMedia)) {

                $decodedGalleryMedia =
                    json_decode($rawGalleryMedia, true);

                if (is_array($decodedGalleryMedia)) {
                    $galleryMedia = $decodedGalleryMedia;
                }
            }

            break;
        }
    }
}



/*
|--------------------------------------------------------------------------
| If custom gallery exists, use it
|--------------------------------------------------------------------------
*/

if (!empty($galleryMedia)) {

    usort(
        $galleryMedia,
        function ($a, $b) {
            return (int)($a['order'] ?? 0)
                <=> (int)($b['order'] ?? 0);
        }
    );


    foreach ($galleryMedia as $media) {

        $images[] = [
            'id'         => (int)($media['id'] ?? 0),
            'image_path' => $media['path'] ?? '',
            'thumb_path' => $media['path'] ?? '',
            'type'       => $media['type'] ?? 'image',
            'order'      => (int)($media['order'] ?? 0),
        ];
    }

}


/*
|--------------------------------------------------------------------------
| FALLBACK
|
| For old products which don't have _product_gallery_media yet,
| load normal WooCommerce images.
|--------------------------------------------------------------------------
*/

elseif (
    !empty($product['images']) &&
    is_array($product['images'])
) {

    foreach ($product['images'] as $image) {

        $images[] = [
            'id'         => $image['id'] ?? 0,
            'image_path' => $image['src'] ?? '',
            'thumb_path' => $image['src'] ?? '',
            'type'       => 'image',
            'order'      => count($images),
        ];
    }
}




$categories = get_categories();

if (empty($product) || isset($product['code'])) {
    die('Product not found.');
}

$role_prices = $product['role_prices'] ?? [];
$dims_stock_id = (int) get_meta_value($product, '_dims_stock_id');
$container_id = (string) get_meta_value($product, '_dims_container_id');





$specifications = [];

if (
    !empty($product['meta_data']) &&
    is_array($product['meta_data'])
) {

    foreach ($product['meta_data'] as $meta) {

        if (
            isset($meta['key']) &&
            $meta['key'] === 'custom_specifications'
        ) {

            $rawSpecifications = $meta['value'] ?? '';

            /*
             * WooCommerce normally returns our
             * custom specifications as a JSON string.
             */
            if (is_string($rawSpecifications)) {

                $decodedSpecifications = json_decode(
                    $rawSpecifications,
                    true
                );

                if (is_array($decodedSpecifications)) {
                    $specifications = $decodedSpecifications;
                }

            /*
             * Handle array just in case
             */
            } elseif (is_array($rawSpecifications)) {

                $specifications = $rawSpecifications;
            }

            break;
        }
    }
}




$slab_label        = get_meta_value($product, 'slab_label');
$slab_category     = get_meta_value($product, 'slab_category');
$stock_status      = get_meta_value($product, 'slab_stock_status');




$promotional_banner_text = get_meta_value($product, 'promotional_banner_text');

/*
|--------------------------------------------------------------------------
| SAVE PRODUCT
|--------------------------------------------------------------------------
*/

$message = '';
$messageType = '';

if (isset($_GET['updated']) && $_GET['updated'] === '1') {
    $message = 'Product updated successfully!';
    $messageType = 'success';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {


    try {

        // IMPORTANT: Initialize metadata only ONCE
        $metaData = [];

        /*
        |--------------------------------------------------------------------------
        | Basic product data
        |--------------------------------------------------------------------------
        */

        $productData = [
                    'name' => trim($_POST['name'] ?? ''),
                    'regular_price' => trim($_POST['price'] ?? ''),
                    'description' => trim($_POST['description'] ?? ''),
                    'short_description' => trim($_POST['short_description'] ?? ''),
                ];

        if (!$batch_managed) {
            $submittedStockStatus = strtolower(trim((string) ($_POST['stock_status'] ?? '')));
            if (!in_array($submittedStockStatus, ['instock', 'outofstock', 'onbackorder'], true)) {
                throw new InvalidArgumentException('Please select a valid stock status.');
            }
            $stock_quantity = filter_var($_POST['stock_quantity'] ?? null, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 0],
            ]);
            if ($stock_quantity === false) {
                throw new InvalidArgumentException('Stock quantity must be zero or greater.');
            }
            $productData['stock_status'] = $submittedStockStatus;
            $productData['manage_stock'] = true;
            $productData['stock_quantity'] = $stock_quantity;
        }


        /*
        |--------------------------------------------------------------------------
        | Main image
        |--------------------------------------------------------------------------
        */

        $mainImage = '';

        if (isset($_POST['main_image'])) {
            $mainImage = trim( $_POST['main_image']);
        }


        /*
        |--------------------------------------------------------------------------
        | Gallery images
        |--------------------------------------------------------------------------
        */

        $galleryImages = [];

            if (isset($_POST['gallery_images'])) {

                $decodedGallery = json_decode(
                    $_POST['gallery_images'],
                    true
                );

                if (is_array($decodedGallery)) {
                    $galleryImages = $decodedGallery;
                }
            }


        /*
        |--------------------------------------------------------------------------
        | Separate Gallery Images and Videos
        |--------------------------------------------------------------------------
        */

        $wooImages     = [];
        $productVideos = [];
        $galleryMedia  = [];

        foreach ($galleryImages as $index => $media) {

            $mediaId = (int) ($media['id'] ?? 0);

            if (!$mediaId) {
                continue;
            }

            $mediaType = $media['type'] ?? 'image';


            /*
            |--------------------------------------------------------------------------
            | VIDEO
            |--------------------------------------------------------------------------
            */

            if ($mediaType === 'video') {

                $productVideos[] = $mediaId;

                $galleryMedia[] = [
                    'type'  => 'video',
                    'id'    => $mediaId,
                    'path'  => $media['path'] ?? '',
                    'order' => $index
                ];

                continue;
            }


            /*
            |--------------------------------------------------------------------------
            | IMAGE
            |--------------------------------------------------------------------------
            */

            $wooImages[] = [
                'id' => $mediaId,
                'position' => count($wooImages)
            ];

            $galleryMedia[] = [
                'type'  => 'image',
                'id'    => $mediaId,
                'path'  => $media['path'] ?? '',
                'order' => $index
            ];
        }


        /*
        |--------------------------------------------------------------------------
        | WooCommerce Images
        |--------------------------------------------------------------------------
        */

        $productData['images'] = $wooImages;


        /*
        |--------------------------------------------------------------------------
        | Save Video IDs
        |--------------------------------------------------------------------------
        */

        $metaData[] = [
            'key'   => '_product_gallery_videos',
            'value' => json_encode($productVideos)
        ];


        /*
        |--------------------------------------------------------------------------
        | Save Complete Mixed Gallery
        |--------------------------------------------------------------------------
        */

        $metaData[] = [
            'key'   => '_product_gallery_media',
            'value' => json_encode($galleryMedia)
        ];


        /*
        |--------------------------------------------------------------------------
        | WooCommerce Product Category
        |--------------------------------------------------------------------------
        */

        if (isset($_POST['category']) && $_POST['category'] !== '') {

            $categoryId = (int) $_POST['category'];

            if ($categoryId > 0) {

                $productData['categories'] = [
                    [
                        'id' => $categoryId
                    ]
                ];
            }
        }


        /*
        |--------------------------------------------------------------------------
        | ACF / Custom Fields
        |--------------------------------------------------------------------------
        */

         /*
         * Product Metadata fields
         */
        $metaData[] = [
            'key'   => '_hide_from_gallery',
            'value' => isset($_POST['_hide_from_gallery']) ? 'yes' : 'no'
        ];

        $metaData[] = [
            'key'   => '_dims_container_id',
            'value' => trim($_POST['container_id'] ?? '')
        ];

        /*
         * Slab fields
         */
        $metaData[] = [
            'key'   => 'slab_label',
            'value' => trim($_POST['slab_label'] ?? '')
        ];

        $metaData[] = [
            'key'   => 'slab_category',
            'value' => trim($_POST['slab_category'] ?? '')
        ];

        // $metaData[] = [
        //     'key'   => 'slab_stock_status',
        //     'value' => isset($_POST['slab_stock_status']) ? '1' : '0'
        // ];


        $metaData[] = [
            'key'   => 'slab_stock_status',
            'value' => trim($_POST['slab_stock_status'] ?? '')
        ];


        // Promotional Banner
        if (isset($_POST['promotional_banner_text'])) {

            $metaData[] = [
                'key'   => 'promotional_banner_text',
                'value' => trim($_POST['promotional_banner_text'])
            ];
        }


        /*
        |--------------------------------------------------------------------------
        | Custom Product Specifications
        |--------------------------------------------------------------------------
        |
        | Comes from:
        | spec_labels[]
        | spec_values[]
        |
        | Stored in WooCommerce product meta:
        | custom_specifications
        |--------------------------------------------------------------------------
        */

        $specifications = [];

        $specLabels = $_POST['spec_labels'] ?? [];
        $specValues = $_POST['spec_values'] ?? [];

        if (
            is_array($specLabels) &&
            is_array($specValues)
        ) {

            foreach ($specLabels as $index => $label) {

                $label = trim($label);

                $value = isset($specValues[$index])
                    ? trim($specValues[$index])
                    : '';

                /*
                 * Ignore completely empty rows
                 */
                if ($label === '' && $value === '') {
                    continue;
                }

                /*
                 * Don't save a specification without a name
                 */
                if ($label === '') {
                    continue;
                }

                $specifications[] = [
                    'label' => $label,
                    'value' => $value
                ];
            }
        }


        /*
        |--------------------------------------------------------------------------
        | Convert specifications to JSON
        |--------------------------------------------------------------------------
        */

        $specificationsJson = json_encode(
            $specifications,
            JSON_UNESCAPED_UNICODE
        );


        /*
        |--------------------------------------------------------------------------
        | Send to WooCommerce as product meta
        |--------------------------------------------------------------------------
        */

        $metaData[] = [
            'key'   => 'custom_specifications',
            'value' => $specificationsJson
        ];


        if (!empty($metaData)) {

            $productData['meta_data'] = $metaData;
        }


        /*
        |--------------------------------------------------------------------------
        | Debug before sending
        |--------------------------------------------------------------------------
        */

        (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')(
            'EDIT PRODUCT ID: ' . $product_id
        );

        (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')(
            'PRODUCT DATA BEING SENT TO WOOCOMMERCE: ' .
            print_r($productData, true)
        );


        /*
        |--------------------------------------------------------------------------
        | Update WooCommerce product
        |--------------------------------------------------------------------------
        */


        $result = update_product(
            $product_id,
            $productData
        );

        if (isset($result['code'])) {
            throw new Exception(
                $result['message'] ?? 'WooCommerce update failed.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Check response
        |--------------------------------------------------------------------------
        */

        if (
            empty($result) ||
            isset($result['code'])
        ) {

            $errorMessage =
                $result['message']
                ?? 'Unable to update product.';

            throw new Exception(
                $errorMessage
            );
        }


        /*
        |--------------------------------------------------------------------------
        | Success
        |--------------------------------------------------------------------------
        */

        $product = get_product($product_id);


        // Redirect after successful update so the page loads
        // the freshly saved gallery data.
        header('Location: edit-product.php?id=' . $product_id . '&updated=1');
        exit;


        /*
        |--------------------------------------------------------------------------
        | Reload product after saving
        |--------------------------------------------------------------------------
        */

        $slab_label        = get_meta_value($product, 'slab_label');
        $slab_category     = get_meta_value($product, 'slab_category');
        $stock_status      = get_meta_value($product, 'slab_stock_status');

        $product_material  = get_meta_value($product, 'product_material');
        $product_finish    = get_meta_value($product, 'product_finish');
        $product_thickness = get_meta_value($product, 'product_thickness');
        $product_size      = get_meta_value($product, 'product_size');
        $product_weight    = get_meta_value($product, 'product_weight');

        $product_durability  = get_meta_value($product, 'product_durability');
        $product_maintenance = get_meta_value($product, 'product_maintenance');

        $promotionalBannerText = get_meta_value(
            $product,
            'promotional_banner_text'
        );

        

        $role_prices =
            $product['role_prices'] ?? [];


    } catch (Exception $e) {
        if (function_exists('admin_report_exception')) admin_report_exception($e);

        $message =
            'Error: ' . $e->getMessage();

        $messageType =
            'error';

        (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')(
            'EDIT PRODUCT SAVE ERROR: ' .
            $e->getMessage()
        );
    }
}

$product_batches = null;
if ($batch_managed) {
    try {
        $product_batches = wc_admin_api_request('dardini-batches', 'GET', ['product_ids' => (string) $product_id])['products'][$product_id] ?? null;
        if (!is_array($product_batches) || empty($product_batches['tracked']) || !is_array($product_batches['batches'] ?? null)) {
            throw new RuntimeException('Invalid batch inventory response.');
        }
    } catch (RuntimeException $error) {
        if (function_exists('admin_report_exception')) admin_report_exception($error);
        $product_batches = null;
        (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')('Edit product batch lookup failed for product ' . $product_id . ': ' . $error->getMessage());
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php if (function_exists('admin_error_reporter_script')) admin_error_reporter_script(); ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Countertop - Dardini Designs Admin</title>
    <link rel="stylesheet" href="/styles/image-uploader.css">
    <link rel="stylesheet" href="/styles/pricing-calculator.css">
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
            max-width: 900px;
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
            padding: 10px 20px;
            background: #6c757d;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            transition: all 0.3s ease;
        }

        .admin-header a:hover {
            background: #5a6268;
        }

        .form-container {
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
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

        .form-group {
            margin-bottom: 20px;
        }

        #stock_quantity[readonly] { background: #f3f2ee; cursor: default; }

        .batch-inventory { margin-bottom: 20px; min-width: 0; }
        .batch-table-scroll { max-width: 100%; overflow-x: auto; margin: 12px 0; }
        .batch-table-scroll:focus-visible { outline: 2px solid #b3a08e; outline-offset: 2px; }
        .batch-table { width: 100%; min-width: 720px; border-collapse: collapse; text-align: left; }
        .batch-table th, .batch-table td { padding: 12px; border-bottom: 1px solid #ddd; vertical-align: top; }
        .batch-table th { font-weight: 600; background: #f3f2ee; }
        .batch-table .batch-number { text-align: right; white-space: nowrap; }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #333;
        }

        .form-group input,
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-family: inherit;
            font-size: 1rem;
        }

        .form-group input:focus,
        .form-group textarea:focus,
        .form-group select:focus {
            outline: none;
            border-color: #b3a08e;
            box-shadow: 0 0 0 3px rgba(179, 160, 142, 0.1);
        }

        .form-group textarea {
            resize: vertical;
            min-height: 100px;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .checkbox-group input {
            width: auto;
            margin: 0;
        }

        .section-title {
            font-size: 1.3rem;
            font-weight: 600;
            color: #b3a08e;
            margin-top: 30px;
            margin-bottom: 15px;
            border-bottom: 2px solid #b3a08e;
            padding-bottom: 10px;
        }

        .specs-container {
            background: #f9f9f9;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 15px;
        }

        .spec-row {
            display: grid;
            grid-template-columns: 1fr 1fr auto;
            gap: 10px;
            margin-bottom: 10px;
            align-items: end;
        }

        .spec-row button {
            padding: 8px 12px;
            background: #dc3545;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
        }

        .images-section {
            background: #f9f9f9;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 15px;
        }

        .image-item {
            /*display: flex;*/
            align-items: center;
            gap: 15px;
            padding: 10px;
            background: white;
            border-radius: 4px;
            margin-bottom: 10px;
        }

        .image-thumb {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: 4px;
        }

        .image-info {
            flex: 1;
        }

        .image-path {
            font-family: monospace;
            font-size: 0.85rem;
            color: #666;
            word-break: break-all;
        }

        .button-group {
            display: flex;
            gap: 10px;
            margin-top: 30px;
        }

        .btn {
            flex: 1;
            padding: 12px;
            border: none;
            border-radius: 5px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            text-align: center;
        }

        .btn-submit {
            background: #b3a08e;
            color: white;
        }

        .btn-submit:hover {
            background: #a58877;
        }

        .btn-cancel {
            background: #6c757d;
            color: white;
        }

        .btn-cancel:hover {
            background: #5a6268;
        }

        .btn-secondary {
            padding: 8px 15px;
            background: #28a745;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 0.9rem;
        }

        .btn-secondary:hover {
            background: #218838;
        }

        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
            }

            .spec-row {
                grid-template-columns: 1fr;
            }

            .image-item {
                flex-direction: column;
                align-items: flex-start;
            }
        }
    </style>
</head>
<body>
    <div class="admin-container">
        <div class="admin-header">
            <h1>Edit: <?php echo htmlspecialchars($product['name']); ?></h1>
            <a href="products.php">← Back to Dashboard</a>
        </div>

        <?php if ($message): ?>
            <div class="message <?php echo $messageType; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="form-container">
            <form method="POST" enctype="multipart/form-data">
                <!-- Hidden slab slug for upload API -->
                <input type="hidden" id="slabSlug" value="<?php echo htmlspecialchars(strtolower(trim(str_replace(' ', '-', preg_replace('/[^a-z0-9\s]/i', '', $product['name']))))); ?>">
                <div class="form-row">
                    <div class="form-group">
                        <label for="name">Product Name *</label>
                        <input type="text" id="name" name="name" required
                               value="<?php echo htmlspecialchars($product['name']); ?>">
                    </div>

                    <div class="form-group">
                        <label for="category">Category *</label>

                        <select id="category" name="category" required>

                            <option value="">Select a category</option>

                            <?php if (!empty($categories)): ?>

                                <?php foreach ($categories as $cat): ?>

                                    <?php
                                    $category_id   = $cat['id'] ?? '';
                                    $category_name = $cat['name'] ?? '';

                                    $selected = '';

                                    // Check current product's WooCommerce categories
                                    if (!empty($product['categories'])) {

                                        foreach ($product['categories'] as $product_cat) {

                                            if (
                                                isset($product_cat['id']) &&
                                                (int) $product_cat['id'] === (int) $category_id
                                            ) {
                                                $selected = 'selected';
                                                break;
                                            }
                                        }
                                    }
                                    ?>

                                    <option
                                        value="<?php echo htmlspecialchars($category_id); ?>"
                                        <?php echo $selected; ?>
                                    >
                                        <?php echo htmlspecialchars($category_name); ?>
                                    </option>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </select>
                    </div>
                </div>

                <?php if ($dims_stock_id > 0): ?>
                    <div class="read-only-info" style="margin-bottom:20px;">
                        <strong>DIMS Linked Product:</strong> Stock #<?php echo $dims_stock_id; ?> · Woo SKU <?php echo htmlspecialchars($product['sku'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>

                <div class="form-group">
                    <label for="stock_quantity"><?php echo $batch_managed ? 'Total Remaining Quantity (All Batches)' : 'Available Stock Quantity'; ?></label>
                    <input
                        type="<?php echo $batch_managed ? 'text' : 'number'; ?>"
                        id="stock_quantity" name="stock_quantity"
                        value="<?php echo (int) ($product_batches['total_remaining'] ?? $product['stock_quantity'] ?? 0); ?>"
                        <?php echo $batch_managed ? 'readonly aria-readonly="true" aria-describedby="stock-quantity-note"' : 'min="0" step="1" required'; ?>
                    >
                    <?php if ($batch_managed): ?>
                        <small id="stock-quantity-note">Read-only total. Stock is managed by batch. Receive stock through <a href="quick_add.php">Quick Add</a> or use WooCommerce batch adjustments.</small>
                    <?php elseif ($dims_stock_id > 0): ?>
                        <small>Changes are sent back to DIMS by the authenticated WooCommerce webhook.</small>
                    <?php else: ?>
                        <small>WooCommerce stock management will be enabled when this product is saved.</small>
                    <?php endif; ?>
                </div>

                <?php if ($batch_managed): ?>
                    <section class="batch-inventory" id="product-batches" aria-labelledby="product-batches-title">
                        <h2 class="section-title" id="product-batches-title">Product Batches</h2>
                        <?php if ($product_batches === null): ?>
                            <p role="alert">Batch details are unavailable. Refresh to retry loading the saved quantities and prices.</p>
                        <?php elseif (!$product_batches['batches']): ?>
                            <p>No batch records were returned for this product.</p>
                        <?php else: ?>
                            <p>Separate batches keep the selling price entered in Quick Add. Remaining quantity reflects sales, refunds and adjustments; available quantity also accounts for checkout reservations.</p>
                            <div class="batch-table-scroll" role="region" aria-label="Batch quantities and selling prices" tabindex="0">
                                <table class="batch-table">
                                    <thead><tr><th scope="col">Batch</th><th scope="col">Container</th><th scope="col">Received date</th><th scope="col" class="batch-number">Received qty</th><th scope="col" class="batch-number">Remaining qty</th><th scope="col" class="batch-number">Available qty</th><th scope="col" class="batch-number">Unit price</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($product_batches['batches'] as $batch): ?>
                                            <tr data-batch-id="<?php echo (int) $batch['id']; ?>">
                                                <th scope="row"><?php echo $batch['kind'] === 'standard' ? 'Standard stock' : 'Batch #' . (int) $batch['id']; ?></th>
                                                <td><?php echo htmlspecialchars($batch['container'] ?: 'No container', ENT_QUOTES, 'UTF-8'); ?></td>
                                                <td><?php echo htmlspecialchars($batch['added_date'], ENT_QUOTES, 'UTF-8'); ?></td>
                                                <td class="batch-number"><?php echo (int) $batch['received']; ?></td>
                                                <td class="batch-number"><?php echo (int) $batch['remaining']; ?></td>
                                                <td class="batch-number"><?php echo (int) $batch['available']; ?></td>
                                                <td class="batch-number"><?php echo $batch['kind'] === 'standard' ? 'Standard pricing' : htmlspecialchars($product_batches['currency'], ENT_QUOTES, 'UTF-8') . ' ' . number_format((float) $batch['unit_price'], 2); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <small>Batch prices are shown for reference. Use a new Quick Add batch for stock received at a different price.</small>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>

                <div class="form-group">
                    <label for="container_id">Container ID</label>
                    <input type="text" id="container_id" name="container_id" value="<?php echo htmlspecialchars($container_id, ENT_QUOTES, 'UTF-8'); ?>">
                    <small>Saved privately in WooCommerce and synchronized with the DIMS Container field.</small>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="price"><?php echo $batch_managed ? 'Standard Product Price ($)' : 'Price ($)'; ?></label>
                        <input
                            type="number"
                            id="price"
                            name="price"
                            step="0.01"
                            value="<?php echo htmlspecialchars($product['price'] ?? '0'); ?>"
                            class="form-control"
                        >
                        <?php if ($batch_managed): ?><small>This price applies to standard stock. Separate batch prices are shown above.</small><?php endif; ?>
                        <!-- Pricing Display Container (Admin Only) -->
                        <div class="pricing-display-container" id="pricingDisplay"></div>
                    </div>

                    <div class="form-group">
                        <label for="slab_label">Badge (e.g., "In Stock", "New Arrival")</label>
                        <input type="text" id="slab_label" name="slab_label"
                               value="<?php echo htmlspecialchars($slab_label ?? '');?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="slab_category">Product Category Label (e.g., "Natural Marble")</label>

                        <input
                            type="text"
                            id="slab_category"
                            name="slab_category"
                            value="<?php echo htmlspecialchars($slab_category ?? ''); ?>"
                        >
                    </div>
                    <div class="form-group">

                        <label for="slab_stock_status">
                            Slab Stock Status
                        </label>

                        <select id="slab_stock_status" name="slab_stock_status" class="form-control">
                            <option value="">Select Status</option>
                     
                            <option
                                value="Instock"
                                <?php echo ($stock_status === 'Instock') ? 'selected' : ''; ?>
                            >
                                Instock
                            </option>

                            <option
                                value="Incoming"
                                <?php echo ($stock_status === 'Incoming') ? 'selected' : ''; ?>
                            >
                                Incoming
                            </option>
                        </select>

                    </div>
                </div>

                <div class="form-group">
                    <label for="promotional_banner_text">
                        Promotional Banner (e.g., "Save upto $600 from 2/1 to 4/30")
                    </label>

                    <input
                        type="text"
                        id="promotional_banner_text"
                        name="promotional_banner_text"
                        value="<?php echo htmlspecialchars($promotionalBannerText ?? ''); ?>"
                        placeholder="Leave empty to hide banner"
                    >
                </div>

                <div class="form-group">
                    <label for="short_description">Short Description</label>
                    <textarea id="short_description" name="short_description"><?php echo htmlspecialchars(strip_tags($product['short_description'] ?? '')); ?></textarea>
                </div>

                <div class="form-group">
                    <label for="description">Full Description</label>
                    <textarea id="description" name="description"><?php echo htmlspecialchars(strip_tags($product['description'] ?? '')); ?></textarea>
                </div>


                <?php $default_stock_status = strtolower(trim((string) ($product['stock_status'] ?? 'instock'))); ?>
                <div class="form-group">
                    <label for="stock_status">WooCommerce Stock Status</label>
                    <select id="stock_status" name="stock_status" required <?php echo $batch_managed ? 'disabled' : ''; ?>>
                        <option value="instock" <?php echo $default_stock_status === 'instock' ? 'selected' : ''; ?>>In stock</option>
                        <option value="outofstock" <?php echo $default_stock_status === 'outofstock' ? 'selected' : ''; ?>>Out of stock</option>
                        <option value="onbackorder" <?php echo $default_stock_status === 'onbackorder' ? 'selected' : ''; ?>>On backorder</option>
                    </select>
                    <small>This status is saved independently of Available Stock Quantity.</small>
                </div>
                <?php
                $hide_from_public_gallery = get_meta_value(
                    $product,
                    '_hide_from_gallery'
                );
                ?>

                <div class="form-group">
                    <div class="checkbox-group">
                        <input
                            type="checkbox"
                            id="_hide_from_gallery"
                            name="_hide_from_gallery"
                            value="yes"
                            <?php echo (($hide_from_public_gallery ?? 'no') === 'yes') ? 'checked' : ''; ?>
                        >

                        <label for="_hide_from_gallery" style="margin: 0;">
                            Hide from public gallery
                        </label>
                    </div>
                </div>

                <!-- Image Management Section -->
                <div class="section-title">Images</div>

                <div class="image-upload-zone">
                    <div class="drop-text">
                        <strong>Drag images here</strong> to add more or click to select
                    </div>
                    <div class="drop-hint">Supports JPG, PNG, WebP, MP4, MOV (Max 50MB)</div>
                    <input type="file" id="fileInput" name="files" multiple accept="image/*,video/*">
                </div>

                <div class="image-gallery" id="imageGallery"></div>
                <input type="hidden" id="mainImage"  name="main_image" value="<?php echo htmlspecialchars($product['main_image'] ?? ''); ?>">

                <input type="hidden" id="galleryImages" name="gallery_images">



                <div class="section-title">Specifications</div>

                <div class="specs-container" id="specificationsContainer">

                    <?php if (!empty($specifications)): ?>

                        <?php foreach ($specifications as $spec): ?>

                            <div class="spec-row">

                                <input
                                    type="text"
                                    name="spec_labels[]"
                                    placeholder="Label"
                                    value="<?php echo htmlspecialchars(
                                        $spec['label'] ?? '',
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ); ?>"
                                    class="form-control"
                                >

                                <input
                                    type="text"
                                    name="spec_values[]"
                                    placeholder="Value"
                                    value="<?php echo htmlspecialchars(
                                        $spec['value'] ?? '',
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ); ?>"
                                    class="form-control"
                                >

                                <button
                                    type="button"
                                    class="remove-spec-btn"
                                >
                                    Remove
                                </button>

                            </div>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </div>
                <button
                    type="button" id="addSpecificationBtn"
                    class="btn-secondary">
                    + Add Specification
                </button>

                <div class="button-group">
                    <button type="submit" class="btn btn-submit">Update Countertop</button>
                    <a href="products.php" class="btn btn-cancel">Cancel</a>
                </div>
            </form>
        </div>
    </div>

    <script src="/admin/js/image-uploader.js?v=<?php echo time(); ?>"></script>
    <script src="/admin/js/pricing-calculator.js?v=<?php echo time(); ?>"></script>
    <pre>
    <?php
    // echo 'PHP role_prices:';
    // print_r($role_prices);
    ?>
    </pre>
    <script>
        let imageUploader;
        let pricingCalculator;

        document.addEventListener('DOMContentLoaded', function() {
            // Initialize image uploader
            imageUploader = new ImageUploader({
                dropZoneSelector: '.image-upload-zone',
                gallerySelector: '#imageGallery',
                slabSlugInput: '#slabSlug',
                mainImageInput: '#mainImage'
            });

            // Initialize pricing calculator (Admin Only)
            pricingCalculator = new PricingCalculator({
                priceInputSelector: '#price',
                displayContainerId: 'pricingDisplay',
                pricingData: <?php echo json_encode($role_prices); ?>
            });



            // =====================================================
            // LOAD EXISTING WOOCOMMERCE GALLERY IMAGES
            // =====================================================

            const existingImages = <?php
            echo json_encode(
                array_map(function ($img) {

                    return [
                        'id' => (int) ($img['id'] ?? 0),
                        'path' => $img['image_path'] ?? '',
                        'thumb_path' => $img['thumb_path'] ?? ($img['image_path'] ?? ''),
                        'type' => $img['type'] ?? 'image'
                    ];
                }, $images),
                JSON_UNESCAPED_SLASHES
            );
            ?>;


            if (existingImages.length > 0) {

           // console.log('WooCommerce existing images:', existingImages);

            imageUploader.loadExistingImages(existingImages);

            }

            // Update form submission

            document.querySelector('form').addEventListener('submit', function(e) {

                // Get all images currently in the gallery
                const galleryData = imageUploader.getGalleryData();

                // Store gallery data in hidden field
                document.getElementById('galleryImages').value =
                    JSON.stringify(galleryData);

                // Get selected main image
                const mainImage = imageUploader.getMainImage();

                // Store main image in hidden field
                document.getElementById('mainImage').value =  mainImage || '';

                // Debug
                console.log('Gallery Data Before Submit:', galleryData);
                console.log('Main Image Before Submit:', mainImage);
                console.log(
                    'Hidden galleryImages value:',
                    document.getElementById('galleryImages').value
                );

                // Require a main image
                if (!mainImage) {
                    alert('Please set a main image');
                    e.preventDefault();
                    return false;
                }

            });
        });



        document.addEventListener('DOMContentLoaded', function () {

            const container = document.getElementById(
                'specificationsContainer'
            );

            const addButton = document.getElementById(
                'addSpecificationBtn'
            );

            if (!container) {
                console.error('Specifications container not found');
                return;
            }


            /*
            |--------------------------------------------------------------------------
            | REMOVE SPECIFICATION
            |--------------------------------------------------------------------------
            */

            container.addEventListener('click', function (e) {

                const removeButton = e.target.closest(
                    '.remove-spec-btn'
                );

                if (!removeButton) {
                    return;
                }

                const row = removeButton.closest('.spec-row');

                if (row) {
                    row.remove();

                    console.log(
                        'Specification row removed'
                    );
                }

            });


            /*
            |--------------------------------------------------------------------------
            | ADD SPECIFICATION
            |--------------------------------------------------------------------------
            */

            if (addButton) {

                addButton.addEventListener('click', function () {

                    const row = document.createElement('div');

                    row.className = 'spec-row';

                    row.innerHTML = `
                        <input
                            type="text"
                            name="spec_labels[]"
                            placeholder="Label"
                            class="form-control"
                        >

                        <input
                            type="text"
                            name="spec_values[]"
                            placeholder="Value"
                            class="form-control"
                        >

                        <button
                            type="button"
                            class="remove-spec-btn"
                        >
                            Remove
                        </button>
                    `;

                    container.appendChild(row);

                });

            }

        });
    </script>
</body>
</html>
