<?php
require_once 'auth.php';
require_once 'db.php';

// Check if user is logged in
requireLogin();

$db = new CountertopsDB();
$message = '';
$messageType = '';

// Handle reorganization
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reorganize'])) {
    try {
        $reorganizedCount = 0;
        $copiedCount = 0;
        $skippedCount = 0;
        $failedCount = 0;

        // Get all images from database using reflection to access private property
        $reflection = new ReflectionClass($db);
        $dbProperty = $reflection->getProperty('db');
        $dbProperty->setAccessible(true);
        $pdo = $dbProperty->getValue($db);

        $stmt = $pdo->prepare("SELECT id, countertop_id, image_path FROM countertop_images");
        $stmt->execute();
        $allImages = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($allImages as $image) {
            // Skip if already in assets/slabs/
            if (strpos($image['image_path'], 'assets/slabs/') === 0) {
                $skippedCount++;
                continue;
            }

            // Get product info
            $product = $db->getCountertopById($image['countertop_id']);
            if (!$product) {
                $failedCount++;
                continue;
            }

            $slug = $product['slug'];

            // Create destination directory
            $destDir = __DIR__ . '/../assets/slabs/' . $slug;
            if (!is_dir($destDir)) {
                if (!mkdir($destDir, 0755, true)) {
                    (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Failed to create directory: $destDir");
                    $failedCount++;
                    continue;
                }
            }

            // Trim leading slash from image path
            $imagePath = ltrim($image['image_path'], '/');

            // Check if source file exists
            $sourceFile = __DIR__ . '/../' . $imagePath;
            if (!file_exists($sourceFile)) {
                (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Source file not found: $sourceFile");
                $failedCount++;
                continue;
            }

            // Get filename
            $filename = basename($imagePath);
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

            // Copy file
            if (copy($sourceFile, $destFile)) {
                chmod($destFile, 0644);

                // Update database with new path
                $newPath = 'assets/slabs/' . $slug . '/' . $filename;
                $updateStmt = $pdo->prepare("UPDATE countertop_images SET image_path = ? WHERE id = ?");
                $updateStmt->execute([$newPath, $image['id']]);

                $copiedCount++;
                $reorganizedCount++;
            } else {
                (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Failed to copy file: $sourceFile to $destFile");
                $failedCount++;
            }
        }

        $message = "Reorganization complete! Copied $copiedCount files to assets/slabs/, updated $reorganizedCount image paths. Skipped $skippedCount (already organized), Failed: $failedCount.";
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

$stmt = $pdo->prepare("SELECT COUNT(*) as total,
    SUM(CASE WHEN image_path LIKE 'assets/slabs/%' THEN 1 ELSE 0 END) as organized,
    SUM(CASE WHEN image_path NOT LIKE 'assets/slabs/%' THEN 1 ELSE 0 END) as not_organized
    FROM countertop_images");
$stmt->execute();
$stats = $stmt->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php if (function_exists('admin_error_reporter_script')) admin_error_reporter_script(); ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reorganize Images - Dardini Designs Admin</title>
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

        .warning-box {
            background: #fff3cd;
            border: 1px solid #ffc107;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            color: #856404;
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

        .btn-container {
            display: flex;
            gap: 15px;
        }
    </style>
</head>
<body>
    <div class="admin-container">
        <div class="admin-header">
            <h1>Reorganize Images</h1>
            <a href="index.php">← Back to Dashboard</a>
        </div>

        <?php if ($message): ?>
            <div class="message <?php echo $messageType; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="info-box">
            <h2>Move All Images to assets/slabs/{slug}/</h2>

            <div class="stats">
                <div class="stat-item">
                    <div class="stat-label">Total Images</div>
                    <div class="stat-value"><?php echo $stats['total']; ?></div>
                </div>
                <div class="stat-item">
                    <div class="stat-label">Already Organized</div>
                    <div class="stat-value"><?php echo $stats['organized'] ?? 0; ?></div>
                </div>
                <div class="stat-item">
                    <div class="stat-label">Need Organization</div>
                    <div class="stat-value"><?php echo $stats['not_organized'] ?? 0; ?></div>
                </div>
            </div>

            <div class="warning-box">
                <strong>What this does:</strong><br>
                - Copies images from old locations (assets/marbles/, assets/shop/, etc.) to assets/slabs/{product-slug}/<br>
                - Updates database paths to point to new locations<br>
                - Handles filename conflicts automatically<br>
                <strong>This is safe to run multiple times.</strong>
            </div>

            <div class="btn-container">
                <?php if (($stats['not_organized'] ?? 0) > 0): ?>
                    <form method="POST" style="flex: 1;">
                        <button type="submit" name="reorganize" value="1" class="btn btn-primary" style="width: 100%;" onclick="return confirm('Reorganize <?php echo $stats['not_organized']; ?> images? This will copy files to assets/slabs/ and update the database.');">
                            Reorganize <?php echo $stats['not_organized']; ?> Images
                        </button>
                    </form>
                <?php else: ?>
                    <p style="color: #28a745; font-weight: 500;">✓ All images are already organized!</p>
                <?php endif; ?>
                <a href="index.php" class="btn btn-secondary">Cancel</a>
            </div>
        </div>
    </div>
</body>
</html>
