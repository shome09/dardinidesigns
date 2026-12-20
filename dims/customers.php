<?php
require_once 'config.php';
require_once 'auth.php';

requireAnyRole(['admin', 'manager']); // Admins and managers can manage customers

$user = getCurrentUser();
$error = '';
$success = '';
$search = '';
$page = max(1, intval($_GET['page'] ?? 1));
$per_page = 10;

// Handle customer creation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'add') {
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
        $created_by = $user['user_id'];

        // Validate required fields
        if (empty($customer_name)) {
            $error = 'Customer name is required';
        } elseif (empty($phone)) {
            $error = 'Phone number is required';
        } elseif (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Invalid email format';
        } else {
            $stmt = $conn->prepare("INSERT INTO customers (customer_name, email, phone, address_line1, address_line2, city, state_province, zip_code, country, notes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('ssssssssssi', $customer_name, $email, $phone, $address_line1, $address_line2, $city, $state_province, $zip_code, $country, $notes, $created_by);

            if ($stmt->execute()) {
                logActivity('create', 'customer', $stmt->insert_id, null, "Added new customer: $customer_name", null, json_encode(['customer_name' => $customer_name, 'email' => $email, 'phone' => $phone]));
                $success = 'Customer added successfully!';
            } else {
                $error = 'Error adding customer: ' . $conn->error;
            }
        }
    } elseif ($_POST['action'] === 'delete') {
        $customer_id = intval($_POST['customer_id'] ?? 0);

        // Get customer details first
        $get_customer = $conn->prepare("SELECT customer_name FROM customers WHERE id = ?");
        $get_customer->bind_param('i', $customer_id);
        $get_customer->execute();
        $customer_result = $get_customer->get_result();

        if ($customer_result->num_rows > 0) {
            $customer_data = $customer_result->fetch_assoc();
            $customer_name = $customer_data['customer_name'];

            // Soft delete customer (set is_active = 0)
            $delete_stmt = $conn->prepare("UPDATE customers SET is_active = 0 WHERE id = ?");
            $delete_stmt->bind_param('i', $customer_id);
            if ($delete_stmt->execute()) {
                logActivity('delete', 'customer', $customer_id, null, "Deleted customer: $customer_name", json_encode(['is_active' => 1]), json_encode(['is_active' => 0]));
                $success = 'Customer deleted successfully!';
            } else {
                $error = 'Error deleting customer: ' . $conn->error;
            }
        } else {
            $error = 'Customer not found';
        }
    }
}

// Search functionality
// if (isset($_GET['search'])) {
//     $search = trim($_GET['search']);
// }

// // Get total count for pagination
// $count_query = "SELECT COUNT(*) as total FROM customers WHERE is_active = TRUE";
// $count_params = [];

// if (!empty($search)) {
//     $count_query .= " AND (customer_name LIKE ? OR email LIKE ? OR phone LIKE ?)";
//     $search_term = "%$search%";
//     $count_params = [$search_term, $search_term, $search_term];
// }

// $count_stmt = $conn->prepare($count_query);
// if (!empty($count_params)) {
//     $count_stmt->bind_param('sss', ...$count_params);
// }
// $count_stmt->execute();
// $count_result = $count_stmt->get_result();
// $total = $count_result->fetch_assoc()['total'];
// $total_pages = ceil($total / $per_page);

// // Get customers with sales info
// $offset = ($page - 1) * $per_page;

// $query = "
//     SELECT
//         c.id,
//         c.customer_name,
//         c.email,
//         c.phone,
//         c.city,
//         c.state_province,
//         c.created_at,
//         COUNT(s.id) as purchase_count,
//         COALESCE(SUM(s.sale_amount), 0) as lifetime_value
//     FROM customers c
//     LEFT JOIN sales s ON c.id = s.customer_id
//     WHERE c.is_active = TRUE
// ";

// if (!empty($search)) {
//     $query .= " AND (c.customer_name LIKE ? OR c.email LIKE ? OR c.phone LIKE ?)";
// }

// $query .= " GROUP BY c.id ORDER BY c.created_at DESC LIMIT ? OFFSET ?";

// $stmt = $conn->prepare($query);
// if (!empty($search)) {
//     $search_term = "%$search%";
//     $stmt->bind_param('sssii', $search_term, $search_term, $search_term, $per_page, $offset);
// } else {
//     $stmt->bind_param('ii', $per_page, $offset);
// }

// $stmt->execute();
// $customers_result = $stmt->get_result();   
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Management - Stock Management</title>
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
            margin-bottom: 30px;
            font-size: 32px;
            font-weight: 600;
        }

        .two-column {
            display: grid;
            grid-template-columns: 1fr 2fr;
            gap: 30px;
        }

        .form-card {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
            border-left: 5px solid #d4af37;
            height: fit-content;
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
            width: 100%;
            padding: 12px;
            background: #d4af37;
            color: #1a1a1a;
            border: none;
            border-radius: 5px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(212, 175, 55, 0.3);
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

        .list-card {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
        }

        .list-card h2 {
            margin-bottom: 20px;
            color: #1a1a1a;
            font-size: 20px;
        }

        .search-container {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }

        .search-input {
            flex: 1;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
        }

        .search-btn {
            padding: 10px 20px;
            background: #d4af37;
            color: #1a1a1a;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .search-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(212, 175, 55, 0.3);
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

        .action-buttons {
            display: flex;
            gap: 8px;
        }

        .btn-small {
            padding: 6px 12px;
            font-size: 12px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.3s ease;
            display: inline-block;
        }

        .btn-view {
            background: #007bff;
            color: white;
        }

        .btn-view:hover {
            background: #0056b3;
            transform: translateY(-2px);
        }

        .btn-edit {
            background: #ffc107;
            color: #1a1a1a;
        }

        .btn-edit:hover {
            background: #e0a800;
            transform: translateY(-2px);
        }

        .btn-delete {
            background: #dc3545;
            color: white;
        }

        .btn-delete:hover {
            background: #c82333;
            transform: translateY(-2px);
        }

        .pagination {
            display: flex;
            gap: 5px;
            justify-content: center;
            margin-top: 20px;
        }

        .pagination a,
        .pagination span {
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 4px;
            text-decoration: none;
            color: #1a1a1a;
            font-size: 13px;
        }

        .pagination a:hover,
        .pagination .active {
            background: #d4af37;
            border-color: #d4af37;
            color: white;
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
    <h1 class="page-title">Customer Management</h1>

    <?php if ($error): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
    <?php endif; ?>

    <div class="two-column">
        <!-- Add Customer Form -->
        <div class="form-card">
            <h2>Add New Customer</h2>
            <form method="POST">
                <input type="hidden" name="action" value="add">

                <div class="form-group">
                    <label for="customer_name">Customer Name *</label>
                    <input type="text" id="customer_name" name="customer_name" required>
                </div>

                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email">
                </div>

                <div class="form-group">
                    <label for="phone">Phone *</label>
                    <input type="text" id="phone" name="phone" required>
                </div>

                <div class="form-group">
                    <label for="address_line1">Address</label>
                    <input type="text" id="address_line1" name="address_line1">
                </div>

                <div class="form-group">
                    <label for="address_line2">Apt/Suite/Unit</label>
                    <input type="text" id="address_line2" name="address_line2">
                </div>

                <div class="form-group">
                    <label for="city">City</label>
                    <input type="text" id="city" name="city">
                </div>

                <div class="form-group">
                    <label for="state_province">State/Province</label>
                    <input type="text" id="state_province" name="state_province">
                </div>

                <div class="form-group">
                    <label for="zip_code">ZIP Code</label>
                    <input type="text" id="zip_code" name="zip_code">
                </div>

                <div class="form-group">
                    <label for="country">Country</label>
                    <input type="text" id="country" name="country" value="USA">
                </div>

                <div class="form-group">
                    <label for="notes">Notes</label>
                    <textarea id="notes" name="notes"></textarea>
                </div>

                <button type="submit" class="btn">Add Customer</button>
            </form>
        </div>

        <!-- Customers List -->
        <div class="list-card">
            <h2>Customers List</h2>

            <div class="search-container">
                <form style="display: flex; gap: 10px; width: 100%;" method="GET" id="customerSearchForm">
                    <input
                        type="text"
                        name="search"
                        class="search-input"
                        placeholder="Search by name, email, or phone..."
                        id="customerSearch">
                    <!--<button type="submit" class="search-btn">Search</button>-->
                    <?php if (!empty($search)): ?>
                        <a href="customers.php" class="search-btn" style="background: #6c757d;">Clear</a>
                    <?php endif; ?>
                </form>
            </div>

            <!-- code to be moved to another file -->
            <!-- code to be moved to another file -->
            <div id="customers-list">
                <?php include 'customer_table.php'; ?>
            </div>
        </div>
    </div>
</div>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script>

$(document).ready(function(){
    let timer;

    $("#customerSearch").on("keyup", function(){

        clearTimeout(timer);

        let search = $(this).val();

        timer = setTimeout(function(){

            $.ajax({

                url: "customer_table.php",

                type: "GET",

                data: {
                    search: search
                },

                beforeSend: function(){

                    $("#customers-list").css("opacity","0.5");

                },

                success: function(response){

                    $("#customers-list").html(response);

                },

                complete: function(){

                    $("#customers-list").css("opacity","1");

                }

            });

        },300);

    });

});

</script>
</body>
</html>
