<?php
require_once 'auth.php';
require_once 'db.php';

// Check if user is logged in
requireLogin();

$db = new CountertopsDB();
$message = '';
$messageType = '';

// Define specifications by category
$specificationsByCategory = [
    'Marble' => [
        ['label' => 'Material', 'value' => 'Natural Marble'],
        ['label' => 'Finish', 'value' => 'Polished'],
        ['label' => 'Thickness', 'value' => '3cm (1.25")'],
        ['label' => 'Durability', 'value' => 'Medium'],
        ['label' => 'Maintenance', 'value' => 'Requires sealing'],
    ],
    'Granite' => [
        ['label' => 'Material', 'value' => 'Natural Granite'],
        ['label' => 'Finish', 'value' => 'Polished'],
        ['label' => 'Thickness', 'value' => '3cm (1.25")'],
        ['label' => 'Durability', 'value' => 'High'],
        ['label' => 'Maintenance', 'value' => 'Sealed surface'],
    ],
    'Quartzite' => [
        ['label' => 'Material', 'value' => 'Engineered Quartz'],
        ['label' => 'Finish', 'value' => 'Non-porous'],
        ['label' => 'Thickness', 'value' => '3cm (1.25")'],
        ['label' => 'Durability', 'value' => 'Very High'],
        ['label' => 'Maintenance', 'value' => 'Low maintenance'],
    ],
];

// Handle adding specifications
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_specs'])) {
    try {
        $addedCount = 0;
        $skippedCount = 0;

        // Get all countertops
        $countertops = $db->getAllCountertops();

        foreach ($countertops as $product) {
            // Check if product already has specifications
            $existingSpecs = $db->getSpecifications($product['id']);

            if (!empty($existingSpecs)) {
                $skippedCount++;
                continue; // Skip products that already have specs
            }

            // Get specifications for this category
            $category = $product['category'];
            if (isset($specificationsByCategory[$category])) {
                $order = 0;
                foreach ($specificationsByCategory[$category] as $spec) {
                    $db->addSpecification(
                        $product['id'],
                        $spec['label'],
                        $spec['value'],
                        $order++
                    );
                }
                $addedCount++;
            }
        }

        $message = "Added specifications to $addedCount products. Skipped $skippedCount products that already have specifications.";
        $messageType = 'success';
    } catch (Exception $e) {
        if (function_exists('admin_report_exception')) admin_report_exception($e);
        $message = 'Error: ' . $e->getMessage();
        $messageType = 'error';
    }
}

// Get countertops for preview
$countertops = $db->getAllCountertops();
$productsWithoutSpecs = 0;
$productsWithSpecs = 0;

foreach ($countertops as $product) {
    $specs = $db->getSpecifications($product['id']);
    if (empty($specs)) {
        $productsWithoutSpecs++;
    } else {
        $productsWithSpecs++;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php if (function_exists('admin_error_reporter_script')) admin_error_reporter_script(); ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Batch Add Specifications - Dardini Designs Admin</title>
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
            grid-template-columns: 1fr 1fr;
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

        .specs-preview {
            background: #f9f9f9;
            padding: 20px;
            border-radius: 5px;
            margin-bottom: 20px;
        }

        .specs-preview h3 {
            color: #333;
            margin-bottom: 15px;
            font-size: 1.1rem;
        }

        .category-specs {
            margin-bottom: 20px;
            padding-bottom: 20px;
            border-bottom: 1px solid #ddd;
        }

        .category-specs:last-child {
            border-bottom: none;
        }

        .category-specs h4 {
            color: #b3a08e;
            margin-bottom: 10px;
        }

        .spec-preview {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-bottom: 8px;
            font-size: 0.9rem;
        }

        .spec-label-preview {
            color: #666;
            font-weight: 500;
        }

        .spec-value-preview {
            color: #333;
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
            <h1>Add Specifications</h1>
            <a href="index.php">← Back to Dashboard</a>
        </div>

        <?php if ($message): ?>
            <div class="message <?php echo $messageType; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="info-box">
            <h2>Batch Add Specifications</h2>

            <div class="stats">
                <div class="stat-item">
                    <div class="stat-label">Products Without Specs</div>
                    <div class="stat-value"><?php echo $productsWithoutSpecs; ?></div>
                </div>
                <div class="stat-item">
                    <div class="stat-label">Products With Specs</div>
                    <div class="stat-value"><?php echo $productsWithSpecs; ?></div>
                </div>
            </div>

            <?php if ($productsWithoutSpecs > 0): ?>
                <div class="warning-box">
                    <strong>Note:</strong> This will add default specifications to <?php echo $productsWithoutSpecs; ?> products that don't have specifications yet. Products that already have specifications will be skipped.
                </div>
            <?php endif; ?>

            <div class="specs-preview">
                <h3>Specifications That Will Be Added:</h3>

                <?php foreach ($specificationsByCategory as $category => $specs): ?>
                    <div class="category-specs">
                        <h4><?php echo htmlspecialchars($category); ?></h4>
                        <?php foreach ($specs as $spec): ?>
                            <div class="spec-preview">
                                <div class="spec-label-preview"><?php echo htmlspecialchars($spec['label']); ?></div>
                                <div class="spec-value-preview"><?php echo htmlspecialchars($spec['value']); ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="btn-container">
                <?php if ($productsWithoutSpecs > 0): ?>
                    <form method="POST" style="flex: 1;">
                        <button type="submit" name="add_specs" value="1" class="btn btn-primary" onclick="return confirm('Add specifications to <?php echo $productsWithoutSpecs; ?> products?');">
                            Add Specifications Now
                        </button>
                    </form>
                <?php else: ?>
                    <p style="color: #28a745; font-weight: 500;">✓ All products have specifications!</p>
                <?php endif; ?>
                <a href="index.php" class="btn btn-secondary">Cancel</a>
            </div>
        </div>

        <div class="info-box">
            <h2>Current Product Status</h2>
            <table style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr style="background: #f9f9f9; border-bottom: 2px solid #b3a08e;">
                        <th style="padding: 10px; text-align: left;">Product Name</th>
                        <th style="padding: 10px; text-align: left;">Category</th>
                        <th style="padding: 10px; text-align: center;">Specifications</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($countertops as $product): ?>
                        <?php
                        $specs = $db->getSpecifications($product['id']);
                        $hasSpecs = !empty($specs);
                        $specCount = count($specs);
                        ?>
                        <tr style="border-bottom: 1px solid #eee;">
                            <td style="padding: 10px;"><?php echo htmlspecialchars($product['name']); ?></td>
                            <td style="padding: 10px;"><?php echo htmlspecialchars($product['category']); ?></td>
                            <td style="padding: 10px; text-align: center;">
                                <?php if ($hasSpecs): ?>
                                    <span style="color: #28a745; font-weight: 600;">✓ <?php echo $specCount; ?> spec<?php echo $specCount !== 1 ? 's' : ''; ?></span>
                                <?php else: ?>
                                    <span style="color: #999;">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>
