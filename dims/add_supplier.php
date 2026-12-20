<?php
require_once 'config.php';
require_once 'auth.php';
require_once 'lang.php';

requireLogin();

$user = getCurrentUser();
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $supplier_name = trim($_POST['supplier_name'] ?? '');
    $best_point_of_contact = trim($_POST['best_point_of_contact'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $wechat = trim($_POST['wechat'] ?? '');
    $country = trim($_POST['country'] ?? '');
    $products_materials_supplied = trim($_POST['products_materials_supplied'] ?? '');
    $moq = trim($_POST['moq'] ?? '');
    $lead_time = trim($_POST['lead_time'] ?? '');
    $pricing_terms = trim($_POST['pricing_terms'] ?? '');
    $quality_comments = trim($_POST['quality_comments'] ?? '');
    $last_contact_date = trim($_POST['last_contact_date'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    $rating = intval($_POST['rating'] ?? 0);
    $last_contact_date = empty($last_contact_date) ? null : $last_contact_date;

    // Validation
    if (empty($supplier_name)) {
        $error = 'Supplier name is required.';
    } else {
        // Check if supplier already exists
        $check_stmt = $conn->prepare("SELECT id FROM suppliers WHERE supplier_name = ?");
        $check_stmt->bind_param('s', $supplier_name);
        $check_stmt->execute();
        if ($check_stmt->get_result()->num_rows > 0) {
            $error = 'A supplier with this name already exists.';
        } else {
            // Insert new supplier
            $sql = "INSERT INTO suppliers (
                supplier_name, best_point_of_contact, email, phone, wechat, country,
                products_materials_supplied, moq, lead_time, pricing_terms, quality_comments,
                last_contact_date, notes, rating, created_by, is_active
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)";

            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                $error = 'Database error: ' . $conn->error;
            } else {
                $stmt->bind_param(
                    'sssssssssssssii',
                    $supplier_name, $best_point_of_contact, $email, $phone, $wechat, $country,
                    $products_materials_supplied, $moq, $lead_time, $pricing_terms, $quality_comments,
                    $last_contact_date, $notes, $rating, $user['id']
                );

                if ($stmt->execute()) {
                    $supplier_id = $conn->insert_id;

                    // Handle PDF uploads
                    if (isset($_FILES['supplier_documents']) && is_array($_FILES['supplier_documents']['tmp_name'])) {
                        $upload_dir = __DIR__ . '/assets/supplier_docs/';
                        if (!is_dir($upload_dir)) {
                            mkdir($upload_dir, 0755, true);
                        }

                        foreach ($_FILES['supplier_documents']['tmp_name'] as $key => $tmp_file) {
                            if ($_FILES['supplier_documents']['error'][$key] === UPLOAD_ERR_OK) {
                                $file_name = $_FILES['supplier_documents']['name'][$key];
                                $file_size = $_FILES['supplier_documents']['size'][$key];
                                $file_type = mime_content_type($tmp_file);

                                // Validation
                                if ($file_size > 104857600) { // 100MB
                                    continue;
                                }

                                if ($file_type !== 'application/pdf' && strpos($file_type, 'pdf') === false) {
                                    continue;
                                }

                                // Generate unique filename
                                $unique_name = $supplier_id . '_' . time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $file_name);
                                $upload_path = $upload_dir . $unique_name;

                                if (dimsMoveAuditedUpload($tmp_file, $upload_path)) {
                                    // Save to database
                                    $doc_stmt = $conn->prepare("INSERT INTO supplier_documents (supplier_id, document_name, file_path, file_size, uploaded_by, description) VALUES (?, ?, ?, ?, ?, ?)");
                                    $description = $_POST['document_description'][$key] ?? '';
                                    $doc_stmt->bind_param('isssis', $supplier_id, $file_name, $unique_name, $file_size, $user['id'], $description);
                                    $doc_stmt->execute();
                                }
                            }
                        }
                    }

                    header('Location: suppliers.php?success=1');
                    exit;
                } else {
                    $error = 'Failed to add supplier: ' . $stmt->error;
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Supplier - DIMS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%);
            color: #333;
            min-height: 100vh;
            padding: 20px;
        }

        .container {
            max-width: 1000px;
            margin: 0 auto;
        }

        .breadcrumb {
            margin-bottom: 20px;
            color: #999;
        }

        .breadcrumb a {
            color: #d4af37;
            text-decoration: none;
        }

        .breadcrumb a:hover {
            text-decoration: underline;
        }

        .header {
            margin-bottom: 30px;
        }

        .header h1 {
            color: white;
            font-size: 32px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 600;
        }

        .form-container {
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
        }

        .alert {
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 600;
        }

        .alert-error {
            background: rgba(244, 67, 54, 0.1);
            color: #f44336;
            border: 2px solid #f44336;
        }

        .alert-success {
            background: rgba(76, 175, 80, 0.1);
            color: #4caf50;
            border: 2px solid #4caf50;
        }

        .form-section {
            margin-bottom: 30px;
        }

        .form-section h2 {
            color: #333;
            font-size: 18px;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid #e0e0e0;
            font-weight: 600;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        .form-group label {
            color: #333;
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            padding: 10px 12px;
            background: #fafafa;
            border: 2px solid #e0e0e0;
            color: #333;
            border-radius: 6px;
            font-size: 14px;
            font-family: inherit;
            transition: all 0.3s ease;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #d4af37;
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
            background: white;
        }

        .form-group textarea {
            resize: vertical;
            min-height: 80px;
            font-family: 'Courier New', monospace;
        }

        .form-group.full {
            grid-column: 1 / -1;
        }

        .required {
            color: #f44336;
        }

        .form-actions {
            display: flex;
            gap: 10px;
            margin-top: 30px;
            justify-content: flex-end;
        }

        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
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

        .btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .info-box {
            background: rgba(33, 150, 243, 0.1);
            border-left: 3px solid #2196f3;
            padding: 15px;
            border-radius: 4px;
            margin-bottom: 20px;
            color: #1976d2;
            font-size: 13px;
        }

        .rating-container {
            display: flex;
            gap: 10px;
            align-items: center;
        }

        .rating-stars {
            display: flex;
            gap: 5px;
        }

        .rating-stars input {
            display: none;
        }

        .rating-stars label {
            cursor: pointer;
            font-size: 24px;
            color: #ddd;
            transition: color 0.3s ease;
            margin: 0;
            padding: 0;
            text-transform: none;
            text-align: center;
            width: 30px;
        }

        .rating-stars label:hover,
        .rating-stars label:hover ~ label,
        .rating-stars input:checked ~ label {
            color: #ffc107;
        }

        .rating-stars {
            flex-direction: row-reverse;
        }

        @media (max-width: 768px) {
            .form-grid {
                grid-template-columns: 1fr;
            }

            .form-actions {
                flex-direction: column;
            }

            .btn {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
</head>
<body>
<?php require_once 'includes/navigation.php'; ?>

    <div class="container">
        <div class="breadcrumb">
            <a href="dashboard.php"><i class="fas fa-home"></i> Home</a> /
            <a href="suppliers.php"><i class="fas fa-building"></i> Suppliers</a> /
            <span>Add New Supplier</span>
        </div>

        <div class="header">
            <h1>
                <i class="fas fa-plus-circle"></i> Add New Supplier
            </h1>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i>
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <div class="form-container">
            <div class="info-box">
                <i class="fas fa-info-circle"></i> Fill in the supplier details below. Mark dates as YYYY-MM-DD format.
            </div>

            <form method="POST" action="add_supplier.php" enctype="multipart/form-data">
                <!-- Basic Information -->
                <div class="form-section">
                    <h2><i class="fas fa-id-card"></i> Basic Information</h2>
                    <div class="form-grid">
                        <div class="form-group full">
                            <label for="supplier_name">Supplier Name <span class="required">*</span></label>
                            <input type="text" id="supplier_name" name="supplier_name" required placeholder="e.g., ABC Manufacturing Ltd">
                        </div>

                        <div class="form-group">
                            <label for="country">Country</label>
                            <input type="text" id="country" name="country" placeholder="e.g., China, India, Vietnam">
                        </div>

                        <div class="form-group">
                            <label for="best_point_of_contact">Best Point of Contact</label>
                            <input type="text" id="best_point_of_contact" name="best_point_of_contact" placeholder="Person's name">
                        </div>
                    </div>
                </div>

                <!-- Contact Information -->
                <div class="form-section">
                    <h2><i class="fas fa-phone"></i> Contact Information</h2>
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="email">Email</label>
                            <input type="email" id="email" name="email" placeholder="email@example.com">
                        </div>

                        <div class="form-group">
                            <label for="phone">Phone/Phone</label>
                            <input type="tel" id="phone" name="phone" placeholder="+1 234 567 8900">
                        </div>

                        <div class="form-group">
                            <label for="wechat">WeChat</label>
                            <input type="text" id="wechat" name="wechat" placeholder="WeChat ID">
                        </div>

                        <div class="form-group">
                            <label for="last_contact_date">Last Contact Date</label>
                            <input type="date" id="last_contact_date" name="last_contact_date">
                        </div>
                    </div>
                </div>

                <!-- Products & Materials -->
                <div class="form-section">
                    <h2><i class="fas fa-box"></i> Products & Materials</h2>
                    <div class="form-grid">
                        <div class="form-group full">
                            <label for="products_materials_supplied">Products / Materials Supplied</label>
                            <textarea id="products_materials_supplied" name="products_materials_supplied" placeholder="e.g., faucets, handles, sinks, doors, counters"></textarea>
                        </div>

                        <div class="form-group">
                            <label for="moq">Minimum Order Quantity (MOQ)</label>
                            <input type="text" id="moq" name="moq" placeholder="e.g., 100 units, 1 container">
                        </div>

                        <div class="form-group">
                            <label for="lead_time">Lead Time</label>
                            <input type="text" id="lead_time" name="lead_time" placeholder="e.g., 30 days, 4-6 weeks">
                        </div>
                    </div>
                </div>

                <!-- Terms & Conditions -->
                <div class="form-section">
                    <h2><i class="fas fa-file-contract"></i> Terms & Conditions</h2>
                    <div class="form-grid">
                        <div class="form-group full">
                            <label for="pricing_terms">Pricing Terms</label>
                            <textarea id="pricing_terms" name="pricing_terms" placeholder="e.g., 30% deposit, net 60 days | FOB Shanghai | 2% early payment discount"></textarea>
                        </div>

                        <div class="form-group full">
                            <label for="quality_comments">Quality Comments</label>
                            <textarea id="quality_comments" name="quality_comments" placeholder="e.g., Consistent quality, minor defects in 5% of shipments, excellent packaging"></textarea>
                        </div>
                    </div>
                </div>

                <!-- Additional Information -->
                <div class="form-section">
                    <h2><i class="fas fa-star"></i> Supplier Rating & Notes</h2>
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Supplier Rating</label>
                            <div class="rating-container">
                                <div class="rating-stars">
                                    <input type="radio" id="star5" name="rating" value="5">
                                    <label for="star5"><i class="fas fa-star"></i></label>

                                    <input type="radio" id="star4" name="rating" value="4">
                                    <label for="star4"><i class="fas fa-star"></i></label>

                                    <input type="radio" id="star3" name="rating" value="3">
                                    <label for="star3"><i class="fas fa-star"></i></label>

                                    <input type="radio" id="star2" name="rating" value="2">
                                    <label for="star2"><i class="fas fa-star"></i></label>

                                    <input type="radio" id="star1" name="rating" value="1">
                                    <label for="star1"><i class="fas fa-star"></i></label>
                                </div>
                            </div>
                        </div>

                        <div class="form-group full">
                            <label for="notes">Additional Notes</label>
                            <textarea id="notes" name="notes" placeholder="e.g., Multiple contacts in factory, prefers email, annual review meeting planned, etc."></textarea>
                        </div>
                    </div>
                </div>

                <!-- Documents Section -->
                <div class="form-section">
                    <h2><i class="fas fa-file-pdf"></i> Documents (PDFs)</h2>
                    <div class="form-grid">
                        <!-- Upload New Documents -->
                        <div class="form-group full">
                            <label for="supplier_documents">Add PDF Documents (Max 100MB each)</label>
                            <input type="file" id="supplier_documents" name="supplier_documents[]" accept=".pdf" multiple>
                            <small style="color: #666;">Hold Ctrl/Cmd to select multiple files</small>
                        </div>

                        <!-- Document Descriptions (optional) -->
                        <div id="doc_descriptions_container"></div>
                    </div>
                </div>

                <div class="form-actions">
                    <a href="suppliers.php" class="btn btn-secondary">
                        <i class="fas fa-times"></i> Cancel
                    </a>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Add Supplier
                    </button>
                </div>
            </form>
        </div>
    </div>
</body>
<script>
document.getElementById('supplier_documents').addEventListener('change', function() {
    const container = document.getElementById('doc_descriptions_container');
    container.innerHTML = '';

    if (this.files.length > 0) {
        const title = document.createElement('label');
        title.textContent = 'Document Descriptions (Optional)';
        title.style.marginTop = '15px';
        container.appendChild(title);

        Array.from(this.files).forEach((file, index) => {
            const group = document.createElement('div');
            group.className = 'form-group full';
            group.style.marginTop = '10px';

            const label = document.createElement('label');
            label.textContent = file.name + ' (Max 100MB)';
            label.style.fontSize = '0.9em';

            const input = document.createElement('input');
            input.type = 'text';
            input.name = 'document_description[]';
            input.placeholder = 'e.g., Certificate of Origin, Quotation, Invoice...';
            input.style.marginTop = '5px';

            group.appendChild(label);
            group.appendChild(input);
            container.appendChild(group);
        });
    }
});
</script>
</html>
