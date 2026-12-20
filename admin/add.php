<?php
require_once 'auth.php';
require_once 'db.php';

// Check if user is logged in
requireLogin();

$db = new CountertopsDB();
$message = '';
$messageType = '';

// Get categories from database
$categories = $db->getCategoryNames();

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

        $id = $db->createCountertop($data);

        // Handle uploaded images (from new upload system)
        if (!empty($_POST['uploaded_images'])) {
            $uploadedImages = json_decode($_POST['uploaded_images'], true);
            $order = 0;
            foreach ($uploadedImages as $imagePath) {
                if (!empty($imagePath)) {
                    $db->addImage($id, $imagePath, '', $order++);
                }
            }
        } else if (!empty($_POST['additional_images'])) {
            // Fallback to old additional_images textarea for backwards compatibility
            $images = array_filter(array_map('trim', explode("\n", $_POST['additional_images'])));
            $order = 0;
            foreach ($images as $image) {
                $db->addImage($id, $image, '', $order++);
            }
        }

        // Handle specifications
        if (!empty($_POST['spec_labels'])) {
            $labels = $_POST['spec_labels'];
            $values = $_POST['spec_values'];
            $order = 0;

            foreach ($labels as $index => $label) {
                if (!empty($label) && !empty($values[$index])) {
                    $db->addSpecification($id, $label, $values[$index], $order++);
                }
            }
        }

        $message = 'Countertop created successfully!';
        $messageType = 'success';
        $_POST = []; // Clear form
    } catch (Exception $e) {
        if (function_exists('admin_report_exception')) admin_report_exception($e);
        $message = 'Error: ' . $e->getMessage();
        $messageType = 'error';
    }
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
            <a href="index.php">← Back to Dashboard</a>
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
                        <input type="text" id="name" name="name" required
                               value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>">
                    </div>

                    <div class="form-group">
                        <label for="category">Category *</label>
                        <select id="category" name="category" required>
                            <option value="">Select a category</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo $cat; ?>"
                                    <?php echo ($_POST['category'] ?? '') === $cat ? 'selected' : ''; ?>>
                                    <?php echo $cat; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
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
                <input type="hidden" id="uploadedImages" name="uploaded_images">

                <div class="form-row">
                    <div class="form-group">
                        <label for="price">Price ($)</label>
                        <input type="number" id="price" name="price" step="0.01"
                               value="<?php echo htmlspecialchars($_POST['price'] ?? ''); ?>">
                        <!-- Pricing Display Container (Admin Only) -->
                        <div class="pricing-display-container" id="pricingDisplay"></div>
                    </div>

                    <div class="form-group">
                        <label for="badge">Badge (e.g., "In Stock", "New Arrival")</label>
                        <input type="text" id="badge" name="badge"
                               value="<?php echo htmlspecialchars($_POST['badge'] ?? ''); ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label for="product_category_label">Product Category Label (e.g., "Natural Marble")</label>
                    <input type="text" id="product_category_label" name="product_category_label"
                           value="<?php echo htmlspecialchars($_POST['product_category_label'] ?? ''); ?>">
                </div>

                <div class="form-group">
                    <label for="promo_banner">Promotional Banner (e.g., "Save upto $600 from 2/1 to 4/30")</label>
                    <input type="text" id="promo_banner" name="promo_banner"
                           value="<?php echo htmlspecialchars($_POST['promo_banner'] ?? ''); ?>"
                           placeholder="Leave empty to hide banner">
                </div>

                <div class="form-group">
                    <label for="short_description">Short Description</label>
                    <textarea id="short_description" name="short_description"><?php echo htmlspecialchars($_POST['short_description'] ?? ''); ?></textarea>
                </div>

                <div class="form-group">
                    <label for="description">Full Description</label>
                    <textarea id="description" name="description"><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
                </div>


                <div class="form-group">
                    <div class="checkbox-group">
                        <input type="checkbox" id="in_stock" name="in_stock" value="1"
                               <?php echo (($_POST['in_stock'] ?? 1) ? 'checked' : ''); ?>>
                        <label for="in_stock" style="margin: 0;">In Stock</label>
                    </div>
                </div>

                <div class="form-group">
                    <div class="checkbox-group">
                        <input type="checkbox" id="is_hidden" name="is_hidden" value="1"
                               <?php echo (($_POST['is_hidden'] ?? 0) ? 'checked' : ''); ?>>
                        <label for="is_hidden" style="margin: 0;">Hide from public gallery</label>
                    </div>
                </div>

                <div class="section-title">Specifications</div>
                <div class="specs-container" id="specificationsContainer">
                    <div class="spec-row">
                        <input type="text" name="spec_labels[]" placeholder="Label (e.g., Material)" class="form-control" value="Material">
                        <input type="text" name="spec_values[]" placeholder="Value (e.g., Natural Marble)" class="form-control">
                        <button type="button" onclick="this.parentElement.remove()">Remove</button>
                    </div>
                    <div class="spec-row">
                        <input type="text" name="spec_labels[]" placeholder="Label (e.g., Material)" class="form-control" value="Finish">
                        <input type="text" name="spec_values[]" placeholder="Value (e.g., Natural Marble)" class="form-control">
                        <button type="button" onclick="this.parentElement.remove()">Remove</button>
                    </div>
                    <div class="spec-row">
                        <input type="text" name="spec_labels[]" placeholder="Label (e.g., Material)" class="form-control" value="Thickness">
                        <input type="text" name="spec_values[]" placeholder="Value (e.g., Natural Marble)" class="form-control">
                        <button type="button" onclick="this.parentElement.remove()">Remove</button>
                    </div>
                    <div class="spec-row">
                        <input type="text" name="spec_labels[]" placeholder="Label (e.g., Material)" class="form-control" value="Durability">
                        <input type="text" name="spec_values[]" placeholder="Value (e.g., Natural Marble)" class="form-control">
                        <button type="button" onclick="this.parentElement.remove()">Remove</button>
                    </div>
                    <div class="spec-row">
                        <input type="text" name="spec_labels[]" placeholder="Label (e.g., Material)" class="form-control" value="Maintenance">
                        <input type="text" name="spec_values[]" placeholder="Value (e.g., Natural Marble)" class="form-control">
                        <button type="button" onclick="this.parentElement.remove()">Remove</button>
                    </div>
                </div>
                <button type="button" class="btn-secondary" onclick="addSpecification()">+ Add Specification</button>

                <div class="button-group">
                    <button type="submit" class="btn btn-submit">Create Countertop</button>
                    <a href="index.php" class="btn btn-cancel">Cancel</a>
                </div>
            </form>
        </div>
    </div>

    <script src="/scripts/image-uploader.js"></script>
    <script src="/scripts/pricing-calculator.js"></script>
    <script>
        // Initialize image uploader and pricing calculator
        let imageUploader;
        let pricingCalculator;

        // Generate slug from product name
        function updateSlabSlug(name) {
            if (!name) return;
            const slug = name
                .toLowerCase()
                .trim()
                .replace(/[^a-z0-9]+/g, '-')
                .replace(/^-+|-+$/g, '');
            document.getElementById('slabSlug').value = slug;
            console.log('Slug updated to:', slug);
        }

        function addSpecification() {
            const container = document.getElementById('specificationsContainer');
            const specRow = document.createElement('div');
            specRow.className = 'spec-row';
            specRow.innerHTML = `
                <input type="text" name="spec_labels[]" placeholder="Label (e.g., Material)" class="form-control">
                <input type="text" name="spec_values[]" placeholder="Value (e.g., Natural Marble)" class="form-control">
                <button type="button" onclick="this.parentElement.remove()">Remove</button>
            `;
            container.appendChild(specRow);
        }

        document.addEventListener('DOMContentLoaded', function() {
            const nameInput = document.getElementById('name');

            // Initialize slug on page load if name is already filled
            if (nameInput.value) {
                updateSlabSlug(nameInput.value);
            }

            // Also trigger on input (not just onchange)
            nameInput.addEventListener('input', function() {
                updateSlabSlug(this.value);
            });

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

            // Update form submission
            document.querySelector('form').addEventListener('submit', function(e) {
                // Ensure slug is set before upload
                const nameInput = document.getElementById('name');
                if (nameInput.value && !document.getElementById('slabSlug').value) {
                    updateSlabSlug(nameInput.value);
                }

                // Update hidden field with uploaded images
                const uploadedImages = imageUploader.getUploadedImages();
                document.getElementById('uploadedImages').value = JSON.stringify(uploadedImages);

                // Validate main image is set
                const mainImage = imageUploader.getMainImage();
                if (!mainImage) {
                    alert('Please upload at least one image');
                    e.preventDefault();
                    return false;
                }
            });
        });
    </script>
</body>
</html>
