<?php
require_once 'auth.php';
require_once 'db.php';

requireLogin();

$db = new CountertopsDB();
$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import'])) {
    try {
        $importedCount = 0;
        $skippedCount = 0;
        $failedCount = 0;

        // Get all products
        $reflection = new ReflectionClass($db);
        $dbProperty = $reflection->getProperty('db');
        $dbProperty->setAccessible(true);
        $pdo = $dbProperty->getValue($db);

        $stmt = $pdo->prepare("SELECT id, slug FROM countertops");
        $stmt->execute();
        $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($products as $product) {
            $slug = $product['slug'];
            $productId = $product['id'];
            $slabDir = __DIR__ . '/../assets/slabs/' . $slug;

            // Check if directory exists
            if (!is_dir($slabDir)) {
                $skippedCount++;
                continue;
            }

            // Get all files in directory
            $files = array_diff(scandir($slabDir), ['.', '..']);
            if (empty($files)) {
                $skippedCount++;
                continue;
            }

            // Get existing images for this product to avoid duplicates
            $existingImages = $db->getImages($productId);
            $existingPaths = array_column($existingImages, 'image_path');

            $order = count($existingImages);

            foreach ($files as $file) {
                $filePath = $slabDir . '/' . $file;

                // Only process files, not directories
                if (!is_file($filePath)) {
                    continue;
                }

                // Always use path without leading slash for consistency
                $imagePath = 'assets/slabs/' . $slug . '/' . $file;

                // Skip if already in database (check both with and without leading slash)
                if (in_array($imagePath, $existingPaths) || in_array('/' . $imagePath, $existingPaths)) {
                    continue;
                }

                // Add to database
                try {
                    $db->addImage($productId, $imagePath, '', $order++);
                    $importedCount++;
                } catch (Exception $e) {
                    if (function_exists('admin_report_exception')) admin_report_exception($e);
                    (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Failed to add image $imagePath: " . $e->getMessage());
                    $failedCount++;
                }
            }
        }

        $message = "Import complete! Added $importedCount images to database from assets/slabs/ folders. Skipped $skippedCount products, Failed: $failedCount.";
        $messageType = 'success';
    } catch (Exception $e) {
        if (function_exists('admin_report_exception')) admin_report_exception($e);
        $message = 'Error: ' . $e->getMessage();
        $messageType = 'error';
    }
}

// Get statistics
$reflection = new ReflectionClass($db);
$dbProperty = $reflection->getProperty('db');
$dbProperty->setAccessible(true);
$pdo = $dbProperty->getValue($db);

$stmt = $pdo->prepare("SELECT COUNT(*) as total_products FROM countertops");
$stmt->execute();
$statsP = $stmt->fetch(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("SELECT COUNT(*) as total_images FROM countertop_images");
$stmt->execute();
$statsI = $stmt->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php if (function_exists('admin_error_reporter_script')) admin_error_reporter_script(); ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Import Images from Folders - Dardini Designs Admin</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Athena Light', Arial, sans-serif; background: #f2f0eb; color: #333; }
        .admin-container { max-width: 900px; margin: 0 auto; padding: 30px 20px; }
        .admin-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .admin-header h1 { font-size: 2rem; color: #b3a08e; }
        .admin-header a { padding: 10px 20px; background: #6c757d; color: white; text-decoration: none; border-radius: 5px; }
        .content { background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .message { padding: 15px; margin-bottom: 20px; border-radius: 5px; font-weight: 500; }
        .message.success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .message.error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .info-box { background: #e7f3ff; border: 1px solid #b3d9ff; padding: 15px; border-radius: 5px; margin-bottom: 20px; }
        .info-box h3 { color: #004085; margin-bottom: 10px; }
        .info-box p { color: #004085; line-height: 1.6; margin-bottom: 10px; }
        .stats { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin: 20px 0; }
        .stat-item { padding: 15px; background: #f9f9f9; border-radius: 5px; border-left: 4px solid #b3a08e; }
        .stat-label { color: #666; font-size: 0.9rem; }
        .stat-value { font-size: 1.8rem; color: #b3a08e; font-weight: 600; }
        .button-group { display: flex; gap: 10px; margin-top: 30px; }
        .btn { padding: 12px 20px; border: none; border-radius: 5px; font-size: 1rem; font-weight: 600; cursor: pointer; text-decoration: none; text-align: center; }
        .btn-import { background: #28a745; color: white; }
        .btn-import:hover { background: #218838; }
        .btn-cancel { background: #6c757d; color: white; }
        .btn-cancel:hover { background: #5a6268; }
    </style>
</head>
<body>
    <div class="admin-container">
        <div class="admin-header">
            <h1>Import Images from Folders</h1>
            <a href="index.php">← Back to Dashboard</a>
        </div>

        <?php if ($message): ?>
            <div class="message <?php echo $messageType; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="content">
            <div class="info-box">
                <h3>Step 3: Import Images from assets/slabs/ to Database</h3>
                <p>This will scan all assets/slabs/{slug}/ folders and add found images to the countertop_images table.</p>
                <p>It will skip images that are already in the database.</p>
            </div>

            <div class="stats">
                <div class="stat-item">
                    <div class="stat-label">Total Products</div>
                    <div class="stat-value"><?php echo $statsP['total_products']; ?></div>
                </div>
                <div class="stat-item">
                    <div class="stat-label">Images in Database</div>
                    <div class="stat-value"><?php echo $statsI['total_images']; ?></div>
                </div>
            </div>

            <form method="POST">
                <div class="button-group">
                    <button type="submit" name="import" value="1" class="btn btn-import">
                        Import Images to Database
                    </button>
                    <a href="index.php" class="btn btn-cancel">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
