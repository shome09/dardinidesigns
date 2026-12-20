<?php
require_once 'auth.php';
require_once 'db.php';
require_once __DIR__ . '/../includes/countertops-loader.php';

// Check if user is logged in
requireLogin();

$db = new CountertopsDB();
$message = '';
$messageType = '';

// Get all categories
$categoryRows = $db->getAllCategories();
$allCategories = array_map(fn($cat) => $cat['name'], $categoryRows);

// Get selected category (default to first category)
$selectedCategory = $_GET['category'] ?? (count($allCategories) > 0 ? $allCategories[0] : 'all');

// Get countertops for selected category
if ($selectedCategory === 'all') {
    $countertops = $db->getAllCountertops('category ASC, category_display_order ASC');
} else {
    $countertops = $db->getCountertopsFiltered(
        ['category' => $selectedCategory],
        'category_display_order ASC'
    );
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php if (function_exists('admin_error_reporter_script')) admin_error_reporter_script(); ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reorder Gallery - Dardini Designs Admin</title>
    <link rel="stylesheet" href="css/filters.css">
    <style>
        .reorder-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 30px 20px;
        }

        .reorder-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        .reorder-header h1 {
            font-size: 2rem;
            color: #b3a08e;
            margin: 0;
        }

        .reorder-actions {
            display: flex;
            gap: 10px;
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            font-size: 0.95rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
        }

        .btn-primary {
            background: #28a745;
            color: white;
        }

        .btn-primary:hover {
            background: #218838;
        }

        .btn-secondary {
            background: #6c757d;
            color: white;
        }

        .btn-secondary:hover {
            background: #5a6268;
        }

        .btn-info {
            background: #17a2b8;
            color: white;
        }

        .btn-info:hover {
            background: #138496;
        }

        .category-selector {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }

        .category-selector label {
            display: block;
            margin-bottom: 10px;
            font-weight: 600;
            color: #333;
        }

        .category-selector select {
            padding: 10px 15px;
            border: 2px solid #b3a08e;
            border-radius: 5px;
            font-size: 0.95rem;
            min-width: 200px;
        }

        .reorder-list {
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            overflow: hidden;
        }

        .slab-item {
            display: flex;
            align-items: center;
            padding: 15px;
            border-bottom: 1px solid #eee;
            cursor: grab;
            transition: all 0.2s ease;
            background: white;
        }

        .slab-item:hover {
            background: #f9f9f9;
        }

        .slab-item.dragging {
            opacity: 0.5;
            background: #e8e8e8;
        }

        .drag-handle {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 30px;
            height: 30px;
            margin-right: 15px;
            color: #b3a08e;
            font-weight: bold;
            font-size: 1.3rem;
            cursor: grab;
        }

        .drag-handle:active {
            cursor: grabbing;
        }

        .slab-preview {
            width: 60px;
            height: 60px;
            margin-right: 15px;
            border-radius: 5px;
            overflow: hidden;
            background: #f0f0f0;
        }

        .slab-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .slab-info {
            flex: 1;
        }

        .slab-name {
            font-weight: 600;
            color: #333;
            margin-bottom: 5px;
        }

        .slab-category {
            font-size: 0.85rem;
            color: #b3a08e;
            text-transform: uppercase;
        }

        .slab-order {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-left: auto;
            font-weight: 600;
            color: #666;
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
            color: #004085;
        }

        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #999;
        }

        .empty-state h3 {
            color: #666;
            margin-bottom: 10px;
        }

        @media (max-width: 768px) {
            .reorder-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }

            .reorder-actions {
                width: 100%;
            }

            .reorder-actions .btn {
                flex: 1;
            }

            .slab-item {
                flex-direction: column;
                align-items: flex-start;
            }

            .slab-preview {
                margin-right: 0;
                margin-bottom: 10px;
            }

            .slab-order {
                margin-left: 0;
                margin-top: 10px;
            }
        }
    </style>
</head>
<body>
    <div class="reorder-container">
        <!-- Header -->
        <div class="reorder-header">
            <h1>Reorder Gallery</h1>
            <div class="reorder-actions">
                <a href="index.php" class="btn btn-secondary">Back to Dashboard</a>
            </div>
        </div>

        <!-- Messages -->
        <?php if ($message): ?>
            <div class="message <?php echo $messageType; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <!-- Info Box -->
        <div class="info-box">
            <strong>How it works:</strong> Drag and drop slab items to reorder them. The order you set here determines how slabs appear in the public gallery (featured view). Click "Save Order" to apply changes.
        </div>

        <!-- Category Selector -->
        <div class="category-selector">
            <label for="category-select">Select Category:</label>
            <select id="category-select" onchange="window.location.href='?category=' + encodeURIComponent(this.value)">
                <option value="all">All Slabs</option>
                <?php foreach ($allCategories as $cat): ?>
                    <option value="<?php echo urlencode($cat); ?>" <?php echo $selectedCategory === $cat ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($cat); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Reorder List -->
        <div class="reorder-list" id="slab-list">
            <?php if (count($countertops) === 0): ?>
                <div class="empty-state">
                    <h3>No slabs found</h3>
                    <p>There are no slabs in this category yet.</p>
                </div>
            <?php else: ?>
                <?php foreach ($countertops as $index => $slab): ?>
                    <div class="slab-item" draggable="true" data-id="<?php echo $slab['id']; ?>">
                        <div class="drag-handle">≡</div>
                        <div class="slab-preview">
                            <?php if ($slab['main_image']): ?>
                                <img src="<?php echo esc($slab['main_image']); ?>" alt="<?php echo esc($slab['name']); ?>">
                            <?php else: ?>
                                <div style="display: flex; align-items: center; justify-content: center; height: 100%; color: #999;">No Image</div>
                            <?php endif; ?>
                        </div>
                        <div class="slab-info">
                            <div class="slab-name"><?php echo esc($slab['name']); ?></div>
                            <div class="slab-category"><?php echo esc($slab['category']); ?></div>
                        </div>
                        <div class="slab-order">
                            <span>#<span class="order-number"><?php echo $index + 1; ?></span></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Save Button -->
        <div style="margin-top: 30px; text-align: center;">
            <button class="btn btn-primary" onclick="saveGalleryOrder()" style="font-size: 1rem; padding: 12px 40px;">
                Save Order
            </button>
        </div>
    </div>

    <script>
        let draggedElement = null;

        // Drag and drop functionality
        document.addEventListener('dragstart', (e) => {
            if (e.target.classList.contains('slab-item')) {
                draggedElement = e.target;
                e.target.classList.add('dragging');
                e.dataTransfer.effectAllowed = 'move';
            }
        });

        document.addEventListener('dragover', (e) => {
            e.preventDefault();
            const slabList = document.getElementById('slab-list');
            const draggingItem = document.querySelector('.slab-item.dragging');
            const afterElement = getDragAfterElement(slabList, e.clientY);

            if (afterElement == null) {
                slabList.appendChild(draggingItem);
            } else {
                slabList.insertBefore(draggingItem, afterElement);
            }
        });

        document.addEventListener('dragend', (e) => {
            if (e.target.classList.contains('slab-item')) {
                e.target.classList.remove('dragging');
                updateOrderNumbers();
            }
        });

        function getDragAfterElement(container, y) {
            const draggableElements = [...container.querySelectorAll('.slab-item:not(.dragging)')];

            return draggableElements.reduce((closest, child) => {
                const box = child.getBoundingClientRect();
                const offset = y - box.top - box.height / 2;

                if (offset < 0 && offset > closest.offset) {
                    return { offset: offset, element: child };
                } else {
                    return closest;
                }
            }, { offset: Number.NEGATIVE_INFINITY }).element;
        }

        function updateOrderNumbers() {
            const items = document.querySelectorAll('.slab-item');
            items.forEach((item, index) => {
                item.querySelector('.order-number').textContent = index + 1;
            });
        }

        async function saveGalleryOrder() {
            const items = document.querySelectorAll('.slab-item');
            const orderData = [];

            items.forEach((item, index) => {
                orderData.push({
                    id: item.dataset.id,
                    order: index + 1
                });
            });

            try {
                const response = await fetch('/api/update-gallery-order.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({ slabs: orderData })
                });

                const data = await response.json();

                if (data.success) {
                    alert('Gallery order saved successfully!');
                } else {
                    alert('Error saving order: ' + data.message);
                }
            } catch (error) {
                alert('Error saving gallery order: ' + error.message);
            }
        }

    </script>
</body>
</html>
