<?php
require_once 'config.php';
require_once 'auth.php';
require_once 'lang.php';
require_once 'tracking/includes/status-colors.php';

requireAnyRole(['admin', 'manager']);

$user = getCurrentUser();
$error = '';
$success = '';


// Initialize form variables - minimal set for quick container creation
$container_number = '';
$supplier_ids = [];
$status = 'pending';
$notes = '';


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Extract minimal fields for quick container creation
    $container_number = trim($_POST['container_number'] ?? '');
    $status = $_POST['status'] ?? 'pending';
    $notes = trim($_POST['notes'] ?? '');

    // Get multiple suppliers - validate and filter
    $supplier_ids = isset($_POST['supplier_ids']) && is_array($_POST['supplier_ids']) ? $_POST['supplier_ids'] : [];
    $supplier_ids = array_filter(array_map('intval', $supplier_ids));

    try {
        // Validate container number
        if (empty($container_number)) {
            throw new Exception('Container number is required.');
        }
        if (!array_key_exists($status, getFreightStatusOptions())) {
            throw new Exception('Invalid freight status.');
        }

        // Insert main freight record (minimal data for quick creation)
        $stmt = $conn->prepare("
            INSERT INTO shipping_freight (
                container_number, status, notes, created_by
            ) VALUES (?, ?, ?, ?)
        ");

        $stmt->bind_param(
            'sssi',
            $container_number, $status, $notes, $user['user_id']
        );

        if (!$stmt->execute()) {
            throw new Exception('Failed to create freight record: ' . $conn->error);
        }

        $freight_id = $conn->insert_id;

        // Insert suppliers
        if (!empty($supplier_ids)) {
            $supplier_stmt = $conn->prepare("INSERT INTO shipping_freight_suppliers (freight_id, supplier_id) VALUES (?, ?)");
            foreach ($supplier_ids as $supplier_id) {
                $supplier_stmt->bind_param('ii', $freight_id, $supplier_id);
                if (!$supplier_stmt->execute()) {
                    throw new Exception('Failed to link supplier: ' . $conn->error);
                }
            }
            $supplier_stmt->close();
        }

        // Redirect to edit_freight to add products and details
        header('Location: edit_freight_new.php?id=' . $freight_id . '&success=' . urlencode('Container created successfully! Now add products and details.'));
        exit;
    } catch (Exception $e) {
        $error = 'Error: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo __('page_title_add_freight'); ?> - Stock Management</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%);
            min-height: 100vh;
            color: #333;
        }

        header {
            background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%);
            color: #d4af37;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.3);
        }

        header nav {
            max-width: 1400px;
            margin: 0 auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .nav-left {
            display: flex;
            align-items: center;
            gap: 30px;
        }

        .logo {
            font-size: 24px;
            font-weight: bold;
            color: #d4af37;
            text-decoration: none;
        }

        .nav-links {
            display: flex;
            gap: 20px;
            list-style: none;
        }

        .nav-links a {
            color: #ddd;
            text-decoration: none;
            padding: 8px 15px;
            border-radius: 4px;
            transition: all 0.3s ease;
            font-weight: 500;
        }

        .nav-links a:hover,
        .nav-links a.active {
            background: #d4af37;
            color: #1a1a1a;
        }

        .nav-right {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 10px;
            color: #ddd;
            font-size: 14px;
        }

        .role-badge {
            background: #d4af37;
            color: #1a1a1a;
            padding: 4px 12px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 12px;
            text-transform: uppercase;
        }

        .btn-logout {
            background: #d4af37;
            color: #1a1a1a;
            border: none;
            padding: 10px 20px;
            border-radius: 4px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-logout:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(212, 175, 55, 0.3);
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 30px 20px;
        }

        .page-title {
            color: white;
            margin-bottom: 30px;
            font-size: 32px;
            font-weight: 600;
        }

        .form-container {
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
        }

        .form-section {
            margin-bottom: 30px;
        }

        .section-title {
            color: #1a1a1a;
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #d4af37;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        .form-group label {
            color: #1a1a1a;
            font-weight: 600;
            margin-bottom: 8px;
            font-size: 14px;
        }

        .form-group.required label::after {
            content: ' *';
            color: #f44336;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
            font-family: inherit;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #d4af37;
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }

        .form-group textarea {
            resize: vertical;
            min-height: 100px;
        }

        .form-full {
            grid-column: 1 / -1;
        }

        .button-group {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            margin-top: 30px;
        }

        .btn {
            padding: 12px 25px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
        }

        .btn-primary {
            background: #d4af37;
            color: #1a1a1a;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(212, 175, 55, 0.3);
        }

        .btn-secondary {
            background: #444;
            color: #d4af37;
            border: 2px solid #d4af37;
        }

        .btn-secondary:hover {
            background: #d4af37;
            color: #1a1a1a;
        }

        .success-message {
            background: #d4f1d4;
            color: #2d6e2d;
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 20px;
            border-left: 4px solid #4caf50;
        }

        .error-message {
            background: #fee;
            color: #c33;
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 20px;
            border-left: 4px solid #c33;
        }

        footer {
            background: #1a1a1a;
            border-top: 1px solid #333;
            padding: 20px;
            text-align: center;
            color: #999;
            font-size: 12px;
            margin-top: 40px;
        }

        .supplier-search-input {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
            margin-bottom: 10px;
            font-family: inherit;
        }

        .supplier-search-input:focus {
            outline: none;
            border-color: #d4af37;
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }

        .product-wrapper {
            background: #f9f9f9;
            border: 1px solid #ddd;
            border-radius: 6px;
            padding: 20px;
            margin-bottom: 20px;
        }

        .product-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid #e0e0e0;
        }

        .product-title {
            font-size: 16px;
            font-weight: 600;
            color: #1a1a1a;
        }

        .product-subtabs {
            display: flex;
            gap: 4px;
            margin-bottom: 15px;
            border-bottom: 2px solid #ddd;
            padding-bottom: 0;
        }

        .product-subtab {
            padding: 10px 14px;
            background: #f5f5f5;
            border: 1px solid #ddd;
            border-bottom: none;
            border-radius: 4px 4px 0 0;
            cursor: pointer;
            font-weight: 600;
            font-size: 13px;
            color: #666;
            transition: all 0.3s ease;
        }

        .product-subtab:hover {
            background: #eee;
            color: #1a1a1a;
        }

        .product-subtab.active {
            background: white;
            border-bottom: 2px solid white;
            color: #1a1a1a;
            border-color: #ddd;
        }

        .product-subtab-content {
            display: none;
            animation: fadeIn 0.3s ease-in;
            padding: 10px 0;
        }

        .product-subtab-content.active {
            display: block;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(5px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .supplier-tag {
            display: inline-block;
            background: #d4af37;
            color: #1a1a1a;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            margin-right: 8px;
            margin-bottom: 8px;
            position: relative;
            padding-right: 28px;
        }

        .supplier-tag .remove-tag {
            position: absolute;
            right: 8px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            font-weight: bold;
            color: #1a1a1a;
            font-size: 16px;
            line-height: 1;
        }

        .supplier-tag .remove-tag:hover {
            opacity: 0.7;
        }

        .product-entry {
            background: #f9f9f9;
            border: 1px solid #ddd;
            border-radius: 6px;
            padding: 20px;
            margin-bottom: 20px;
            position: relative;
        }

        .product-entry-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid #ddd;
        }

        .product-entry-title {
            font-size: 16px;
            font-weight: 600;
            color: #1a1a1a;
        }

        .btn-remove-product {
            background: #f44336;
            color: white;
            border: none;
            padding: 6px 12px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-remove-product:hover {
            background: #d32f2f;
            transform: translateY(-1px);
        }

        .product-form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
            margin-bottom: 15px;
        }

        .product-form-group {
            display: flex;
            flex-direction: column;
        }

        .product-form-group label {
            color: #1a1a1a;
            font-weight: 600;
            margin-bottom: 6px;
            font-size: 13px;
        }

        .product-form-group input,
        .product-form-group select {
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 13px;
            font-family: inherit;
        }

        .product-form-group input:focus,
        .product-form-group select:focus {
            outline: none;
            border-color: #d4af37;
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }

        @media (max-width: 768px) {
            .nav-links {
                display: none;
            }

            .page-title {
                font-size: 24px;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .form-full {
                grid-column: 1;
            }

            .button-group {
                flex-direction: column;
            }

            .btn {
                width: 100%;
                text-align: center;
            }

            .product-entry-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }

            .btn-remove-product {
                width: 100%;
            }
        }

        /* PDF Document Styling */
        .pdf-documents-container {
            display: grid;
            grid-template-columns: 1fr;
            gap: 25px;
            margin-bottom: 25px;
        }

        .pdf-input-group {
            background: #f5f5f5;
            border: 1px solid #e0e0e0;
            border-radius: 6px;
            padding: 20px;
        }

        .pdf-doc-title {
            margin: 0 0 15px 0;
            font-size: 15px;
            font-weight: 600;
            color: #1a1a1a;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .pdf-input-row {
            display: grid;
            grid-template-columns: 1fr 1fr auto;
            gap: 15px;
            align-items: flex-start;
        }

        .pdf-file-input {
            display: flex;
            flex-direction: column;
        }

        .pdf-file-input label {
            font-size: 13px;
            font-weight: 600;
            color: #333;
            margin-bottom: 8px;
        }

        .pdf-file-input-field {
            padding: 10px;
            border: 2px solid #ddd;
            border-radius: 4px;
            font-size: 13px;
            cursor: pointer;
            background: white;
            transition: border-color 0.3s ease;
        }

        .pdf-file-input-field:hover {
            border-color: #4CAF50;
        }

        .pdf-file-input-field:focus {
            outline: none;
            border-color: #4CAF50;
            box-shadow: 0 0 0 3px rgba(76, 175, 80, 0.1);
        }

        .pdf-help-text {
            font-size: 12px;
            color: #999;
            margin-top: 6px;
            display: block;
        }

        .pdf-name-input {
            display: flex;
            flex-direction: column;
        }

        .pdf-name-input label {
            font-size: 13px;
            font-weight: 600;
            color: #333;
            margin-bottom: 8px;
        }

        .pdf-name-field {
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 13px;
            background: white;
            transition: border-color 0.3s ease;
        }

        .pdf-name-field:focus {
            outline: none;
            border-color: #4CAF50;
            box-shadow: 0 0 0 3px rgba(76, 175, 80, 0.1);
        }

        .pdf-status {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 40px;
            font-size: 12px;
            color: #666;
        }

        .pdf-status.success {
            color: #4CAF50;
            font-weight: 600;
        }

        .pdf-status.error {
            color: #f44336;
            font-weight: 600;
        }

        .custom-pdf-entry {
            background: white;
            border: 1px solid #ddd;
            border-radius: 6px;
            padding: 20px;
            margin-bottom: 15px;
            position: relative;
            animation: fadeIn 0.3s ease-in-out;
        }

        .custom-pdf-entry-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 12px;
            border-bottom: 1px solid #e0e0e0;
        }

        .custom-pdf-entry-title {
            font-size: 14px;
            font-weight: 600;
            color: #1a1a1a;
        }

        .btn-remove-pdf {
            background: #f44336;
            color: white;
            border: none;
            padding: 6px 12px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-remove-pdf:hover {
            background: #d32f2f;
            transform: translateY(-1px);
        }

        .custom-pdf-inputs {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }

        /* Responsive PDF Layout */
        @media (max-width: 768px) {
            .pdf-input-row {
                grid-template-columns: 1fr;
            }

            .custom-pdf-inputs {
                grid-template-columns: 1fr;
            }

            .pdf-status {
                display: none;
            }
        }

        /* Supplier Dropdown Styling */
        .supplier-dropdown-item:hover {
            background-color: #f5f5f5;
        }

        .supplier-dropdown-item input[type="checkbox"] {
            cursor: pointer;
        }

        .supplier-search-input {
            width: 100%;
        }

        .supplier-tag {
            background: #d4af37;
            color: #1a1a1a;
            padding: 8px 12px;
            border-radius: 20px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-weight: 500;
        }

        .selected-suppliers-display {
            margin-top: 15px;
        }

        .supplier-tags-container {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }
    </style>
</head>
<body>
    <?php require_once 'includes/navigation.php'; ?>

    <div class="container">
        <h1 class="page-title"><?php echo __('page_title_add_freight'); ?></h1>

        <?php if (!empty($error)): ?>
            <div class="error-message"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <?php if (!empty($success)): ?>
            <div class="success-message" style="background-color: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 12px 20px; border-radius: 4px; margin-bottom: 20px;">
                <strong>✓ Success:</strong> <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>

        <div class="form-container">
            <form method="POST" action="add_freight.php">
                <!-- Container Information - Minimal -->
                <div class="form-section">
                    <h2 class="section-title">Container Information</h2>
                    <div class="form-grid">
                        <div class="form-group required">
                            <label for="container_number"><?php echo __('container_number_label'); ?></label>
                            <input type="text" id="container_number" name="container_number" value="<?php echo htmlspecialchars($container_number); ?>" required placeholder="e.g., CONT-2026-001">
                        </div>
                        <div class="form-group">
                            <label for="status"><?php echo __('status_freight'); ?></label>
                            <select id="status" name="status">
                                <?php foreach (array_keys(getFreightStatusOptions()) as $freight_status): ?>
                                    <option value="<?php echo $freight_status; ?>" <?php echo $status === $freight_status ? 'selected' : ''; ?>><?php echo htmlspecialchars(__('status_' . $freight_status)); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Supplier Selection -->
                    <div class="form-grid">
                        <div class="form-group form-full">
                            <label for="supplier_search">Select Suppliers (Optional)</label>
                            <div class="suppliers-wrapper" style="position: relative;">
                                <input type="text" id="supplier_search" placeholder="Search suppliers by name or country..." class="supplier-search-input">
                                <div class="suppliers-dropdown-container" style="position: absolute; top: 100%; left: 0; right: 0; background: white; border: 1px solid #ddd; border-top: none; border-radius: 0 0 4px 4px; max-height: 300px; overflow-y: auto; display: none; z-index: 1000;" id="suppliers_dropdown">
                                    <div class="suppliers-list">
                                        <?php
                                        $suppliers_result = $conn->query("SELECT id, supplier_name, country FROM suppliers WHERE is_active = 1 ORDER BY supplier_name");
                                        while ($sup = $suppliers_result->fetch_assoc()):
                                            $supplier_id = intval($sup['id']);
                                            $supplier_display = htmlspecialchars($sup['supplier_name'] . ' (' . $sup['country'] . ')');
                                        ?>
                                            <label class="supplier-dropdown-item" style="display: flex; align-items: center; padding: 10px 15px; border-bottom: 1px solid #f0f0f0; cursor: pointer; transition: background 0.2s;">
                                                <input type="checkbox" name="supplier_ids[]" value="<?php echo $supplier_id; ?>" class="supplier-checkbox" data-supplier-name="<?php echo htmlspecialchars(strtolower($sup['supplier_name'])); ?>" data-supplier-country="<?php echo htmlspecialchars(strtolower($sup['country'])); ?>" style="margin-right: 10px;">
                                                <span class="supplier-name"><?php echo $supplier_display; ?></span>
                                            </label>
                                        <?php endwhile; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Selected Suppliers Display -->
                    <div id="selected_suppliers_display_js" class="selected-suppliers-display" style="margin-top: 15px; display: none;">
                        <strong style="color: #1a1a1a; display: block; margin-bottom: 10px;">Selected Suppliers:</strong>
                        <div id="selected_suppliers_tags_js" class="supplier-tags-container"></div>
                    </div>
                </div>

                <!-- Additional Notes -->
                <div class="form-section">
                    <h2 class="section-title">Notes</h2>
                    <div class="form-grid">
                        <div class="form-group form-full">
                            <label for="notes"><?php echo __('notes_label'); ?></label>
                            <textarea id="notes" name="notes" placeholder="Add any additional notes about this container..." style="min-height: 80px;"><?php echo htmlspecialchars($notes); ?></textarea>
                        </div>
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="button-group">
                    <a href="shipping_freight.php" class="btn btn-secondary">Cancel</a>
                    <button type="submit" class="btn btn-primary">Create Container</button>
                </div>
            </form>
        </div>
    </div>

    <footer>
        <p>&copy; <?php echo date('Y'); ?> Dardini Stock Manager</p>
    </footer>

    <script>
        // Supplier Checkbox Dropdown Functionality
        const supplierSearch = document.getElementById('supplier_search');
        const suppliersDropdown = document.getElementById('suppliers_dropdown');
        const supplierCheckboxes = document.querySelectorAll('.supplier-checkbox');
        const selectedSuppliersDisplayJs = document.getElementById('selected_suppliers_display_js');
        const selectedSuppliersTagsJs = document.getElementById('selected_suppliers_tags_js');

        // Show/hide dropdown on search input
        if (supplierSearch) {
            supplierSearch.addEventListener('focus', function() {
                suppliersDropdown.style.display = 'block';
            });

            supplierSearch.addEventListener('input', function(e) {
                const searchTerm = e.target.value.toLowerCase();
                const labels = suppliersDropdown.querySelectorAll('.supplier-dropdown-item');

                labels.forEach(label => {
                    const checkbox = label.querySelector('.supplier-checkbox');
                    const supplierName = checkbox.dataset.supplierName || '';
                    const supplierCountry = checkbox.dataset.supplierCountry || '';

                    if (supplierName.includes(searchTerm) || supplierCountry.includes(searchTerm)) {
                        label.style.display = 'flex';
                    } else {
                        label.style.display = 'none';
                    }
                });

                // Show dropdown while searching
                suppliersDropdown.style.display = 'block';
            });
        }

        // Hide dropdown when clicking outside
        document.addEventListener('click', function(e) {
            if (!e.target.closest('.suppliers-wrapper')) {
                suppliersDropdown.style.display = 'none';
            }
        });

        // Update selected suppliers display on checkbox change
        function updateSupplierTagsDisplay() {
            const selectedSuppliers = [];

            supplierCheckboxes.forEach(checkbox => {
                if (checkbox.checked) {
                    const label = checkbox.closest('.supplier-dropdown-item');
                    const supplierName = label.querySelector('.supplier-name').textContent.trim();
                    selectedSuppliers.push(supplierName);
                }
            });

            const displayDiv = selectedSuppliersDisplayJs;
            const tagsContainer = selectedSuppliersTagsJs;

            if (selectedSuppliers.length > 0) {
                displayDiv.style.display = 'block';
                tagsContainer.innerHTML = selectedSuppliers.map(name => `
                    <span class="supplier-tag" style="background: #d4af37; color: #1a1a1a; padding: 8px 12px; border-radius: 20px; display: inline-flex; align-items: center; gap: 8px; font-weight: 500;">${name}</span>
                `).join('');
            } else {
                displayDiv.style.display = 'none';
                tagsContainer.innerHTML = '';
            }
        }

        // Add event listeners to all supplier checkboxes
        supplierCheckboxes.forEach(checkbox => {
            checkbox.addEventListener('change', updateSupplierTagsDisplay);
        });
    </script>
</body>
</html>
