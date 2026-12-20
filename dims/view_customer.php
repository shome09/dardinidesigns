<?php
require_once 'config.php';
require_once 'auth.php';

requireAnyRole(['admin', 'manager', 'staff']); // All roles can view customer details

$user = getCurrentUser();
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

// Get customer's purchase history with stats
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

// Calculate stats
$total_purchases = $sales_result->num_rows;
$total_value = 0;
while ($sale = $sales_result->fetch_assoc()) {
    if ($sale['sale_amount']) {
        $total_value += $sale['sale_amount'];
    }
}
// Reset result pointer
$sales_stmt->execute();
$sales_result = $sales_stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Customer - Stock Management</title>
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

        .header-actions {
            display: flex;
            gap: 10px;
            margin-bottom: 30px;
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            font-weight: 600;
            cursor: pointer;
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
            background: #6c757d;
            color: white;
        }

        .btn-secondary:hover {
            background: #5a6268;
        }

        .grid-layout {
            display: grid;
            grid-template-columns: 1fr 2fr;
            gap: 30px;
            margin-bottom: 30px;
        }

        .info-card {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
            border-left: 5px solid #d4af37;
        }

        .info-card h2 {
            margin-bottom: 20px;
            color: #1a1a1a;
            font-size: 20px;
        }

        .info-item {
            margin-bottom: 15px;
            padding-bottom: 15px;
            border-bottom: 1px solid #eee;
        }

        .info-item:last-child {
            margin-bottom: 0;
            padding-bottom: 0;
            border-bottom: none;
        }

        .info-label {
            color: #999;
            font-size: 12px;
            text-transform: uppercase;
            font-weight: 600;
            margin-bottom: 5px;
        }

        .info-value {
            color: #1a1a1a;
            font-size: 16px;
            font-weight: 500;
        }

        .stats-container {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            margin-bottom: 25px;
        }

        .stat-box {
            background: #f5f5f5;
            padding: 15px;
            border-radius: 5px;
            text-align: center;
        }

        .stat-value {
            font-size: 24px;
            font-weight: 700;
            color: #d4af37;
            margin-bottom: 5px;
        }

        .stat-label {
            font-size: 12px;
            color: #666;
            text-transform: uppercase;
            font-weight: 600;
        }

        .purchase-history {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
        }

        .purchase-history h2 {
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
    </style>
</head>
<body>
<?php require_once 'includes/navigation.php'; ?>

<div class="container">
    <h1 class="page-title"><?php echo htmlspecialchars($customer['customer_name']); ?></h1>
    <div class="breadcrumb">
        <a href="customers.php">Customers</a> / <?php echo htmlspecialchars($customer['customer_name']); ?>
    </div>

    <div class="header-actions">
        <?php if ($user['role'] === 'manager' || $user['role'] === 'admin'): ?>
            <a href="edit_customer.php?id=<?php echo $customer_id; ?>" class="btn btn-primary">Edit Customer</a>
        <?php endif; ?>
        <a href="customers.php" class="btn btn-secondary">Back to Customers</a>
    </div>

    <div class="grid-layout">
        <!-- Customer Details -->
        <div class="info-card">
            <h2>Customer Details</h2>

            <div class="stats-container">
                <div class="stat-box">
                    <div class="stat-value"><?php echo $total_purchases; ?></div>
                    <div class="stat-label">Purchases</div>
                </div>
                <div class="stat-box">
                    <div class="stat-value">$<?php echo number_format($total_value, 0); ?></div>
                    <div class="stat-label">Total Value</div>
                </div>
            </div>

            <div class="info-item">
                <div class="info-label">Email</div>
                <div class="info-value"><?php echo htmlspecialchars($customer['email'] ?? 'Not provided'); ?></div>
            </div>

            <div class="info-item">
                <div class="info-label">Phone</div>
                <div class="info-value"><?php echo htmlspecialchars($customer['phone'] ?? 'Not provided'); ?></div>
            </div>

            <div class="info-item">
                <div class="info-label">Address</div>
                <div class="info-value">
                    <?php if (!empty($customer['address_line1'])): ?>
                        <?php echo htmlspecialchars($customer['address_line1']); ?>
                        <?php if (!empty($customer['address_line2'])): ?>
                            <br><?php echo htmlspecialchars($customer['address_line2']); ?>
                        <?php endif; ?>
                        <br><?php echo htmlspecialchars($customer['city'] ?? ''); ?>
                        <?php if (!empty($customer['state_province'])): ?>
                            , <?php echo htmlspecialchars($customer['state_province']); ?>
                        <?php endif; ?>
                        <?php if (!empty($customer['zip_code'])): ?>
                            <?php echo htmlspecialchars($customer['zip_code']); ?>
                        <?php endif; ?>
                        <br><?php echo htmlspecialchars($customer['country']); ?>
                    <?php else: ?>
                        Not provided
                    <?php endif; ?>
                </div>
            </div>

            <?php if (!empty($customer['notes'])): ?>
                <div class="info-item">
                    <div class="info-label">Notes</div>
                    <div class="info-value"><?php echo htmlspecialchars($customer['notes']); ?></div>
                </div>
            <?php endif; ?>

            <div class="info-item">
                <div class="info-label">Created</div>
                <div class="info-value"><?php echo date('M d, Y H:i', strtotime($customer['created_at'])); ?></div>
            </div>
        </div>

        <!-- Purchase Summary -->
        <div class="purchase-history">
            <h2>Purchase History</h2>
            <?php if ($sales_result->num_rows > 0): ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>SKU</th>
                            <th>Product</th>
                            <th>Stone</th>
                            <th>Type</th>
                            <th>Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($sale = $sales_result->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($sale['sale_date'])); ?></td>
                                <td>
                                    <a href="inventory.php?search=<?php echo urlencode($sale['sku']); ?>"
                                       style="color: #007bff; text-decoration: none; font-size: 12px;"
                                       title="View in inventory">
                                        <?php echo htmlspecialchars($sale['sku']); ?>
                                    </a>
                                </td>
                                <td><?php echo htmlspecialchars($sale['product_name']); ?></td>
                                <td><?php echo htmlspecialchars($sale['stone_name'] ?? '-'); ?></td>
                                <td>
                                    <span class="sale-type-badge badge-<?php echo str_replace('_', '', $sale['sale_type']); ?>">
                                        <?php echo str_replace('_', ' ', ucfirst($sale['sale_type'])); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($sale['sale_amount']): ?>
                                        $<?php echo number_format($sale['sale_amount'], 2); ?>
                                    <?php elseif ($sale['project_name']): ?>
                                        <small><?php echo htmlspecialchars($sale['project_name']); ?></small>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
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
