<?php
require_once 'auth.php';
require_once 'db.php';

// Check if user is logged in
requireLogin();

$db = new CountertopsDB();
$message = '';
$messageType = '';

// Handle delete action via AJAX
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    header('Content-Type: application/json');
    try {
        $db->deleteCountertop($_GET['id']);
        echo json_encode(['success' => true, 'message' => 'Countertop deleted successfully']);
    } catch (Exception $e) {
        if (function_exists('admin_report_exception')) admin_report_exception($e);
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

if (!isset($_GET['id'])) {
    header('Location: index.php');
    exit;
}

$product = $db->getCountertopById($_GET['id']);
if (!$product) {
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $data = [
            'name' => $_POST['name'] ?? '',
            'category' => $_POST['category'] ?? '',
            'price' => $_POST['price'] ?? null,
            'description' => $_POST['description'] ?? '',
            'short_description' => $_POST['short_description'] ?? '',
            'main_image' => $_POST['main_image'] ?? '',
            'product_category_label' => $_POST['product_category_label'] ?? '',
            'badge' => $_POST['badge'] ?? '',
            'promo_banner' => $_POST['promo_banner'] ?? '',
            'in_stock' => isset($_POST['in_stock']) ? 1 : 0,
            'is_hidden' => isset($_POST['is_hidden']) ? 1 : 0
        ];

        if (empty($data['name'])) {
            throw new InvalidArgumentException('Product name is required');
        }
        if (empty($data['main_image'])) {
            throw new InvalidArgumentException('Main image path is required');
        }

        $db->updateCountertop($_GET['id'], $data);

        // Update specifications
        if (!empty($_POST['spec_labels'])) {
            // Delete existing specs
            $specs = $db->getSpecifications($_GET['id']);
            foreach ($specs as $spec) {
                $db->deleteSpecification($spec['id']);
            }

            // Add new specs
            $labels = $_POST['spec_labels'];
            $values = $_POST['spec_values'];
            $order = 0;

            foreach ($labels as $index => $label) {
                if (!empty($label) && !empty($values[$index])) {
                    $db->addSpecification($_GET['id'], $label, $values[$index], $order++);
                }
            }
        }

        // Process newly uploaded images
        if (!empty($_POST['uploaded_images'])) {
            $uploadedImages = json_decode($_POST['uploaded_images'], true);
            if (is_array($uploadedImages) && !empty($uploadedImages)) {
                // Get existing images to calculate proper display order
                $existingImages = $db->getImages($_GET['id']);
                $existingPaths = array_column($existingImages, 'image_path');
                $order = count($existingImages);

                foreach ($uploadedImages as $imagePath) {
                    if (!empty($imagePath)) {
                        // Remove leading slash for consistency
                        $imagePath = ltrim($imagePath, '/');

                        // Check if already exists (with or without leading slash)
                        if (in_array($imagePath, $existingPaths) || in_array('/' . $imagePath, $existingPaths)) {
                            continue;
                        }

                        $db->addImage($_GET['id'], $imagePath, '', $order++);
                    }
                }
            }
        }

        $message = 'Countertop updated successfully!';
        $messageType = 'success';
        $product = $db->getCountertopById($_GET['id']);
    } catch (Exception $e) {
        if (function_exists('admin_report_exception')) admin_report_exception($e);
        $message = 'Error: ' . $e->getMessage();
        $messageType = 'error';
    }
}

$images = $db->getImages($_GET['id']);
$specifications = $db->getSpecifications($_GET['id']);
$categories = $db->getCategoryNames();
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
            display: flex;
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
            <a href="index.php">← Back to Dashboard</a>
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
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo $cat; ?>"
                                    <?php echo $product['category'] === $cat ? 'selected' : ''; ?>>
                                    <?php echo $cat; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="price">Price ($)</label>
                        <input type="number" id="price" name="price" step="0.01"
                               value="<?php echo htmlspecialchars($product['price'] ?? ''); ?>">
                        <!-- Pricing Display Container (Admin Only) -->
                        <div class="pricing-display-container" id="pricingDisplay"></div>
                    </div>

                    <div class="form-group">
                        <label for="badge">Badge (e.g., "In Stock", "New Arrival")</label>
                        <input type="text" id="badge" name="badge"
                               value="<?php echo htmlspecialchars($product['badge']); ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label for="product_category_label">Product Category Label (e.g., "Natural Marble")</label>
                    <input type="text" id="product_category_label" name="product_category_label"
                           value="<?php echo htmlspecialchars($product['product_category_label']); ?>">
                </div>

                <div class="form-group">
                    <label for="promo_banner">Promotional Banner (e.g., "Save upto $600 from 2/1 to 4/30")</label>
                    <input type="text" id="promo_banner" name="promo_banner"
                           value="<?php echo htmlspecialchars($product['promo_banner'] ?? ''); ?>"
                           placeholder="Leave empty to hide banner">
                </div>

                <div class="form-group">
                    <label for="short_description">Short Description</label>
                    <textarea id="short_description" name="short_description"><?php echo htmlspecialchars($product['short_description']); ?></textarea>
                </div>

                <div class="form-group">
                    <label for="description">Full Description</label>
                    <textarea id="description" name="description"><?php echo htmlspecialchars($product['description']); ?></textarea>
                </div>

                <div class="form-group">
                    <div class="checkbox-group">
                        <input type="checkbox" id="in_stock" name="in_stock" value="1"
                               <?php echo $product['in_stock'] ? 'checked' : ''; ?>>
                        <label for="in_stock" style="margin: 0;">In Stock</label>
                    </div>
                </div>

                <div class="form-group">
                    <div class="checkbox-group">
                        <input type="checkbox" id="is_hidden" name="is_hidden" value="1"
                               <?php echo ($product['is_hidden'] ?? 0) ? 'checked' : ''; ?>>
                        <label for="is_hidden" style="margin: 0;">Hide from public gallery</label>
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
                <input type="hidden" id="mainImage" name="main_image" value="<?php echo htmlspecialchars($product['main_image']); ?>">
                <input type="hidden" id="uploadedImages" name="uploaded_images">

                <div class="section-title">Specifications</div>
                <div class="specs-container" id="specificationsContainer">
                    <?php if (!empty($specifications)): ?>
                        <?php foreach ($specifications as $spec): ?>
                            <div class="spec-row">
                                <input type="text" name="spec_labels[]" placeholder="Label"
                                       value="<?php echo htmlspecialchars($spec['spec_label']); ?>" class="form-control">
                                <input type="text" name="spec_values[]" placeholder="Value"
                                       value="<?php echo htmlspecialchars($spec['spec_value']); ?>" class="form-control">
                                <button type="button" onclick="this.parentElement.remove()">Remove</button>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="spec-row">
                            <input type="text" name="spec_labels[]" placeholder="Label" class="form-control">
                            <input type="text" name="spec_values[]" placeholder="Value" class="form-control">
                            <button type="button" onclick="this.parentElement.remove()">Remove</button>
                        </div>
                    <?php endif; ?>
                </div>
                <button type="button" class="btn-secondary" onclick="addSpecification()">+ Add Specification</button>

                <div class="button-group">
                    <button type="submit" class="btn btn-submit">Update Countertop</button>
                    <a href="index.php" class="btn btn-cancel">Cancel</a>
                </div>
            </form>
        </div>
    </div>

    <script src="/scripts/image-uploader.js"></script>
    <script src="/scripts/pricing-calculator.js"></script>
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
                displayContainerId: 'pricingDisplay'
            });

            // Load existing images
            const existingImages = <?php echo json_encode(array_map(function($img) {
                return ['id' => $img['id'], 'path' => $img['image_path'], 'thumb_path' => $img['image_path']];
            }, $images)); ?>;

            if (existingImages.length > 0) {
                imageUploader.loadExistingImages(existingImages);
            }

            // Update form submission
            document.querySelector('form').addEventListener('submit', function(e) {
                // Update hidden field with newly uploaded images
                const uploadedImages = imageUploader.getUploadedImages().filter(path =>
                    !existingImages.some(existing => existing.path === path)
                );

                if (uploadedImages.length > 0) {
                    document.getElementById('uploadedImages').value = JSON.stringify(uploadedImages);
                }

                // Validate main image is set
                const mainImage = imageUploader.getMainImage();
                if (!mainImage) {
                    alert('Please set a main image');
                    e.preventDefault();
                    return false;
                }
            });
        });

        function addSpecification() {
            const container = document.getElementById('specificationsContainer');
            const specRow = document.createElement('div');
            specRow.className = 'spec-row';
            specRow.innerHTML = `
                <input type="text" name="spec_labels[]" placeholder="Label" class="form-control">
                <input type="text" name="spec_values[]" placeholder="Value" class="form-control">
                <button type="button" onclick="this.parentElement.remove()">Remove</button>
            `;
            container.appendChild(specRow);
        }
    </script>
</body>
</html>
