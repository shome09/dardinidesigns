<?php

require_once 'auth.php';

requireLogin();
handleLogout();

require_once 'wc_admin_config.php';
require_once 'wc_admin_api.php';
require_once 'wc_admin_helpers.php';

$message = '';
$messageType = '';

$categories = get_categories();

$defaultSlabSpecificationLabels = [
    'Durability',
    'Finish',
    'Maintenance',
    'Material',
    'Size',
    'Thickness',
];
$normalizedDefaultSlabSpecificationLabels = array_map('strtolower', $defaultSlabSpecificationLabels);
$useDefaultSlabSpecifications = ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || isset($_POST['use_default_slab_specs']);
$specLabels = is_array($_POST['spec_labels'] ?? null) ? array_values($_POST['spec_labels']) : [];
$specValues = is_array($_POST['spec_values'] ?? null) ? array_values($_POST['spec_values']) : [];
foreach ($specLabels as $index => $label) {
    $specValues[$index] = (string) ($specValues[$index] ?? '');
}
if ($useDefaultSlabSpecifications) {
    $normalizedLabels = array_map(static fn($label) => strtolower(trim((string) $label)), $specLabels);
    foreach ($defaultSlabSpecificationLabels as $index => $label) {
        if (in_array($normalizedDefaultSlabSpecificationLabels[$index], $normalizedLabels, true)) continue;
        $specLabels[] = $label;
        $specValues[] = '';
        $normalizedLabels[] = $normalizedDefaultSlabSpecificationLabels[$index];
    }
}



$role_prices = [];

$rolePricesUrl = 'https://dardinidesigns.com/wp-json/dardini/v1/role-prices';

$ch = curl_init($rolePricesUrl);

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 15,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_HTTPHEADER     => [
        'Accept: application/json'
    ],
]);

$rolePricesResponse = curl_exec($ch);

$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

$curlError = curl_error($ch);

curl_close($ch);


if ($curlError) {

    (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')(
        'Role Prices API cURL Error: ' . $curlError
    );

} elseif ($httpCode === 200) {

    $decoded = json_decode(
        $rolePricesResponse,
        true
    );

    if (
        is_array($decoded) &&
        !empty($decoded['success']) &&
        isset($decoded['role_prices'])
    ) {

        $role_prices = $decoded['role_prices'];
    }
}




/*
|--------------------------------------------------------------------------
| ADD PRODUCT
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /*
    |--------------------------------------------------------------------------
    | Basic Product Data
    |--------------------------------------------------------------------------
    */

    $productData = [];

    $productData['name'] = trim(
        $_POST['name'] ?? ''
    );

    $productData['regular_price'] = trim(
        $_POST['price'] ?? ''
    );

    $productData['short_description'] = trim(
        $_POST['short_description'] ?? ''
    );

    $productData['description'] = trim(
        $_POST['description'] ?? ''
    );


    /*
    |--------------------------------------------------------------------------
    | Validate Required Fields
    |--------------------------------------------------------------------------
    */

    if ($productData['name'] === '') {
        die('Product name is required.');
    }

    $stockQuantity = filter_var($_POST['stock_quantity'] ?? null, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 0],
    ]);
    if ($stockQuantity === false) {
        die('Stock quantity must be a whole number that is zero or greater.');
    }
    $productData['manage_stock'] = true;
    $productData['stock_quantity'] = $stockQuantity;

    /*
    |--------------------------------------------------------------------------
    | Category
    |--------------------------------------------------------------------------
    */

    $categoryId = (int) (
        $_POST['category_id'] ?? 0
    );

    if ($categoryId > 0) {

        $productData['categories'] = [
            [
                'id' => $categoryId
            ]
        ];
    }


    /*
    |--------------------------------------------------------------------------
    | WooCommerce Stock Status
    |--------------------------------------------------------------------------
    |
    | Checkbox checked   = instock
    | Checkbox unchecked = outofstock
    |
    */

    $productData['stock_status'] = isset(
        $_POST['stock_status']
    )
        ? 'instock'
        : 'outofstock';


    /*
    |--------------------------------------------------------------------------
    | Meta Data
    |--------------------------------------------------------------------------
    */

    $metaData = [];


    /*
    |--------------------------------------------------------------------------
    | Slab Label
    |--------------------------------------------------------------------------
    */

    $metaData[] = [
        'key'   => 'slab_label',
        'value' => trim(
            $_POST['slab_label'] ?? ''
        )
    ];


    /*
    |--------------------------------------------------------------------------
    | Slab Category
    |--------------------------------------------------------------------------
    */

    $metaData[] = [
        'key'   => 'slab_category',
        'value' => trim(
            $_POST['slab_category'] ?? ''
        )
    ];


    /*
    |--------------------------------------------------------------------------
    | Slab Stock Status (ACF)
    |--------------------------------------------------------------------------
    */

    $metaData[] = [
        'key'   => 'slab_stock_status',
        'value' => trim(
            $_POST['slab_stock_status'] ?? ''
        )
    ];


    /*
    |--------------------------------------------------------------------------
    | Promotional Banner (ACF)
    |--------------------------------------------------------------------------
    */

    $metaData[] = [
        'key'   => 'promotional_banner_text',
        'value' => trim(
            $_POST['promotional_banner_text'] ?? ''
        )
    ];


    /*
    |--------------------------------------------------------------------------
    | Hide From Public Gallery
    |--------------------------------------------------------------------------
    */

    $metaData[] = [
        'key'   => '_hide_from_gallery',
        'value' => isset(
            $_POST['_hide_from_gallery']
        )
            ? 'yes'
            : 'no'
    ];

    $metaData[] = [
        'key'   => '_dims_container_id',
        'value' => trim($_POST['container_id'] ?? '')
    ];


    /*
    |--------------------------------------------------------------------------
    | Custom Specifications
    |--------------------------------------------------------------------------
    */

    $specifications = [];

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
            | Ignore completely empty rows
            */

            if (
                $label === '' &&
                $value === ''
            ) {
                continue;
            }


            /*
            | Don't save a specification
            | without a label.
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
    | Save Specifications as Product Meta
    |--------------------------------------------------------------------------
    */

    $metaData[] = [
        'key'   => 'custom_specifications',
        'value' => json_encode(
            $specifications,
            JSON_UNESCAPED_UNICODE
        )
    ];


    /*
    |--------------------------------------------------------------------------
    | Attach Meta Data
    |--------------------------------------------------------------------------
    */

    $productData['meta_data'] = $metaData;


    // /*
    // |--------------------------------------------------------------------------
    // | Product Gallery Images
    // |--------------------------------------------------------------------------
    // */

    // $galleryImages = [];

    // if (!empty($_POST['gallery_images'])) {

    //     $decodedGallery = json_decode(
    //         $_POST['gallery_images'],
    //         true
    //     );

    //     if (is_array($decodedGallery)) {
    //         $galleryImages = $decodedGallery;
    //     }
    // }


    // /*
    // |--------------------------------------------------------------------------
    // | Main Image
    // |--------------------------------------------------------------------------
    // |
    // | getMainImage() returns the image PATH.
    // | We use that path to find the corresponding
    // | image ID from galleryData.
    // |
    // */

    // $mainImagePath = trim(
    //     $_POST['main_image'] ?? ''
    // );


    // $wooImages = [];


    // /*
    // |--------------------------------------------------------------------------
    // | Put main image FIRST
    // |--------------------------------------------------------------------------
    // */

    // if ($mainImagePath !== '') {

    //     foreach ($galleryImages as $image) {

    //         $imagePath = $image['path'] ?? '';

    //         $imageId = (int) (
    //             $image['id'] ?? 0
    //         );


    //         if (
    //             $imageId > 0 &&
    //             $imagePath === $mainImagePath
    //         ) {

    //             $wooImages[] = [
    //                 'id' => $imageId
    //             ];

    //             break;
    //         }
    //     }
    // }


    
    // |--------------------------------------------------------------------------
    // | Add remaining gallery images
    // |--------------------------------------------------------------------------
    

    // foreach ($galleryImages as $image) {

    //     $imageId = (int) (
    //         $image['id'] ?? 0
    //     );

    //     if ($imageId <= 0) {
    //         continue;
    //     }


    //     /*
    //      * Don't add the main image twice.
    //      */
    //     if (
    //         !empty($wooImages) &&
    //         $wooImages[0]['id'] === $imageId
    //     ) {
    //         continue;
    //     }


    //     $wooImages[] = [
    //         'id' => $imageId
    //     ];
    // }


    // /*
    // |--------------------------------------------------------------------------
    // | DEBUG
    // |--------------------------------------------------------------------------
    // */

    // error_log('===== ADD PRODUCT IMAGE DEBUG =====');

    // error_log(
    //     'POST gallery_images: ' .
    //     ($_POST['gallery_images'] ?? 'EMPTY')
    // );

    // error_log(
    //     'POST main_image: ' .
    //     ($_POST['main_image'] ?? 'EMPTY')
    // );

    // error_log(
    //     'Decoded gallery: ' .
    //     print_r($galleryImages, true)
    // );

    // error_log(
    //     'Woo images: ' .
    //     print_r($wooImages, true)
    // );

    // error_log('===================================');


    // /*
    // |--------------------------------------------------------------------------
    // | Attach Images to WooCommerce Product
    // |--------------------------------------------------------------------------
    // */

    // if (!empty($wooImages)) {

    //     $productData['images'] = $wooImages;

    // }


    /*
    |--------------------------------------------------------------------------
    | Gallery Images + Videos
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
    | Prepare WooCommerce images
    |--------------------------------------------------------------------------
    */

    $wooImages = [];
    $productVideos = [];
    $galleryMedia = [];

    foreach ($galleryImages as $index => $media) {

        $mediaId = (int) ($media['id'] ?? 0);

        if (!$mediaId) {
            continue;
        }

        $mediaType = $media['type'] ?? 'image';


        // IMAGE
        if ($mediaType === 'image') {

            $wooImages[] = [
                'id' => $mediaId,
                'position' => count($wooImages)
            ];

            $galleryMedia[] = [
                'type' => 'image',
                'id' => $mediaId,
                'path' => $media['path'] ?? '',
                'order' => $index
            ];
        }


        // VIDEO
        elseif ($mediaType === 'video') {

            $productVideos[] = $mediaId;

            $galleryMedia[] = [
                'type' => 'video',
                'id' => $mediaId,
                'path' => $media['path'] ?? '',
                'order' => $index
            ];
        }
    }


    // ONLY images go to WooCommerce images[]
    $productData['images'] = $wooImages;


    // Save videos separately
    $productData['meta_data'][] = [
        'key' => '_product_gallery_videos',
        'value' => json_encode($productVideos)
    ];


    // Save complete mixed gallery
    $productData['meta_data'][] = [
        'key' => '_product_gallery_media',
        'value' => json_encode($galleryMedia)
    ];




    /*
    |--------------------------------------------------------------------------
    | CREATE PRODUCT
    |--------------------------------------------------------------------------
    */

    $result = wc_api(
        'products',
        'POST',
        $productData
    );


    /*
    |--------------------------------------------------------------------------
    | Check API Response
    |--------------------------------------------------------------------------
    */

    if (
        !is_array($result) ||
        empty($result['id'])
    ) {

        echo '<h3>Unable to create product.</h3>';

        echo '<pre>';
        print_r($result);
        echo '</pre>';

        exit;
    }


    /*
    |--------------------------------------------------------------------------
    | New Product ID
    |--------------------------------------------------------------------------
    */

    $newProductId = (int) $result['id'];


    /*
    |--------------------------------------------------------------------------
    | Product Created Successfully
    |--------------------------------------------------------------------------
    */

    header(
        'Location: edit-product.php?id=' .
        $newProductId .
        '&created=1'
    );

    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php if (function_exists('admin_error_reporter_script')) admin_error_reporter_script(); ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Countertop - Dardini Designs Admin</title>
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
        }
    </style>
</head>
<body>
    <div class="admin-container">
        <div class="admin-header">
            <h1>Add New Countertop</h1>
            <a href="products.php">← Back to Dashboard</a>
        </div>

        <?php if ($message): ?>
            <div class="message <?php echo $messageType; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="form-container">
            <form method="POST" enctype="multipart/form-data">
                <div class="form-row">
                    <div class="form-group">
                        <label for="name">Product Name *</label>
                        <input
                            type="text"
                            id="name"
                            name="name"
                            required
                            value="<?php echo htmlspecialchars($_POST['name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                        >
                    </div>

                    <div class="form-group">
                        <label for="category">Category *</label>
                        <select id="category_id"  name="category_id">
                            <option value="">Select Category</option>

                            <?php foreach ($categories as $category): ?>

                                <option
                                    value="<?php echo (int) $category['id']; ?>"
                                    <?php echo (
                                        (string)($_POST['category_id'] ?? '') ===
                                        (string)$category['id']
                                    ) ? 'selected' : ''; ?>
                                >
                                    <?php echo htmlspecialchars(
                                        $category['name'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ); ?>
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="stock_quantity">Available Stock Quantity</label>
                    <input
                        type="number"
                        id="stock_quantity"
                        name="stock_quantity"
                        min="0"
                        step="1"
                        required
                        value="<?php echo htmlspecialchars($_POST['stock_quantity'] ?? '0', ENT_QUOTES, 'UTF-8'); ?>"
                    >
                    <small>WooCommerce stock management will be enabled when this product is created.</small>
                </div>

                <div class="form-group">
                    <label for="container_id">Container ID</label>
                    <input
                        type="text"
                        id="container_id"
                        name="container_id"
                        value="<?php echo htmlspecialchars($_POST['container_id'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                    >
                    <small>Saved privately in WooCommerce and synchronised with the DIMS Container field.</small>
                </div>

                <!-- Hidden slab slug for upload API -->
                <input type="hidden" id="slabSlug" name="slab_slug" value="">

                <!-- Image Upload Section -->
                <div class="section-title">Upload Images</div>
                <div class="image-upload-zone">
                    <div class="drop-text">
                        <strong>Drag images here</strong> or click to select
                    </div>
                    <div class="drop-hint">Supports JPG, PNG, WebP, MP4, MOV (Max 50MB)</div>
                    <input type="file" id="fileInput" name="files" multiple accept="image/*,video/*">
                </div>
                <div class="image-gallery" id="imageGallery"></div>
                <input type="hidden" id="mainImage" name="main_image">
                <input type="hidden" id="galleryImages" name="gallery_images" value="">
                <!-- <input type="hidden" id="uploadedImages" name="uploaded_images"> -->

                <div class="form-row">
                    <div class="form-group">
                        <label for="price">Price ($)</label>
                        <input
                            type="number"
                            id="price"
                            name="price"
                            step="0.01"
                            min="0"
                            value="<?php echo htmlspecialchars(
                                $_POST['price'] ?? '0',
                                ENT_QUOTES,
                                'UTF-8'
                            ); ?>"
                        >
                        <!-- Pricing Display Container (Admin Only) -->
                        <div class="pricing-display-container" id="pricingDisplay"></div>
                    </div>

                    <div class="form-group">
                        <label for="badge">Badge (e.g., "In Stock", "New Arrival")</label>
                        <input
                            type="text"
                            id="slab_label"
                            name="slab_label"
                            value="<?php echo htmlspecialchars($_POST['slab_label'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                        >
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="product_category_label">Product Category Label (e.g., "Natural Marble")</label>
                        <input
                            type="text"
                            id="slab_category"
                            name="slab_category"
                            value="<?php echo htmlspecialchars($_POST['slab_category'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                        >
                    </div>
                    <div class="form-group">

                        <label for="slab_stock_status">
                            Slab Stock Status
                        </label>

                        <select
                            id="slab_stock_status"
                            name="slab_stock_status"
                        >
                            <option value="">Select Status</option>

                            <option
                                value="Instock"
                                <?php echo (($_POST['slab_stock_status'] ?? '') === 'Instock') ? 'selected' : ''; ?>
                            >
                                Instock
                            </option>

                            <option
                                value="Incoming"
                                <?php echo (($_POST['slab_stock_status'] ?? '') === 'Incoming') ? 'selected' : ''; ?>
                            >
                                Incoming
                            </option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="promo_banner">Promotional Banner (e.g., "Save upto $600 from 2/1 to 4/30")</label>
                    <input
                        type="text"
                        id="promotional_banner_text"
                        name="promotional_banner_text"
                        value="<?php echo htmlspecialchars($_POST['promotional_banner_text'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="short_description">Short Description</label>
                    <textarea
                        id="short_description"
                        name="short_description"
                    ><?php echo htmlspecialchars($_POST['short_description'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                </div>

                <div class="form-group">
                    <label for="description">Full Description</label>
                    <textarea
                        id="description"
                        name="description"
                    ><?php echo htmlspecialchars($_POST['description'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                </div>


                <div class="form-group">
                    <div class="checkbox-group">
                        <input
                            type="checkbox"
                            id="stock_status"
                            name="stock_status"
                            value="1"
                            <?php echo isset($_POST['stock_status']) ? 'checked' : ''; ?>
                        >
                        <label for="stock_status" style="margin: 0;">
                            In Stock
                        </label>
                    </div>
                </div>

                <div class="form-group">
                    <div class="checkbox-group">
                        <input
                            type="checkbox"
                            id="_hide_from_gallery"
                            name="_hide_from_gallery"
                            value="yes"
                            <?php echo isset($_POST['_hide_from_gallery']) ? 'checked' : ''; ?>
                        >

                        <label for="_hide_from_gallery">
                            Hide from public gallery
                        </label>
                    </div>
                </div>

                <div class="section-title">Specifications</div>
                <div class="form-group">
                    <div class="checkbox-group">
                        <input
                            type="checkbox"
                            id="use_default_slab_specs"
                            name="use_default_slab_specs"
                            value="1"
                            <?php echo $useDefaultSlabSpecifications ? 'checked' : ''; ?>
                        >
                        <label for="use_default_slab_specs" style="margin: 0;">
                            Add default slab specifications
                        </label>
                    </div>
                    <small>Adds the standard slab specification labels with blank values.</small>
                </div>
                <div
                    class="specs-container"
                    id="specificationsContainer"
                >

                <?php
                    if (
                        is_array($specLabels) &&
                        is_array($specValues) &&
                        count($specLabels) > 0
                    ):
                    ?>

                    <?php foreach ($specLabels as $index => $label): ?>

                        <div class="spec-row"<?php echo in_array(strtolower(trim((string) $label)), $normalizedDefaultSlabSpecificationLabels, true) ? ' data-default-spec="1"' : ''; ?>>

                            <input
                                type="text"
                                name="spec_labels[]"
                                placeholder="Label"
                                class="form-control"
                                value="<?php echo htmlspecialchars(
                                    $label,
                                    ENT_QUOTES,
                                    'UTF-8'
                                ); ?>"
                            >

                            <input
                                type="text"
                                name="spec_values[]"
                                placeholder="Value"
                                class="form-control"
                                value="<?php echo htmlspecialchars(
                                    $specValues[$index] ?? '',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ); ?>"
                            >

                            <button
                                type="button"
                                class="remove-spec-btn"
                            >
                                Remove
                            </button>

                        </div>

                    <?php endforeach; ?>

                <?php else: ?>

                    <div class="spec-row">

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

                    </div>

                <?php endif; ?>

                </div>

                <button
                    type="button"
                    id="addSpecificationBtn"
                    class="add-specification-btn btn-secondary"
                >
                    + Add Specification
                </button>


                <div class="button-group">

                    <button type="submit" class="btn btn-submit">Create Countertop</button>
                    <a href="products.php" class="btn btn-cancel">Cancel</a>
                </div>
            </form>
        </div>
    </div>

    <script src="/admin/js/image-uploader.js?v=<?php echo time(); ?>"></script>
    <script src="/admin/js/pricing-calculator.js?v=<?php echo time(); ?>"></script>
    <script>
        // Initialize image uploader and pricing calculator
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




            //console.log('===== PRICING INITIALIZATION =====');

            const rolePricingFromPHP =
                <?php echo json_encode(
                    $role_prices,
                    JSON_UNESCAPED_SLASHES
                ); ?>;




            // -----------------------------------------
            // Initialize Pricing Calculator
            // -----------------------------------------

            pricingCalculator = new PricingCalculator({

                priceInputSelector: '#price',

                displayContainerId: 'pricingDisplay',

                pricingData: rolePricingFromPHP

            });




            // -----------------------------------------
            // Debug price input
            // -----------------------------------------

            const priceInput =
                document.querySelector('#price');


            if (priceInput) {

                priceInput.addEventListener('input', function () {

                    console.log(
                        'Price changed:',
                        this.value
                    );

                    console.log(
                        'Calculator pricing data:',
                        pricingCalculator.pricingData
                    );

                });

            }

            document.querySelector('form').addEventListener('submit', function(e) {

                const galleryData = imageUploader.getGalleryData();
                const mainImage = imageUploader.getMainImage();


                galleryData.forEach(function(image, index) {

                    console.log(
                        'Image ' + index,
                        {
                            id: image.id,
                            path: image.path,
                            order: image.order
                        }
                    );

                });


                /*
                |--------------------------------------------------------------------------
                | Check IDs
                |--------------------------------------------------------------------------
                */

                const invalidImages = galleryData.filter(function(image) {

                    return !image.id || parseInt(image.id, 10) <= 0;

                });



                /*
                |--------------------------------------------------------------------------
                | Put data into hidden fields
                |--------------------------------------------------------------------------
                */

                document.getElementById('galleryImages').value =
                    JSON.stringify(galleryData);

                document.getElementById('mainImage').value =
                    mainImage || '';             

            });
        });


        // =====================================================
        // Generate slab slug from product name
        // =====================================================

        function updateSlabSlug(name) {

            const slabSlugInput =
                document.getElementById('slabSlug');

            if (!slabSlugInput) {
                return;
            }

            if (!name || !name.trim()) {

                slabSlugInput.value = '';

                return;
            }

            const slug = name
                .toLowerCase()
                .trim()
                .replace(/[^a-z0-9]+/g, '-')
                .replace(/^-+|-+$/g, '');

            slabSlugInput.value = slug;

            
        }

        document.addEventListener(
            'DOMContentLoaded',
            function () {

                const nameInput =
                    document.getElementById('name');

                const slabSlugInput =
                    document.getElementById('slabSlug');


                if (!nameInput || !slabSlugInput) {
                    return;
                }


                /*
                 * Generate slug immediately if
                 * product name already has a value.
                 */
                if (nameInput.value.trim()) {

                    updateSlabSlug(
                        nameInput.value
                    );
                }


                /*
                 * Update slug while typing.
                 */
                nameInput.addEventListener(
                    'input',
                    function () {

                        updateSlabSlug(
                            this.value
                        );

                    }
                );


                // =====================================================
                // SPECIFICATIONS
                // =====================================================

                const addSpecificationBtn =
                    document.getElementById('addSpecificationBtn');

                const specificationsContainer =
                    document.getElementById('specificationsContainer');

                const defaultSpecificationsToggle =
                    document.getElementById('use_default_slab_specs');

                const defaultSlabSpecificationLabels =
                    <?php echo json_encode($defaultSlabSpecificationLabels, JSON_UNESCAPED_UNICODE); ?>;


                if (addSpecificationBtn && specificationsContainer) {

                    const addSpecificationRow = function(label = '', value = '', isDefault = false) {

                        const specRow =
                            document.createElement('div');

                        specRow.className = 'spec-row';
                        if (isDefault) {
                            specRow.dataset.defaultSpec = '1';
                        }

                        specRow.innerHTML = `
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

                        specRow.querySelector('input[name="spec_labels[]"]').value = label;
                        specRow.querySelector('input[name="spec_values[]"]').value = value;
                        specificationsContainer.appendChild(specRow);
                    };

                    addSpecificationBtn.addEventListener('click', function() {

                        addSpecificationRow();

                    });

                    if (defaultSpecificationsToggle) {

                        defaultSpecificationsToggle.addEventListener('change', function() {

                            const rows = [...specificationsContainer.querySelectorAll('.spec-row')];

                            if (this.checked) {

                                rows.forEach(row => {
                                    const label = row.querySelector('input[name="spec_labels[]"]')?.value.trim() || '';
                                    const value = row.querySelector('input[name="spec_values[]"]')?.value.trim() || '';
                                    if (label === '' && value === '') row.remove();
                                });

                                const existingLabels = new Set(
                                    [...specificationsContainer.querySelectorAll('input[name="spec_labels[]"]')]
                                        .map(input => input.value.trim().toLowerCase())
                                        .filter(Boolean)
                                );

                                defaultSlabSpecificationLabels.forEach(label => {
                                    if (existingLabels.has(label.toLowerCase())) return;
                                    addSpecificationRow(label, '', true);
                                });

                                return;
                            }

                            specificationsContainer.querySelectorAll('.spec-row[data-default-spec="1"]').forEach(row => {
                                const value = row.querySelector('input[name="spec_values[]"]')?.value.trim() || '';
                                if (value === '') {
                                    row.remove();
                                } else {
                                    delete row.dataset.defaultSpec;
                                }
                            });

                            if (!specificationsContainer.querySelector('.spec-row')) {
                                addSpecificationRow();
                            }
                        });
                    }


                    /*
                     * Remove specification rows
                     */
                    specificationsContainer.addEventListener(
                        'click',
                        function(e) {

                            if (
                                e.target.classList.contains(
                                    'remove-spec-btn'
                                )
                            ) {

                                const row =
                                    e.target.closest('.spec-row');

                                if (row) {
                                    row.remove();
                                }

                            }

                        }
                    );

                }                

            }
        );


    </script>
</body>
</html>
