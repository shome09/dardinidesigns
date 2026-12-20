<?php
require_once 'config.php';
require_once 'auth.php';
require_once 'lang.php';

requireAnyRole(['admin', 'manager']);

$user = getCurrentUser();
$error = '';
$success = '';
$stock_id = intval($_GET['id'] ?? 0);

if ($stock_id === 0) {
    header("Location: inventory.php");
    exit;
}

// Fetch stock details
$stmt = $conn->prepare("SELECT * FROM stock WHERE id = ?");
$stmt->bind_param('i', $stock_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header("Location: inventory.php?error=Product not found");
    exit;
}

$stock = $result->fetch_assoc();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $quantity_change = intval($_POST['quantity_change'] ?? 0);
    $reason = $_POST['reason'] ?? '';

    if (empty($action) || $quantity_change === 0) {
        $error = 'Action and quantity are required';
    } else {
        $old_quantity = $stock['quantity'];

        if ($action === 'add') {
            $new_quantity = $old_quantity + $quantity_change;
        } elseif ($action === 'subtract') {
            if ($old_quantity < $quantity_change) {
                $error = __('error_insufficient_stock');
            } else {
                $new_quantity = $old_quantity - $quantity_change;
            }
        } else {
            $error = 'Invalid action';
        }

        if (empty($error)) {
            // Start transaction
            $conn->begin_transaction();

            try {
                dimsAssertLocalStockOwnership($stock_id);
                // Update stock quantity
                $update_stmt = $conn->prepare("UPDATE stock SET quantity = ? WHERE id = ?");
                $update_stmt->bind_param('ii', $new_quantity, $stock_id);
                $update_stmt->execute();

                // Log the history
                $history_stmt = $conn->prepare("
                    INSERT INTO stock_history (stock_id, action, old_quantity, new_quantity, reason, created_by)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $history_stmt->bind_param('isiiss', $stock_id, $action, $old_quantity, $new_quantity, $reason, $user['user_id']);
                $history_stmt->execute();

                $conn->commit();
                $success = __('success_adjust') . ' (' . $old_quantity . ' → ' . $new_quantity . ')';

                // Refresh stock data
                $stock['quantity'] = $new_quantity;
            } catch (Exception $e) {
                $conn->rollback();
                $error = 'Error adjusting stock: ' . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="<?php echo getCurrentLanguage(); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo __('page_title_adjust'); ?> - Stock Management</title>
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
            max-width: 900px;
            margin: 0 auto;
            padding: 30px 20px;
        }

        .page-title {
            color: white;
            margin-bottom: 30px;
            font-size: 32px;
            font-weight: 600;
        }

        .grid-layout {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 25px;
        }

        .form-card {
            background: white;
            padding: 35px;
            border-radius: 10px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
            border-left: 5px solid #d4af37;
        }

        .info-card {
            background: white;
            padding: 35px;
            border-radius: 10px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
            border-left: 5px solid #d4af37;
        }

        .form-group {
            margin-bottom: 25px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            color: #333;
            font-weight: 600;
            font-size: 14px;
        }

        input[type="text"],
        input[type="number"],
        input[type="email"],
        textarea,
        select {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 6px;
            font-size: 14px;
            transition: all 0.3s ease;
            background: #fafafa;
            font-family: inherit;
        }

        input[type="text"]:focus,
        input[type="number"]:focus,
        input[type="email"]:focus,
        textarea:focus,
        select:focus {
            outline: none;
            border-color: #d4af37;
            background: white;
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }

        textarea {
            resize: vertical;
            min-height: 100px;
        }

        .radio-group {
            display: flex;
            gap: 20px;
            margin-bottom: 20px;
        }

        .radio-option {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .radio-option input[type="radio"] {
            width: auto;
            margin: 0;
        }

        .radio-option label {
            margin-bottom: 0;
            cursor: pointer;
        }

        .info-section {
            margin-bottom: 25px;
            padding-bottom: 25px;
            border-bottom: 2px solid #f0f0f0;
        }

        .info-section:last-child {
            margin-bottom: 0;
            padding-bottom: 0;
            border-bottom: none;
        }

        .info-label {
            color: #999;
            font-size: 13px;
            text-transform: uppercase;
            font-weight: 600;
            margin-bottom: 8px;
            letter-spacing: 0.5px;
        }

        .info-value {
            color: #1a1a1a;
            font-size: 24px;
            font-weight: bold;
            margin-bottom: 5px;
        }

        .info-detail {
            color: #666;
            font-size: 14px;
        }

        .button-group {
            display: flex;
            gap: 15px;
            margin-top: 30px;
        }

        .btn {
            padding: 12px 30px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
        }

        .btn-primary {
            background: linear-gradient(135deg, #d4af37 0%, #b8941e 100%);
            color: #1a1a1a;
            flex: 1;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(212, 175, 55, 0.3);
        }

        .btn-secondary {
            background: #444;
            color: #d4af37;
            border: 2px solid #d4af37;
            flex: 1;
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

        .breadcrumb {
            color: #ddd;
            font-size: 14px;
            margin-bottom: 20px;
        }

        .breadcrumb a {
            color: #d4af37;
            text-decoration: none;
        }

        .breadcrumb a:hover {
            text-decoration: underline;
        }

        .language-toggle {
            display: flex;
            gap: 5px;
        }

        .language-toggle button {
            background: transparent;
            border: 2px solid #d4af37;
            color: #d4af37;
            padding: 6px 12px;
            border-radius: 4px;
            cursor: pointer;
            font-weight: 600;
            font-size: 12px;
            transition: all 0.3s ease;
        }

        .language-toggle button.active {
            background: #d4af37;
            color: #1a1a1a;
        }

        .language-toggle button:hover {
            background: #d4af37;
            color: #1a1a1a;
        }

        .badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-top: 5px;
        }

        .badge-category {
            background: #d4f1d4;
            color: #2d6e2d;
        }

        @media (max-width: 768px) {
            .nav-links {
                display: none;
            }

            .grid-layout {
                grid-template-columns: 1fr;
            }

            .button-group {
                flex-direction: column;
            }

            .page-title {
                font-size: 24px;
            }

            .form-card,
            .info-card {
                padding: 20px;
            }

            header nav {
                flex-wrap: wrap;
            }

            .nav-left {
                width: 100%;
                gap: 10px;
            }

            .nav-right {
                width: 100%;
                margin-top: 15px;
            }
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

        footer p {
            margin: 0;
        }
    </style>
</head>
<body>
<?php require_once 'includes/navigation.php'; ?>

    <div class="container">
        <div class="breadcrumb">
            <a href="dashboard.php"><?php echo __('dashboard'); ?></a> / <a href="inventory.php"><?php echo __('inventory'); ?></a> / <?php echo __('adjust'); ?>
        </div>

        <h1 class="page-title"><?php echo __('page_title_adjust'); ?>: <?php echo htmlspecialchars($stock['product_name']); ?></h1>

        <div class="grid-layout">
            <div class="form-card">
                <?php if (!empty($success)): ?>
                    <div class="success-message"><?php echo htmlspecialchars($success); ?></div>
                <?php endif; ?>

                <?php if (!empty($error)): ?>
                    <div class="error-message"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>

                <form method="POST" action="">
                    <div class="form-group">
                        <label><?php echo __('action_label'); ?></label>
                        <div class="radio-group">
                            <div class="radio-option">
                                <input type="radio" id="add" name="action" value="add" checked>
                                <label for="add">➕ <?php echo __('add_stock'); ?></label>
                            </div>
                            <div class="radio-option">
                                <input type="radio" id="subtract" name="action" value="subtract">
                                <label for="subtract">➖ <?php echo __('subtract_stock'); ?></label>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="quantity_change"><?php echo __('quantity_change'); ?> *</label>
                        <input type="number" id="quantity_change" name="quantity_change" min="1" required placeholder="Enter quantity">
                    </div>

                    <div class="form-group">
                        <label for="reason"><?php echo __('reason_label'); ?></label>
                        <textarea id="reason" name="reason" placeholder="<?php echo __('reason_placeholder'); ?>"></textarea>
                    </div>

                    <div class="button-group">
                        <button type="submit" class="btn btn-primary"><i class="fas fa-sync"></i> <?php echo __('adjust'); ?></button>
                        <a href="inventory.php" class="btn btn-secondary"><i class="fas fa-times"></i> <?php echo __('cancel'); ?></a>
                    </div>
                </form>
            </div>

            <div class="info-card">
                <div class="info-section">
                    <div class="info-label"><?php echo __('product_name'); ?></div>
                    <div class="info-value"><?php echo htmlspecialchars($stock['product_name']); ?></div>
                </div>

                <div class="info-section">
                    <div class="info-label"><?php echo __('sku'); ?></div>
                    <div class="info-detail" style="font-family: 'Courier New', monospace;"><?php echo htmlspecialchars($stock['sku']); ?></div>
                </div>

                <div class="info-section">
                    <div class="info-label"><?php echo __('current_stock_info'); ?></div>
                    <div class="info-value"><?php echo $stock['quantity']; ?> units</div>
                </div>

                <div class="info-section">
                    <div class="info-label"><?php echo __('reorder_level'); ?></div>
                    <div class="info-detail"><?php echo $stock['reorder_level']; ?> units</div>
                </div>

                <div class="info-section">
                    <div class="info-label"><?php echo __('category'); ?></div>
                    <div class="info-detail">
                        <span class="badge badge-category"><?php echo htmlspecialchars($stock['category'] ?? __('uncategorized')); ?></span>
                    </div>
                </div>

                <div class="info-section">
                    <div class="info-label"><?php echo __('unit_price'); ?></div>
                    <div class="info-detail">$<?php echo number_format($stock['price'], 2); ?></div>
                </div>

                <div class="info-section">
                    <div class="info-label"><?php echo __('location'); ?></div>
                    <div class="info-detail"><?php echo htmlspecialchars($stock['location'] ?? 'N/A'); ?></div>
                </div>

                <div class="info-section">
                    <div class="info-label"><?php echo __('supplier'); ?></div>
                    <div class="info-detail"><?php echo htmlspecialchars($stock['supplier'] ?? 'N/A'); ?></div>
                </div>
            </div>
        </div>
    </div>

    <footer>
        <p>&copy; <?php echo date('Y'); ?> Dardini Stock Manager</p>
    </footer>
</body>
</html>
