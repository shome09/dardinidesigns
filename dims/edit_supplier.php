<?php
require_once 'config.php';
require_once 'auth.php';
require_once 'lang.php';

requireLogin();

$user = getCurrentUser();
$supplier_id = intval($_GET['id'] ?? 0);
$error = '';
$success = '';

// Handle document deletion
if (isset($_GET['delete_doc'])) {
    $doc_id = intval($_GET['delete_doc']);
    $doc_stmt = $conn->prepare("SELECT file_path FROM supplier_documents WHERE id = ? AND supplier_id = ?");
    $doc_stmt->bind_param('ii', $doc_id, $supplier_id);
    $doc_stmt->execute();
    $doc_result = $doc_stmt->get_result();

    if ($doc_result->num_rows > 0) {
        $doc = $doc_result->fetch_assoc();
        $file_path = __DIR__ . '/assets/supplier_docs/' . $doc['file_path'];

        if (file_exists($file_path)) {
            dimsDeleteAuditedFile($file_path);
        }

        $del_stmt = $conn->prepare("DELETE FROM supplier_documents WHERE id = ?");
        $del_stmt->bind_param('i', $doc_id);
        $del_stmt->execute();

        header('Location: edit_supplier.php?id=' . $supplier_id . '&success=1');
        exit;
    }
}

// Get supplier data
$stmt = $conn->prepare("SELECT * FROM suppliers WHERE id = ?");
$stmt->bind_param('i', $supplier_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header('Location: suppliers.php?error=Supplier+not+found');
    exit;
}

$supplier = $result->fetch_assoc();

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
    $last_contact_date = empty($last_contact_date) ? null : $last_contact_date;
    $notes = trim($_POST['notes'] ?? '');
    $rating = intval($_POST['rating'] ?? 0);
    $is_active = isset($_POST['is_active']) ? 1 : 0;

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
                    $error = 'PDF file exceeds 100MB limit: ' . htmlspecialchars($file_name);
                    continue;
                }

                if ($file_type !== 'application/pdf' && strpos($file_type, 'pdf') === false) {
                    $error = 'Only PDF files are allowed: ' . htmlspecialchars($file_name);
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

    // Validation
    if (empty($supplier_name)) {
        $error = 'Supplier name is required.';
    } else {
        // Check if supplier name already exists (excluding current supplier)
        $check_stmt = $conn->prepare("SELECT id FROM suppliers WHERE supplier_name = ? AND id != ?");
        $check_stmt->bind_param('si', $supplier_name, $supplier_id);
        $check_stmt->execute();
        if ($check_stmt->get_result()->num_rows > 0) {
            $error = 'A supplier with this name already exists.';
        } else {
            // Track changes for audit log
            $changes = [];
            if ($supplier['supplier_name'] !== $supplier_name) $changes['supplier_name'] = ['old' => $supplier['supplier_name'], 'new' => $supplier_name];
            if ($supplier['best_point_of_contact'] !== $best_point_of_contact) $changes['best_point_of_contact'] = ['old' => $supplier['best_point_of_contact'], 'new' => $best_point_of_contact];
            if ($supplier['email'] !== $email) $changes['email'] = ['old' => $supplier['email'], 'new' => $email];
            if ($supplier['phone'] !== $phone) $changes['phone'] = ['old' => $supplier['phone'], 'new' => $phone];
            if ($supplier['wechat'] !== $wechat) $changes['wechat'] = ['old' => $supplier['wechat'], 'new' => $wechat];
            if ($supplier['country'] !== $country) $changes['country'] = ['old' => $supplier['country'], 'new' => $country];
            if ($supplier['products_materials_supplied'] !== $products_materials_supplied) $changes['products_materials_supplied'] = ['old' => $supplier['products_materials_supplied'], 'new' => $products_materials_supplied];
            if ($supplier['moq'] !== $moq) $changes['moq'] = ['old' => $supplier['moq'], 'new' => $moq];
            if ($supplier['lead_time'] !== $lead_time) $changes['lead_time'] = ['old' => $supplier['lead_time'], 'new' => $lead_time];
            if ($supplier['pricing_terms'] !== $pricing_terms) $changes['pricing_terms'] = ['old' => $supplier['pricing_terms'], 'new' => $pricing_terms];
            if ($supplier['quality_comments'] !== $quality_comments) $changes['quality_comments'] = ['old' => $supplier['quality_comments'], 'new' => $quality_comments];
            if ($supplier['last_contact_date'] !== $last_contact_date) $changes['last_contact_date'] = ['old' => $supplier['last_contact_date'], 'new' => $last_contact_date];
            if ($supplier['notes'] !== $notes) $changes['notes'] = ['old' => $supplier['notes'], 'new' => $notes];
            if ($supplier['rating'] !== $rating) $changes['rating'] = ['old' => $supplier['rating'], 'new' => $rating];
            if ($supplier['is_active'] !== $is_active) $changes['is_active'] = ['old' => $supplier['is_active'], 'new' => $is_active];

            // Update supplier
            $sql = "UPDATE suppliers SET
                supplier_name = ?, best_point_of_contact = ?, email = ?, phone = ?, wechat = ?, country = ?,
                products_materials_supplied = ?, moq = ?, lead_time = ?, pricing_terms = ?, quality_comments = ?,
                last_contact_date = ?, notes = ?, rating = ?, is_active = ?
                WHERE id = ?";

            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                $error = 'Database error: ' . $conn->error;
            } else {
                $stmt->bind_param(
                    'sssssssssssssiii',
                    $supplier_name, $best_point_of_contact, $email, $phone, $wechat, $country,
                    $products_materials_supplied, $moq, $lead_time, $pricing_terms, $quality_comments,
                    $last_contact_date, $notes, $rating, $is_active, $supplier_id
                );

                if ($stmt->execute()) {
                    $success = 'Supplier updated successfully!';
                    // Reload supplier data to display updated values
                    $supplier = $conn->query("SELECT * FROM suppliers WHERE id = $supplier_id")->fetch_assoc();
                    $supplier_name = $supplier['supplier_name'];
                    $best_point_of_contact = $supplier['best_point_of_contact'];
                    $email = $supplier['email'];
                    $phone = $supplier['phone'];
                    $wechat = $supplier['wechat'];
                    $country = $supplier['country'];
                    $products_materials_supplied = $supplier['products_materials_supplied'];
                    $moq = $supplier['moq'];
                    $lead_time = $supplier['lead_time'];
                    $pricing_terms = $supplier['pricing_terms'];
                    $quality_comments = $supplier['quality_comments'];
                    $last_contact_date = $supplier['last_contact_date'];
                    $notes = $supplier['notes'];
                    $rating = $supplier['rating'];
                    $is_active = $supplier['is_active'];
                } else {
                    $error = 'Failed to update supplier: ' . $stmt->error;
                }
            }
        }
    }
} else {
    // Load existing data
    $supplier_name = $supplier['supplier_name'];
    $best_point_of_contact = $supplier['best_point_of_contact'];
    $email = $supplier['email'];
    $phone = $supplier['phone'];
    $wechat = $supplier['wechat'];
    $country = $supplier['country'];
    $products_materials_supplied = $supplier['products_materials_supplied'];
    $moq = $supplier['moq'];
    $lead_time = $supplier['lead_time'];
    $pricing_terms = $supplier['pricing_terms'];
    $quality_comments = $supplier['quality_comments'];
    $last_contact_date = $supplier['last_contact_date'];
    $notes = $supplier['notes'];
    $rating = $supplier['rating'];
    $is_active = $supplier['is_active'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Supplier - DIMS</title>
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
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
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

        .form-group.checkbox {
            flex-direction: row;
            align-items: center;
            gap: 10px;
        }

        .form-group.checkbox input {
            width: 20px;
            height: 20px;
            cursor: pointer;
        }

        .form-group.checkbox label {
            margin: 0;
            text-transform: none;
            font-weight: 500;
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

        .metadata {
            background: rgba(212, 175, 55, 0.1);
            border-left: 3px solid #d4af37;
            padding: 15px;
            border-radius: 4px;
            margin-bottom: 20px;
            font-size: 12px;
            color: #666;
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
            .header {
                flex-direction: column;
                align-items: flex-start;
            }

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
            <span>Edit Supplier</span>
        </div>

        <div class="header">
            <h1>
                <i class="fas fa-edit"></i> Edit Supplier
            </h1>
        </div>

        <div class="metadata">
            <i class="fas fa-info-circle"></i>
            Created: <?php echo date('Y-m-d H:i', strtotime($supplier['created_at'])); ?> |
            Last Updated: <?php echo date('Y-m-d H:i', strtotime($supplier['updated_at'])); ?>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i>
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <div class="form-container">
            <div class="info-box">
                <i class="fas fa-info-circle"></i> Update supplier details below. Save to record changes.
            </div>

            <form method="POST" action="edit_supplier.php?id=<?php echo $supplier_id; ?>" enctype="multipart/form-data">
                <!-- Basic Information -->
                <div class="form-section">
                    <h2><i class="fas fa-id-card"></i> Basic Information</h2>
                    <div class="form-grid">
                        <div class="form-group full">
                            <label for="supplier_name">Supplier Name <span class="required">*</span></label>
                            <input type="text" id="supplier_name" name="supplier_name" required value="<?php echo htmlspecialchars($supplier_name); ?>" placeholder="e.g., ABC Manufacturing Ltd">
                        </div>

                        <div class="form-group">
                            <label for="country">Country</label>
                            <input type="text" id="country" name="country" value="<?php echo htmlspecialchars($country); ?>" placeholder="e.g., China, India, Vietnam">
                        </div>

                        <div class="form-group">
                            <label for="best_point_of_contact">Best Point of Contact</label>
                            <input type="text" id="best_point_of_contact" name="best_point_of_contact" value="<?php echo htmlspecialchars($best_point_of_contact); ?>" placeholder="Person's name">
                        </div>
                    </div>
                </div>

                <!-- Contact Information -->
                <div class="form-section">
                    <h2><i class="fas fa-phone"></i> Contact Information</h2>
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="email">Email</label>
                            <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($email ?? ''); ?>" placeholder="email@example.com">
                        </div>

                        <div class="form-group">
                            <label for="phone">Phone</label>
                            <input type="tel" id="phone" name="phone" value="<?php echo htmlspecialchars($phone ?? ''); ?>" placeholder="+1 234 567 8900">
                        </div>

                        <div class="form-group">
                            <label for="wechat">WeChat</label>
                            <input type="text" id="wechat" name="wechat" value="<?php echo htmlspecialchars($wechat ?? ''); ?>" placeholder="WeChat ID">
                        </div>

                        <div class="form-group">
                            <label for="last_contact_date">Last Contact Date</label>
                            <input type="date" id="last_contact_date" name="last_contact_date" value="<?php echo htmlspecialchars($last_contact_date ?? ''); ?>">
                        </div>
                    </div>
                </div>

                <!-- Products & Materials -->
                <div class="form-section">
                    <h2><i class="fas fa-box"></i> Products & Materials</h2>
                    <div class="form-grid">
                        <div class="form-group full">
                            <label for="products_materials_supplied">Products / Materials Supplied</label>
                            <textarea id="products_materials_supplied" name="products_materials_supplied" placeholder="e.g., faucets, handles, sinks, doors, counters"><?php echo htmlspecialchars($products_materials_supplied ?? ''); ?></textarea>
                        </div>

                        <div class="form-group">
                            <label for="moq">Minimum Order Quantity (MOQ)</label>
                            <input type="text" id="moq" name="moq" value="<?php echo htmlspecialchars($moq ?? ''); ?>" placeholder="e.g., 100 units, 1 container">
                        </div>

                        <div class="form-group">
                            <label for="lead_time">Lead Time</label>
                            <input type="text" id="lead_time" name="lead_time" value="<?php echo htmlspecialchars($lead_time ?? ''); ?>" placeholder="e.g., 30 days, 4-6 weeks">
                        </div>
                    </div>
                </div>

                <!-- Terms & Conditions -->
                <div class="form-section">
                    <h2><i class="fas fa-file-contract"></i> Terms & Conditions</h2>
                    <div class="form-grid">
                        <div class="form-group full">
                            <label for="pricing_terms">Pricing Terms</label>
                            <textarea id="pricing_terms" name="pricing_terms" placeholder="e.g., 30% deposit, net 60 days | FOB Shanghai | 2% early payment discount"><?php echo htmlspecialchars($pricing_terms ?? ''); ?></textarea>
                        </div>

                        <div class="form-group full">
                            <label for="quality_comments">Quality Comments</label>
                            <textarea id="quality_comments" name="quality_comments" placeholder="e.g., Consistent quality, minor defects in 5% of shipments, excellent packaging"><?php echo htmlspecialchars($quality_comments ?? ''); ?></textarea>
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
                                    <input type="radio" id="star5" name="rating" value="5" <?php echo $rating === 5 ? 'checked' : ''; ?>>
                                    <label for="star5"><i class="fas fa-star"></i></label>

                                    <input type="radio" id="star4" name="rating" value="4" <?php echo $rating === 4 ? 'checked' : ''; ?>>
                                    <label for="star4"><i class="fas fa-star"></i></label>

                                    <input type="radio" id="star3" name="rating" value="3" <?php echo $rating === 3 ? 'checked' : ''; ?>>
                                    <label for="star3"><i class="fas fa-star"></i></label>

                                    <input type="radio" id="star2" name="rating" value="2" <?php echo $rating === 2 ? 'checked' : ''; ?>>
                                    <label for="star2"><i class="fas fa-star"></i></label>

                                    <input type="radio" id="star1" name="rating" value="1" <?php echo $rating === 1 ? 'checked' : ''; ?>>
                                    <label for="star1"><i class="fas fa-star"></i></label>
                                </div>
                            </div>
                        </div>

                        <div class="form-group full">
                            <label for="notes">Additional Notes</label>
                            <textarea id="notes" name="notes" placeholder="e.g., Multiple contacts in factory, prefers email, annual review meeting planned, etc."><?php echo htmlspecialchars($notes ?? ''); ?></textarea>
                        </div>

                        <div class="form-group checkbox">
                            <input type="checkbox" id="is_active" name="is_active" value="1" <?php echo $is_active ? 'checked' : ''; ?>>
                            <label for="is_active">Supplier is Active</label>
                        </div>
                    </div>
                </div>

                <!-- Documents Section -->
                <div class="form-section">
                    <h2><i class="fas fa-file-pdf"></i> Documents (PDFs)</h2>
                    <div class="form-grid">
                        <!-- Existing Documents -->
                        <?php
                        $doc_result = $conn->query("SELECT * FROM supplier_documents WHERE supplier_id = $supplier_id ORDER BY uploaded_at DESC");
                        if ($doc_result && $doc_result->num_rows > 0) {
                            ?>
                            <div class="form-group full">
                                <label>Uploaded Documents</label>
                                <div style="background: #f9f9f9; padding: 15px; border-radius: 6px; max-height: 300px; overflow-y: auto;">
                                    <?php while ($doc = $doc_result->fetch_assoc()) { ?>
                                        <div style="display: flex; justify-content: space-between; align-items: center; padding: 10px; border-bottom: 1px solid #ddd;">
                                            <div>
                                                <strong><?php echo htmlspecialchars($doc['document_name']); ?></strong>
                                                <br>
                                                <small style="color: #666;">
                                                    <?php echo number_format($doc['file_size'] / 1024 / 1024, 2); ?> MB •
                                                    <?php echo date('M d, Y H:i', strtotime($doc['uploaded_at'])); ?>
                                                </small>
                                            </div>
                                            <div style="display: flex; gap: 8px;">
                                                <a href="assets/supplier_docs/<?php echo htmlspecialchars($doc['file_path']); ?>" target="_blank" class="btn btn-sm btn-info">
                                                    <i class="fas fa-eye"></i> View
                                                </a>
                                                <a href="assets/supplier_docs/<?php echo htmlspecialchars($doc['file_path']); ?>" download class="btn btn-sm btn-primary">
                                                    <i class="fas fa-download"></i> Download
                                                </a>
                                                <a href="?id=<?php echo $supplier_id; ?>&delete_doc=<?php echo $doc['id']; ?>" onclick="return confirm('Delete this document?');" class="btn btn-sm btn-danger">
                                                    <i class="fas fa-trash"></i> Delete
                                                </a>
                                            </div>
                                        </div>
                                    <?php } ?>
                                </div>
                            </div>
                            <?php
                        }
                        ?>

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
                        <i class="fas fa-save"></i> Save Changes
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
