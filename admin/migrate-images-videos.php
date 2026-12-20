<?php
require_once 'auth.php';
require_once 'db.php';

// Check if user is logged in
requireLogin();

$db = new CountertopsDB();
$message = '';
$messageType = '';

// Product data with all images and videos from HTML
$productsMediaData = [
    'Calcatta Viola' => [
        'assets/marbles/Calcatta_ViolaMARBLE/Calcatta_Viola_MARBLE_(3).jpeg',
        'assets/marbles/Calcatta_ViolaMARBLE/Calcatta_Viola_MARBLE_(2).jpg'
    ],
    'Blanco Crema' => [
        'assets/slabs/Blancocrema5.jpg',
        'assets/slabs/Blancocrema2.jpg',
        'assets/slabs/Blancocrema3.jpg',
        'assets/slabs/Blancocrema4.jpg',
        'assets/slabs/Blancocrema1.jpg',
        'assets/blancocrema.mp4'
    ],
    'Galaxy Black' => [
        'assets/ddwithoutText/main2.jpg',
        'assets/shop/counterTopsAll.jpeg',
        'assets/shop/calcattaViola.jpeg',
        'assets/shop/blancaCrema.jpeg'
    ],
    'Bianco Superiore' => [
        'assets/marbles/BIANCO_SUPERIORE_Quartzite/bianco_1.jpg',
        'assets/marbles/BIANCO_SUPERIORE_Quartzite/bianco_2.jpg',
        'assets/marbles/BIANCO_SUPERIORE_Quartzite/bianco_3.jpg'
    ],
    'Green Canyon' => [
        'assets/marbles/Blue_velvetQuartzite/Blue_velvet_Quartzite.jpg',
        'assets/marbles/Blue_velvetQuartzite/Blue_velvet_Quartzite_(2).jpg'
    ],
    'Dolce Vita' => [
        'assets/marbles/DOLCE_VITADOLOMITEMarble/DOLCE_VITA_DOLOMITE_Marble.jpg',
        'assets/marbles/DOLCE_VITADOLOMITEMarble/DOLCE_VITA_DOLOMITE_Marble_(2).jpg'
    ],
    'Botanic Green' => [
        'assets/marbles/ItalianGreenQuartzite/Italian_Green_Quartzite_(3).jpg',
        'assets/marbles/ItalianGreenQuartzite/Italian_Green_Quartzite_(2).jpg'
    ],
    'Cristalita Blue' => [
        'assets/marbles/cristalita_blue_marble/2.jpg',
        'assets/marbles/cristalita_blue_marble/1.jpg'
    ],
    'Perla Santana' => [
        'assets/marbles/tAJ_Mahal__Quartzite/tAJ_Mahal__Quartzite.jpg',
        'assets/marbles/tAJ_Mahal__Quartzite/tAJ_Mahal__Quartzite_(2).jpg'
    ],
    'Calacatta White' => [
        'assets/marbles/Calacatta_white_Marble/Calacatta_white_Marble.jpg',
        'assets/marbles/Calacatta_white_Marble/Calacatta_white_Marble_(2).jpg'
    ],
    'Blue Moon' => [
        'assets/marbles/Blue_Moon_Quartzite/Blue_Moon_Quartzite.jpg',
        'assets/marbles/Blue_Moon_Quartzite/Blue_Moon_Quartzite_(2).jpg'
    ],
    'Blue Onyx' => [
        'assets/marbles/Blue_Onyx_Translucent_Marble/Blue_Onyx_Translucent_Marble.jpg',
        'assets/marbles/Blue_Onyx_Translucent_Marble/Blue_Onyx_Translucent_Marble_(2).jpg'
    ],
    'Kalahari' => [
        'assets/marbles/Kalahari_Quartzite/Kalahari_Quartzite.jpg',
        'assets/marbles/Kalahari_Quartzite/Kalahari_Quartzite_(2).jpg'
    ],
    'Magblanc' => [
        'assets/marbles/Magblanc_Quartzite/Magblanc_Quartzite.jpg',
        'assets/marbles/Magblanc_Quartzite/Magblanc_Quartzite_(2).jpg'
    ],
];

// Handle migration
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['migrate_media'])) {
    try {
        $migratedCount = 0;
        $skippedCount = 0;
        $addedMediaCount = 0;
        $copiedFilesCount = 0;

        foreach ($productsMediaData as $productName => $mediaPaths) {
            // Find product by name
            $product = $db->getCountertopByName($productName);

            if (!$product) {
                $skippedCount++;
                continue;
            }

            // Create destination folder for this product's images
            $slug = $product['slug'];
            $destDir = __DIR__ . '/../assets/slabs/' . $slug;
            if (!is_dir($destDir)) {
                if (!mkdir($destDir, 0755, true)) {
                    throw new Exception("Failed to create directory: $destDir");
                }
            }

            // Get existing images for this product
            $existingImages = $db->getImages($product['id']);
            $existingPaths = array_column($existingImages, 'image_path');

            // Process each media file
            $order = count($existingImages);
            foreach ($mediaPaths as $mediaPath) {
                // Skip already existing media files
                if (in_array($mediaPath, $existingPaths)) {
                    continue;
                }

                // Check if source file exists
                $sourceFile = __DIR__ . '/../' . $mediaPath;
                if (!file_exists($sourceFile)) {
                    (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Source file not found: $sourceFile");
                    continue;
                }

                // Get filename from source path
                $filename = basename($mediaPath);
                $destFile = $destDir . '/' . $filename;

                // Handle filename conflicts
                $counter = 1;
                $originalFilename = $filename;
                while (file_exists($destFile)) {
                    $ext = pathinfo($originalFilename, PATHINFO_EXTENSION);
                    $nameOnly = pathinfo($originalFilename, PATHINFO_FILENAME);
                    $filename = $nameOnly . '-' . $counter . '.' . $ext;
                    $destFile = $destDir . '/' . $filename;
                    $counter++;
                }

                // Copy file to new location
                if (copy($sourceFile, $destFile)) {
                    chmod($destFile, 0644);

                    // Save new path to database
                    $newPath = 'assets/slabs/' . $slug . '/' . $filename;
                    $db->addImage($product['id'], $newPath, '', $order++);

                    $addedMediaCount++;
                    $copiedFilesCount++;
                } else {
                    (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Failed to copy file: $sourceFile to $destFile");
                }
            }

            $migratedCount++;
        }

        $message = "Migration complete! Copied $copiedFilesCount files to assets/slabs/ and added $addedMediaCount media files to $migratedCount products. Skipped $skippedCount products.";
        $messageType = 'success';
    } catch (Exception $e) {
        if (function_exists('admin_report_exception')) admin_report_exception($e);
        $message = 'Error: ' . $e->getMessage();
        $messageType = 'error';
    }
}

// Get current statistics
$countertops = $db->getAllCountertops();
$productsWithoutExtraMedia = 0;
$productsWithExtraMedia = 0;
$totalMediaFiles = 0;

foreach ($countertops as $product) {
    $images = $db->getImages($product['id']);
    if (count($images) === 0) {
        $productsWithoutExtraMedia++;
    } else {
        $productsWithExtraMedia++;
        $totalMediaFiles += count($images);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php if (function_exists('admin_error_reporter_script')) admin_error_reporter_script(); ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Migrate Images & Videos - Dardini Designs Admin</title>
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
            max-width: 1000px;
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

        .info-box {
            background: white;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }

        .info-box h2 {
            color: #b3a08e;
            margin-bottom: 15px;
            font-size: 1.5rem;
        }

        .stats {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            gap: 15px;
            margin-bottom: 20px;
        }

        .stat-item {
            padding: 15px;
            background: #f9f9f9;
            border-radius: 5px;
            border-left: 4px solid #b3a08e;
        }

        .stat-label {
            color: #666;
            font-size: 0.9rem;
            margin-bottom: 5px;
        }

        .stat-value {
            font-size: 1.8rem;
            color: #b3a08e;
            font-weight: 600;
        }

        .media-list {
            background: #f9f9f9;
            padding: 20px;
            border-radius: 5px;
            margin-bottom: 20px;
            max-height: 400px;
            overflow-y: auto;
        }

        .media-list h3 {
            color: #333;
            margin-bottom: 15px;
            font-size: 1.1rem;
        }

        .product-media {
            margin-bottom: 20px;
            padding-bottom: 20px;
            border-bottom: 1px solid #ddd;
        }

        .product-media:last-child {
            border-bottom: none;
        }

        .product-name {
            color: #b3a08e;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .media-item {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 6px;
            font-size: 0.9rem;
            color: #666;
        }

        .media-icon {
            display: inline-flex;
            width: 20px;
            height: 20px;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            font-size: 0.7rem;
            color: white;
            font-weight: bold;
        }

        .media-icon.image {
            background: #007bff;
        }

        .media-icon.video {
            background: #dc3545;
        }

        .btn-container {
            display: flex;
            gap: 15px;
        }

        .btn {
            padding: 12px 30px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 1rem;
            font-weight: 600;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
            text-align: center;
        }

        .btn-primary {
            background: #28a745;
            color: white;
        }

        .btn-primary:hover {
            background: #218838;
        }

        .btn-secondary {
            background: #b3a08e;
            color: white;
        }

        .btn-secondary:hover {
            background: #a58877;
        }

        .warning-box {
            background: #fff3cd;
            border: 1px solid #ffc107;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            color: #856404;
        }
    </style>
</head>
<body>
    <div class="admin-container">
        <div class="admin-header">
            <h1>Migrate Images & Videos</h1>
            <a href="index.php">← Back to Dashboard</a>
        </div>

        <?php if ($message): ?>
            <div class="message <?php echo $messageType; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="info-box">
            <h2>Add Multiple Images & Videos to Products</h2>

            <div class="stats">
                <div class="stat-item">
                    <div class="stat-label">Total Products</div>
                    <div class="stat-value"><?php echo count($countertops); ?></div>
                </div>
                <div class="stat-item">
                    <div class="stat-label">With Extra Media</div>
                    <div class="stat-value"><?php echo $productsWithExtraMedia; ?></div>
                </div>
                <div class="stat-item">
                    <div class="stat-label">Total Media Files</div>
                    <div class="stat-value"><?php echo $totalMediaFiles; ?></div>
                </div>
            </div>

            <div class="warning-box">
                <strong>Note:</strong> This migration will add additional images and videos from the HTML file to products that don't have them yet. The main image will not be duplicated.
            </div>

            <div class="media-list">
                <h3>Media Files to be Added (by Product):</h3>
                <?php foreach ($productsMediaData as $productName => $mediaPaths): ?>
                    <div class="product-media">
                        <div class="product-name"><?php echo htmlspecialchars($productName); ?></div>
                        <?php foreach ($mediaPaths as $index => $mediaPath): ?>
                            <?php
                            $isVideo = preg_match('/\.(mp4|webm|mov|avi)$/i', $mediaPath);
                            $isMainImage = $index === 0;
                            ?>
                            <div class="media-item">
                                <span class="media-icon <?php echo $isVideo ? 'video' : 'image'; ?>">
                                    <?php echo $isVideo ? '▶' : '🖼'; ?>
                                </span>
                                <span><?php echo htmlspecialchars($mediaPath); ?></span>
                                <?php if ($isMainImage): ?>
                                    <span style="color: #999; font-size: 0.85rem;">(main image)</span>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="btn-container">
                <?php if ($productsWithoutExtraMedia > 0 || $totalMediaFiles === 0): ?>
                    <form method="POST" style="flex: 1;">
                        <button type="submit" name="migrate_media" value="1" class="btn btn-primary" style="width: 100%;" onclick="return confirm('Add all images and videos to products?');">
                            Migrate All Media Files
                        </button>
                    </form>
                <?php else: ?>
                    <p style="color: #28a745; font-weight: 500;">✓ All products have their media files!</p>
                <?php endif; ?>
                <a href="index.php" class="btn btn-secondary">Cancel</a>
            </div>
        </div>
    </div>
</body>
</html>
