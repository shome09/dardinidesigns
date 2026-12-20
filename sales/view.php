<?php
require_once '../admin/auth.php';
require_once '../admin/db.php';

// Check if user is logged in
requireSalesLogin();

$db = new CountertopsDB();

if (!isset($_GET['id'])) {
    header('Location: index.php');
    exit;
}

$product = $db->getCountertopById($_GET['id']);
if (!$product) {
    header('Location: index.php');
    exit;
}

$images = $db->getImages($_GET['id']);
$specifications = $db->getSpecifications($_GET['id']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($product['name']); ?> - Sales View</title>
    <link rel="stylesheet" href="/sales/css/sales.css">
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

        .sales-container {
            max-width: 900px;
            margin: 0 auto;
            padding: 30px 20px;
        }

        .sales-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        .sales-header h1 {
            font-size: 2rem;
            color: #b3a08e;
        }

        .sales-badge {
            display: inline-block;
            background: #0c5a7a;
            color: white;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            margin-left: 10px;
        }

        .sales-header a {
            padding: 10px 20px;
            background: #6c757d;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            transition: all 0.3s ease;
        }

        .sales-header a:hover {
            background: #5a6268;
        }

        .view-container {
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        .read-only-info {
            background: #e7f3ff;
            color: #004085;
            padding: 12px;
            border-radius: 5px;
            margin-bottom: 20px;
            border-left: 4px solid #0c5a7a;
            font-size: 0.95rem;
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

        .read-only-value {
            padding: 12px;
            background: #f9f9f9;
            border: 1px solid #ddd;
            border-radius: 5px;
            color: #666;
            min-height: 40px;
            display: flex;
            align-items: center;
            word-break: break-word;
        }

        .read-only-value.textarea {
            min-height: 100px;
            white-space: pre-wrap;
            align-items: flex-start;
            padding-top: 12px;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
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

        .specs-table {
            width: 100%;
            border-collapse: collapse;
            background: #f9f9f9;
            border-radius: 5px;
            overflow: hidden;
        }

        .specs-table th {
            background: #b3a08e;
            color: white;
            padding: 12px;
            text-align: left;
            font-weight: 600;
        }

        .specs-table td {
            padding: 12px;
            border-bottom: 1px solid #ddd;
        }

        .specs-table tbody tr:last-child td {
            border-bottom: none;
        }

        .gallery-container {
            background: #f9f9f9;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 15px;
        }

        .gallery-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: 15px;
            margin-top: 15px;
        }

        .gallery-item {
            background: white;
            border-radius: 4px;
            overflow: hidden;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }

        .gallery-image {
            width: 100%;
            height: 150px;
            object-fit: cover;
            display: block;
        }

        .gallery-caption {
            padding: 8px;
            font-size: 0.85rem;
            color: #666;
            word-break: break-all;
        }

        .badge-group {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            align-items: center;
        }

        .status-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 4px;
            font-size: 0.85rem;
            font-weight: 500;
        }

        .badge-success {
            background: #d4edda;
            color: #155724;
        }

        .badge-warning {
            background: #f8d7da;
            color: #721c24;
        }

        .badge-info {
            background: #cfe2ff;
            color: #084298;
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

        .btn-back {
            background: #6c757d;
            color: white;
        }

        .btn-back:hover {
            background: #5a6268;
        }

        .checkbox-value {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.9rem;
            font-weight: 600;
        }

        .checkbox-value.checked {
            background: #d4edda;
            color: #155724;
        }

        .checkbox-value.unchecked {
            background: #e2e3e5;
            color: #383d41;
        }

        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
            }

            .gallery-grid {
                grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
            }
        }
    </style>
</head>
<body>
    <div class="sales-container">
        <div class="sales-header">
            <div>
                <h1>View: <?php echo htmlspecialchars($product['name']); ?><span class="sales-badge">READ-ONLY</span></h1>
            </div>
            <a href="index.php">← Back to Dashboard</a>
        </div>

        <div class="read-only-info">
            <strong>ℹ️ Read-Only View:</strong> All data is displayed for reference only. No editing is available. Contact admin for modifications.
        </div>

        <div class="view-container">
            <!-- Basic Information -->
            <div class="form-row">
                <div class="form-group">
                    <label>Product Name</label>
                    <div class="read-only-value"><?php echo htmlspecialchars($product['name']); ?></div>
                </div>

                <div class="form-group">
                    <label>Category</label>
                    <div class="read-only-value"><?php echo htmlspecialchars($product['category']); ?></div>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>Price ($)</label>
                    <div class="read-only-value">
                        <?php if ($product['price']): ?>
                            $<?php echo number_format($product['price'], 2); ?>
                        <?php else: ?>
                            <em>Not set</em>
                        <?php endif; ?>
                    </div>
                    <!-- Pricing Display Container (Sales View) -->
                    <div class="pricing-display-container" id="pricingDisplay"></div>
                </div>

                <div class="form-group">
                    <label>Badge</label>
                    <div class="read-only-value"><?php echo !empty($product['badge']) ? htmlspecialchars($product['badge']) : '<em>None</em>'; ?></div>
                </div>
            </div>

            <div class="form-group">
                <label>Product Category Label</label>
                <div class="read-only-value"><?php echo !empty($product['product_category_label']) ? htmlspecialchars($product['product_category_label']) : '<em>Not set</em>'; ?></div>
            </div>

            <div class="form-group">
                <label>Promotional Banner</label>
                <div class="read-only-value"><?php echo !empty($product['promo_banner']) ? htmlspecialchars($product['promo_banner']) : '<em>None</em>'; ?></div>
            </div>

            <div class="form-group">
                <label>Short Description</label>
                <div class="read-only-value textarea"><?php echo !empty($product['short_description']) ? htmlspecialchars($product['short_description']) : '<em>Not set</em>'; ?></div>
            </div>

            <div class="form-group">
                <label>Full Description</label>
                <div class="read-only-value textarea"><?php echo !empty($product['description']) ? htmlspecialchars($product['description']) : '<em>Not set</em>'; ?></div>
            </div>

            <!-- Status Badges -->
            <div class="form-group">
                <label>Status</label>
                <div class="badge-group">
                    <span class="status-badge <?php echo $product['in_stock'] ? 'badge-success' : 'badge-warning'; ?>">
                        <?php echo $product['in_stock'] ? '✓ In Stock' : '✗ Out of Stock'; ?>
                    </span>
                    <span class="status-badge <?php echo ($product['is_hidden'] ?? 0) ? 'badge-info' : 'badge-success'; ?>">
                        <?php echo ($product['is_hidden'] ?? 0) ? '👁️ Hidden' : '👁️ Visible'; ?>
                    </span>
                </div>
            </div>

            <!-- Images Section -->
            <div class="section-title">Images</div>
            <?php if (!empty($images)): ?>
                <div class="gallery-container">
                    <p style="margin-bottom: 10px;"><strong>Product Gallery (<?php echo count($images); ?> image<?php echo count($images) !== 1 ? 's' : ''; ?>)</strong></p>
                    <div class="gallery-grid">
                        <?php foreach ($images as $image): ?>
                            <?php
                                $imagePath = $image['image_path'];
                                if (!str_starts_with($imagePath, '/')) {
                                    $imagePath = '/' . $imagePath;
                                }
                            ?>
                            <div class="gallery-item">
                                <img src="<?php echo htmlspecialchars($imagePath); ?>"
                                     alt="Product image"
                                     class="gallery-image">
                                <div class="gallery-caption"><?php echo htmlspecialchars(basename($imagePath)); ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php else: ?>
                <div class="read-only-value">No images available</div>
            <?php endif; ?>

            <!-- Specifications Section -->
            <div class="section-title">Specifications</div>
            <?php if (!empty($specifications)): ?>
                <table class="specs-table">
                    <thead>
                        <tr>
                            <th>Specification</th>
                            <th>Value</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($specifications as $spec): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($spec['spec_label']); ?></strong></td>
                                <td><?php echo htmlspecialchars($spec['spec_value']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div class="read-only-value">No specifications available</div>
            <?php endif; ?>

            <!-- Additional Details -->
            <div class="section-title">Additional Details</div>
            <div class="form-row">
                <div class="form-group">
                    <label>Product ID</label>
                    <div class="read-only-value"><?php echo htmlspecialchars($product['id']); ?></div>
                </div>

                <div class="form-group">
                    <label>Added Date</label>
                    <div class="read-only-value"><?php echo date('M d, Y H:i:s', strtotime($product['created_at'])); ?></div>
                </div>
            </div>

            <div class="button-group">
                <a href="index.php" class="btn btn-back">← Back to Dashboard</a>
            </div>
        </div>
    </div>

    <script src="/scripts/pricing-calculator.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Fetch pricing data and display breakdown
            const basePrice = <?php echo json_encode($product['price'] ?? 0); ?>;

            if (basePrice && basePrice > 0) {
                fetch('/api/pricing-api.php?action=get_all_pricing')
                    .then(response => response.json())
                    .then(data => {
                        if (data.success && data.pricing) {
                            const pricingData = data.pricing;
                            // Sort by discount percentage (descending)
                            pricingData.sort((a, b) => b.discount_percentage - a.discount_percentage);

                            let html = '<div class="pricing-breakdown">';
                            html += '<h4>User-Type Pricing Breakdown</h4>';
                            html += '<div class="pricing-rows">';

                            pricingData.forEach((pricing, index) => {
                                const discountAmount = (basePrice * pricing.discount_percentage) / 100;
                                const finalPrice = basePrice - discountAmount;

                                // Special handling for trade professional in sales view
                                let userTypeLabel = formatUserType(pricing.role);
                                let badgeText = `-${pricing.discount_percentage.toFixed(0)}%`;
                                let displayPrice = finalPrice.toFixed(2);

                                if (pricing.role === 'trade') {
                                    userTypeLabel = 'Sales Commission';
                                    badgeText = `x${pricing.discount_percentage.toFixed(0)}%`;
                                    displayPrice = discountAmount.toFixed(2);
                                }

                                html += `
                                    <div class="pricing-row">
                                        <div class="pricing-left">
                                            <span class="user-type">${userTypeLabel}</span>
                                        </div>
                                        <div class="pricing-center">
                                            <span class="discount-badge">${badgeText}</span>
                                        </div>
                                        <div class="pricing-right">
                                            <span class="final-price">$${displayPrice}</span>
                                        </div>
                                    </div>
                                `;
                            });

                            html += '</div></div>';
                            document.getElementById('pricingDisplay').innerHTML = html;
                        }
                    })
                    .catch(error => console.error('Error loading pricing:', error));
            }

            function formatUserType(role) {
                const roleMap = {
                    'homeowner': 'Homeowner',
                    'trade': 'Trade Professional',
                    'designer': 'Designer',
                    'builder': 'Builder',
                    'fabricator': 'Fabricator'
                };
                return roleMap[role] || role.charAt(0).toUpperCase() + role.slice(1);
            }
        });
    </script>
</body>
</html>
