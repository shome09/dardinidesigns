<?php
require_once 'auth.php';
require_once 'db.php';

// Check if user is logged in
requireLogin();

$db = new CountertopsDB();
$message = '';
$messageType = '';

// Sample data from HTML - manually extracted from countertops-gallery.html
$productsData = [
    [
        'name' => 'Calcatta Viola',
        'category' => 'Marble',
        'price' => 5000,
        'short_description' => 'Stunning white marble with dramatic purple-grey veining. Perfect for creating statement countertops.',
        'description' => 'Experience the breathtaking elegance of Calcatta Viola, a premium natural marble distinguished by its stunning white background and dramatic purple-grey veining.',
        'product_category_label' => 'Natural Marble',
        'badge' => 'In Stock',
        'main_image' => 'assets/marbles/Calcatta_ViolaMARBLE/Calcatta_Viola_MARBLE.jpg',
        'in_stock' => true
    ],
    [
        'name' => 'Blanco Crema',
        'category' => 'Quartzite',
        'price' => 1600,
        'short_description' => 'Elegant cream-toned marble with subtle veining, offering warmth and sophistication.',
        'description' => 'Elegant cream-toned marble with subtle veining, offering warmth and sophistication to your spaces.',
        'product_category_label' => 'Natural Quartzite',
        'badge' => 'In Stock',
        'main_image' => 'assets/slabs/Blancocrema2.jpg',
        'in_stock' => true
    ],
    [
        'name' => 'Bianco Superiore',
        'category' => 'Quartzite',
        'price' => 6000,
        'short_description' => 'Luxurious white quartzite with delicate grey veining, offering exceptional durability and elegance.',
        'description' => 'Luxurious white quartzite with delicate grey veining, offering exceptional durability and elegance.',
        'product_category_label' => 'Natural Quartzite',
        'badge' => 'SOLD OUT',
        'main_image' => 'assets/marbles/BIANCO_SUPERIORE_Quartzite/bianco_1.jpg',
        'in_stock' => false
    ],
    [
        'name' => 'Green Canyon',
        'category' => 'Quartzite',
        'price' => 1800,
        'short_description' => 'Stunning blue-grey quartzite with unique velvet-like patterns, perfect for statement designs.',
        'description' => 'Stunning blue-grey quartzite with unique velvet-like patterns, perfect for statement designs.',
        'product_category_label' => 'Natural Quartzite',
        'badge' => 'Exotic',
        'main_image' => 'assets/marbles/Blue_velvetQuartzite/Blue_velvet_Quartzite.jpg',
        'in_stock' => true
    ],
    [
        'name' => 'Dolce Vita',
        'category' => 'Marble',
        'price' => 2300,
        'short_description' => 'Exquisite dolomite marble with soft cream tones and dramatic veining for sophisticated spaces.',
        'description' => 'Exquisite dolomite marble with soft cream tones and dramatic veining for sophisticated spaces.',
        'product_category_label' => 'Dolomite Marble',
        'badge' => 'Exclusive',
        'main_image' => 'assets/marbles/DOLCE_VITADOLOMITEMarble/DOLCE_VITA_DOLOMITE_Marble.jpg',
        'in_stock' => true
    ],
    [
        'name' => 'Botanic Green',
        'category' => 'Quartzite',
        'price' => 4600,
        'short_description' => 'Rare Italian green quartzite with distinctive veining, bringing natural beauty indoors.',
        'description' => 'Rare Italian green quartzite with distinctive veining, bringing natural beauty indoors.',
        'product_category_label' => 'Natural Quartzite',
        'badge' => 'In Stock',
        'main_image' => 'assets/marbles/ItalianGreenQuartzite/Italian_Green_Quartzite_(3).jpg',
        'in_stock' => true
    ],
    [
        'name' => 'Cristalita Blue',
        'category' => 'Marble',
        'price' => 1500,
        'short_description' => 'Mesmerizing blue marble with crystalline patterns, creating a luxurious focal point.',
        'description' => 'Mesmerizing blue marble with crystalline patterns, creating a luxurious focal point.',
        'product_category_label' => 'Natural Quartzite',
        'badge' => 'New Arrival',
        'main_image' => 'assets/marbles/cristalita_blue_marble/2.jpg',
        'in_stock' => true
    ],
    [
        'name' => 'Perla Santana',
        'category' => 'Quartzite',
        'price' => 1700,
        'short_description' => 'Elegant cream and ivory quartzite with subtle golden veining, exuding timeless sophistication.',
        'description' => 'Elegant cream and ivory quartzite with subtle golden veining, exuding timeless sophistication.',
        'product_category_label' => 'Natural Quartzite',
        'badge' => 'Premium',
        'main_image' => 'assets/marbles/tAJ_Mahal__Quartzite/tAJ_Mahal__Quartzite.jpg',
        'in_stock' => true
    ],
    [
        'name' => 'Calacatta White',
        'category' => 'Marble',
        'price' => 1600,
        'short_description' => 'Classic Italian marble with bold grey veining on pristine white, a symbol of luxury.',
        'description' => 'Classic Italian marble with bold grey veining on pristine white, a symbol of luxury.',
        'product_category_label' => 'Natural Quartzite',
        'badge' => 'Luxury',
        'main_image' => 'assets/marbles/Calacatta_white_Marble/Calacatta_white_Marble.jpg',
        'in_stock' => true
    ],
    [
        'name' => 'Blue Moon',
        'category' => 'Quartzite',
        'price' => 1600,
        'short_description' => 'Celestial blue quartzite with silvery highlights, reminiscent of moonlit skies.',
        'description' => 'Celestial blue quartzite with silvery highlights, reminiscent of moonlit skies.',
        'product_category_label' => 'Natural Quartzite',
        'badge' => 'Rare',
        'main_image' => 'assets/marbles/Blue_Moon_Quartzite/Blue_Moon_Quartzite.jpg',
        'in_stock' => true
    ],
    [
        'name' => 'Blue Onyx',
        'category' => 'Marble',
        'price' => 1700,
        'short_description' => 'Stunning translucent blue onyx that glows when backlit, creating magical ambiance.',
        'description' => 'Stunning translucent blue onyx that glows when backlit, creating magical ambiance.',
        'product_category_label' => 'Translucent Onyx',
        'badge' => 'Ultra Luxury',
        'main_image' => 'assets/marbles/Blue_Onyx_Translucent_Marble/Blue_Onyx_Translucent_Marble.jpg',
        'in_stock' => true
    ],
    [
        'name' => 'Kalahari',
        'category' => 'Quartzite',
        'price' => 3400,
        'short_description' => 'Desert-inspired quartzite with warm sandy tones and natural veining patterns.',
        'description' => 'Desert-inspired quartzite with warm sandy tones and natural veining patterns.',
        'product_category_label' => 'Natural Quartzite',
        'badge' => 'Earth Tones',
        'main_image' => 'assets/marbles/Kalahari_Quartzite/Kalahari_Quartzite.jpg',
        'in_stock' => true
    ],
    [
        'name' => 'Magblanc',
        'category' => 'Quartzite',
        'price' => 1650,
        'short_description' => 'Sophisticated white quartzite with subtle grey movements, perfect for modern designs.',
        'description' => 'Sophisticated white quartzite with subtle grey movements, perfect for modern designs.',
        'product_category_label' => 'Natural Quartzite',
        'badge' => 'Elegant',
        'main_image' => 'assets/marbles/MAGBLANC_Quartzite/MAGBLANC_Quartzite.jpg',
        'in_stock' => true
    ],
    [
        'name' => 'Macabaus',
        'category' => 'Quartzite',
        'price' => 3800,
        'short_description' => 'Distinctive quartzite with bold patterns and rich color variations for dramatic effect.',
        'description' => 'Distinctive quartzite with bold patterns and rich color variations for dramatic effect.',
        'product_category_label' => 'Natural Quartzite',
        'badge' => 'Unique',
        'main_image' => 'assets/marbles/Macabaus_Quartzite/Macabaus__Quartzite.jpg',
        'in_stock' => true
    ],
    [
        'name' => 'Alpine SC',
        'category' => 'Granite',
        'price' => 7700,
        'short_description' => 'Majestic pegmatite granite with alpine-inspired patterns and exceptional durability.',
        'description' => 'Majestic pegmatite granite with alpine-inspired patterns and exceptional durability.',
        'product_category_label' => 'Pegmatite Granite',
        'badge' => 'Mountain Beauty',
        'main_image' => 'assets/marbles/ALPINE_SC_Pegmatite_granite/ALPINE_SC_Pegmatite_granite.jpg',
        'in_stock' => true
    ],
    [
        'name' => 'Calacatta',
        'category' => 'Marble',
        'price' => 2300,
        'short_description' => 'Premium white marble with striking gold and grey veining, perfect for statement pieces.',
        'description' => 'Premium white marble with striking gold and grey veining, perfect for statement pieces.',
        'product_category_label' => 'Natural Marble',
        'badge' => 'New Arrival',
        'main_image' => 'assets/marbles/CALACATTA_Marble/CALACATTA_Marble.jpg',
        'in_stock' => true
    ],
    [
        'name' => 'Deep Blue',
        'category' => 'Quartzite',
        'price' => 1805,
        'short_description' => 'Dramatic deep blue quartzite with swirling patterns, creating oceanic elegance.',
        'description' => 'Dramatic deep blue quartzite with swirling patterns, creating oceanic elegance.',
        'product_category_label' => 'Natural Quartzite',
        'badge' => 'New Arrival',
        'main_image' => 'assets/marbles/DEEP_BLUE_Quartzite/DEEP_BLUE_Quartzite.jpg',
        'in_stock' => true
    ],
    [
        'name' => 'Cristallo Murano',
        'category' => 'Quartzite',
        'price' => 5200,
        'short_description' => 'Transparent white quartzite with glass-like clarity, inspired by Venetian art glass.',
        'description' => 'Transparent white quartzite with glass-like clarity, inspired by Venetian art glass.',
        'product_category_label' => 'Translucent Cristallo',
        'badge' => 'New Arrival',
        'main_image' => 'assets/marbles/Cristallo_Murano_Quartzite/Cristallo_Murano_Quartzite.jpg',
        'in_stock' => true
    ],
    [
        'name' => 'Sandalus',
        'category' => 'Quartzite',
        'price' => 7100,
        'short_description' => 'Organic quartzite with flowing patterns reminiscent of natural landscapes.',
        'description' => 'Organic quartzite with flowing patterns reminiscent of natural landscapes.',
        'product_category_label' => 'Natural Quartzite',
        'badge' => 'Sold Out!!',
        'main_image' => 'assets/marbles/Sandalus_Quartzite/Sandalus_Quartzite.jpg',
        'in_stock' => false
    ],
    [
        'name' => 'Crystal White',
        'category' => 'Quartzite',
        'price' => 6400,
        'short_description' => 'Pure white quartzite with crystalline sparkle, bringing luminous elegance to spaces.',
        'description' => 'Pure white quartzite with crystalline sparkle, bringing luminous elegance to spaces.',
        'product_category_label' => 'Natural Quartzite',
        'badge' => 'Sold Out!!',
        'main_image' => 'assets/marbles/Crystal_White__Quartzite/Crystal_White__Quartzite.jpg',
        'in_stock' => false
    ]
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['migrate'])) {
    try {
        foreach ($productsData as $product) {
            $db->createCountertop($product);
        }
        $message = count($productsData) . ' products migrated successfully!';
        $messageType = 'success';
    } catch (Exception $e) {
        if (function_exists('admin_report_exception')) admin_report_exception($e);
        if (strpos($e->getMessage(), 'UNIQUE constraint failed') !== false) {
            $message = 'Products already exist in database. Clear database first if you want to re-migrate.';
        } else {
            $message = 'Migration error: ' . $e->getMessage();
        }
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
    <title>Migrate Data - Dardini Designs Admin</title>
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

        .content {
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

        .info-box {
            background: #e7f3ff;
            border: 1px solid #b3d9ff;
            border-radius: 5px;
            padding: 15px;
            margin-bottom: 20px;
        }

        .info-box h3 {
            color: #004085;
            margin-bottom: 10px;
        }

        .info-box p {
            color: #004085;
            line-height: 1.6;
            margin-bottom: 10px;
        }

        .product-list {
            background: #f9f9f9;
            border: 1px solid #ddd;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }

        .product-list h4 {
            margin-bottom: 10px;
            color: #333;
        }

        .product-list ul {
            list-style: none;
            columns: 2;
        }

        .product-list li {
            padding: 5px 0;
            color: #666;
        }

        .button-group {
            display: flex;
            gap: 10px;
            margin-top: 30px;
        }

        .btn {
            padding: 12px 20px;
            border: none;
            border-radius: 5px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            text-align: center;
        }

        .btn-migrate {
            background: #28a745;
            color: white;
        }

        .btn-migrate:hover {
            background: #218838;
        }

        .btn-cancel {
            background: #6c757d;
            color: white;
        }

        .btn-cancel:hover {
            background: #5a6268;
        }
    </style>
</head>
<body>
    <div class="admin-container">
        <div class="admin-header">
            <h1>Data Migration</h1>
            <a href="index.php">← Back to Dashboard</a>
        </div>

        <?php if ($message): ?>
            <div class="message <?php echo $messageType; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="content">
            <div class="info-box">
                <h3>Migrate Products from HTML to Database</h3>
                <p>This tool will migrate all countertop products from the HTML gallery to the SQLite database. Once migrated, you can manage products through the admin dashboard.</p>
                <p><strong>Number of products to migrate:</strong> <?php echo count($productsData); ?></p>
            </div>

            <div class="product-list">
                <h4>Products to be migrated:</h4>
                <ul>
                    <?php foreach ($productsData as $product): ?>
                        <li><?php echo htmlspecialchars($product['name']); ?> (<?php echo htmlspecialchars($product['category']); ?>)</li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <form method="POST">
                <div class="button-group">
                    <button type="submit" name="migrate" value="1" class="btn btn-migrate">
                        Migrate All Products
                    </button>
                    <a href="index.php" class="btn btn-cancel">Cancel</a>
                </div>
            </form>

            <div style="margin-top: 30px; padding-top: 20px; border-top: 1px solid #eee;">
                <h3 style="color: #666; margin-bottom: 15px;">What happens next?</h3>
                <ol style="padding-left: 20px; color: #666; line-height: 1.8;">
                    <li>All products will be added to the SQLite database</li>
                    <li>You can then edit, add, or delete products from the admin dashboard</li>
                    <li>The gallery and detail pages will be updated to use the database</li>
                    <li>Existing HTML files can be replaced with PHP files that load from the database</li>
                </ol>
            </div>
        </div>
    </div>
</body>
</html>
