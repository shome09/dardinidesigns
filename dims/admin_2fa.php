<?php
require_once 'config.php';
require_once 'auth.php';
require_once 'lang.php';

requireRole('admin');

$user = getCurrentUser();
$message = '';
$message_type = '';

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

// Handle 2FA enforcement toggle
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'update_user_info') {
        $user_id = intval($_POST['user_id'] ?? 0);
        $email = $_POST['email'] ?? '';
        $phone_number = $_POST['phone_number'] ?? '';

        if ($user_id <= 0) {
            $message = 'Invalid user';
            $message_type = 'error';
        } elseif (!empty($phone_number)) {
            // Validate phone number if provided
            $validated_phone = validateUSPhoneNumber($phone_number);
            if ($validated_phone === null) {
                $message = 'Invalid US phone number format. Please use formats like: 1234567890, (123) 456-7890, or 123-456-7890';
                $message_type = 'error';
            } else {
                $phone_number = $validated_phone;
                $stmt = $conn->prepare("UPDATE users SET email = ?, phone_number = ? WHERE id = ?");
                $stmt->bind_param('ssi', $email, $phone_number, $user_id);

                if ($stmt->execute()) {
                    $message = 'User information updated successfully';
                    $message_type = 'success';
                } else {
                    $message = 'Error updating user information: ' . $conn->error;
                    $message_type = 'error';
                }
            }
        } else {
            // No phone number provided (optional)
            $stmt = $conn->prepare("UPDATE users SET email = ?, phone_number = ? WHERE id = ?");
            $stmt->bind_param('ssi', $email, $phone_number, $user_id);

            if ($stmt->execute()) {
                $message = 'User information updated successfully';
                $message_type = 'success';
            } else {
                $message = 'Error updating user information: ' . $conn->error;
                $message_type = 'error';
            }
        }
    } elseif ($_POST['action'] === 'toggle_2fa') {
        $user_id = intval($_POST['user_id'] ?? 0);
        $method = $_POST['method'] ?? 'email';
        $phone = $_POST['phone_number'] ?? '';
        $is_enforce = intval($_POST['is_enforce'] ?? 0);

        // Validate inputs
        if ($user_id <= 0) {
            $message = 'Invalid user';
            $message_type = 'error';
        } elseif ($method === 'sms' && empty($phone)) {
            $message = 'Phone number required for SMS method';
            $message_type = 'error';
        } else {
            // Check if 2FA record exists
            $check = $conn->prepare("SELECT id FROM two_factor_auth WHERE user_id = ?");
            $check->bind_param('i', $user_id);
            $check->execute();
            $exists = $check->get_result()->num_rows > 0;

            if ($exists) {
                // Update existing 2FA record
                $stmt = $conn->prepare("
                    UPDATE two_factor_auth
                    SET method = ?, phone_number = ?, is_enforced = ?, is_enabled = ?
                    WHERE user_id = ?
                ");
                $is_enabled = $is_enforce;
                $stmt->bind_param('sssii', $method, $phone, $is_enforce, $is_enabled, $user_id);
            } else {
                // Create new 2FA record
                $stmt = $conn->prepare("
                    INSERT INTO two_factor_auth (user_id, method, phone_number, is_enabled, is_enforced)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $is_enabled = 1;
                $stmt->bind_param('issii', $user_id, $method, $phone, $is_enabled, $is_enforce);
            }

            if ($stmt->execute()) {
                $message = '2FA setting updated successfully';
                $message_type = 'success';
            } else {
                $message = 'Error updating 2FA settings: ' . $conn->error;
                $message_type = 'error';
            }
        }
    }
}

// Get all users with their 2FA settings
$users_result = $conn->query("
    SELECT u.id, u.username, u.email, u.phone_number as user_phone, u.role,
           COALESCE(t.method, 'Not Set') as method,
           COALESCE(t.phone_number, '-') as phone_number,
           COALESCE(t.is_enforced, 0) as is_enforced,
           COALESCE(t.is_enabled, 0) as is_enabled
    FROM users u
    LEFT JOIN two_factor_auth t ON u.id = t.user_id
    ORDER BY u.username ASC
");
?>
<!DOCTYPE html>
<html lang="<?php echo getCurrentLanguage(); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>2FA Management - Dardini Stock Management</title>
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

        .alert {
            padding: 15px 20px;
            border-radius: 6px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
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

        .table-wrapper {
            background: white;
            border-radius: 10px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        thead {
            background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%);
            color: #d4af37;
        }

        th {
            padding: 15px;
            text-align: left;
            font-weight: 600;
            font-size: 14px;
        }

        td {
            padding: 15px;
            border-bottom: 1px solid #f0f0f0;
        }

        tbody tr:hover {
            background: #f9f9f9;
        }

        .badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .badge-enabled {
            background: #d4edda;
            color: #155724;
        }

        .badge-disabled {
            background: #f8d7da;
            color: #721c24;
        }

        .badge-enforced {
            background: #d4af37;
            color: #1a1a1a;
        }

        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.7);
        }

        .modal-content {
            background-color: white;
            margin: 10% auto;
            padding: 30px;
            border-radius: 10px;
            width: 90%;
            max-width: 500px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.3);
        }

        .modal-header {
            font-size: 22px;
            font-weight: 600;
            margin-bottom: 20px;
            color: #1a1a1a;
        }

        .form-group {
            margin-bottom: 15px;
        }

        label {
            display: block;
            color: #1a1a1a;
            font-weight: 600;
            margin-bottom: 8px;
            font-size: 14px;
        }

        input[type="text"],
        input[type="email"],
        select {
            width: 100%;
            padding: 10px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 6px;
            font-size: 14px;
            font-family: inherit;
            transition: all 0.3s ease;
        }

        input:focus,
        select:focus {
            outline: none;
            border-color: #d4af37;
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }

        .btn {
            padding: 12px 25px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s ease;
            font-size: 14px;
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

        .btn-edit {
            background: #007bff;
            color: white;
            padding: 6px 12px;
            font-size: 12px;
        }

        .btn-edit:hover {
            background: #0056b3;
        }

        .close {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
            line-height: 20px;
        }

        .close:hover {
            color: #000;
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

        .back-link {
            display: inline-block;
            margin-bottom: 20px;
            color: #d4af37;
            text-decoration: none;
            font-weight: 600;
        }

        .back-link:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <?php require_once 'includes/navigation.php'; ?>

    <div class="container">

        <h1 class="page-title"><i class="fas fa-shield-alt"></i> Two-Factor Authentication Management</h1>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
                <span><?php echo htmlspecialchars($message); ?></span>
            </div>
        <?php endif; ?>

        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>2FA Method</th>
                        <th>Phone Number</th>
                        <th>Status</th>
                        <th>Enforced</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = $users_result->fetch_assoc()): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($row['username']); ?></strong></td>
                            <td><?php echo htmlspecialchars($row['email'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($row['role']); ?></td>
                            <td><?php echo htmlspecialchars($row['method']); ?></td>
                            <td><?php echo htmlspecialchars($row['phone_number']); ?></td>
                            <td>
                                <?php if ($row['is_enabled']): ?>
                                    <span class="badge badge-enabled"><i class="fas fa-check"></i> Enabled</span>
                                <?php else: ?>
                                    <span class="badge badge-disabled"><i class="fas fa-times"></i> Disabled</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($row['is_enforced']): ?>
                                    <span class="badge badge-enforced"><i class="fas fa-check"></i> Enforced</span>
                                <?php else: ?>
                                    <span style="color: #999;">Not Enforced</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <button class="btn btn-edit" onclick="openModal(<?php echo $row['id']; ?>, '<?php echo htmlspecialchars($row['username']); ?>', '<?php echo htmlspecialchars($row['email']); ?>', '<?php echo htmlspecialchars($row['user_phone'] ?? ''); ?>', '<?php echo htmlspecialchars($row['method']); ?>', '<?php echo htmlspecialchars($row['phone_number']); ?>', <?php echo $row['is_enforced']; ?>)">
                                    <i class="fas fa-edit"></i> Edit
                                </button>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal -->
    <div id="2faModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal()">&times;</span>
            <div class="modal-header">Edit User - <span id="modal_username"></span></div>

            <!-- Tab buttons -->
            <div style="display: flex; gap: 10px; margin-bottom: 20px; border-bottom: 2px solid #f0f0f0; padding-bottom: 10px;">
                <button type="button" class="tab-button active" onclick="switchTab('user_info')">User Information</button>
                <button type="button" class="tab-button" onclick="switchTab('2fa_settings')">2FA Settings</button>
            </div>

            <!-- User Info Tab -->
            <div id="user_info" class="tab-content" style="display: block;">
                <form method="POST">
                    <input type="hidden" name="action" value="update_user_info">
                    <input type="hidden" name="user_id" id="user_id">

                    <div class="form-group">
                        <label>Username</label>
                        <input type="text" id="username" readonly style="background: #f5f5f5; cursor: not-allowed;">
                    </div>

                    <div class="form-group">
                        <label for="email">Email Address</label>
                        <input type="email" id="email" name="email" placeholder="user@example.com">
                    </div>

                    <div class="form-group">
                        <label for="user_phone">Phone Number (Optional - US only)</label>
                        <input type="text" id="user_phone" name="phone_number" placeholder="(123) 456-7890 or 1234567890">
                        <small style="color: #999; display: block; margin-top: 5px;">Optional: Enter a US phone number. Accepts formats like: 1234567890, (123) 456-7890, 123-456-7890</small>
                    </div>

                    <div style="margin-top: 20px; display: flex; gap: 10px;">
                        <button type="submit" class="btn btn-primary">Save User Info</button>
                        <button type="button" class="btn btn-secondary" onclick="closeModal()">Cancel</button>
                    </div>
                </form>
            </div>

            <!-- 2FA Settings Tab -->
            <div id="2fa_settings" class="tab-content" style="display: none;">
                <form method="POST">
                    <input type="hidden" name="action" value="toggle_2fa">
                    <input type="hidden" name="user_id" id="user_id_2fa">

                    <div class="form-group">
                        <label for="method">2FA Method</label>
                        <select name="method" id="method" onchange="togglePhoneField()">
                            <option value="email">Email</option>
                            <option value="sms">SMS (US only)</option>
                        </select>
                    </div>

                    <div class="form-group" id="phone_group" style="display: none;">
                        <label for="phone_number_2fa">US Phone Number for SMS</label>
                        <input type="text" name="phone_number" id="phone_number_2fa" placeholder="(123) 456-7890 or 1234567890">
                    </div>

                    <div class="form-group">
                        <label>
                            <input type="checkbox" name="is_enforce" id="is_enforce" value="1">
                            Enforce 2FA for this user
                        </label>
                    </div>

                    <div style="margin-top: 20px; display: flex; gap: 10px;">
                        <button type="submit" class="btn btn-primary">Save 2FA Settings</button>
                        <button type="button" class="btn btn-secondary" onclick="closeModal()">Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <footer>
        <p>&copy; <?php echo date('Y'); ?> Dardini Stock Manager</p>
    </footer>

    <script>
        function openModal(user_id, username, email, user_phone, method, phone, is_enforced) {
            // Populate user info tab
            document.getElementById('user_id').value = user_id;
            document.getElementById('modal_username').textContent = username;
            document.getElementById('username').value = username;
            document.getElementById('email').value = email;
            document.getElementById('user_phone').value = user_phone || '';

            // Populate 2FA settings tab
            document.getElementById('user_id_2fa').value = user_id;
            document.getElementById('method').value = method === 'Not Set' ? 'email' : method;
            document.getElementById('phone_number_2fa').value = phone === '-' ? '' : phone;
            document.getElementById('is_enforce').checked = is_enforced === 1;

            // Reset to user info tab
            switchTab('user_info');
            togglePhoneField();
            document.getElementById('2faModal').style.display = 'block';
        }

        function closeModal() {
            document.getElementById('2faModal').style.display = 'none';
        }

        function switchTab(tabName) {
            // Hide all tabs
            const tabs = document.querySelectorAll('.tab-content');
            tabs.forEach(tab => tab.style.display = 'none');

            // Remove active class from all buttons
            const buttons = document.querySelectorAll('.tab-button');
            buttons.forEach(btn => btn.classList.remove('active'));

            // Show selected tab
            document.getElementById(tabName).style.display = 'block';

            // Add active class to clicked button
            event.target.classList.add('active');
        }

        function togglePhoneField() {
            const method = document.getElementById('method').value;
            document.getElementById('phone_group').style.display = method === 'sms' ? 'block' : 'none';
        }

        window.onclick = function(event) {
            const modal = document.getElementById('2faModal');
            if (event.target === modal) {
                modal.style.display = 'none';
            }
        }
    </script>

    <style>
        .tab-button {
            padding: 10px 20px;
            background: #f5f5f5;
            border: 1px solid #ddd;
            border-radius: 4px 4px 0 0;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .tab-button:hover {
            background: #e9e9e9;
        }

        .tab-button.active {
            background: #d4af37;
            color: #1a1a1a;
            border-color: #d4af37;
        }

        .tab-content {
            animation: fadeIn 0.3s ease;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
    </style>
</body>
</html>
