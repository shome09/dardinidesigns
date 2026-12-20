<?php
require_once 'config.php';
require_once 'auth.php';

requireRole('admin');

$user = getCurrentUser();
$error = '';
$success = '';

// US Phone number validation function
function validateUSPhoneNumber($phone) {
    if (empty($phone)) {
        return ''; // Phone is optional
    }

    // Remove common formatting characters
    $phone = preg_replace('/[\s\-\(\)]+/', '', $phone);

    // Remove + if present
    if (substr($phone, 0, 1) === '+') {
        $phone = substr($phone, 1);
    }

    // Must be 11 digits starting with 1 (US country code)
    if (preg_match('/^1\d{10}$/', $phone)) {
        return $phone;
    }

    // Or 10 digits (assume 1 as country code)
    if (preg_match('/^\d{10}$/', $phone)) {
        return '1' . $phone;
    }

    return null; // Invalid format
}

// Handle user creation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'add') {
        $username = $_POST['username'] ?? '';
        $password = $_POST['password'] ?? '';
        $email = $_POST['email'] ?? '';
        $phone_number = $_POST['phone_number'] ?? '';
        $role = $_POST['role'] ?? 'staff';

        if (empty($username) || empty($password)) {
            $error = 'Username and password are required';
        } elseif (!empty($phone_number)) {
            // Validate phone number if provided
            $validated_phone = validateUSPhoneNumber($phone_number);
            if ($validated_phone === null) {
                $error = 'Invalid US phone number format. Please use formats like: 1234567890, (123) 456-7890, or 123-456-7890';
            } else {
                $phone_number = $validated_phone;
                // Check if username exists
                $check = $conn->prepare("SELECT id FROM users WHERE username = ?");
                $check->bind_param('s', $username);
                $check->execute();
                if ($check->get_result()->num_rows > 0) {
                    $error = 'Username already exists';
                } else {
                    $hashed_pass = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("INSERT INTO users (username, password, email, phone_number, role) VALUES (?, ?, ?, ?, ?)");
                    $stmt->bind_param('sssss', $username, $hashed_pass, $email, $phone_number, $role);

                    if ($stmt->execute()) {
                        $success = 'User added successfully!';
                    } else {
                        $error = 'Error adding user: ' . $conn->error;
                    }
                }
            }
        } else {
            // No phone number provided (optional), proceed without validation
            // Check if username exists
            $check = $conn->prepare("SELECT id FROM users WHERE username = ?");
            $check->bind_param('s', $username);
            $check->execute();
            if ($check->get_result()->num_rows > 0) {
                $error = 'Username already exists';
            } else {
                $hashed_pass = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("INSERT INTO users (username, password, email, phone_number, role) VALUES (?, ?, ?, ?, ?)");
                $stmt->bind_param('sssss', $username, $hashed_pass, $email, $phone_number, $role);

                if ($stmt->execute()) {
                    $success = 'User added successfully!';
                } else {
                    $error = 'Error adding user: ' . $conn->error;
                }
            }
        }
    } elseif ($_POST['action'] === 'delete') {
        $delete_id = intval($_POST['user_id'] ?? 0);
        if ($delete_id === $user['user_id']) {
            $error = 'You cannot delete your own account';
        } else {
            $delete_stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
            $delete_stmt->bind_param('i', $delete_id);
            if ($delete_stmt->execute()) {
                $success = 'User deleted successfully!';
            } else {
                $error = 'Error deleting user';
            }
        }
    }
}

// Get all users
$users_result = $conn->query("SELECT id, username, email, role, created_at, last_login FROM users ORDER BY created_at DESC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management - Stock Management</title>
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

        .section-title {
            color: #1a1a1a;
            margin-bottom: 20px;
            font-size: 18px;
            font-weight: 600;
            border-bottom: 2px solid #d4af37;
            padding-bottom: 15px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            color: #333;
            font-weight: 600;
            font-size: 14px;
        }

        input[type="text"],
        input[type="email"],
        input[type="password"],
        select {
            width: 100%;
            padding: 10px 12px;
            border: 2px solid #e0e0e0;
            border-radius: 6px;
            font-size: 14px;
            transition: all 0.3s ease;
            background: #fafafa;
        }

        input[type="text"]:focus,
        input[type="email"]:focus,
        input[type="password"]:focus,
        select:focus {
            outline: none;
            border-color: #d4af37;
            background: white;
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }

        .btn {
            padding: 10px 20px;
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
            width: 100%;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(212, 175, 55, 0.3);
        }

        .btn-delete {
            background: #f44336;
            color: white;
            padding: 6px 12px;
            font-size: 12px;
        }

        .btn-delete:hover {
            transform: translateY(-2px);
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.2);
        }

        .users-section {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            background: #f5f5f5;
            color: #1a1a1a;
            padding: 15px;
            text-align: left;
            font-weight: 600;
            border-bottom: 2px solid #d4af37;
        }

        td {
            padding: 15px;
            border-bottom: 1px solid #eee;
        }

        tr:hover {
            background: #fafafa;
        }

        .badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .badge-admin {
            background: #ffe0e0;
            color: #d32f2f;
        }

        .badge-manager {
            background: #fff3cd;
            color: #856404;
        }

        .badge-staff {
            background: #d4f1d4;
            color: #2d6e2d;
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

        @media (max-width: 1024px) {
            .two-column {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .nav-links {
                display: none;
            }

            .page-title {
                font-size: 24px;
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

            table {
                font-size: 14px;
            }

            th, td {
                padding: 10px;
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
        <h1 class="page-title">User Management</h1>

        <div class="two-column">
            <div class="form-card">
                <h2 class="section-title">Add New User</h2>

                <?php if (!empty($success)): ?>
                    <div class="success-message"><?php echo htmlspecialchars($success); ?></div>
                <?php endif; ?>

                <?php if (!empty($error)): ?>
                    <div class="error-message"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>

                <form method="POST" action="">
                    <input type="hidden" name="action" value="add">

                    <div class="form-group">
                        <label for="username">Username *</label>
                        <input type="text" id="username" name="username" required>
                    </div>

                    <div class="form-group">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email">
                    </div>

                    <div class="form-group">
                        <label for="password">Password *</label>
                        <input type="password" id="password" name="password" required>
                    </div>

                    <div class="form-group">
                        <label for="phone_number">Phone Number (Optional - US only)</label>
                        <input type="text" id="phone_number" name="phone_number" placeholder="(123) 456-7890 or 1234567890">
                        <small style="color: #999; display: block; margin-top: 5px;">Optional: Enter a US phone number. Accepts formats like: 1234567890, (123) 456-7890, 123-456-7890</small>
                    </div>

                    <div class="form-group">
                        <label for="role">Role *</label>
                        <select id="role" name="role" required>
                            <option value="staff">Staff</option>
                            <option value="manager">Manager</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>

                    <button type="submit" class="btn btn-primary">+ Add User</button>
                </form>
            </div>

            <div class="users-section">
                <h2 class="section-title">Users List</h2>
                <?php if ($users_result->num_rows > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Username</th>
                                <th>Email</th>
                                <th>Role</th>
                                <th>Created</th>
                                <th>Last Login</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($usr = $users_result->fetch_assoc()): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($usr['username']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($usr['email'] ?? '-'); ?></td>
                                    <td>
                                        <span class="badge badge-<?php echo $usr['role']; ?>">
                                            <?php echo strtoupper($usr['role']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo date('M d, Y', strtotime($usr['created_at'])); ?></td>
                                    <td>
                                        <?php
                                        if (!empty($usr['last_login'])) {
                                            echo date('M d, Y g:i A', strtotime($usr['last_login']));
                                        } else {
                                            echo '<span style="color: #999;">Never</span>';
                                        }
                                        ?>
                                    </td>
                                    <td>
                                        <?php if ($usr['id'] !== $user['user_id']): ?>
                                            <form method="POST" action="" style="display: inline;">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="user_id" value="<?php echo $usr['id']; ?>">
                                                <button type="submit" class="btn btn-delete" onclick="return confirm('Are you sure?');">Delete</button>
                                            </form>
                                        <?php else: ?>
                                            <span style="color: #999; font-size: 12px;">Current User</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p style="color: #999; padding: 20px; text-align: center;">No users found</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <footer>
        <p>&copy; <?php echo date('Y'); ?> Dardini Stock Manager</p>
    </footer>
</body>
</html>
