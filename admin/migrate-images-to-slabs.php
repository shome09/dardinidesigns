<?php
require_once 'auth.php';
require_once 'db.php';

requireLogin();

$db = new CountertopsDB();
$message = '';
$messageType = '';

// Image paths from original locations
$productsMediaData = [
    'Calcatta Viola' => ['assets/marbles/Calcatta_ViolaMARBLE/Calcatta_Viola_MARBLE_(3).jpeg', 'assets/marbles/Calcatta_ViolaMARBLE/Calcatta_Viola_MARBLE_(2).jpg'],
    'Blanco Crema' => ['assets/slabs/Blancocrema5.jpg', 'assets/slabs/Blancocrema2.jpg', 'assets/slabs/Blancocrema3.jpg', 'assets/slabs/Blancocrema4.jpg', 'assets/slabs/Blancocrema1.jpg', 'assets/blancocrema.mp4'],
    'Bianco Superiore' => ['assets/marbles/BIANCO_SUPERIORE_Quartzite/bianco_1.jpg', 'assets/marbles/BIANCO_SUPERIORE_Quartzite/bianco_2.jpg', 'assets/marbles/BIANCO_SUPERIORE_Quartzite/bianco_3.jpg'],
    'Green Canyon' => ['assets/marbles/Blue_velvetQuartzite/Blue_velvet_Quartzite.jpg', 'assets/marbles/Blue_velvetQuartzite/Blue_velvet_Quartzite_(2).jpg'],
    'Dolce Vita' => ['assets/marbles/DOLCE_VITADOLOMITEMarble/DOLCE_VITA_DOLOMITE_Marble.jpg', 'assets/marbles/DOLCE_VITADOLOMITEMarble/DOLCE_VITA_DOLOMITE_Marble_(2).jpg'],
    'Botanic Green' => ['assets/marbles/ItalianGreenQuartzite/Italian_Green_Quartzite_(3).jpg', 'assets/marbles/ItalianGreenQuartzite/Italian_Green_Quartzite_(2).jpg'],
    'Cristalita Blue' => ['assets/marbles/cristalita_blue_marble/2.jpg', 'assets/marbles/cristalita_blue_marble/1.jpg'],
    'Perla Santana' => ['assets/marbles/tAJ_Mahal__Quartzite/tAJ_Mahal__Quartzite.jpg', 'assets/marbles/tAJ_Mahal__Quartzite/tAJ_Mahal__Quartzite_(2).jpg'],
    'Calacatta White' => ['assets/marbles/Calacatta_white_Marble/Calacatta_white_Marble.jpg', 'assets/marbles/Calacatta_white_Marble/Calacatta_white_Marble_(2).jpg'],
    'Blue Moon' => ['assets/marbles/Blue_Moon_Quartzite/Blue_Moon_Quartzite.jpg', 'assets/marbles/Blue_Moon_Quartzite/Blue_Moon_Quartzite_(2).jpg'],
    'Blue Onyx' => ['assets/marbles/Blue_Onyx_Translucent_Marble/Blue_Onyx_Translucent_Marble.jpg', 'assets/marbles/Blue_Onyx_Translucent_Marble/Blue_Onyx_Translucent_Marble_(2).jpg'],
    'Kalahari' => ['assets/marbles/Kalahari_Quartzite/Kalahari_Quartzite.jpg', 'assets/marbles/Kalahari_Quartzite/Kalahari_Quartzite_(2).jpg'],
    'Magblanc' => ['assets/marbles/Magblanc_Quartzite/Magblanc_Quartzite.jpg', 'assets/marbles/Magblanc_Quartzite/Magblanc_Quartzite_(2).jpg'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['migrate'])) {
    try {
        $copiedCount = 0;
        $failedCount = 0;
        $skippedCount = 0;

        $reflection = new ReflectionClass($db);
        $dbProperty = $reflection->getProperty('db');
        $dbProperty->setAccessible(true);
        $pdo = $dbProperty->getValue($db);

        foreach ($productsMediaData as $productName => $mediaPaths) {
            $product = $db->getCountertopByName($productName);
            if (!$product) {
                $skippedCount++;
                continue;
            }

            $slug = $product['slug'];
            $destDir = __DIR__ . '/../assets/slabs/' . $slug;

            foreach ($mediaPaths as $mediaPath) {
                $sourceFile = __DIR__ . '/../' . ltrim($mediaPath, '/');

                if (!file_exists($sourceFile)) {
                    $failedCount++;
                    continue;
                }

                $filename = basename($mediaPath);
                $destFile = $destDir . '/' . $filename;

                // Skip if file already exists
                if (file_exists($destFile)) {
                    continue;
                }

                if (copy($sourceFile, $destFile)) {
                    chmod($destFile, 0644);
                    $copiedCount++;
                } else {
                    $failedCount++;
                }
            }
        }

        $message = "Migration complete! Copied $copiedCount files to assets/slabs/. Failed: $failedCount, Skipped: $skippedCount";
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
    <title>Migrate Images to Slabs - Dardini Designs Admin</title>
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
        .btn-migrate { background: #28a745; color: white; }
        .btn-migrate:hover { background: #218838; }
        .btn-cancel { background: #6c757d; color: white; }
        .btn-cancel:hover { background: #5a6268; }
    </style>
</head>
<body>
    <div class="admin-container">
        <div class="admin-header">
            <h1>Migrate Images to Slabs</h1>
            <a href="index.php">← Back to Dashboard</a>
        </div>

        <?php if ($message): ?>
            <div class="message <?php echo $messageType; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="content">
            <div class="info-box">
                <h3>Step 2: Copy Images to assets/slabs/{slug}/</h3>
                <p>This will copy all images from old locations (assets/marbles/, etc.) to the new folder structure.</p>
                <p>Images will be copied to assets/slabs/{product-slug}/ with their original filenames.</p>
            </div>

            <form method="POST">
                <div class="button-group">
                    <button type="submit" name="migrate" value="1" class="btn btn-migrate">
                        Copy Images to Slabs
                    </button>
                    <a href="index.php" class="btn btn-cancel">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
