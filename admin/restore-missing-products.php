<?php
require_once 'auth.php';
require_once 'db.php';

requireLogin();

$db = new CountertopsDB();
$message = '';
$messageType = '';
$results = [];

// All products from backup.sql
$backupProducts = [
    [
        'id' => 1,
        'name' => 'Calcatta Viola',
        'slug' => 'calcatta-viola',
        'category' => 'Marble',
        'price' => 5200.00,
        'description' => 'Experience the breathtaking elegance of Calcatta Viola, a premium natural marble distinguished by its stunning white background and dramatic purple-grey veining.',
        'short_description' => 'Stunning white marble with dramatic purple-grey veining. Perfect for creating statement countertops.',
        'main_image' => '',
        'product_category_label' => 'Italian',
        'badge' => 'In Stock',
        'in_stock' => 1
    ],
    [
        'id' => 2,
        'name' => 'Blanco Crema',
        'slug' => 'blanco-crema',
        'category' => 'Quartzite',
        'price' => 2000.00,
        'description' => 'Elegant cream-toned marble with subtle veining, offering warmth and sophistication to your spaces.',
        'short_description' => 'Elegant cream-toned marble with subtle veining, offering warmth and sophistication.',
        'main_image' => '',
        'product_category_label' => 'BRAZILIAN',
        'badge' => 'JUMBO',
        'in_stock' => 1
    ],
    [
        'id' => 3,
        'name' => 'Bianco Superiore',
        'slug' => 'bianco-superiore',
        'category' => 'Quartzite',
        'price' => 6000.00,
        'description' => 'Luxurious white quartzite with delicate grey veining, offering exceptional durability and elegance.',
        'short_description' => 'Luxurious white quartzite with delicate grey veining, offering exceptional durability and elegance.',
        'main_image' => '',
        'product_category_label' => 'Natural Quartzite',
        'badge' => 'Incoming',
        'in_stock' => 0
    ],
    [
        'id' => 4,
        'name' => 'Green Canyon',
        'slug' => 'green-canyon',
        'category' => 'Quartzite',
        'price' => 2150.00,
        'description' => 'Stunning blue-grey quartzite with unique velvet-like patterns, perfect for statement designs.',
        'short_description' => 'Stunning blue-grey quartzite with unique velvet-like patterns, perfect for statement designs.',
        'main_image' => '',
        'product_category_label' => 'BRAZILIAN',
        'badge' => 'Exotic',
        'in_stock' => 1
    ],
    [
        'id' => 5,
        'name' => 'Dolce Vita',
        'slug' => 'dolce-vita',
        'category' => 'Marble',
        'price' => 2500.00,
        'description' => 'Exquisite dolomite marble with soft cream tones and dramatic veining for sophisticated spaces.',
        'short_description' => 'Exquisite dolomite marble with soft cream tones and dramatic veining for sophisticated spaces.',
        'main_image' => '',
        'product_category_label' => 'AUSTRALIAN',
        'badge' => 'DOLOMITE',
        'in_stock' => 1
    ],
    [
        'id' => 6,
        'name' => 'Botanic Green Patagonia',
        'slug' => 'botanic-green-patagonia',
        'category' => 'Quartzite',
        'price' => 5200.00,
        'description' => 'Rare Italian green quartzite with distinctive veining, bringing natural beauty indoors.',
        'short_description' => 'Rare Italian green quartzite with distinctive veining, bringing natural beauty indoors.',
        'main_image' => '',
        'product_category_label' => 'BRAZILIAN',
        'badge' => 'RARE',
        'in_stock' => 1
    ],
    [
        'id' => 7,
        'name' => 'Cristalita Blue',
        'slug' => 'cristalita-blue',
        'category' => 'Quartzite',
        'price' => 1550.00,
        'description' => 'Mesmerizing blue marble with crystalline patterns, creating a luxurious focal point.',
        'short_description' => 'Mesmerizing blue marble with crystalline patterns, creating a luxurious focal point.',
        'main_image' => '',
        'product_category_label' => 'BRAZILIAN',
        'badge' => 'In Stock',
        'in_stock' => 1
    ],
    [
        'id' => 8,
        'name' => 'Taj',
        'slug' => 'taj',
        'category' => 'Quartzite',
        'price' => 2000.00,
        'description' => 'Elegant cream and ivory quartzite with subtle golden veining, exuding timeless sophistication.',
        'short_description' => 'Elegant cream and ivory quartzite with subtle golden veining, exuding timeless sophistication.',
        'main_image' => '',
        'product_category_label' => 'Quartzite',
        'badge' => 'Premium',
        'in_stock' => 1
    ],
    [
        'id' => 9,
        'name' => 'Calacatta White Quartzite',
        'slug' => 'calacatta-white-quartzite',
        'category' => 'Quartzite',
        'price' => 1650.00,
        'description' => 'Classic Italian marble with bold grey veining on pristine white, a symbol of luxury.',
        'short_description' => 'Classic Italian marble with bold grey veining on pristine white, a symbol of luxury.',
        'main_image' => '',
        'product_category_label' => 'BRAZILIAN',
        'badge' => 'Budget',
        'in_stock' => 1
    ],
    [
        'id' => 10,
        'name' => 'Green Canyon Alt',
        'slug' => 'green-canyon-alt',
        'category' => 'Quartzite',
        'price' => 2150.00,
        'description' => 'Alternate entry for Green Canyon',
        'short_description' => 'Alternate entry for Green Canyon',
        'main_image' => '',
        'product_category_label' => 'BRAZILIAN',
        'badge' => 'Exotic',
        'in_stock' => 1
    ],
    [
        'id' => 11,
        'name' => 'Blue Onyx',
        'slug' => 'blue-onyx',
        'category' => 'Marble',
        'price' => 2000.00,
        'description' => 'Stunning translucent blue onyx that glows when backlit, creating magical ambiance.',
        'short_description' => 'Stunning translucent blue onyx that glows when backlit, creating magical ambiance.',
        'main_image' => '',
        'product_category_label' => 'Translucent Onyx',
        'badge' => 'Translucent',
        'in_stock' => 1
    ],
    [
        'id' => 12,
        'name' => 'Kalahari',
        'slug' => 'kalahari',
        'category' => 'Quartzite',
        'price' => 3400.00,
        'description' => 'Desert-inspired quartzite with warm sandy tones and natural veining patterns.',
        'short_description' => 'Desert-inspired quartzite with warm sandy tones and natural veining patterns.',
        'main_image' => '',
        'product_category_label' => 'BRAZILIAN',
        'badge' => 'Incoming',
        'in_stock' => 1
    ],
    [
        'id' => 13,
        'name' => 'Magblanc',
        'slug' => 'magblanc',
        'category' => 'Quartzite',
        'price' => 1800.00,
        'description' => 'Sophisticated white quartzite with subtle grey movements, perfect for modern designs.',
        'short_description' => 'Sophisticated white quartzite with subtle grey movements, perfect for modern designs.',
        'main_image' => '',
        'product_category_label' => 'BRAZILIAN',
        'badge' => 'Leathered',
        'in_stock' => 1
    ],
    [
        'id' => 14,
        'name' => 'Macabaus Blue Phantasy',
        'slug' => 'macabaus-blue-phantasy',
        'category' => 'Quartzite',
        'price' => 3800.00,
        'description' => 'Distinctive quartzite with bold patterns and rich color variations for dramatic effect.',
        'short_description' => 'Distinctive quartzite with bold patterns and rich color variations for dramatic effect.',
        'main_image' => '',
        'product_category_label' => 'BRAZILIAN',
        'badge' => 'Incoming',
        'in_stock' => 1
    ],
    [
        'id' => 15,
        'name' => 'Alpine SC',
        'slug' => 'alpine-sc',
        'category' => 'Granite',
        'price' => 7700.00,
        'description' => 'Majestic pegmatite granite with alpine-inspired patterns and exceptional durability.',
        'short_description' => 'Majestic pegmatite granite with alpine-inspired patterns and exceptional durability.',
        'main_image' => '',
        'product_category_label' => 'BRAZILIAN',
        'badge' => 'Incoming',
        'in_stock' => 1
    ],
    [
        'id' => 16,
        'name' => 'Calacatta',
        'slug' => 'calacatta',
        'category' => 'Marble',
        'price' => 2450.00,
        'description' => 'Premium white marble with striking gold and grey veining, perfect for statement pieces.',
        'short_description' => 'Premium white marble with striking gold and grey veining, perfect for statement pieces.',
        'main_image' => '',
        'product_category_label' => 'Italian',
        'badge' => 'New Arrival',
        'in_stock' => 1
    ],
    [
        'id' => 17,
        'name' => 'Deep Blue River',
        'slug' => 'deep-blue-river',
        'category' => 'Quartzite',
        'price' => 2500.00,
        'description' => 'Dramatic deep blue quartzite with swirling patterns, creating oceanic elegance.',
        'short_description' => 'Dramatic deep blue quartzite with swirling patterns, creating oceanic elegance.',
        'main_image' => '',
        'product_category_label' => 'BRAZILIAN',
        'badge' => 'New Arrival',
        'in_stock' => 1
    ],
    [
        'id' => 18,
        'name' => 'Cristallo Murano',
        'slug' => 'cristallo-murano',
        'category' => 'Quartzite',
        'price' => 5900.00,
        'description' => 'Transparent white quartzite with glass-like clarity, inspired by Venetian art glass.',
        'short_description' => 'Transparent white quartzite with glass-like clarity, inspired by Venetian art glass.',
        'main_image' => '',
        'product_category_label' => 'Tanzania',
        'badge' => 'Cristallo JUMBO',
        'in_stock' => 1
    ],
    [
        'id' => 19,
        'name' => 'Sandalus',
        'slug' => 'sandalus',
        'category' => 'Quartzite',
        'price' => 7100.00,
        'description' => 'Organic quartzite with flowing patterns reminiscent of natural landscapes.',
        'short_description' => 'Organic quartzite with flowing patterns reminiscent of natural landscapes.',
        'main_image' => '',
        'product_category_label' => 'Natural Quartzite',
        'badge' => 'Sold Out!!',
        'in_stock' => 0
    ],
    [
        'id' => 20,
        'name' => 'Crystal White',
        'slug' => 'crystal-white',
        'category' => 'Quartzite',
        'price' => 6400.00,
        'description' => 'Pure white quartzite with crystalline sparkle, bringing luminous elegance to spaces.',
        'short_description' => 'Pure white quartzite with crystalline sparkle, bringing luminous elegance to spaces.',
        'main_image' => '',
        'product_category_label' => 'Natural Quartzite',
        'badge' => 'Sold Out!!',
        'in_stock' => 0
    ],
    [
        'id' => 21,
        'name' => 'Reserved Product 21',
        'slug' => 'reserved-21',
        'category' => 'Quartzite',
        'price' => 0.00,
        'description' => 'Reserved product slot',
        'short_description' => 'Reserved product slot',
        'main_image' => '',
        'product_category_label' => '',
        'badge' => '',
        'in_stock' => 1
    ],
    [
        'id' => 22,
        'name' => 'Reserved Product 22',
        'slug' => 'reserved-22',
        'category' => 'Quartzite',
        'price' => 0.00,
        'description' => 'Reserved product slot',
        'short_description' => 'Reserved product slot',
        'main_image' => '',
        'product_category_label' => '',
        'badge' => '',
        'in_stock' => 1
    ],
    [
        'id' => 23,
        'name' => 'Nuage',
        'slug' => 'nuage',
        'category' => 'Quartzite',
        'price' => 3200.00,
        'description' => '',
        'short_description' => '',
        'main_image' => '',
        'product_category_label' => 'Natural Quartzite',
        'badge' => 'Incoming',
        'in_stock' => 1
    ],
    [
        'id' => 24,
        'name' => 'Emerald Green',
        'slug' => 'emerald-green',
        'category' => 'Quartzite',
        'price' => 5000.00,
        'description' => '',
        'short_description' => '',
        'main_image' => '',
        'product_category_label' => 'Natural Quartzite',
        'badge' => 'Incoming',
        'in_stock' => 1
    ],
    [
        'id' => 25,
        'name' => 'Perla Santana',
        'slug' => 'perla-santana',
        'category' => 'Quartzite',
        'price' => 3200.00,
        'description' => '',
        'short_description' => '',
        'main_image' => '',
        'product_category_label' => 'Natural Quartzite',
        'badge' => 'Incoming',
        'in_stock' => 1
    ],
    [
        'id' => 26,
        'name' => 'Nambia',
        'slug' => 'nambia',
        'category' => 'Quartzite',
        'price' => 2100.00,
        'description' => '',
        'short_description' => '',
        'main_image' => '',
        'product_category_label' => 'South African',
        'badge' => 'New Arrival',
        'in_stock' => 1
    ]
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['restore'])) {
    try {
        // Get database connection
        $reflection = new ReflectionClass($db);
        $dbProperty = $reflection->getProperty('db');
        $dbProperty->setAccessible(true);
        $pdo = $dbProperty->getValue($db);

        // Get existing products
        $stmt = $pdo->prepare("SELECT slug FROM countertops");
        $stmt->execute();
        $existingProducts = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $existingSlugs = array_column($existingProducts, 'slug');

        $basePath = __DIR__ . '/../slabs';
        $restored = 0;
        $skipped = 0;

        foreach ($backupProducts as $product) {
            $slug = $product['slug'];

            // Check if product already exists
            if (in_array($slug, $existingSlugs)) {
                $results[] = [
                    'status' => 'skipped',
                    'name' => $product['name'],
                    'reason' => 'Product already exists in database'
                ];
                $skipped++;
                continue;
            }

            // Create folder structure
            $folderPath = $basePath . '/' . $slug;
            if (!is_dir($folderPath)) {
                if (!mkdir($folderPath, 0755, true)) {
                    throw new Exception("Failed to create folder: $folderPath");
                }
            }

            // Insert into countertops table only (main_image set to empty string, is_hidden default 0)
            $stmt = $pdo->prepare("
                INSERT INTO countertops (
                    id, name, slug, category, price, description, short_description,
                    main_image, product_category_label, badge, in_stock, is_hidden, created_at, updated_at
                ) VALUES (
                    :id, :name, :slug, :category, :price, :description, :short_description,
                    '', :product_category_label, :badge, :in_stock, 0, NOW(), NOW()
                )
            ");

            $stmt->execute([
                ':id' => $product['id'],
                ':name' => $product['name'],
                ':slug' => $slug,
                ':category' => $product['category'],
                ':price' => $product['price'],
                ':description' => $product['description'],
                ':short_description' => $product['short_description'],
                ':product_category_label' => $product['product_category_label'],
                ':badge' => $product['badge'],
                ':in_stock' => $product['in_stock']
            ]);

            $results[] = [
                'status' => 'restored',
                'name' => $product['name'],
                'slug' => $slug,
                'folder' => $folderPath
            ];
            $restored++;
        }

        $message = "Restoration complete! Restored $restored products and created $restored folder(s). Skipped $skipped existing products.";
        $messageType = 'success';

    } catch (Exception $e) {
        if (function_exists('admin_report_exception')) admin_report_exception($e);
        $message = 'Error: ' . $e->getMessage();
        $messageType = 'error';
        (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')('Restore error: ' . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php if (function_exists('admin_error_reporter_script')) admin_error_reporter_script(); ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Restore Missing Products - Dardini Designs Admin</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Athena Light', Arial, sans-serif; background: #f2f0eb; color: #333; }
        .admin-container { max-width: 1000px; margin: 0 auto; padding: 30px 20px; }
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
        .btn-restore { background: #28a745; color: white; }
        .btn-restore:hover { background: #218838; }
        .btn-cancel { background: #6c757d; color: white; }
        .btn-cancel:hover { background: #5a6268; }
        .results-table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        .results-table th { background: #f5f5f5; padding: 12px; text-align: left; border-bottom: 2px solid #ddd; }
        .results-table td { padding: 12px; border-bottom: 1px solid #ddd; }
        .status-restored { color: #155724; font-weight: 600; }
        .status-skipped { color: #856404; font-weight: 600; }
        .summary { background: #f9f9f9; padding: 15px; border-radius: 5px; margin-top: 20px; font-weight: 500; }
    </style>
</head>
<body>
    <div class="admin-container">
        <div class="admin-header">
            <h1>Restore Missing Products</h1>
            <a href="index.php">← Back to Dashboard</a>
        </div>

        <?php if ($message): ?>
            <div class="message <?php echo $messageType; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="content">
            <div class="info-box">
                <h3>Restore Products from Backup</h3>
                <p>This will restore all 26 products from the backup.sql file to the database.</p>
                <p>For each missing product:</p>
                <ul style="margin-left: 20px; margin-top: 10px;">
                    <li>Creates folder structure: <code>assets/slabs/{slug}/</code></li>
                    <li>Inserts product into countertops table only</li>
                    <li>Sets main_image to empty string</li>
                    <li>Does NOT touch countertop_images or other tables</li>
                </ul>
                <p style="margin-top: 10px;"><strong>Products that already exist will be skipped.</strong></p>
            </div>

            <?php if (!empty($results)): ?>
                <table class="results-table">
                    <thead>
                        <tr>
                            <th>Product Name</th>
                            <th>Status</th>
                            <th>Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($results as $result): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($result['name']); ?></td>
                                <td>
                                    <span class="status-<?php echo $result['status']; ?>">
                                        <?php echo ucfirst($result['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php
                                    if ($result['status'] === 'restored') {
                                        echo 'Folder created: ' . htmlspecialchars($result['folder']);
                                    } else {
                                        echo htmlspecialchars($result['reason']);
                                    }
                                    ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="summary">
                    <?php
                    $restoredCount = count(array_filter($results, fn($r) => $r['status'] === 'restored'));
                    $skippedCount = count(array_filter($results, fn($r) => $r['status'] === 'skipped'));
                    echo "Summary: $restoredCount restored, $skippedCount skipped";
                    ?>
                </div>
            <?php else: ?>
                <form method="POST">
                    <div class="button-group">
                        <button type="submit" name="restore" value="1" class="btn btn-restore">
                            Restore Missing Products
                        </button>
                        <a href="index.php" class="btn btn-cancel">Cancel</a>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
