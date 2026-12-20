<?php

require_once 'config.php';
require_once 'auth.php';
require_once 'includes/container_filter.php';

requireAnyRole(['admin', 'manager']);

$user = getCurrentUser();
if (empty($_SESSION['quick_add_inventory_csrf'])) {
    $_SESSION['quick_add_inventory_csrf'] = bin2hex(random_bytes(32));
}

$containers = dimsGetContainerFilterOptions($conn);
require_once __DIR__ . '/includes/category_tree.php';
$categories = dimsCategoryTreeOptions(dimsCategoryTreeRows($conn));
foreach ($categories as &$categoryOption) $categoryOption['name'] = dimsCategoryBreadcrumb($conn, (int) $categoryOption['id']);
unset($categoryOption);
$items = $conn->query("
    SELECT qai.id, qai.stock_id, qai.matched_stock_id, qai.matched_inventory_product,
           qai.freight_id, qai.container_number,
           qai.category_id, qai.product_name, qai.quantity,
           CASE WHEN qai.status = 'pending' AND ms.id IS NOT NULL AND ms.is_sold = 0
                THEN ms.landed_cost ELSE qai.unit_cost END AS unit_cost,
           qai.added_date, qai.status, qai.created_at, qai.inserted_at,
           c.name AS category_name
    FROM quick_add_items qai
    LEFT JOIN categories c ON c.id = qai.category_id
    LEFT JOIN stock ms ON ms.id = qai.matched_stock_id
    WHERE qai.status IN ('pending', 'inserted')
    ORDER BY qai.added_date DESC, qai.created_at DESC, qai.id DESC
")->fetch_all(MYSQLI_ASSOC);
$pendingItems = array_values(array_filter($items, static fn($item) => $item['status'] === 'pending'));
$insertedItems = array_values(array_filter($items, static fn($item) => $item['status'] === 'inserted'));

function renderQuickAddProductSearch($inputId, $costId) {
    $optionsId = $inputId . '_options';
    ?>
    <div class="product-search" data-product-search>
        <div class="form-group">
            <label for="<?php echo htmlspecialchars($inputId, ENT_QUOTES, 'UTF-8'); ?>">Product</label>
            <div class="product-search-control">
                <input type="text" id="<?php echo htmlspecialchars($inputId, ENT_QUOTES, 'UTF-8'); ?>" name="product_name" placeholder="e.g. Rosso Levanto" required autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="<?php echo htmlspecialchars($optionsId, ENT_QUOTES, 'UTF-8'); ?>" data-product-name>
                <input type="hidden" name="matched_stock_id" data-matched-stock-id>
                <div class="product-search-options" id="<?php echo htmlspecialchars($optionsId, ENT_QUOTES, 'UTF-8'); ?>" role="listbox" data-product-options hidden></div>
            </div>
            <small data-product-status aria-live="polite">Type to search inventory, or enter a new product name.</small>
        </div>
        <div class="form-group">
            <label for="<?php echo htmlspecialchars($costId, ENT_QUOTES, 'UTF-8'); ?>">Cost per unit (optional)</label>
            <input type="number" id="<?php echo htmlspecialchars($costId, ENT_QUOTES, 'UTF-8'); ?>" name="unit_cost" min="0" step="0.01" inputmode="decimal" placeholder="0.00" data-product-cost>
            <small data-cost-status>Required only when inserting a new product into inventory.</small>
        </div>
    </div>
    <?php
}

function renderQuickAddCard($item, $mode = 'summary') {
    ?>
    <article class="item-card<?php echo $item['status'] === 'inserted' ? ' item-card-inserted' : ''; ?>" data-item-id="<?php echo (int) $item['id']; ?>">
        <div class="item-main">
            <h3><?php echo htmlspecialchars($item['product_name'], ENT_QUOTES, 'UTF-8'); ?></h3>
            <div class="item-meta">
                <span><?php echo htmlspecialchars($item['category_name'] ?? 'Uncategorized', ENT_QUOTES, 'UTF-8'); ?></span>
                <span><?php echo htmlspecialchars($item['container_number'] ?: 'No container', ENT_QUOTES, 'UTF-8'); ?></span>
                <span><?php echo htmlspecialchars($item['added_date'], ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        </div>
        <div class="item-totals">
            <strong>×<?php echo (int) $item['quantity']; ?> @ $<?php echo number_format((float) $item['unit_cost'], 2); ?></strong>
            <span>$<?php echo number_format((int) $item['quantity'] * (float) $item['unit_cost'], 2); ?></span>
        </div>
        <?php if ($mode === 'manage'): ?>
            <div class="item-actions">
                <button class="btn btn-secondary" type="button" data-edit-item="<?php echo (int) $item['id']; ?>"><i class="fas fa-edit"></i> Edit</button>
                <button class="btn btn-danger" type="button" data-delete-item="<?php echo (int) $item['id']; ?>"><i class="fas fa-trash"></i> Delete</button>
            </div>
        <?php elseif ($mode === 'insert'): ?>
            <div class="item-actions">
                <button class="btn btn-primary btn-inline" type="button" data-insert-item="<?php echo (int) $item['id']; ?>"><i class="fas fa-box-open"></i> Insert into Inventory</button>
            </div>
        <?php elseif ($mode === 'inserted' && !empty($item['stock_id'])): ?>
            <div class="item-actions">
                <a class="btn btn-secondary" href="edit_stock.php?id=<?php echo (int) $item['stock_id']; ?>"><i class="fas fa-external-link-alt"></i> Open Inventory Item</a>
            </div>
        <?php endif; ?>
    </article>
    <?php
}

function renderQuickAddPaginatedCollection($items, $mode, $inputId, $emptyMessage) {
    ?>
    <div class="paginated-collection" data-paginated-collection>
        <div class="list-search">
            <label for="<?php echo htmlspecialchars($inputId, ENT_QUOTES, 'UTF-8'); ?>">Search items</label>
            <input type="search" id="<?php echo htmlspecialchars($inputId, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Search product, category, container or date..." autocomplete="off" data-list-search>
        </div>
        <div class="item-list" data-list-items data-page-size="8">
            <?php foreach ($items as $item) renderQuickAddCard($item, $mode); ?>
            <div class="empty-state" data-list-empty<?php echo empty($items) ? '' : ' hidden'; ?>><?php echo htmlspecialchars($emptyMessage, ENT_QUOTES, 'UTF-8'); ?></div>
            <div class="empty-state" data-list-no-results hidden>No items match your search.</div>
        </div>
        <nav class="list-pagination" aria-label="Item list pages" data-list-pagination></nav>
    </div>
    <?php
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <title>Quick Add Inventory - Dardini Stock Management</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%);
            color: #333;
            font-family: Arial, Helvetica, sans-serif;
        }
        button, input, select { font-family: inherit; }
        .container { max-width: 820px; margin: 0 auto; padding: 30px 20px 60px; }
        .page-title { margin: 0 0 20px; color: #fff; font-size: 32px; }
        .top-tabs, .list-tabs { display: flex; gap: 8px; overflow-x: auto; scrollbar-width: thin; }
        .top-tabs { margin-bottom: 20px; }
        .tab-button {
            flex: 1 0 auto;
            min-height: 46px;
            padding: 10px 16px;
            border: 1px solid #d4af37;
            border-radius: 8px;
            background: #333;
            color: #d4af37;
            font-weight: 700;
            cursor: pointer;
        }
        .tab-button.active { background: #d4af37; color: #1a1a1a; }
        .tab-panel, .subtab-panel { display: none; }
        .tab-panel.active, .subtab-panel.active { display: block; }
        .form-card, .item-card, .section-card {
            padding: 26px;
            border-left: 5px solid #d4af37;
            border-radius: 10px;
            background: #fff;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.15);
        }
        .form-group { margin-bottom: 20px; }
        label { display: block; margin-bottom: 8px; font-size: 14px; font-weight: 700; }
        input[type="text"], input[type="number"], input[type="date"], select {
            width: 100%; min-height: 48px; padding: 12px 15px;
            border: 2px solid #e0e0e0; border-radius: 6px; background: #fafafa; font-size: 16px;
        }
        input:focus, select:focus { outline: none; border-color: #d4af37; background: #fff; box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1); }
        input[readonly] { cursor: not-allowed; background: #eef5ef; color: #315b39; font-weight: 700; }
        .product-search-control { position: relative; }
        .product-search-options {
            position: absolute; top: calc(100% + 4px); left: 0; right: 0; z-index: 1300;
            max-height: 280px; overflow-y: auto; border: 1px solid #d7d7d7;
            border-radius: 7px; background: #fff; box-shadow: 0 10px 24px rgba(0,0,0,.2);
        }
        .product-search-options[hidden] { display: none; }
        .product-search-option { display: grid; grid-template-columns: 1fr auto; gap: 4px 12px; width: 100%; padding: 12px 14px; border: 0; border-bottom: 1px solid #eee; background: #fff; color: #333; text-align: left; cursor: pointer; }
        .product-search-option:last-child { border-bottom: 0; }
        .product-search-option:hover, .product-search-option.active { background: #f6edcf; }
        .product-search-option strong { overflow: hidden; text-overflow: ellipsis; }
        .product-search-option .product-cost { grid-row: 1 / 3; grid-column: 2; align-self: center; color: #315b39; font-weight: 700; }
        .product-search-option small { color: #777; }
        .product-search-empty { padding: 13px 14px; color: #666; }
        [data-product-status], [data-cost-status] { display: block; margin-top: 6px; color: #777; }
        .matched-product-status { color: #315b39; font-weight: 700; }
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; }
        .quantity-control { display: grid; grid-template-columns: 62px 1fr 62px; gap: 12px; align-items: center; }
        .quantity-control input { border: 0; background: transparent; text-align: center; font-size: 28px; font-weight: 700; }
        .quantity-button { min-height: 56px; border: 0; border-radius: 12px; background: #f3e8bc; font-size: 27px; font-weight: 700; cursor: pointer; }
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px; padding: 11px 18px; border: 0; border-radius: 6px; font-weight: 700; text-decoration: none; cursor: pointer; }
        .btn-primary { width: 100%; min-height: 54px; background: linear-gradient(135deg, #d4af37, #b8941e); color: #1a1a1a; }
        .btn-inline { width: auto; min-height: 44px; }
        .btn-secondary { background: #444; color: #d4af37; }
        .btn-danger { background: #b94a48; color: #fff; }
        .btn:disabled { cursor: wait; opacity: 0.65; }
        .message { display: none; margin-bottom: 18px; padding: 12px 15px; border-radius: 6px; }
        .message.success { display: block; background: #d4edda; color: #155724; }
        .message.error { display: block; background: #f8d7da; color: #721c24; }
        .section-title { margin: 28px 0 14px; color: #d4af37; font-size: 18px; letter-spacing: .06em; text-transform: uppercase; }
        .list-tabs { margin: 25px 0 14px; }
        .list-tabs .tab-button { flex: 0 0 auto; background: transparent; color: #d4af37; }
        .list-tabs .tab-button.active { background: #d4af37; color: #1a1a1a; }
        .item-list { display: grid; gap: 12px; }
        .item-card { display: grid; grid-template-columns: 1fr auto; gap: 14px; padding: 18px; border-left-width: 3px; }
        .item-card[hidden], .empty-state[hidden] { display: none; }
        .item-card-inserted { border-left-color: #69a96f; background: #e8f5e9; }
        .inserted-inventory-panel { border-left-color: #69a96f; background: #1f4d36; }
        .list-search { margin-bottom: 16px; }
        .list-search input { width: 100%; min-height: 46px; padding: 10px 14px; border: 2px solid #ddd; border-radius: 6px; background: #fff; font-size: 15px; }
        .list-search input:focus { outline: none; border-color: #d4af37; box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1); }
        .list-pagination { display: flex; flex-direction: row; flex-wrap: nowrap; align-items: center; justify-content: center; gap: 8px; width: fit-content; max-width: 100%; height: auto; margin: 18px auto 0; padding: 6px; border: 1px solid #dfd8c3; border-radius: 999px; background: #f7f3e5; box-shadow: 0 3px 10px rgba(0,0,0,.08); }
        .pagination-button { flex: 0 0 auto; min-height: 40px; padding: 8px 14px; border: 0; border-radius: 999px; background: #333; color: #d4af37; font-weight: 700; white-space: nowrap; cursor: pointer; }
        .pagination-button:disabled { background: #ddd8ca; color: #8b8370; cursor: default; }
        .pagination-status { min-width: 88px; color: #444; font-size: 14px; font-weight: 700; text-align: center; white-space: nowrap; }
        .inserted-inventory-panel .list-search label { color: #fff; }
        .item-card h3 { margin: 0 0 7px; font-size: 18px; }
        .item-meta { display: flex; flex-wrap: wrap; gap: 7px 14px; color: #777; font-size: 13px; }
        .item-totals { text-align: right; }
        .item-totals span { display: block; margin-top: 4px; color: #777; }
        .item-actions { display: flex; grid-column: 1 / -1; gap: 8px; justify-content: flex-end; }
        .empty-state { padding: 20px; border-radius: 8px; background: rgba(255,255,255,.08); color: #ccc; text-align: center; }
        .modal { position: fixed; inset: 0; z-index: 2000; display: none; align-items: center; justify-content: center; padding: 20px; background: rgba(0,0,0,.72); }
        .modal.open { display: flex; }
        .modal-card { width: min(620px, 100%); max-height: 92vh; overflow-y: auto; padding: 24px; border-radius: 10px; background: #fff; }
        .modal-card h2 { margin: 0 0 20px; }
        .modal-actions { display: flex; gap: 10px; justify-content: flex-end; }
        @media (max-width: 768px) {
            .container { padding: 78px 14px 30px; }
            .page-title { font-size: 26px; }
            .form-card, .section-card { padding: 19px; }
            .form-grid, .item-card { grid-template-columns: 1fr; }
            .item-totals { text-align: left; }
            .item-actions { grid-column: 1; justify-content: stretch; }
            .item-actions .btn { flex: 1; min-height: 44px; }
            .top-tabs .tab-button { flex: 0 0 78%; }
            .list-pagination { gap: 5px; padding: 5px; }
            .pagination-button { padding: 8px 10px; font-size: 13px; }
            .pagination-status { min-width: 74px; font-size: 13px; }
            .modal { padding: 10px; }
            .modal-actions { flex-direction: column-reverse; }
            .modal-actions .btn { width: 100%; min-height: 46px; }
        }
    </style>
</head>
<body>
    <?php require_once 'includes/navigation.php'; ?>
    <main class="container">
        <h1 class="page-title">Quick Add Inventory</h1>
        <div id="pageMessage" class="message" role="status" aria-live="polite"></div>
        <nav class="top-tabs" aria-label="Quick Add sections">
            <button class="tab-button active" type="button" data-tab-target="quick-add">Quick Add</button>
            <button class="tab-button" type="button" data-tab-target="added-items">Added Items (<?php echo count($pendingItems); ?>)</button>
            <button class="tab-button" type="button" data-tab-target="insert-inventory">Insert into Inventory</button>
        </nav>

        <section class="tab-panel active" data-tab-panel="quick-add">
            <div class="form-card">
                <form id="quickAddForm">
                    <div class="form-grid">
                        <div class="form-group"><label for="added_date">Added date</label><input type="date" id="added_date" name="added_date" value="<?php echo date('Y-m-d'); ?>" required></div>
                        <div class="form-group"><label for="category_id">Category (optional)</label><select id="category_id" name="category_id"><option value="">Uncategorized</option><?php foreach ($categories as $category): ?><option value="<?php echo (int) $category['id']; ?>"><?php echo htmlspecialchars($category['name'], ENT_QUOTES, 'UTF-8'); ?></option><?php endforeach; ?></select></div>
                    </div>
                    <div class="form-group"><?php dimsRenderContainerFilter($containers, null, 'quick_add_container'); ?><small>Optional</small></div>
                    <?php renderQuickAddProductSearch('product_name', 'unit_cost'); ?>
                    <div class="form-group"><label for="quantity">Quantity</label><div class="quantity-control"><button class="quantity-button" type="button" data-quantity-change="-1" data-quantity-input="quantity">−</button><input type="number" id="quantity" name="quantity" min="1" step="1" value="1" required><button class="quantity-button" type="button" data-quantity-change="1" data-quantity-input="quantity">+</button></div></div>
                    <button class="btn btn-primary" type="submit"><i class="fas fa-plus"></i> Save Quick Add Item</button>
                </form>
            </div>
            <div data-subtab-group>
                <div class="list-tabs"><button class="tab-button active" type="button" data-subtab-target="recent-pending">Recently Added</button><button class="tab-button" type="button" data-subtab-target="recent-inventory">In Inventory</button></div>
                <div class="subtab-panel active" data-subtab-panel="recent-pending"><div class="item-list"><?php foreach (array_slice($pendingItems, 0, 5) as $item) renderQuickAddCard($item); ?><?php if (empty($pendingItems)): ?><div class="empty-state">No pending Quick Add items.</div><?php endif; ?></div></div>
                <div class="subtab-panel" data-subtab-panel="recent-inventory"><div class="item-list"><?php foreach (array_slice($insertedItems, 0, 5) as $item) renderQuickAddCard($item); ?><?php if (empty($insertedItems)): ?><div class="empty-state">No Quick Add items have entered inventory yet.</div><?php endif; ?></div></div>
            </div>
        </section>

        <section class="tab-panel" data-tab-panel="added-items">
            <div class="section-card"><h2 class="section-title" style="margin-top:0">Pending Added Items</h2><?php renderQuickAddPaginatedCollection($pendingItems, 'manage', 'added_items_search', 'No pending items to edit.'); ?></div>
        </section>

        <section class="tab-panel" data-tab-panel="insert-inventory">
            <div data-subtab-group>
                <div class="list-tabs"><button class="tab-button active" type="button" data-subtab-target="pending-inventory">Yet to be Added (<?php echo count($pendingItems); ?>)</button><button class="tab-button" type="button" data-subtab-target="inserted-inventory">Added to Inventory (<?php echo count($insertedItems); ?>)</button></div>
                <div class="subtab-panel section-card active" data-subtab-panel="pending-inventory"><?php renderQuickAddPaginatedCollection($pendingItems, 'insert', 'pending_inventory_search', 'No items are waiting for inventory.'); ?></div>
                <div class="subtab-panel section-card inserted-inventory-panel" data-subtab-panel="inserted-inventory"><?php renderQuickAddPaginatedCollection($insertedItems, 'inserted', 'inserted_inventory_search', 'No Quick Add items have entered inventory yet.'); ?></div>
            </div>
        </section>
    </main>

    <div class="modal" id="editModal" role="dialog" aria-modal="true" aria-labelledby="editTitle">
        <div class="modal-card"><h2 id="editTitle">Edit Quick Add Item</h2><form id="editForm"><input type="hidden" name="item_id" id="edit_item_id"><div class="form-grid"><div class="form-group"><label for="edit_added_date">Added date</label><input type="date" id="edit_added_date" name="added_date" required></div><div class="form-group"><label for="edit_category_id">Category</label><select id="edit_category_id" name="category_id"><option value="">Uncategorized</option><?php foreach ($categories as $category): ?><option value="<?php echo (int) $category['id']; ?>"><?php echo htmlspecialchars($category['name'], ENT_QUOTES, 'UTF-8'); ?></option><?php endforeach; ?></select></div></div><div class="form-group"><?php dimsRenderContainerFilter($containers, null, 'edit_container'); ?><small>Optional</small></div><?php renderQuickAddProductSearch('edit_product_name', 'edit_unit_cost'); ?><div class="form-group"><label for="edit_quantity">Quantity</label><input type="number" id="edit_quantity" name="quantity" min="1" step="1" required></div><div class="modal-actions"><button class="btn btn-secondary" type="button" data-close-modal="editModal">Cancel</button><button class="btn btn-primary btn-inline" type="submit">Save Changes</button></div></form></div>
    </div>

    <script>
        const csrfToken = <?php echo json_encode($_SESSION['quick_add_inventory_csrf']); ?>;
        const pendingItems = <?php echo json_encode(array_column($pendingItems, null, 'id'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const message = document.getElementById('pageMessage');

        function showMessage(text, type) { message.textContent = text; message.className = 'message ' + type; message.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); }
        function finish(messageText, tab) { sessionStorage.setItem('quickAddFlash', messageText); location.hash = tab; location.reload(); }
        async function sendRequest(payload) { const response = await fetch('api/quick_add_inventory.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ ...payload, csrf_token: csrfToken }) }); const result = await response.json(); if (!response.ok && !result.requires_cost) throw new Error(result.error || 'Request failed.'); return result; }
        function formPayload(form) { const data = new FormData(form); return { container_id: data.get('container_id'), category_id: data.get('category_id'), matched_stock_id: data.get('matched_stock_id'), product_name: data.get('product_name'), quantity: data.get('quantity'), unit_cost: data.get('unit_cost'), added_date: data.get('added_date') }; }
        function validOptionalContainer(form) { const filter = form.querySelector('[data-container-filter]'); if (!filter) return true; const search = filter.querySelector('.container-filter-search'); const value = filter.querySelector('[data-container-filter-value]'); if (search.value.trim() !== '' && value.value === '') { search.setCustomValidity('Select a container from the dropdown or clear this field.'); search.reportValidity(); return false; } search.setCustomValidity(''); return true; }
        function activateTab(name) { document.querySelectorAll('[data-tab-target]').forEach(button => button.classList.toggle('active', button.dataset.tabTarget === name)); document.querySelectorAll('[data-tab-panel]').forEach(panel => panel.classList.toggle('active', panel.dataset.tabPanel === name)); }
        function openModal(id) { document.getElementById(id).classList.add('open'); }
        function closeModal(id) { document.getElementById(id).classList.remove('open'); }
        function initialiseProductSearch(root) {
            const input = root.querySelector('[data-product-name]');
            const matchedStock = root.querySelector('[data-matched-stock-id]');
            const options = root.querySelector('[data-product-options]');
            const status = root.querySelector('[data-product-status]');
            const cost = root.querySelector('[data-product-cost]');
            const costStatus = root.querySelector('[data-cost-status]');
            let selectedName = '';
            let timer;
            let requestController;
            let activeIndex = -1;

            const close = () => {
                options.hidden = true;
                input.setAttribute('aria-expanded', 'false');
                activeIndex = -1;
            };
            const setNew = (name = '', unitCost = '') => {
                matchedStock.value = '';
                selectedName = '';
                input.value = name;
                cost.value = unitCost === '' ? '' : Number(unitCost).toFixed(2);
                cost.readOnly = false;
                status.textContent = 'New product. Enter a cost now or before inserting into inventory.';
                status.classList.remove('matched-product-status');
                costStatus.textContent = 'Required only when inserting a new product into inventory.';
                close();
            };
            const setMatched = product => {
                matchedStock.value = product.id;
                selectedName = product.product_name;
                input.value = product.product_name;
                cost.value = Number(product.landed_cost).toFixed(2);
                cost.readOnly = true;
                status.textContent = 'Existing inventory product selected. Its cost is managed from Inventory.';
                status.classList.add('matched-product-status');
                costStatus.textContent = 'Locked to the current Inventory cost.';
                close();
            };
            const render = products => {
                options.replaceChildren();
                const exactMatches = products.filter(product => product.product_name.toLocaleLowerCase() === input.value.trim().toLocaleLowerCase());
                if (exactMatches.length === 1) {
                    setMatched(exactMatches[0]);
                    return;
                }
                if (products.length === 0) {
                    const empty = document.createElement('div');
                    empty.className = 'product-search-empty';
                    empty.textContent = 'No inventory product found. This will be treated as a new product.';
                    options.append(empty);
                }
                products.forEach(product => {
                    const option = document.createElement('button');
                    option.type = 'button';
                    option.className = 'product-search-option';
                    option.setAttribute('role', 'option');
                    const name = document.createElement('strong');
                    name.textContent = product.product_name;
                    const meta = document.createElement('small');
                    meta.textContent = [product.sku || 'No SKU', product.category_name || 'Uncategorized', product.container || 'No container'].join(' • ');
                    const optionCost = document.createElement('span');
                    optionCost.className = 'product-cost';
                    optionCost.textContent = '$' + Number(product.landed_cost).toFixed(2);
                    option.append(name, meta, optionCost);
                    option.addEventListener('click', () => setMatched(product));
                    options.append(option);
                });
                options.hidden = false;
                input.setAttribute('aria-expanded', 'true');
                activeIndex = -1;
            };
            const search = async () => {
                const query = input.value.trim();
                if (query === '') {
                    options.replaceChildren();
                    close();
                    return;
                }
                requestController?.abort();
                requestController = new AbortController();
                try {
                    const response = await fetch('api/search_quick_add_products.php?q=' + encodeURIComponent(query), { signal: requestController.signal });
                    const result = await response.json();
                    if (!response.ok || !result.success) throw new Error(result.error || 'Product search failed.');
                    if (input.value.trim() === query) render(result.products || []);
                } catch (error) {
                    if (error.name !== 'AbortError') {
                        options.replaceChildren();
                        const failure = document.createElement('div');
                        failure.className = 'product-search-empty';
                        failure.textContent = error.message;
                        options.append(failure);
                        options.hidden = false;
                        input.setAttribute('aria-expanded', 'true');
                    }
                }
            };

            input.addEventListener('input', () => {
                if (matchedStock.value !== '' && input.value.trim().toLocaleLowerCase() !== selectedName.toLocaleLowerCase()) setNew(input.value);
                clearTimeout(timer);
                timer = setTimeout(search, 250);
            });
            input.addEventListener('focus', () => { if (input.value.trim() !== '' && matchedStock.value === '') search(); });
            input.addEventListener('keydown', event => {
                const productOptions = [...options.querySelectorAll('.product-search-option')];
                if (event.key === 'Escape') return close();
                if (options.hidden || productOptions.length === 0 || !['ArrowDown', 'ArrowUp', 'Enter'].includes(event.key)) return;
                if (event.key === 'Enter' && activeIndex < 0) return;
                event.preventDefault();
                if (event.key === 'ArrowDown') activeIndex = (activeIndex + 1) % productOptions.length;
                if (event.key === 'ArrowUp') activeIndex = (activeIndex - 1 + productOptions.length) % productOptions.length;
                if (event.key === 'Enter') return productOptions[activeIndex].click();
                productOptions.forEach((option, index) => option.classList.toggle('active', index === activeIndex));
                productOptions[activeIndex].scrollIntoView({ block: 'nearest' });
            });
            document.addEventListener('click', event => { if (!root.contains(event.target)) close(); });
            root.productSearch = { setMatched, setNew };
        }
        function initialisePaginatedCollection(collection) {
            const search = collection.querySelector('[data-list-search]');
            const itemList = collection.querySelector('[data-list-items]');
            const cards = [...itemList.querySelectorAll('.item-card')];
            const emptyState = itemList.querySelector('[data-list-empty]');
            const noResults = itemList.querySelector('[data-list-no-results]');
            const pagination = collection.querySelector('[data-list-pagination]');
            const pageSize = Number(itemList.dataset.pageSize);
            let currentPage = 1;

            const render = () => {
                const term = search.value.trim().toLowerCase();
                const matches = cards.filter(card => card.textContent.toLowerCase().includes(term));
                const totalPages = Math.max(1, Math.ceil(matches.length / pageSize));
                currentPage = Math.min(currentPage, totalPages);
                cards.forEach(card => { card.hidden = true; });
                matches.slice((currentPage - 1) * pageSize, currentPage * pageSize).forEach(card => { card.hidden = false; });
                emptyState.hidden = cards.length !== 0;
                noResults.hidden = cards.length === 0 || matches.length !== 0;
                pagination.replaceChildren();
                if (cards.length === 0 || matches.length === 0) return;

                const previous = document.createElement('button');
                previous.type = 'button';
                previous.className = 'pagination-button';
                previous.textContent = '← Previous';
                previous.disabled = currentPage === 1;
                previous.addEventListener('click', () => { currentPage--; render(); });

                const status = document.createElement('span');
                status.className = 'pagination-status';
                status.textContent = `Page ${currentPage} of ${totalPages}`;
                status.setAttribute('aria-live', 'polite');

                const next = document.createElement('button');
                next.type = 'button';
                next.className = 'pagination-button';
                next.textContent = 'Next →';
                next.disabled = currentPage === totalPages;
                next.addEventListener('click', () => { currentPage++; render(); });
                pagination.append(previous, status, next);
            };

            search.addEventListener('input', () => { currentPage = 1; render(); });
            render();
        }

        document.querySelectorAll('[data-tab-target]').forEach(button => button.addEventListener('click', () => { location.hash = button.dataset.tabTarget; activateTab(button.dataset.tabTarget); }));
        document.querySelectorAll('[data-subtab-group]').forEach(group => group.querySelectorAll('[data-subtab-target]').forEach(button => button.addEventListener('click', () => { group.querySelectorAll('[data-subtab-target]').forEach(item => item.classList.toggle('active', item === button)); group.querySelectorAll('[data-subtab-panel]').forEach(panel => panel.classList.toggle('active', panel.dataset.subtabPanel === button.dataset.subtabTarget)); })));
        document.querySelectorAll('[data-product-search]').forEach(initialiseProductSearch);
        document.querySelectorAll('[data-paginated-collection]').forEach(initialisePaginatedCollection);
        document.querySelectorAll('[data-close-modal]').forEach(button => button.addEventListener('click', () => closeModal(button.dataset.closeModal)));
        document.querySelectorAll('[data-quantity-change]').forEach(button => button.addEventListener('click', () => { const input = document.getElementById(button.dataset.quantityInput); input.value = Math.max(1, Number(input.value || 1) + Number(button.dataset.quantityChange)); }));

        document.getElementById('quickAddForm').addEventListener('submit', async event => { event.preventDefault(); if (!validOptionalContainer(event.currentTarget)) return; const button = event.submitter || event.currentTarget.querySelector('[type="submit"]'); button.disabled = true; try { const result = await sendRequest({ action: 'create', ...formPayload(event.currentTarget) }); finish(result.message, 'quick-add'); } catch (error) { showMessage(error.message, 'error'); button.disabled = false; } });

        document.querySelectorAll('[data-edit-item]').forEach(button => button.addEventListener('click', () => { const item = pendingItems[button.dataset.editItem]; document.getElementById('edit_item_id').value = item.id; document.getElementById('edit_added_date').value = item.added_date; document.getElementById('edit_category_id').value = item.category_id || ''; document.getElementById('edit_quantity').value = item.quantity; const productSearch = document.getElementById('edit_product_name').closest('[data-product-search]').productSearch; if (Number(item.matched_inventory_product) === 1 && item.matched_stock_id) productSearch.setMatched({ id: item.matched_stock_id, product_name: item.product_name, landed_cost: item.unit_cost }); else productSearch.setNew(item.product_name, item.unit_cost); const filter = document.getElementById('edit_container').closest('[data-container-filter]'); filter.querySelector('.container-filter-search').value = item.container_number || ''; filter.querySelector('[data-container-filter-value]').value = item.freight_id || ''; openModal('editModal'); }));
        document.getElementById('editForm').addEventListener('submit', async event => { event.preventDefault(); if (!validOptionalContainer(event.currentTarget)) return; const button = event.submitter || event.currentTarget.querySelector('[type="submit"]'); button.disabled = true; try { const result = await sendRequest({ action: 'update', item_id: document.getElementById('edit_item_id').value, ...formPayload(event.currentTarget) }); finish(result.message, 'added-items'); } catch (error) { showMessage(error.message, 'error'); button.disabled = false; } });
        document.querySelectorAll('[data-delete-item]').forEach(button => button.addEventListener('click', async () => { if (!confirm('Delete this pending Quick Add item?')) return; button.disabled = true; try { const result = await sendRequest({ action: 'delete', item_id: button.dataset.deleteItem, confirmed: true }); finish(result.message, 'added-items'); } catch (error) { showMessage(error.message, 'error'); button.disabled = false; } }));

        async function insertItem(itemId, button) { button.disabled = true; try { const result = await sendRequest({ action: 'insert', item_id: itemId }); if (result.requires_cost) { location.hash = 'added-items'; activateTab('added-items'); showMessage(result.error, 'error'); document.querySelector('[data-edit-item="' + itemId + '"]')?.click(); button.disabled = false; return; } finish(result.message, 'insert-inventory'); } catch (error) { showMessage(error.message, 'error'); button.disabled = false; } }
        document.querySelectorAll('[data-insert-item]').forEach(button => button.addEventListener('click', () => insertItem(button.dataset.insertItem, button)));

        const initialTab = ['quick-add', 'added-items', 'insert-inventory'].includes(location.hash.slice(1)) ? location.hash.slice(1) : 'quick-add';
        activateTab(initialTab);
        const flash = sessionStorage.getItem('quickAddFlash'); if (flash) { sessionStorage.removeItem('quickAddFlash'); showMessage(flash, 'success'); }
    </script>
</body>
</html>
