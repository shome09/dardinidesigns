<?php
require_once 'config.php';
require_once 'auth.php';

requireAnyRole(['admin', 'manager']);

$stock_id = intval($_GET['id'] ?? 0);

if ($stock_id === 0) {
    header("Location: inventory.php");
    exit;
}

// Fetch stock details with availability
$stmt = $conn->prepare("
    SELECT s.*,
           COALESCE(SUM(sa.quantity_sold), 0) AS quantity_sold,
           s.quantity - COALESCE(SUM(sa.quantity_sold), 0) AS quantity_available
    FROM stock s
    LEFT JOIN sales sa ON s.id = sa.stock_id
    WHERE s.id = ?
    GROUP BY s.id
");
$stmt->bind_param('i', $stock_id);
$stmt->execute();
$stock = $stmt->get_result()->fetch_assoc();

if (!$stock) {
    header("Location: inventory.php?error=Product not found");
    exit;
}

// Fetch customers for dropdown
$customers_result = $conn->query("SELECT id, customer_name, phone FROM customers WHERE is_active = 1 ORDER BY customer_name");
$customers = $customers_result->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Sales - <?php echo htmlspecialchars($stock['stone_name']); ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, sans-serif; background: #f5f5f5; }

        .container { max-width: 1200px; margin: 0 auto; padding: 20px; }

        .header { background: white; padding: 30px; border-radius: 8px; margin-bottom: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .header h1 { font-size: 28px; color: #1a1a1a; margin-bottom: 8px; }
        .header .sku { color: #666; font-size: 14px; margin-bottom: 20px; }

        .stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px; margin-top: 20px; }
        .stat { padding: 15px; border-radius: 6px; text-align: center; }
        .stat.total { background: #e3f2fd; border: 2px solid #2196F3; }
        .stat.available { background: #e8f5e9; border: 2px solid #4CAF50; }
        .stat.sold { background: #ffebee; border: 2px solid #f44336; }
        .stat-label { font-size: 12px; text-transform: uppercase; font-weight: 600; color: #666; margin-bottom: 5px; }
        .stat-value { font-size: 32px; font-weight: 700; }

        .sale-form { background: white; border-radius: 8px; padding: 30px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }

        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 8px; color: #333; }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; }
        .form-group textarea { resize: vertical; min-height: 80px; }
        .form-group small { color: #666; font-size: 12px; }

        .form-row { display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px; }

        .btn { padding: 12px 24px; border: none; border-radius: 4px; font-size: 16px; font-weight: 600; cursor: pointer; transition: all 0.3s; }
        .btn-primary { background: #2196F3; color: white; }
        .btn-primary:hover { background: #1976D2; }
        .btn-success { background: #4CAF50; color: white; }
        .btn-success:hover { background: #388E3C; }
        .btn-warning { background: #FF9800; color: white; }
        .btn-warning:hover { background: #F57C00; }
        .btn-secondary { background: #757575; color: white; }
        .btn-secondary:hover { background: #616161; }
        .btn-small { padding: 6px 12px; font-size: 13px; }
        .btn-edit { background: #2196F3; color: white; margin-right: 5px; }
        .btn-edit:hover { background: #1976D2; }
        .btn-save { background: #4CAF50; color: white; margin-right: 5px; }
        .btn-save:hover { background: #45a049; }
        .btn-cancel { background: #f44336; color: white; }
        .btn-cancel:hover { background: #da190b; }

        .edit-mode {
            background: #fff3cd !important;
        }

        .edit-mode input,
        .edit-mode select {
            padding: 6px 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 13px;
            width: 100%;
        }


        .edit-mode input:focus,
        .edit-mode select:focus {
            outline: none;
            border-color: #2196F3;
        }

        .alert { padding: 15px; border-radius: 4px; margin-bottom: 20px; display: none; }
        .alert.success { background: #d4edda; border: 1px solid #c3e6cb; color: #155724; }
        .alert.error { background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; }

        .history { background: white; padding: 20px; border-radius: 8px; margin-top: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .history h2 { margin-bottom: 15px; font-size: 20px; }

        table { width: 100%; border-collapse: collapse; }
        th { background: #f5f5f5; padding: 12px; text-align: left; font-weight: 600; border-bottom: 2px solid #ddd; }
        td { padding: 12px; border-bottom: 1px solid #eee; }
        tr:hover { background: #f9f9f9; }

        .badge { display: inline-block; padding: 4px 8px; border-radius: 3px; font-size: 12px; font-weight: 600; }
        .badge.sold { background: #ffebee; color: #c62828; }
        .badge.project { background: #e3f2fd; color: #1565c0; }
        .badge.unsold { background: #e8f5e9; color: #2e7d32; }

        .back-link { display: inline-block; margin-bottom: 20px; color: #2196F3; text-decoration: none; font-weight: 600; }
        .back-link:hover { text-decoration: underline; }

        #customer-fields { display: none; margin-top: 15px; padding: 15px; background: #f9f9f9; border-radius: 4px; }
    </style>
</head>
<body>
<?php require_once 'includes/navigation.php'; ?>

    <div class="container">
        <a href="inventory.php" style="color:#000;" class="back-link">← Back to Inventory</a>

        <div class="header">
            <h1><?php echo htmlspecialchars($stock['stone_name']); ?></h1>
            <div class="sku">SKU: <?php echo htmlspecialchars($stock['sku']); ?></div>

            <div class="stats">
                <div class="stat total">
                    <div class="stat-label">Total Quantity</div>
                    <div class="stat-value"><?php echo $stock['quantity']; ?></div>
                </div>
                <div class="stat available">
                    <div class="stat-label">Available</div>
                    <div class="stat-value" id="available-qty"><?php echo $stock['quantity_available']; ?></div>
                </div>
                <div class="stat sold">
                    <div class="stat-label">Sold/Used</div>
                    <div class="stat-value" id="sold-qty"><?php echo $stock['quantity_sold']; ?></div>
                </div>
            </div>
        </div>

        <div id="alert" class="alert"></div>

        <div class="sale-form">
            <form id="form-sale" onsubmit="submitSale(event)">
                <div class="form-group" style="margin-bottom: 20px;">
                    <label style="display: flex; align-items: center; gap: 10px; cursor: pointer;">
                        <input type="checkbox" id="project-checkbox" onchange="toggleProjectMode()" style="width: auto; cursor: pointer;">
                        <span style="font-weight: 600;">Used in Project</span>
                    </label>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>Quantity *</label>
                        <input type="number" name="quantity" id="quantity" min="1" max="<?php echo $stock['quantity_available']; ?>" value="1" required oninput="calculateTotal()">
                        <small>Up to <?php echo $stock['quantity_available']; ?> units available</small>
                    </div>
                </div>

                <div id="price-fields">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Price per Unit ($) *</label>
                            <input type="number" name="price_per_unit" id="price-per-unit" step="0.01" min="0" oninput="calculateTotal()">
                        </div>
                        <div class="form-group">
                            <label>Total Price</label>
                            <input type="text" id="total-price" readonly style="background: #f5f5f5; font-weight: 700; font-size: 18px;">
                        </div>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group" id="customer-field">
                        <label>Customer</label>
                        <select name="customer_id" id="customer-select" onchange="toggleCustomerFields()">
                            <option value="">Select existing customer</option>
                            <?php foreach ($customers as $cust): ?>
                                <option value="<?php echo $cust['id']; ?>">
                                    <?php echo htmlspecialchars($cust['customer_name'] . ' - ' . $cust['phone']); ?>
                                </option>
                            <?php endforeach; ?>
                            <option value="new">+ Add New Customer</option>
                        </select>
                    </div>

                    <div class="form-group" id="project-field" style="display: none;">
                        <label>Project Name *</label>
                        <select name="project_name" id="project-name" onchange="toggleProjectFields()">
                            <option value="">Select project</option>
                        </select>
                    </div>

                    <div id="new-project-fields" style="display: none;">
                        <div class="form-group">
                            <label>New Project Name *</label>
                            <input type="text" name="new_project_name" id="new-project-name">
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Reference/Order Number</label>
                        <input type="text" name="reference">
                    </div>
                </div>

                <div id="customer-fields">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Customer Name *</label>
                            <input type="text" name="customer_name" id="customer-name">
                        </div>
                        <div class="form-group">
                            <label>Phone *</label>
                            <input type="tel" name="customer_phone" id="customer-phone">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" name="customer_email" id="customer-email">
                    </div>
                </div>

                <div class="form-group">
                    <label>Comment</label>
                    <textarea name="comment" placeholder="Notes..."></textarea>
                </div>

                <button type="submit" class="btn btn-primary">Record</button>
            </form>
        </div>

        <div class="history">
            <h2>Sales History</h2>
            <table id="sales-history">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Type</th>
                        <th>Quantity</th>
                        <th>Customer/Project</th>
                        <th>Unit Price</th>
                        <th>Total Price</th>
                        <th>Reference</th>
                        <th>Comment</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td colspan="9" style="text-align: center; color: #999;">Loading...</td></tr>
                </tbody>
                <tfoot>
                    <tr style="background: #f5f5f5; font-weight: 700; border-top: 3px solid #ddd;">
                        <td colspan="2" style="text-align: right; padding: 15px;">Total Sales:</td>
                        <td id="total-quantity">-</td>
                        <td></td>
                        <td></td>
                        <td id="total-amount">-</td>
                        <td colspan="3"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <script>
        const stockId = <?php echo $stock_id; ?>;
        const totalQty = <?php echo $stock['quantity']; ?>;
        const urlParamDir = '';

        function toggleProjectMode() {
            const checkbox = document.getElementById('project-checkbox');
            const isProject = checkbox.checked;

            // Toggle visibility - keep price fields visible for both modes
            document.getElementById('customer-field').style.display = isProject ? 'none' : 'block';
            document.getElementById('project-field').style.display = isProject ? 'block' : 'none';

            // Update required attributes
            document.getElementById('price-per-unit').required = true; // Required for both
            document.getElementById('project-name').required = isProject;

            // Reset values when switching
            if (isProject) {
                document.getElementById('customer-select').value = '';
                document.getElementById('customer-fields').style.display = 'none';
            } else {
                document.getElementById('project-name').value = '';
            }
        }

        function toggleCustomerFields() {
            const select = document.getElementById('customer-select');
            const fields = document.getElementById('customer-fields');
            fields.style.display = select.value === 'new' ? 'block' : 'none';
        }

        function calculateTotal() {
            const qty = parseFloat(document.getElementById('quantity').value) || 0;
            const price = parseFloat(document.getElementById('price-per-unit').value) || 0;
            document.getElementById('total-price').value = '$' + (qty * price).toFixed(2);
        }

        // Load projects for dropdown
        async function loadProjects() {
            try {
                const response = await fetch(urlParamDir + '/api/get_projects.php');
                const result = await response.json();
                if (result.success) {
                    projectsData = result.projects; // Store for edit mode
                    const select = document.getElementById('project-name');
                    select.innerHTML = '<option value="">Select project</option>' +
                        result.projects.map(p => `<option value="${p.name}">${p.name}</option>`).join('') +
                        '<option value="new">+ Add New Project</option>';
                }
            } catch (error) {
                console.error('Error loading projects:', error);
            }
        }

        function toggleProjectFields() {
            const select = document.getElementById('project-name');
            const fields = document.getElementById('new-project-fields');
            const newProjectInput = document.getElementById('new-project-name');

            if (select.value === 'new') {
                fields.style.display = 'block';
                newProjectInput.required = true;
            } else {
                fields.style.display = 'none';
                newProjectInput.required = false;
                newProjectInput.value = '';
            }
        }

        function showAlert(message, type) {
            const alert = document.getElementById('alert');
            alert.textContent = message;
            alert.className = 'alert ' + type;
            alert.style.display = 'block';
            setTimeout(() => alert.style.display = 'none', 5000);
        }


        async function submitSale(e) {
            e.preventDefault();
            const formData = new FormData(e.target);
            const isProject = document.getElementById('project-checkbox').checked;

            const params = {
                stock_id: stockId,
                status_type: isProject ? 'used_in_project' : 'sold',
                quantity_sold: formData.get('quantity'),
                reference: formData.get('reference'),
                sale_notes: formData.get('comment')
            };

            // Calculate sale amount for both modes
            const saleAmount = parseFloat(formData.get('price_per_unit')) * parseInt(formData.get('quantity'));

            if (isProject) {
                // Project mode
                const projectSelect = formData.get('project_name');
                params.status_data = projectSelect === 'new'
                    ? formData.get('new_project_name')
                    : projectSelect;
                params.sale_amount = saleAmount;
            } else {
                // Direct sale mode
                params.status_data = saleAmount;

                if (formData.get('customer_id') === 'new') {
                    params.customer_name = formData.get('customer_name');
                    params.customer_phone = formData.get('customer_phone');
                    params.customer_email = formData.get('customer_email');
                } else if (formData.get('customer_id')) {
                    params.customer_id = formData.get('customer_id');
                }
            }

            const url = urlParamDir + '/mark_sold_stock.php';
            console.log('submitSale - URL:', url);
            console.log('submitSale - Params:', params);

            try {
                const response = await fetch(url, {
                    method: 'POST',
                    body: new URLSearchParams(params)
                });

                console.log('submitSale - Response status:', response.status);

                const result = await response.json();
                console.log('submitSale - Result:', result);

                if (result.success) {
                    showAlert(result.message, 'success');
                    e.target.reset();
                    document.getElementById('project-checkbox').checked = false;
                    toggleProjectMode();
                    loadSalesHistory();
                    updateStats();
                } else {
                    showAlert(result.message || 'Error recording transaction', 'error');
                }
            } catch (error) {
                console.error('submitSale - Error:', error);
                showAlert('Network error: ' + error.message, 'error');
            }
        }

        async function loadSalesHistory() {
            try {
                const response = await fetch(`${urlParamDir}/api/get_sales_history.php?stock_id=${stockId}`);
                const result = await response.json();

                const tbody = document.querySelector('#sales-history tbody');
                if (result.success && result.sales.length > 0) {
                    // Calculate totals
                    let totalQty = 0;
                    let totalAmount = 0;

                    tbody.innerHTML = result.sales.map(sale => {
                        totalQty += parseInt(sale.quantity_sold) || 0;
                        totalAmount += parseFloat(sale.sale_amount) || 0;

                        const unitPrice = sale.sale_amount && sale.quantity_sold > 0
                            ? (parseFloat(sale.sale_amount) / parseInt(sale.quantity_sold)).toFixed(2)
                            : '-';

                        return `
                            <tr data-sale-id="${sale.id}"
                                data-quantity="${sale.quantity_sold}"
                                data-amount="${sale.sale_amount || 0}"
                                data-customer-id="${sale.customer_id || ''}"
                                data-project-name="${sale.project_name || ''}"
                                data-reference="${sale.reference_number || ''}"
                                data-notes="${sale.notes || ''}"
                                data-type="${sale.sale_type}">
                                <td class="sale-date">${new Date(sale.sale_date).toLocaleDateString()}</td>
                                <td class="sale-type"><span class="badge ${sale.sale_type === 'direct_sale' ? 'sold' : 'project'}">${sale.sale_type === 'direct_sale' ? 'Sold' : 'Project'}</span></td>
                                <td class="sale-quantity">${sale.quantity_sold}</td>
                                <td class="sale-customer">${sale.customer_name || sale.project_name || '-'}</td>
                                <td class="sale-unit-price">${unitPrice !== '-' ? '$' + unitPrice : '-'}</td>
                                <td class="sale-total">${sale.sale_amount ? '$' + parseFloat(sale.sale_amount).toFixed(2) : '-'}</td>
                                <td class="sale-reference">${sale.reference_number || '-'}</td>
                                <td class="sale-notes">${sale.notes || '-'}</td>
                                <td class="sale-actions">
                                    <button class="btn btn-edit btn-small btn-edit-sale" onclick="editSale(${sale.id})">✏️ Edit</button>
                                    <button class="btn btn-secondary btn-small btn-restock" onclick="restockSale(${sale.id}, ${sale.quantity_sold})">Restock</button>
                                    <button class="btn btn-save btn-small btn-save-sale" style="display:none;" onclick="saveSale(${sale.id})">Save</button>
                                    <button class="btn btn-cancel btn-small btn-cancel-sale" style="display:none;" onclick="cancelEdit(${sale.id})">Cancel</button>
                                </td>
                            </tr>
                        `;
                    }).join('');

                    // Update totals
                    document.getElementById('total-quantity').textContent = totalQty;
                    document.getElementById('total-amount').textContent = '$' + totalAmount.toFixed(2);
                } else {
                    tbody.innerHTML = '<tr><td colspan="9" style="text-align: center; color: #999;">No sales history</td></tr>';
                    document.getElementById('total-quantity').textContent = '-';
                    document.getElementById('total-amount').textContent = '-';
                }
            } catch (error) {
                console.error('Error loading sales history:', error);
            }
        }

        async function updateStats() {
            try {
                const response = await fetch(`${urlParamDir}/api/get_stock_availability.php?stock_id=${stockId}`);
                const result = await response.json();

                if (result.success) {
                    document.getElementById('available-qty').textContent = result.available;
                    document.getElementById('sold-qty').textContent = result.sold;
                }
            } catch (error) {
                console.error('Error updating stats:', error);
            }
        }

        async function restockSale(saleId, maxQty) {
            const qty = prompt(`Restock how many units? (max: ${maxQty})`);
            if (!qty || qty <= 0 || qty > maxQty) return;

            const comment = prompt('Comment (optional):');

            try {
                const response = await fetch(urlParamDir + '/mark_sold_stock.php', {
                    method: 'POST',
                    body: new URLSearchParams({
                        stock_id: stockId,
                        status_type: 'restock',
                        sale_id: saleId,
                        quantity_sold: qty,
                        sale_notes: comment || ''
                    })
                });

                const result = await response.json();
                if (result.success) {
                    showAlert('Restocked successfully', 'success');
                    loadSalesHistory();
                    updateStats();
                } else {
                    showAlert(result.message || 'Error restocking', 'error');
                }
            } catch (error) {
                showAlert('Network error', 'error');
            }
        }

        // Customers data for edit dropdown
        const customersData = <?php echo json_encode($customers); ?>;

        // Projects data for edit dropdown
        let projectsData = [];

        function editSale(saleId) {
            const row = document.querySelector(`tr[data-sale-id="${saleId}"]`);
            if (!row) return;

            // Add edit mode class
            row.classList.add('edit-mode');

            // Get current values
            const quantity = row.dataset.quantity;
            const amount = row.dataset.amount;
            const customerId = row.dataset.customerId;
            const projectName = row.dataset.projectName;
            const reference = row.dataset.reference;
            const notes = row.dataset.notes;
            const saleType = row.dataset.type;

            const unitPrice = amount && quantity > 0 ? (parseFloat(amount) / parseInt(quantity)).toFixed(2) : '0.00';

            // Replace editable cells with inputs (Date and Type are NOT editable)
            // Quantity
            row.querySelector('.sale-quantity').innerHTML = `<input type="number" class="edit-quantity" value="${quantity}" min="1" step="1" onchange="updateTotalPrice(${saleId})">`;

            // Customer/Project
            if (saleType === 'direct_sale') {
                const customerOptions = customersData.map(c =>
                    `<option value="${c.id}" ${c.id == customerId ? 'selected' : ''}>${c.customer_name} - ${c.phone}</option>`
                ).join('');
                row.querySelector('.sale-customer').innerHTML = `
                    <select class="edit-customer">
                        <option value="">Select customer</option>
                        ${customerOptions}
                    </select>`;
            } else {
                const projectOptions = projectsData.map(p =>
                    `<option value="${p.name}" ${p.name === projectName ? 'selected' : ''}>${p.name}</option>`
                ).join('');
                row.querySelector('.sale-customer').innerHTML = `
                    <select class="edit-project">
                        <option value="">Select project</option>
                        ${projectOptions}
                    </select>`;
            }

            // Unit Price (auto-calculated, but editable)
            row.querySelector('.sale-unit-price').innerHTML = `<input type="number" class="edit-unit-price" value="${unitPrice}" min="0" step="0.01" onchange="updateTotalFromUnit(${saleId})">`;

            // Total Price
            row.querySelector('.sale-total').innerHTML = `<input type="number" class="edit-total" value="${amount}" min="0" step="0.01" onchange="updateUnitFromTotal(${saleId})">`;

            // Reference
            row.querySelector('.sale-reference').innerHTML = `<input type="text" class="edit-reference" value="${reference}">`;

            // Notes
            row.querySelector('.sale-notes').innerHTML = `<input type="text" class="edit-notes" value="${notes}">`;

            // Show/hide buttons
            row.querySelector('.btn-edit-sale').style.display = 'none';
            row.querySelector('.btn-restock').style.display = 'none';
            row.querySelector('.btn-save-sale').style.display = 'inline-block';
            row.querySelector('.btn-cancel-sale').style.display = 'inline-block';
        }

        function updateTotalPrice(saleId) {
            const row = document.querySelector(`tr[data-sale-id="${saleId}"]`);
            const quantity = parseFloat(row.querySelector('.edit-quantity').value) || 0;
            const unitPrice = parseFloat(row.querySelector('.edit-unit-price').value) || 0;
            const total = (quantity * unitPrice).toFixed(2);
            row.querySelector('.edit-total').value = total;
        }

        function updateUnitFromTotal(saleId) {
            const row = document.querySelector(`tr[data-sale-id="${saleId}"]`);
            const quantity = parseFloat(row.querySelector('.edit-quantity').value) || 1;
            const total = parseFloat(row.querySelector('.edit-total').value) || 0;
            const unitPrice = (total / quantity).toFixed(2);
            row.querySelector('.edit-unit-price').value = unitPrice;
        }

        function updateTotalFromUnit(saleId) {
            const row = document.querySelector(`tr[data-sale-id="${saleId}"]`);
            const quantity = parseFloat(row.querySelector('.edit-quantity').value) || 0;
            const unitPrice = parseFloat(row.querySelector('.edit-unit-price').value) || 0;
            const total = (quantity * unitPrice).toFixed(2);
            row.querySelector('.edit-total').value = total;
        }

        async function saveSale(saleId) {
            const row = document.querySelector(`tr[data-sale-id="${saleId}"]`);
            if (!row) return;

            // Get values from inputs
            const quantity = parseInt(row.querySelector('.edit-quantity').value) || 0;
            const totalAmount = parseFloat(row.querySelector('.edit-total').value) || 0;
            const reference = row.querySelector('.edit-reference').value;
            const notes = row.querySelector('.edit-notes').value;
            const saleType = row.dataset.type;

            // Validation
            if (quantity <= 0) {
                showAlert('Quantity must be greater than 0', 'error');
                return;
            }

            if (totalAmount < 0) {
                showAlert('Total amount cannot be negative', 'error');
                return;
            }

            // Get customer_id or project_name based on type
            let customerId = null;
            let projectName = null;
            if (saleType === 'direct_sale') {
                customerId = row.querySelector('.edit-customer').value || null;
            } else {
                projectName = row.querySelector('.edit-project').value || null;
            }

            try {
                const formData = new FormData();
                formData.append('sale_id', saleId);
                formData.append('quantity_sold', quantity);
                formData.append('sale_amount', totalAmount);
                formData.append('customer_id', customerId || '');
                formData.append('project_name', projectName || '');
                formData.append('reference_number', reference || '');
                formData.append('notes', notes || '');

                // Debug logging
                console.log('Saving sale:', {
                    saleId,
                    quantity,
                    totalAmount,
                    customerId,
                    projectName,
                    reference,
                    notes,
                    saleType
                });

                const response = await fetch(urlParamDir + '/api/update_sale.php', {
                    method: 'POST',
                    body: formData
                });

                console.log('Response status:', response.status);

                if (response.ok) {
                    try {
                        const result = await response.json();
                        console.log('Response result:', result);
                        if (result.success) {
                            showAlert('Sale updated successfully', 'success');
                        } else {
                            showAlert(result.message || 'Error updating sale', 'error');
                        }
                    } catch (error) {
                        console.error('JSON parse error:', error);
                        showAlert('Sale updated successfully', 'success');
                    }
                    // Always reload on 200 OK
                    setTimeout(() => window.location.reload(), 500);
                } else {
                    showAlert('Server error', 'error');
                }
            } catch (error) {
                console.error('Network error:', error);
                showAlert('Network error: ' + error.message, 'error');
            }
        }

        function cancelEdit(saleId) {
            // Simply reload the sales history to restore original values
            loadSalesHistory();
        }

        // Load sales history and projects on page load
        window.addEventListener('load', () => {
            loadSalesHistory();
            loadProjects();
        });
    </script>
</body>
</html>
