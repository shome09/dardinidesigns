<?php
require_once 'config.php';
require_once 'auth.php';
require_once 'lang.php';
require_once __DIR__ . '/includes/category_tree.php';
require_once __DIR__ . '/includes/woo_taxonomy.php';

requireRole('admin');
try {
    dimsRequireTaxonomySchema($conn);
} catch (RuntimeException $error) {
    http_response_code(503);
    echo '<h1>Category setup required</h1><p>' . htmlspecialchars($error->getMessage(), ENT_QUOTES, 'UTF-8') . '</p>';
    exit;
}
if (empty($_SESSION['woo_taxonomy_sync_csrf'])) $_SESSION['woo_taxonomy_sync_csrf'] = bin2hex(random_bytes(32));
$message = '';
$messageType = 'success';
$selectedCategoryId = (int) ($_GET['category_id'] ?? $_POST['category_id'] ?? 0);

if (!empty($_GET['taxonomy_sync'])) {
    $summary = json_decode((string) $_GET['taxonomy_sync'], true) ?: [];
    $message = sprintf(
        'WooCommerce hierarchy sync complete: %d created, %d renamed, %d moved, %d reactivated, %d deactivated, %d inventory assignments and %d conflicts.',
        (int) ($summary['created'] ?? 0), (int) ($summary['renamed'] ?? 0), (int) ($summary['moved'] ?? 0),
        (int) ($summary['reactivated'] ?? 0), (int) ($summary['deactivated'] ?? 0),
        (int) ($summary['assigned'] ?? 0), (int) ($summary['conflicts'] ?? 0)
    );
    if (!empty($summary['assignment_error'])) {
        $message .= ' Category hierarchy saved, but inventory reassignment failed: ' . $summary['assignment_error'];
        $messageType = 'error';
    } elseif (!empty($summary['unresolved_product_ids'])) {
        $message .= ' Unresolved Woo product IDs: ' . implode(', ', $summary['unresolved_product_ids']);
        $messageType = 'error';
    }
} elseif (!empty($_GET['taxonomy_sync_error'])) {
    $message = (string) $_GET['taxonomy_sync_error'];
    $messageType = 'error';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        if (!hash_equals($_SESSION['woo_taxonomy_sync_csrf'], (string) ($_POST['csrf_token'] ?? ''))) throw new InvalidArgumentException('Session expired. Please try again.');
        if ($_POST['action'] === 'add_category') {
            $name = preg_replace('/\s+/u', ' ', trim((string) ($_POST['category_name'] ?? '')));
            $parentId = (int) ($_POST['parent_id'] ?? 0) ?: null;
            if ($name === '') throw new InvalidArgumentException('Category name is required.');
            if ($parentId) {
                $parent = $conn->prepare('SELECT is_woo_managed FROM categories WHERE id=? AND is_active=1');
                $parent->bind_param('i', $parentId);
                $parent->execute();
                $parentRow = $parent->get_result()->fetch_assoc();
                $parent->close();
                if (!$parentRow) throw new InvalidArgumentException('Parent category does not exist.');
                if ((int) $parentRow['is_woo_managed'] === 1) throw new InvalidArgumentException('Local categories cannot be added inside a WooCommerce-managed tree.');
            }
            $insert = $conn->prepare('INSERT INTO categories(parent_id,name,description,display_order,is_active,is_woo_managed,wholesale_margin_percent,builder_markup_percent,designer_markup_percent,homeowner_markup_percent) VALUES(?,?,?, ?,1,0,?,?,?,?)');
            $description = trim((string) ($_POST['category_description'] ?? ''));
            $order = (int) ($_POST['display_order'] ?? 0);
            $margins = [];
            foreach (['wholesale_margin_percent','builder_markup_percent','designer_markup_percent','homeowner_markup_percent'] as $field) $margins[] = $_POST[$field] === '' ? null : (float) $_POST[$field];
            $insert->bind_param('issidddd', $parentId, $name, $description, $order, $margins[0], $margins[1], $margins[2], $margins[3]);
            $insert->execute();
            $selectedCategoryId = (int) $conn->insert_id;
            $insert->close();
            $message = 'Local category created.';
        } elseif ($_POST['action'] === 'update_category') {
            $categoryId = (int) $_POST['category_id'];
            $check = $conn->prepare('SELECT is_woo_managed FROM categories WHERE id=?');
            $check->bind_param('i', $categoryId);
            $check->execute();
            $category = $check->get_result()->fetch_assoc();
            $check->close();
            if (!$category) throw new InvalidArgumentException('Category does not exist.');
            $margins = [];
            foreach (['wholesale_margin_percent','builder_markup_percent','designer_markup_percent','homeowner_markup_percent'] as $field) $margins[] = $_POST[$field] === '' ? null : (float) $_POST[$field];
            if ((int) $category['is_woo_managed'] === 1) {
                $update = $conn->prepare('UPDATE categories SET wholesale_margin_percent=?,builder_markup_percent=?,designer_markup_percent=?,homeowner_markup_percent=?,updated_at=NOW() WHERE id=?');
                $update->bind_param('ddddi', $margins[0], $margins[1], $margins[2], $margins[3], $categoryId);
            } else {
                $name = preg_replace('/\s+/u', ' ', trim((string) $_POST['category_name']));
                $parentId = (int) ($_POST['parent_id'] ?? 0) ?: null;
                if ($name === '') throw new InvalidArgumentException('Category name is required.');
                if ($parentId) {
                    $parent = $conn->prepare('SELECT is_woo_managed FROM categories WHERE id=? AND is_active=1');
                    $parent->bind_param('i', $parentId);
                    $parent->execute();
                    $parentRow = $parent->get_result()->fetch_assoc();
                    $parent->close();
                    if (!$parentRow || (int) $parentRow['is_woo_managed']) throw new InvalidArgumentException('Select an active local parent.');
                }
                if ($parentId === $categoryId || in_array($parentId, dimsCategoryDescendantIds($conn, $categoryId), true)) throw new InvalidArgumentException('A category cannot be moved inside itself.');
                $update = $conn->prepare('UPDATE categories SET parent_id=?,name=?,description=?,display_order=?,wholesale_margin_percent=?,builder_markup_percent=?,designer_markup_percent=?,homeowner_markup_percent=?,updated_at=NOW() WHERE id=?');
                $description = trim((string) ($_POST['category_description'] ?? ''));
                $order = (int) ($_POST['display_order'] ?? 0);
                $update->bind_param('issiddddi', $parentId, $name, $description, $order, $margins[0], $margins[1], $margins[2], $margins[3], $categoryId);
            }
            $update->execute();
            $update->close();
            $message = 'Category settings updated.';
        } elseif ($_POST['action'] === 'deactivate_category') {
            $categoryId = (int) $_POST['category_id'];
            $update = $conn->prepare('UPDATE categories SET is_active=0 WHERE id=? AND is_woo_managed=0');
            $update->bind_param('i', $categoryId);
            $update->execute();
            $update->close();
            $message = 'Local category deactivated.';
        } elseif ($_POST['action'] === 'add_custom_field') {
            $categoryId = (int) $_POST['category_id'];
            $fieldName = trim(strtolower(preg_replace('/[^a-z0-9]+/i', '_', (string) $_POST['field_name'])), '_');
            $label = trim((string) $_POST['field_label']);
            if ($fieldName === '' || $label === '') throw new InvalidArgumentException('Field name and label are required.');
            $insert = $conn->prepare("INSERT INTO category_custom_fields(category_id,subcategory_id,field_name,field_label,field_type,field_options,default_value,field_order,is_required,is_active) VALUES(?,NULL,?,?,?,?,?,?,?,1)");
            $type = (string) ($_POST['field_type'] ?? 'text');
            $options = trim((string) ($_POST['field_options'] ?? '')) ?: null;
            $default = (string) ($_POST['default_value'] ?? '');
            $order = (int) ($_POST['field_order'] ?? 0);
            $required = isset($_POST['is_required']) ? 1 : 0;
            $insert->bind_param('isssssii', $categoryId, $fieldName, $label, $type, $options, $default, $order, $required);
            $insert->execute();
            $insert->close();
            $message = 'Specification field added.';
        }
    } catch (Throwable $error) {
        $message = $error->getMessage();
        $messageType = 'error';
    }
}

$tree = dimsCategoryTreeOptions(dimsCategoryTreeRows($conn, false));
$selected = null;
if ($selectedCategoryId > 0) {
    $stmt = $conn->prepare('SELECT * FROM categories WHERE id=?');
    $stmt->bind_param('i', $selectedCategoryId);
    $stmt->execute();
    $selected = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}
?>
<!doctype html>
<html lang="<?php echo getCurrentLanguage(); ?>">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Category Tree</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body{font-family:Arial,sans-serif;background:#f5f5f5;margin:0}.container{max-width:1400px;margin:30px auto;padding:20px}.toolbar,.grid{display:flex;gap:20px;align-items:flex-start}.toolbar{justify-content:space-between;align-items:center}.tree,.card{background:#fff;border-radius:8px;padding:20px;box-shadow:0 2px 8px #0001}.tree{width:38%}.card{flex:1}.node{display:block;padding:9px;border-bottom:1px solid #eee;text-decoration:none;color:#333}.node.active{background:#fff7df;color:#8a6b00}.badge{font-size:11px;color:#777}.alert{padding:12px;margin:15px 0;border-radius:5px;background:#e8f5e9}.alert.error{background:#ffebee;color:#a00}label{display:block;margin-top:12px;font-weight:600}input,select,textarea{width:100%;box-sizing:border-box;padding:9px;margin-top:4px}.btn{border:0;border-radius:4px;padding:10px 14px;background:#d4af37;color:#111;cursor:pointer;text-decoration:none;display:inline-block}.danger{background:#b3261e;color:#fff}.muted{color:#777}.field{border-top:1px solid #eee;padding:8px 0}@media(max-width:800px){.grid{display:block}.tree{width:auto;margin-bottom:20px}}
    </style>
</head>
<body>
<?php require_once 'includes/navigation.php'; ?>
<div class="container">
    <div class="toolbar"><h1>Category Hierarchy</h1><form method="post" action="sync_woocommerce_taxonomy.php" onsubmit="return confirm('Mirror the complete WooCommerce category hierarchy in DIMS?')"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['woo_taxonomy_sync_csrf']); ?>"><button class="btn"><i class="fas fa-sync"></i> Sync Woo Hierarchy</button></form></div>
    <?php if ($message): ?><div class="alert <?php echo $messageType; ?>"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
    <div class="grid">
        <div class="tree"><h2>Tree</h2><p><a class="btn" href="manage_categories.php">Create local category</a></p>
            <?php foreach ($tree as $node): ?><a class="node <?php echo $selectedCategoryId === (int) $node['id'] ? 'active' : ''; ?>" style="padding-left:<?php echo 9 + (int) $node['depth'] * 22; ?>px" href="?category_id=<?php echo (int) $node['id']; ?>"><?php echo htmlspecialchars($node['name']); ?> <?php if ((int) ($node['is_woo_managed'] ?? 0)): ?><span class="badge">Woo</span><?php endif; ?><?php if (!(int) $node['is_active']): ?><span class="badge">inactive</span><?php endif; ?></a><?php endforeach; ?>
        </div>
        <div class="card">
            <?php if ($selected): ?>
                <h2><?php echo htmlspecialchars(dimsCategoryBreadcrumb($conn, $selectedCategoryId)); ?></h2>
                <p class="muted"><?php echo (int) $selected['is_woo_managed'] ? 'Structure managed by WooCommerce. Pricing and specifications remain editable here.' : 'Local DIMS category.'; ?></p>
                <form method="post"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['woo_taxonomy_sync_csrf']); ?>"><input type="hidden" name="action" value="update_category"><input type="hidden" name="category_id" value="<?php echo $selectedCategoryId; ?>">
                    <label>Name<input name="category_name" value="<?php echo htmlspecialchars($selected['name']); ?>" <?php echo (int) $selected['is_woo_managed'] ? 'readonly' : ''; ?>></label>
                    <label>Parent<select name="parent_id" <?php echo (int) $selected['is_woo_managed'] ? 'disabled' : ''; ?>><option value="">Root</option><?php foreach ($tree as $node): if ((int) $node['id'] === $selectedCategoryId) continue; ?><option value="<?php echo $node['id']; ?>" <?php echo (int) $selected['parent_id'] === (int) $node['id'] ? 'selected' : ''; ?>><?php echo str_repeat('— ', (int) $node['depth']) . htmlspecialchars($node['name']); ?></option><?php endforeach; ?></select></label>
                    <label>Description<textarea name="category_description" <?php echo (int) $selected['is_woo_managed'] ? 'readonly' : ''; ?>><?php echo htmlspecialchars($selected['description'] ?? ''); ?></textarea></label>
                    <label>Display order<input type="number" name="display_order" value="<?php echo (int) $selected['display_order']; ?>"></label>
                    <?php foreach (['wholesale_margin_percent'=>'Wholesale margin %','builder_markup_percent'=>'Builder markup %','designer_markup_percent'=>'Designer markup %','homeowner_markup_percent'=>'Homeowner markup %'] as $key=>$label): ?><label><?php echo $label; ?> <span class="muted">(blank inherits)</span><input type="number" step="0.01" name="<?php echo $key; ?>" value="<?php echo htmlspecialchars((string) $selected[$key]); ?>"></label><?php endforeach; ?>
                    <p><button class="btn">Save settings</button></p>
                </form>
                <?php if (!(int) $selected['is_woo_managed']): ?><form method="post" onsubmit="return confirm('Deactivate this local category?')"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['woo_taxonomy_sync_csrf']); ?>"><input type="hidden" name="action" value="deactivate_category"><input type="hidden" name="category_id" value="<?php echo $selectedCategoryId; ?>"><button class="btn danger">Deactivate</button></form><?php endif; ?>
                <h3>Inherited specification fields</h3><?php foreach (dimsCategoryFields($conn, $selectedCategoryId) as $field): ?><div class="field"><?php echo htmlspecialchars($field['field_label']); ?> <span class="badge"><?php echo htmlspecialchars($field['field_name']); ?></span></div><?php endforeach; ?>
                <h3>Add field to this node</h3><form method="post"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['woo_taxonomy_sync_csrf']); ?>"><input type="hidden" name="action" value="add_custom_field"><input type="hidden" name="category_id" value="<?php echo $selectedCategoryId; ?>"><label>Name<input name="field_name" required></label><label>Label<input name="field_label" required></label><label>Type<select name="field_type"><option>text</option><option>textarea</option><option>number</option><option>date</option><option>select</option></select></label><label>Options (JSON array)<input name="field_options" placeholder='["Option one","Option two"]'></label><label>Default value<input name="default_value"></label><label>Display order<input type="number" name="field_order" value="0"></label><label><input style="width:auto" type="checkbox" name="is_required"> Required</label><button class="btn">Add field</button></form>
            <?php else: ?>
                <h2>Create local category</h2><form method="post"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['woo_taxonomy_sync_csrf']); ?>"><input type="hidden" name="action" value="add_category"><label>Name<input name="category_name" required></label><label>Parent<select name="parent_id"><option value="">Root</option><?php foreach ($tree as $node): if ((int) ($node['is_woo_managed'] ?? 0)) continue; ?><option value="<?php echo $node['id']; ?>"><?php echo str_repeat('— ', (int) $node['depth']) . htmlspecialchars($node['name']); ?></option><?php endforeach; ?></select></label><label>Description<textarea name="category_description"></textarea></label><input type="hidden" name="display_order" value="0"><?php foreach (['wholesale_margin_percent','builder_markup_percent','designer_markup_percent','homeowner_markup_percent'] as $key): ?><input type="hidden" name="<?php echo $key; ?>" value=""><?php endforeach; ?><button class="btn">Create</button></form>
            <?php endif; ?>
        </div>
    </div>
</div></body></html>
