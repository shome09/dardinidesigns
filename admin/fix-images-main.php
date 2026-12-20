<?php
require_once 'auth.php';
require_once 'db.php';

requireLogin();

$db = new CountertopsDB();
$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['fix'])) {
    try {
        $updatedCount = 0;
        $skippedCount = 0;

        $reflection = new ReflectionClass($db);
        $dbProperty = $reflection->getProperty('db');
        $dbProperty->setAccessible(true);
        $pdo = $dbProperty->getValue($db);

        // Get all products
        $stmt = $pdo->prepare("SELECT id, slug FROM countertops");
        $stmt->execute();
        $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($products as $product) {
            $productId = $product['id'];

            // Get first image from countertop_images
            $images = $db->getImages($productId);

            if (empty($images)) {
                // No images found - set to empty string
                $updateStmt = $pdo->prepare("UPDATE countertops SET main_image = '' WHERE id = ?");
                $updateStmt->execute([$productId]);
                $skippedCount++;
                continue;
            }

            // Use first image as main image
            $firstImage = $images[0]['image_path'];

            // Ensure no leading slash for consistency
            $firstImage = ltrim($firstImage, '/');

            // Update main_image in countertops table
            $updateStmt = $pdo->prepare("UPDATE countertops SET main_image = ? WHERE id = ?");
            $updateStmt->execute([$firstImage, $productId]);

            $updatedCount++;
        }

        $message = "Fixed! Updated $updatedCount products with correct main images. Skipped $skippedCount (no images).";
        $messageType = 'success';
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
    <title>Fix Main Images - Dardini Designs Admin</title>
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
        .button-group { display: flex; gap: 10px; margin-top: 30px; }
        .btn { padding: 12px 20px; border: none; border-radius: 5px; font-size: 1rem; font-weight: 600; cursor: pointer; text-decoration: none; text-align: center; }
        .btn-fix { background: #28a745; color: white; }
        .btn-fix:hover { background: #218838; }
        .btn-cancel { background: #6c757d; color: white; }
        .btn-cancel:hover { background: #5a6268; }
    </style>
</head>
<body>
    <div class="admin-container">
        <div class="admin-header">
            <h1>Fix Main Images</h1>
            <a href="index.php">← Back to Dashboard</a>
        </div>

        <?php if ($message): ?>
            <div class="message <?php echo $messageType; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="content">
            <div class="info-box">
                <h3>Set Main Image to First Gallery Image</h3>
                <p>This will update each product's main_image to point to the first image in its gallery (from countertop_images table).</p>
                <p>This fixes the issue where main_image points to non-existent placeholder files.</p>
            </div>

            <form method="POST">
                <div class="button-group">
                    <button type="submit" name="fix" value="1" class="btn btn-fix">
                        Fix Main Images
                    </button>
                    <a href="index.php" class="btn btn-cancel">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
