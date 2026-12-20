<?php
require_once 'config.php';
require_once 'auth.php';

requireAnyRole(['admin', 'manager']);

$user = getCurrentUser();
$error = '';
$success = '';
$customer_id = intval($_GET['id'] ?? 0);

if ($customer_id === 0) {
    die('Invalid customer ID');
}

// Get customer details
$get_customer = $conn->prepare("SELECT * FROM customers WHERE id = ?");
$get_customer->bind_param('i', $customer_id);
$get_customer->execute();
$customer_result = $get_customer->get_result();

if ($customer_result->num_rows === 0) {
    die('Customer not found');
}

$customer = $customer_result->fetch_assoc();

// Handle update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'update') {
        $customer_name = trim($_POST['customer_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $address_line1 = trim($_POST['address_line1'] ?? '');
        $address_line2 = trim($_POST['address_line2'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $state_province = trim($_POST['state_province'] ?? '');
        $zip_code = trim($_POST['zip_code'] ?? '');
        $country = trim($_POST['country'] ?? 'USA');
        $notes = trim($_POST['notes'] ?? '');

        if (empty($customer_name)) {
            $error = 'Customer name is required';
        } elseif (empty($phone)) {
            $error = 'Phone number is required';
        } elseif (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Invalid email format';
        } else {
            // Get old values for logging
            $old_values = json_encode($customer);

            $stmt = $conn->prepare("UPDATE customers SET customer_name = ?, email = ?, phone = ?, address_line1 = ?, address_line2 = ?, city = ?, state_province = ?, zip_code = ?, country = ?, notes = ? WHERE id = ?");
            $stmt->bind_param('ssssssssssi', $customer_name, $email, $phone, $address_line1, $address_line2, $city, $state_province, $zip_code, $country, $notes, $customer_id);

            if ($stmt->execute()) {
                logActivity('update', 'customer', $customer_id, null, "Updated customer: $customer_name", $old_values, json_encode(['customer_name' => $customer_name, 'email' => $email, 'phone' => $phone]));
                $success = 'Customer updated successfully!';
                // Refresh customer data
                $get_customer = $conn->prepare("SELECT * FROM customers WHERE id = ?");
                $get_customer->bind_param('i', $customer_id);
                $get_customer->execute();
                $customer = $get_customer->get_result()->fetch_assoc();
            } else {
                $error = 'Error updating customer: ' . $conn->error;
            }
        }
    }
}

// Get customer's purchase history
$sales_query = "
    SELECT
        s.id,
        s.stock_id,
        s.sale_type,
        s.sale_amount,
        s.project_name,
        s.sale_date,
        s.notes,
        st.sku,
        st.product_name,
        st.stone_name
    FROM sales s
    JOIN stock st ON s.stock_id = st.id
    WHERE s.customer_id = ?
    ORDER BY s.sale_date DESC
";

$sales_stmt = $conn->prepare($sales_query);
$sales_stmt->bind_param('i', $customer_id);
$sales_stmt->execute();
$sales_result = $sales_stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Customer - Stock Management</title>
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
            max-width: 1400px;
            margin: 0 auto;
            padding: 30px 20px;
        }

        .page-title {
            color: white;
            margin-bottom: 10px;
            font-size: 32px;
            font-weight: 600;
        }

        .breadcrumb {
            color: #999;
            margin-bottom: 30px;
            font-size: 14px;
        }

        .breadcrumb a {
            color: #d4af37;
            text-decoration: none;
        }

        .breadcrumb a:hover {
            text-decoration: underline;
        }

        .two-column {
            display: grid;
            grid-template-columns: 1fr 1.5fr;
            gap: 30px;
        }

        .form-card {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
            border-left: 5px solid #d4af37;
        }

        .form-card h2 {
            margin-bottom: 20px;
            color: #1a1a1a;
            font-size: 20px;
        }

        .form-group {
            margin-bottom: 15px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #1a1a1a;
            font-weight: 600;
            font-size: 14px;
        }

        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
            font-family: inherit;
        }

        .form-group textarea {
            resize: vertical;
            min-height: 80px;
        }

        .form-group input:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #d4af37;
            box-shadow: 0 0 5px rgba(212, 175, 55, 0.3);
        }

        .btn {
            padding: 12px;
            background: #d4af37;
            color: #1a1a1a;
            border: none;
            border-radius: 5px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            width: 100%;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(212, 175, 55, 0.3);
        }

        .btn-secondary {
            background: #6c757d;
            color: white;
            margin-top: 10px;
        }

        .btn-secondary:hover {
            background: #5a6268;
        }

        .alert {
            padding: 12px 15px;
            margin-bottom: 20px;
            border-radius: 5px;
            font-weight: 500;
        }

        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .purchase-card {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
        }

        .purchase-card h2 {
            margin-bottom: 20px;
            color: #1a1a1a;
            font-size: 20px;
        }

        .table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }

        .table thead {
            background: #f5f5f5;
        }

        .table th {
            padding: 12px;
            text-align: left;
            font-weight: 600;
            color: #1a1a1a;
            border-bottom: 2px solid #d4af37;
            font-size: 13px;
        }

        .table td {
            padding: 12px;
            border-bottom: 1px solid #ddd;
            font-size: 13px;
        }

        .table tbody tr:hover {
            background: #f9f9f9;
        }

        .sale-type-badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 3px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
        }

        .badge-direct {
            background: #d4edda;
            color: #155724;
        }

        .badge-project {
            background: #cfe2ff;
            color: #084298;
        }

        .badge-internal {
            background: #e2e3e5;
            color: #383d41;
        }

        .badge-restock {
            background: #fff3cd;
            color: #664d03;
        }

        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #999;
        }

        .empty-state h3 {
            color: #1a1a1a;
            margin-bottom: 10px;
        }

        .button-group {
            display: flex;
            gap: 10px;
        }

        .button-group button {
            flex: 1;
        }
    </style>
</head>
<body>
<?php require_once 'includes/navigation.php'; ?>

<div class="container">
    <h1 class="page-title">Edit Customer</h1>
    <div class="breadcrumb">
        <a href="customers.php">Customers</a> / <?php echo htmlspecialchars($customer['customer_name']); ?>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
    <?php endif; ?>

    <div class="two-column">
        <!-- Edit Customer Form -->
        <div class="form-card">
            <h2>Customer Information</h2>
            <form method="POST">
                <input type="hidden" name="action" value="update">

                <div class="form-group">
                    <label for="customer_name">Customer Name *</label>
                    <input type="text" id="customer_name" name="customer_name" value="<?php echo htmlspecialchars($customer['customer_name']); ?>" required>
                </div>

                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($customer['email'] ?? ''); ?>">
                </div>

                <div class="form-group">
                    <label for="phone">Phone *</label>
                    <input type="text" id="phone" name="phone" value="<?php echo htmlspecialchars($customer['phone'] ?? ''); ?>" required>
                </div>

                <div class="form-group">
                    <label for="address_line1">Address</label>
                    <input type="text" id="address_line1" name="address_line1" value="<?php echo htmlspecialchars($customer['address_line1'] ?? ''); ?>">
                </div>

                <div class="form-group">
                    <label for="address_line2">Apt/Suite/Unit</label>
                    <input type="text" id="address_line2" name="address_line2" value="<?php echo htmlspecialchars($customer['address_line2'] ?? ''); ?>">
                </div>

                <div class="form-group">
                    <label for="city">City</label>
                    <input type="text" id="city" name="city" value="<?php echo htmlspecialchars($customer['city'] ?? ''); ?>">
                </div>

                <div class="form-group">
                    <label for="state_province">State/Province</label>
                    <input type="text" id="state_province" name="state_province" value="<?php echo htmlspecialchars($customer['state_province'] ?? ''); ?>">
                </div>

                <div class="form-group">
                    <label for="zip_code">ZIP Code</label>
                    <input type="text" id="zip_code" name="zip_code" value="<?php echo htmlspecialchars($customer['zip_code'] ?? ''); ?>">
                </div>

                <div class="form-group">
                    <label for="country">Country</label>
                    <input type="text" id="country" name="country" value="<?php echo htmlspecialchars($customer['country']); ?>">
                </div>

                <div class="form-group">
                    <label for="notes">Notes</label>
                    <textarea id="notes" name="notes"><?php echo htmlspecialchars($customer['notes'] ?? ''); ?></textarea>
                </div>

                <div class="button-group">
                    <button type="submit" class="btn">Update Customer</button>
                    <a href="customers.php" class="btn btn-secondary" style="text-decoration: none; padding: 12px; text-align: center;">Back</a>
                </div>
            </form>
        </div>

        <!-- Purchase History -->
        <div class="purchase-card">
            <h2>Purchase History</h2>
            <?php if ($sales_result->num_rows > 0): ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>SKU</th>
                            <th>Product</th>
                            <th>Type</th>
                            <th>Amount</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($sale = $sales_result->fetch_assoc()): ?>
                            <tr>
                                <td><small><?php echo htmlspecialchars($sale['sku']); ?></small></td>
                                <td><?php echo htmlspecialchars($sale['product_name']); ?></td>
                                <td>
                                    <span class="sale-type-badge badge-<?php echo str_replace('_', '', $sale['sale_type']); ?>">
                                        <?php echo str_replace('_', ' ', ucfirst($sale['sale_type'])); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($sale['sale_amount']): ?>
                                        $<?php echo number_format($sale['sale_amount'], 2); ?>
                                    <?php elseif ($sale['project_name']): ?>
                                        <?php echo htmlspecialchars($sale['project_name']); ?>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($sale['sale_date'])); ?></td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div class="empty-state">
                    <h3>No purchases yet</h3>
                    <p>This customer hasn't purchased any items yet.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
</body>
</html>
