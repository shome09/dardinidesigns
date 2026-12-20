<?php

require_once 'auth.php';
requireLogin();





/*
|--------------------------------------------------------------------------
| LOAD API
|--------------------------------------------------------------------------
*/

require_once 'wc_admin_config.php';
require_once 'wc_admin_api.php';
require_once 'wc_admin_helpers.php';

/** Return all descendant IDs for a WooCommerce product category. */
function wc_admin_category_descendant_ids($categories, $parentId)
{
    $parentId = (int) $parentId;
    $descendantIds = [];
    $queue = [$parentId];

    while (!empty($queue)) {
        $currentParent = array_shift($queue);
        foreach ($categories as $category) {
            if ((int) ($category['parent'] ?? 0) === $currentParent) {
                $childId = (int) ($category['id'] ?? 0);
                if ($childId > 0 && !in_array($childId, $descendantIds, true)) {
                    $descendantIds[] = $childId;
                    $queue[] = $childId;
                }
            }
        }
    }

    return $descendantIds;
}

/** Flatten categories into parent-first display order with indentation depth. */
function wc_admin_flatten_category_hierarchy($categories)
{
    $childrenByParent = [];
    foreach ($categories as $category) {
        $parentId = (int) ($category['parent'] ?? 0);
        $childrenByParent[$parentId][] = $category;
    }

    $result = [];
    $visited = [];
    $walk = function ($parentId, $depth) use (&$walk, &$result, &$visited, $childrenByParent) {
        foreach (($childrenByParent[$parentId] ?? []) as $category) {
            $id = (int) ($category['id'] ?? 0);
            if ($id <= 0 || isset($visited[$id])) {
                continue;
            }
            $visited[$id] = true;
            $result[] = ['category' => $category, 'depth' => $depth];
            $walk($id, $depth + 1);
        }
    };

    $walk(0, 0);

    // Keep any unusual/orphaned records visible instead of hiding them.
    foreach ($categories as $category) {
        $id = (int) ($category['id'] ?? 0);
        if ($id > 0 && !isset($visited[$id])) {
            $visited[$id] = true;
            $result[] = ['category' => $category, 'depth' => 0];
            $walk($id, 1);
        }
    }

    return $result;
}

$message = '';
$messageType = '';



/*
|--------------------------------------------------------------------------
| ADD WOOCOMMERCE CATEGORY
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['action']) &&
    $_POST['action'] === 'add_category'
) {



    header('Content-Type: application/json');

    try {

        $name = trim(
            $_POST['category_name'] ?? ''
        );

        $description = trim(
            $_POST['category_description'] ?? ''
        );

        $parentId = isset($_POST['category_parent']) ? (int) $_POST['category_parent'] : 0;


        /*
        |--------------------------------------------------------------------------
        | VALIDATION
        |--------------------------------------------------------------------------
        */

        if ($name === '') {

            echo json_encode([
                'success' => false,
                'message' => 'Category name is required.'
            ]);

            exit;
        }


        if (strlen($name) < 2) {

            echo json_encode([
                'success' => false,
                'message' => 'Category name must be at least 2 characters.'
            ]);

            exit;
        }


        if (strlen($name) > 50) {

            echo json_encode([
                'success' => false,
                'message' => 'Category name must not exceed 50 characters.'
            ]);

            exit;
        }


        $existingCategories = get_categories();
        if (!is_array($existingCategories)) {
            $existingCategories = [];
        }

        if ($parentId > 0) {
            $parentExists = false;
            foreach ($existingCategories as $existingCategory) {
                if ((int) ($existingCategory['id'] ?? 0) === $parentId) {
                    $parentExists = true;
                    break;
                }
            }
            if (!$parentExists) {
                echo json_encode(['success' => false, 'message' => 'Selected parent category was not found.']);
                exit;
            }
        }

        /*
        |--------------------------------------------------------------------------
        | CHECK DUPLICATE CATEGORY
        |--------------------------------------------------------------------------
        */


        if (is_array($existingCategories)) {

            foreach ($existingCategories as $existingCategory) {

                if (
                    strtolower(
                        trim(
                            $existingCategory['name'] ?? ''
                        )
                    )
                    ===
                    strtolower($name)
                ) {

                    echo json_encode([
                        'success' => false,
                        'message' => 'A category with this name already exists.'
                    ]);

                    exit;
                }

            }

        }


        /*
        |--------------------------------------------------------------------------
        | CREATE CATEGORY IN WOOCOMMERCE
        |--------------------------------------------------------------------------
        */

        $result = wc_api(
            'products/categories',
            'POST',
            [
                'name'        => $name,
                'description' => $description,
                'parent'      => $parentId
            ]
        );


        /*
        |--------------------------------------------------------------------------
        | SUCCESS
        |--------------------------------------------------------------------------
        */

        echo json_encode([
            'success' => true,
            'message' => 'Category created successfully.',
            'category' => $result
        ]);

        exit;


    } catch (Throwable $e) {
        if (function_exists('admin_report_exception')) admin_report_exception($e);

        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);

        exit;

    }

}

/*
|--------------------------------------------------------------------------
| UPDATE WOOCOMMERCE CATEGORY
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['action']) &&
    $_POST['action'] === 'update_category'
) {

    header('Content-Type: application/json');

    try {

        $categoryId =
            isset($_POST['category_id'])
                ? (int) $_POST['category_id']
                : 0;

        $name =
            trim(
                $_POST['category_name'] ?? ''
            );

        $description =
            trim(
                $_POST['category_description'] ?? ''
            );

        $parentId = isset($_POST['category_parent']) ? (int) $_POST['category_parent'] : 0;


        /*
        |--------------------------------------------------------------------------
        | VALIDATE ID
        |--------------------------------------------------------------------------
        */

        if (!$categoryId) {

            echo json_encode([
                'success' => false,
                'message' => 'Invalid category ID.'
            ]);

            exit;
        }


        /*
        |--------------------------------------------------------------------------
        | VALIDATE NAME
        |--------------------------------------------------------------------------
        */

        if ($name === '') {

            echo json_encode([
                'success' => false,
                'message' => 'Category name is required.'
            ]);

            exit;
        }


        if (strlen($name) < 2) {

            echo json_encode([
                'success' => false,
                'message' =>
                    'Category name must be at least 2 characters.'
            ]);

            exit;
        }


        if (strlen($name) > 50) {

            echo json_encode([
                'success' => false,
                'message' =>
                    'Category name must not exceed 50 characters.'
            ]);

            exit;
        }


        /*
        |--------------------------------------------------------------------------
        | CHECK DUPLICATE CATEGORY
        |--------------------------------------------------------------------------
        */

        $existingCategories = get_categories();
        if (!is_array($existingCategories)) {
            $existingCategories = [];
        }

        if ($parentId === $categoryId) {
            echo json_encode(['success' => false, 'message' => 'A category cannot be its own parent.']);
            exit;
        }

        $descendantIds = wc_admin_category_descendant_ids($existingCategories, $categoryId);
        if ($parentId > 0 && in_array($parentId, $descendantIds, true)) {
            echo json_encode(['success' => false, 'message' => 'A category cannot be moved inside one of its own child categories.']);
            exit;
        }

        if ($parentId > 0) {
            $parentExists = false;
            foreach ($existingCategories as $existingCategory) {
                if ((int) ($existingCategory['id'] ?? 0) === $parentId) {
                    $parentExists = true;
                    break;
                }
            }
            if (!$parentExists) {
                echo json_encode(['success' => false, 'message' => 'Selected parent category was not found.']);
                exit;
            }
        }

        if (is_array($existingCategories)) {

            foreach ($existingCategories as $existingCategory) {

                $existingId =
                    (int) (
                        $existingCategory['id']
                        ?? 0
                    );

                if (
                    $existingId === $categoryId
                ) {
                    continue;
                }


                $existingName =
                    strtolower(
                        trim(
                            $existingCategory['name']
                            ?? ''
                        )
                    );


                if (
                    $existingName ===
                    strtolower($name)
                ) {

                    echo json_encode([
                        'success' => false,
                        'message' =>
                            'Another category with this name already exists.'
                    ]);

                    exit;
                }

            }

        }


        /*
        |--------------------------------------------------------------------------
        | UPDATE CATEGORY IN WOOCOMMERCE
        |--------------------------------------------------------------------------
        */

        $result =
            wc_api(
                'products/categories/' .
                $categoryId,
                'PUT',
                [
                    'name' =>
                        $name,

                    'description' =>
                        $description,

                    'parent' => $parentId
                ]
            );


        /*
        |--------------------------------------------------------------------------
        | SUCCESS
        |--------------------------------------------------------------------------
        */

        echo json_encode([

            'success' => true,

            'message' =>
                'Category updated successfully.',

            'category' =>
                $result

        ]);

        exit;


    } catch (Throwable $e) {
        if (function_exists('admin_report_exception')) admin_report_exception($e);

        echo json_encode([

            'success' => false,

            'message' =>
                $e->getMessage()

        ]);

        exit;

    }

}

/*
|--------------------------------------------------------------------------
| DELETE WOOCOMMERCE CATEGORY
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['action']) &&
    $_POST['action'] === 'delete_category'
) {


    header('Content-Type: application/json');

    try {

        $categoryId =
            isset($_POST['category_id'])
                ? (int) $_POST['category_id']
                : 0;


        /*
        |--------------------------------------------------------------------------
        | VALIDATE ID
        |--------------------------------------------------------------------------
        */

        if (!$categoryId) {

            echo json_encode([
                'success' => false,
                'message' => 'Invalid category ID.'
            ]);

            exit;
        }


        /*
        |--------------------------------------------------------------------------
        | GET CATEGORY
        |--------------------------------------------------------------------------
        */

        $categories =
            get_categories();


        $category =
            null;


        if (is_array($categories)) {

            foreach ($categories as $item) {

                if (
                    (int) ($item['id'] ?? 0)
                    ===
                    $categoryId
                ) {

                    $category = $item;

                    break;

                }

            }

        }


        /*
        |--------------------------------------------------------------------------
        | CATEGORY NOT FOUND
        |--------------------------------------------------------------------------
        */

        if (!$category) {

            echo json_encode([
                'success' => false,
                'message' => 'Category not found.'
            ]);

            exit;
        }


        /*
        |--------------------------------------------------------------------------
        | PREVENT DELETING CATEGORY WITH CHILD CATEGORIES
        |--------------------------------------------------------------------------
        */

        foreach ($categories as $childCategory) {
            if ((int) ($childCategory['parent'] ?? 0) === $categoryId) {
                echo json_encode([
                    'success' => false,
                    'message' => 'This category has child categories. Move or delete the child categories before deleting this category.'
                ]);
                exit;
            }
        }

        /*
        |--------------------------------------------------------------------------
        | PREVENT DELETING CATEGORY WITH PRODUCTS
        |--------------------------------------------------------------------------
        */

        $productCount =
            (int) (
                $category['count']
                ?? 0
            );


        if ($productCount > 0) {

            echo json_encode([
                'success' => false,
                'message' =>
                    'This category contains ' .
                    $productCount .
                    ' product(s) and cannot be deleted. Please remove the products from this category first.'
            ]);

            exit;
        }


        /*
        |--------------------------------------------------------------------------
        | DELETE CATEGORY
        |--------------------------------------------------------------------------
        */

        $result =
            wc_api(
                'products/categories/' .
                $categoryId,
                'DELETE',
                [
                    'force' => true
                ]
            );


        /*
        |--------------------------------------------------------------------------
        | SUCCESS
        |--------------------------------------------------------------------------
        */

        echo json_encode([

            'success' => true,

            'message' =>
                'Category "' .
                ($category['name'] ?? '') .
                '" deleted successfully.',

            'category' =>
                $result

        ]);

        exit;


    } catch (Throwable $e) {
        if (function_exists('admin_report_exception')) admin_report_exception($e);

        echo json_encode([

            'success' => false,

            'message' =>
                $e->getMessage()

        ]);

        exit;

    }

}

/*
|--------------------------------------------------------------------------
| LOAD WOOCOMMERCE CATEGORIES
|--------------------------------------------------------------------------
*/

$categories = get_categories();

if (!is_array($categories)) {
    $categories = [];
}


/*
|--------------------------------------------------------------------------
| CALCULATE ACTIVE / INACTIVE
|--------------------------------------------------------------------------
*/

$activeCategories   = [];
$inactiveCategories = [];

foreach ($categories as $category) {

    $count = (int) ($category['count'] ?? 0);

    if ($count > 0) {
        $activeCategories[] = $category;
    } else {
        $inactiveCategories[] = $category;
    }

}

$activeCount   = count($activeCategories);
$inactiveCount = count($inactiveCategories);
$displayCategories = wc_admin_flatten_category_hierarchy($categories);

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
        .form-group textarea,
        .form-group select {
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
        /* =========================================================
               EDIT CATEGORY MODAL
               ========================================================= */

            .crp-category-modal {
                position: fixed;
                inset: 0;
                z-index: 99999;
            }

            .crp-category-overlay {
                position: absolute;
                inset: 0;
                background: rgba(0, 0, 0, 0.55);
            }

            .crp-category-popup {
                position: relative;
                z-index: 2;

                width: 500px;
                max-width: calc(100% - 40px);

                margin: 8vh auto 0;

                background: #ffffff;

                padding: 30px;

                border-radius: 8px;

                box-shadow:
                    0 10px 40px rgba(0, 0, 0, 0.2);
            }

            .crp-category-popup h2 {
                margin: 0 0 25px;
            }

            .crp-category-actions {
                display: flex;
                gap: 10px;
                margin-top: 20px;
            }

            .crp-category-actions .btn {
                width: auto;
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
            <a href="products.php">← Back to Dashboard</a>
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

                <form method="POST" id="crp-add-category-form">
                    
                    <div class="form-group">
                        <label for="category_name">Category Name *</label>
                        <input type="text" id="category_name" name="category_name" required
                               placeholder="e.g., Marble, Granite, etc."
                               value="<?php echo htmlspecialchars($_POST['category_name'] ?? ''); ?>"
                               maxlength="50">
                    </div>

                    <div class="form-group">
                        <label for="category_parent">Parent Category</label>
                        <select id="category_parent" name="category_parent">
                            <option value="0">None (Top-level category)</option>
                            <?php foreach ($displayCategories as $categoryRow): ?>
                                <?php $optionCategory = $categoryRow['category']; ?>
                                <option value="<?php echo (int) ($optionCategory['id'] ?? 0); ?>">
                                    <?php echo str_repeat('— ', (int) $categoryRow['depth']) . htmlspecialchars($optionCategory['name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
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
                        <div class="stat-number">
                            <?php echo (int) $activeCount; ?>
                        </div>
                        <div class="stat-label">Active</div>
                    </div>

                    <div class="stat-box">
                        <div class="stat-number">
                            <?php echo (int) $inactiveCount; ?>
                        </div>
                        <div class="stat-label">Inactive</div>
                    </div>

                </div>

                <?php if (!empty($categories)): ?>

                    <div class="category-list">

                        <?php foreach ($displayCategories as $categoryRow): ?>

                            <?php
                            $category = $categoryRow['category'];
                            $categoryDepth = (int) $categoryRow['depth'];
                            $categoryId = (int) ($category['id'] ?? 0);
                            $categoryName = $category['name'] ?? '';
                            $categoryDescription = $category['description'] ?? '';
                            $productCount = (int) ($category['count'] ?? 0);

                            $isActive = $productCount > 0;
                            $parentId = (int) ($category['parent'] ?? 0);
                            $parentName = '';
                            if ($parentId > 0) {
                                foreach ($categories as $parentCategory) {
                                    if ((int) ($parentCategory['id'] ?? 0) === $parentId) {
                                        $parentName = $parentCategory['name'] ?? '';
                                        break;
                                    }
                                }
                            }
                            $descendantIds = wc_admin_category_descendant_ids($categories, $categoryId);
                            ?>

                            <div
                                class="category-item"
                                data-category-id="<?php echo $categoryId; ?>"
                                style="margin-left: <?php echo min($categoryDepth, 6) * 18; ?>px;"
                            >

                                <div class="category-name">

                                    <?php echo htmlspecialchars($categoryName); ?>

                                    <span class="badge <?php echo $isActive ? 'badge-active' : 'badge-inactive'; ?>">
                                        <?php echo $isActive ? 'Active' : 'Inactive'; ?>
                                    </span>

                                </div>

                                <?php if ($parentName !== ''): ?>
                                    <div class="category-desc">Parent: <?php echo htmlspecialchars($parentName, ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php endif; ?>

                                <?php if (!empty($categoryDescription)): ?>

                                    <div class="category-desc">
                                        <?php echo htmlspecialchars($categoryDescription); ?>
                                    </div>

                                <?php endif; ?>

                                <div class="category-meta">

                                    <span>
                                        Products:
                                        <?php echo $productCount; ?>
                                    </span>

                                </div>

                                <div class="category-actions">

                                    <button
                                        type="button"
                                        class="btn-small btn-edit crp-edit-category"
                                        data-category-id="<?php echo $categoryId; ?>"
                                        data-category-name="<?php echo htmlspecialchars(
                                            $categoryName,
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ); ?>"
                                        data-category-description="<?php echo htmlspecialchars(
                                            $categoryDescription,
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ); ?>"
                                        data-category-parent="<?php echo $parentId; ?>"
                                        data-category-descendants="<?php echo htmlspecialchars(implode(',', $descendantIds), ENT_QUOTES, 'UTF-8'); ?>"
                                    >
                                        Edit
                                    </button>

                                    <button
                                        type="button"
                                        class="btn-small btn-delete crp-delete-category"
                                        data-category-id="<?php echo $categoryId; ?>"
                                        data-category-name="<?php echo htmlspecialchars(
                                            $categoryName,
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ); ?>"
                                    >
                                        Delete
                                    </button>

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
    <!-- EDIT CATEGORY MODAL -->

    <div
        id="crp-edit-category-modal"
        class="crp-category-modal"
        style="display:none;"
    >

        <div class="crp-category-overlay"></div>

        <div class="crp-category-popup">

            <h2>Edit Category</h2>


            <form id="crp-edit-category-form">


                <input
                    type="hidden"
                    id="edit_category_id"
                    name="category_id"
                >


                <div class="form-group">

                    <label for="edit_category_name">
                        Category Name *
                    </label>

                    <input
                        type="text"
                        id="edit_category_name"
                        name="category_name"
                        required
                        maxlength="50"
                    >

                </div>


                <div class="form-group">
                    <label for="edit_category_parent">Parent Category</label>
                    <select id="edit_category_parent" name="category_parent">
                        <option value="0">None (Top-level category)</option>
                        <?php foreach ($displayCategories as $categoryRow): ?>
                            <?php $optionCategory = $categoryRow['category']; ?>
                            <option value="<?php echo (int) ($optionCategory['id'] ?? 0); ?>">
                                <?php echo str_repeat('— ', (int) $categoryRow['depth']) . htmlspecialchars($optionCategory['name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">

                    <label for="edit_category_description">
                        Description
                    </label>

                    <textarea
                        id="edit_category_description"
                        name="category_description"
                    ></textarea>

                </div>


                <div class="crp-category-actions">

                    <button
                        type="submit"
                        class="btn btn-submit"
                        id="crp-save-category"
                    >
                        Save Changes
                    </button>

                    <button
                        type="button"
                        class="btn"
                        id="crp-cancel-edit-category"
                    >
                        Cancel
                    </button>

                </div>

            </form>

        </div>

    </div>
    <!-- DELETE CATEGORY MODAL -->

    <div
        id="crp-delete-category-modal"
        class="crp-category-modal"
        style="display:none;"
    >

        <div class="crp-category-overlay"></div>

        <div class="crp-category-popup">

            <h2>Delete Category</h2>

            <p>
                Are you sure you want to delete
                <strong id="crp-delete-category-name"></strong>?
            </p>

            <p style="color:#721c24;">
                This action cannot be undone.
            </p>

            <input
                type="hidden"
                id="delete_category_id"
            >

            <div class="crp-category-actions">

                <button
                    type="button"
                    class="btn btn-delete"
                    id="crp-confirm-delete-category"
                >
                    Yes, Delete
                </button>

                <button
                    type="button"
                    class="btn"
                    id="crp-cancel-delete-category"
                >
                    Cancel
                </button>

            </div>

        </div>

    </div>
    <script src="js/product-categories.js?v=<?php echo time(); ?>"></script>
</body>
</html>
