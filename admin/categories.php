<?php
require_once 'auth.php';
require_once 'db.php';

// Check if user is logged in
requireLogin();

$db = new CountertopsDB();
$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = $_POST['action'] ?? '';

        if ($action === 'add_category') {
            $name = trim($_POST['category_name'] ?? '');
            $description = trim($_POST['category_description'] ?? '');

            if (empty($name)) {
                throw new InvalidArgumentException('Category name is required');
            }

            if (strlen($name) < 2) {
                throw new InvalidArgumentException('Category name must be at least 2 characters');
            }

            if (strlen($name) > 50) {
                throw new InvalidArgumentException('Category name must not exceed 50 characters');
            }

            $result = $db->addCategory($name, $description);
            if (!$result['success']) {
                throw new Exception($result['error']);
            }

            $message = $result['message'];
            $messageType = 'success';
            $_POST = []; // Clear form

        } elseif ($action === 'update_category') {
            $id = $_POST['category_id'] ?? '';
            $name = trim($_POST['category_name'] ?? '');
            $description = trim($_POST['category_description'] ?? '');

            if (empty($id)) {
                throw new InvalidArgumentException('Category ID is required');
            }

            if (empty($name)) {
                throw new InvalidArgumentException('Category name is required');
            }

            $data = [
                'name' => $name,
                'description' => $description
            ];

            $result = $db->updateCategory($id, $data);
            if (!$result['success']) {
                throw new Exception($result['error']);
            }

            $message = $result['message'];
            $messageType = 'success';

        } elseif ($action === 'delete_category') {
            $id = $_POST['category_id'] ?? '';

            if (empty($id)) {
                throw new InvalidArgumentException('Category ID is required');
            }

            $result = $db->deleteCategory($id);
            if (!$result['success']) {
                throw new Exception($result['error']);
            }

            $message = $result['message'];
            $messageType = 'success';

        } elseif ($action === 'restore_category') {
            $id = $_POST['category_id'] ?? '';

            if (empty($id)) {
                throw new InvalidArgumentException('Category ID is required');
            }

            $result = $db->restoreCategory($id);
            if (!$result['success']) {
                throw new Exception($result['error']);
            }

            $message = $result['message'];
            $messageType = 'success';
        }

    } catch (Exception $e) {
        if (function_exists('admin_report_exception')) admin_report_exception($e);
        $message = 'Error: ' . $e->getMessage();
        $messageType = 'error';
    }
}

$allCategories = $db->getAllCategoriesWithInactive();
$activeCategories = $db->getAllCategories();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php if (function_exists('admin_error_reporter_script')) admin_error_reporter_script(); ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Categories - Dardini Designs Admin</title>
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
            display: grid;
            grid-template-columns: 1fr 2fr;
            gap: 20px;
        }

        .form-container,
        .list-container {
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

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #333;
        }

        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-family: inherit;
            font-size: 1rem;
        }

        .form-group input:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #b3a08e;
            box-shadow: 0 0 0 3px rgba(179, 160, 142, 0.1);
        }

        .form-group textarea {
            resize: vertical;
            min-height: 80px;
        }

        .btn {
            padding: 12px 20px;
            border: none;
            border-radius: 5px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .btn-submit {
            width: 100%;
            background: #b3a08e;
            color: white;
        }

        .btn-submit:hover {
            background: #a58877;
        }

        .section-title {
            font-size: 1.3rem;
            font-weight: 600;
            color: #b3a08e;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #b3a08e;
        }

        .category-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .category-item {
            padding: 15px;
            background: #f9f9f9;
            border: 1px solid #e8e6e1;
            border-radius: 6px;
            transition: all 0.3s ease;
        }

        .category-item:hover {
            background: #faf9f7;
            border-color: #b3a08e;
            box-shadow: 0 2px 6px rgba(179, 160, 142, 0.1);
        }

        .category-name {
            font-size: 1.1rem;
            font-weight: 600;
            color: #333;
            margin-bottom: 5px;
        }

        .category-desc {
            font-size: 0.9rem;
            color: #666;
            margin-bottom: 10px;
        }

        .category-meta {
            display: flex;
            gap: 15px;
            font-size: 0.85rem;
            color: #999;
            margin-bottom: 10px;
        }

        .category-actions {
            display: flex;
            gap: 10px;
        }

        .btn-small {
            padding: 6px 12px;
            font-size: 0.85rem;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .btn-edit {
            background: #0c5a7a;
            color: white;
        }

        .btn-edit:hover {
            background: #083d52;
        }

        .btn-delete {
            background: #dc3545;
            color: white;
        }

        .btn-delete:hover {
            background: #c82333;
        }

        .btn-restore {
            background: #28a745;
            color: white;
        }

        .btn-restore:hover {
            background: #218838;
        }

        .badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .badge-active {
            background: #d4edda;
            color: #155724;
        }

        .badge-inactive {
            background: #f8d7da;
            color: #721c24;
        }

        .empty-state {
            text-align: center;
            padding: 40px;
            color: #999;
        }

        .empty-state p {
            font-size: 1.1rem;
            margin-bottom: 20px;
        }

        .stats {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            margin-bottom: 20px;
        }

        .stat-box {
            background: #f9f9f9;
            padding: 15px;
            border-radius: 6px;
            text-align: center;
            border: 1px solid #e8e6e1;
        }

        .stat-number {
            font-size: 2rem;
            font-weight: 600;
            color: #b3a08e;
        }

        .stat-label {
            font-size: 0.9rem;
            color: #666;
            margin-top: 5px;
        }

        @media (max-width: 768px) {
            .content {
                grid-template-columns: 1fr;
            }

            .admin-header {
                flex-direction: column;
                text-align: center;
                gap: 15px;
            }

            .category-actions {
                flex-wrap: wrap;
            }
        }
    </style>
</head>
<body>
    <div class="admin-container">
        <div class="admin-header">
            <h1>Manage Slab Categories</h1>
            <a href="index.php">← Back to Dashboard</a>
        </div>

        <?php if ($message): ?>
            <div class="message <?php echo $messageType; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="content">
            <!-- Add/Edit Form -->
            <div class="form-container">
                <div class="section-title">Add New Category</div>

                <form method="POST">
                    <input type="hidden" name="action" value="add_category">

                    <div class="form-group">
                        <label for="category_name">Category Name *</label>
                        <input type="text" id="category_name" name="category_name" required
                               placeholder="e.g., Marble, Granite, etc."
                               value="<?php echo htmlspecialchars($_POST['category_name'] ?? ''); ?>"
                               maxlength="50">
                    </div>

                    <div class="form-group">
                        <label for="category_description">Description</label>
                        <textarea id="category_description" name="category_description"
                                  placeholder="Optional description for this category"><?php echo htmlspecialchars($_POST['category_description'] ?? ''); ?></textarea>
                    </div>

                    <button type="submit" class="btn btn-submit">Add Category</button>
                </form>
            </div>

            <!-- Categories List -->
            <div class="list-container">
                <div class="section-title">Existing Categories</div>

                <div class="stats">
                    <div class="stat-box">
                        <div class="stat-number"><?php echo count($activeCategories); ?></div>
                        <div class="stat-label">Active</div>
                    </div>
                    <div class="stat-box">
                        <div class="stat-number"><?php echo count($allCategories) - count($activeCategories); ?></div>
                        <div class="stat-label">Inactive</div>
                    </div>
                </div>

                <?php if (!empty($allCategories)): ?>
                    <div class="category-list">
                        <?php foreach ($allCategories as $category): ?>
                            <div class="category-item">
                                <div class="category-name">
                                    <?php echo htmlspecialchars($category['name']); ?>
                                    <span class="badge <?php echo $category['is_active'] ? 'badge-active' : 'badge-inactive'; ?>">
                                        <?php echo $category['is_active'] ? 'Active' : 'Inactive'; ?>
                                    </span>
                                </div>

                                <?php if (!empty($category['description'])): ?>
                                    <div class="category-desc">
                                        <?php echo htmlspecialchars($category['description']); ?>
                                    </div>
                                <?php endif; ?>

                                <div class="category-meta">
                                    <span>Order: <?php echo $category['display_order']; ?></span>
                                    <span>Created: <?php echo date('M d, Y', strtotime($category['created_at'])); ?></span>
                                </div>

                                <div class="category-actions">
                                    <?php if ($category['is_active']): ?>
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="action" value="delete_category">
                                            <input type="hidden" name="category_id" value="<?php echo $category['id']; ?>">
                                            <button type="submit" class="btn-small btn-delete"
                                                    onclick="return confirm('Are you sure you want to delete this category?');">
                                                Delete
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="action" value="restore_category">
                                            <input type="hidden" name="category_id" value="<?php echo $category['id']; ?>">
                                            <button type="submit" class="btn-small btn-restore">
                                                Restore
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <p>No categories yet. Create your first category!</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>
