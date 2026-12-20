<?php
require_once 'config.php';
require_once 'auth.php';
require_once 'lang.php';

requireRole('admin');

$user = getCurrentUser();
$message = '';
$message_type = '';
$selected_user_id = intval($_GET['user_id'] ?? 0);

// Get all users for dropdown
$users_result = $conn->query("SELECT id, username, role FROM users ORDER BY username ASC");
$users_list = [];
while ($u = $users_result->fetch_assoc()) {
    $users_list[] = $u;
}

// Handle token actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        if ($_POST['action'] === 'create_token') {
            $target_user_id = intval($_POST['user_id'] ?? 0);
            $token_name = $_POST['token_name'] ?? 'Admin-created token';
            $expires_at = !empty($_POST['expires_at']) ? $_POST['expires_at'] : null;

            // Verify user exists
            $check = $conn->prepare("SELECT id FROM users WHERE id = ?");
            $check->bind_param('i', $target_user_id);
            $check->execute();

            if ($check->get_result()->num_rows === 0) {
                $message = 'User not found';
                $message_type = 'error';
            } else if ($expires_at && strtotime($expires_at) < time()) {
                $message = 'Expiry date must be in the future';
                $message_type = 'error';
            } else {
                $token = generateApiToken();
                $token_hash = hashApiToken($token);

                $stmt = $conn->prepare("
                    INSERT INTO api_tokens (user_id, token, token_hash, name, expires_at, is_active)
                    VALUES (?, ?, ?, ?, ?, 1)
                ");
                $stmt->bind_param('issss', $target_user_id, $token, $token_hash, $token_name, $expires_at);

                if ($stmt->execute()) {
                    $message = "Token created successfully! Token: " . substr($token, 0, 16) . "... (Full token shown below)";
                    $message_type = 'success';
                    $selected_user_id = $target_user_id;

                    // Store the new token to display
                    $_SESSION['new_token'] = $token;
                    $_SESSION['new_token_name'] = $token_name;
                } else {
                    $message = 'Error creating token: ' . $conn->error;
                    $message_type = 'error';
                }
            }
        } elseif ($_POST['action'] === 'revoke_token') {
            $token_id = intval($_POST['token_id'] ?? 0);

            $update = $conn->prepare("UPDATE api_tokens SET is_active = 0 WHERE id = ?");
            $update->bind_param('i', $token_id);

            if ($update->execute()) {
                $message = 'Token revoked successfully';
                $message_type = 'success';
            } else {
                $message = 'Error revoking token';
                $message_type = 'error';
            }
        }
    }
}

// Get tokens for selected user
$tokens = [];
if ($selected_user_id > 0) {
    $stmt = $conn->prepare("
        SELECT id, name, expires_at, last_used_at, is_active, created_at
        FROM api_tokens
        WHERE user_id = ?
        ORDER BY created_at DESC
    ");
    $stmt->bind_param('i', $selected_user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $tokens[] = $row;
    }
}

// Helper functions
function generateApiToken() {
    return bin2hex(random_bytes(32));
}

function hashApiToken($token) {
    return hash('sha256', $token);
}

function getTokenStatus($is_active, $expires_at) {
    if (!$is_active) {
        return '<span style="background: #f8d7da; color: #721c24; padding: 4px 8px; border-radius: 3px; font-size: 12px; font-weight: 600;">REVOKED</span>';
    } elseif ($expires_at) {
        $expiry = strtotime($expires_at);
        if ($expiry < time()) {
            return '<span style="background: #fff3cd; color: #856404; padding: 4px 8px; border-radius: 3px; font-size: 12px; font-weight: 600;">EXPIRED</span>';
        } else {
            $days_left = ceil(($expiry - time()) / 86400);
            return "<span style=\"background: #d1ecf1; color: #0c5460; padding: 4px 8px; border-radius: 3px; font-size: 12px; font-weight: 600;\">ACTIVE ({$days_left} days)</span>";
        }
    } else {
        return '<span style="background: #d4edda; color: #155724; padding: 4px 8px; border-radius: 3px; font-size: 12px; font-weight: 600;">ACTIVE</span>';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>API Token Management - Dardini Stock Management</title>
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

        .card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
            padding: 25px;
            margin-bottom: 30px;
        }

        .card-title {
            font-size: 18px;
            font-weight: 600;
            color: #1a1a1a;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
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

        .form-group {
            margin-bottom: 20px;
        }

        label {
            display: block;
            color: #1a1a1a;
            font-weight: 600;
            margin-bottom: 8px;
            font-size: 14px;
        }

        input[type="text"],
        input[type="date"],
        select {
            width: 100%;
            padding: 10px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 6px;
            font-size: 14px;
            transition: all 0.3s ease;
        }

        input[type="text"]:focus,
        input[type="date"]:focus,
        select:focus {
            outline: none;
            border-color: #d4af37;
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }

        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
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

        .btn-danger {
            background: #f44336;
            color: white;
            padding: 8px 15px;
            font-size: 12px;
        }

        .btn-danger:hover {
            background: #d32f2f;
            transform: translateY(-2px);
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        thead {
            background: #f5f5f5;
        }

        th {
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: #1a1a1a;
            border-bottom: 2px solid #d4af37;
        }

        td {
            padding: 15px;
            border-bottom: 1px solid #e0e0e0;
            font-size: 14px;
        }

        tbody tr:hover {
            background: #fafafa;
        }

        .token-display {
            background: #f5f5f5;
            padding: 15px;
            border-radius: 6px;
            margin-top: 15px;
            border-left: 4px solid #d4af37;
        }

        .token-display label {
            margin: 0 0 10px 0;
            font-size: 12px;
            color: #666;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .token-display code {
            display: block;
            background: white;
            padding: 12px;
            border-radius: 4px;
            font-family: 'Courier New', monospace;
            word-break: break-all;
            font-size: 12px;
            color: #1a1a1a;
            border: 1px solid #e0e0e0;
            margin-bottom: 10px;
        }

        .copy-btn {
            background: #d4af37;
            color: #1a1a1a;
            border: none;
            padding: 8px 15px;
            border-radius: 4px;
            cursor: pointer;
            font-weight: 600;
            font-size: 12px;
            transition: all 0.3s ease;
        }

        .copy-btn:hover {
            background: #b8860b;
            transform: translateY(-1px);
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

        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #999;
        }

        .empty-state i {
            font-size: 48px;
            color: #ddd;
            margin-bottom: 15px;
            display: block;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%);
            color: #d4af37;
            padding: 20px;
            border-radius: 8px;
            text-align: center;
        }

        .stat-value {
            font-size: 32px;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .stat-label {
            font-size: 12px;
            opacity: 0.8;
            text-transform: uppercase;
            letter-spacing: 0.5px;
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

        @media (max-width: 768px) {
            .nav-links {
                display: none;
            }

            .page-title {
                font-size: 24px;
            }

            .form-row {
                grid-template-columns: 1fr;
            }

            table {
                font-size: 12px;
            }

            th, td {
                padding: 10px;
            }
        }
    </style>
</head>
<body>
    <?php require_once 'includes/navigation.php'; ?>

    <div class="container">

        <h1 class="page-title"><i class="fas fa-key"></i> API Token Management</h1>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
                <span><?php echo htmlspecialchars($message); ?></span>
            </div>
        <?php endif; ?>

        <!-- Create Token Section -->
        <div class="card">
            <h2 class="card-title"><i class="fas fa-plus-circle"></i> Create New Token</h2>

            <form method="POST">
                <input type="hidden" name="action" value="create_token">

                <div class="form-row">
                    <div class="form-group">
                        <label for="user_id">Select User *</label>
                        <select id="user_id" name="user_id" required onchange="this.form.submit()">
                            <option value="">Choose a user...</option>
                            <?php foreach ($users_list as $u): ?>
                                <option value="<?php echo $u['id']; ?>" <?php echo $selected_user_id === $u['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($u['username'] ?? 'Unknown'); ?> (<?php echo htmlspecialchars($u['role'] ?? 'staff'); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="token_name">Token Name</label>
                        <input type="text" id="token_name" name="token_name" placeholder="e.g., Mobile App, CI/CD Pipeline" value="Admin-created token">
                    </div>

                    <div class="form-group">
                        <label for="expires_at">Expiration Date (Optional)</label>
                        <input type="date" id="expires_at" name="expires_at" min="<?php echo date('Y-m-d'); ?>">
                    </div>
                </div>

                <button type="submit" class="btn btn-primary"><i class="fas fa-plus"></i> Create Token</button>
            </form>

            <!-- Show new token if just created -->
            <?php if (isset($_SESSION['new_token'])): ?>
                <div class="token-display">
                    <label>✓ Token Created Successfully - Save This Securely!</label>
                    <code><?php echo htmlspecialchars($_SESSION['new_token']); ?></code>
                    <button type="button" class="copy-btn" onclick="copyToClipboard('<?php echo htmlspecialchars($_SESSION['new_token']); ?>')">
                        <i class="fas fa-copy"></i> Copy Token
                    </button>
                    <p style="font-size: 12px; color: #666; margin-top: 10px;">
                        <i class="fas fa-info-circle"></i> This is the only time the full token will be displayed. Save it securely.
                    </p>
                </div>
                <?php unset($_SESSION['new_token'], $_SESSION['new_token_name']); ?>
            <?php endif; ?>
        </div>

        <!-- User Tokens Section -->
        <?php if ($selected_user_id > 0): ?>
            <div class="card">
                <h2 class="card-title">
                    <i class="fas fa-list"></i>
                    Tokens for <?php
                        $selected_user = array_filter($users_list, fn($u) => $u['id'] === $selected_user_id);
                        $selected_user_data = reset($selected_user);
                        echo htmlspecialchars($selected_user_data['username'] ?? 'Unknown User');
                    ?>
                </h2>

                <!-- Statistics -->
                <?php
                $total = count($tokens);
                $active = count(array_filter($tokens, fn($t) => $t['is_active']));
                $revoked = $total - $active;
                $expired = count(array_filter($tokens, fn($t) => $t['is_active'] && $t['expires_at'] && strtotime($t['expires_at']) < time()));
                ?>
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-value"><?php echo $total; ?></div>
                        <div class="stat-label">Total Tokens</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-value"><?php echo $active - $expired; ?></div>
                        <div class="stat-label">Active</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-value"><?php echo $expired; ?></div>
                        <div class="stat-label">Expired</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-value"><?php echo $revoked; ?></div>
                        <div class="stat-label">Revoked</div>
                    </div>
                </div>

                <?php if (empty($tokens)): ?>
                    <div class="empty-state">
                        <i class="fas fa-key"></i>
                        <p>No tokens created yet</p>
                    </div>
                <?php else: ?>
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr>
                                    <th>Token Name</th>
                                    <th>Status</th>
                                    <th>Created</th>
                                    <th>Last Used</th>
                                    <th>Expires</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($tokens as $token): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($token['name'] ?? 'Unnamed'); ?></td>
                                        <td><?php echo getTokenStatus($token['is_active'], $token['expires_at']); ?></td>
                                        <td><small><?php echo date('M d, Y H:i', strtotime($token['created_at'])); ?></small></td>
                                        <td><small><?php echo $token['last_used_at'] ? date('M d, Y H:i', strtotime($token['last_used_at'])) : 'Never'; ?></small></td>
                                        <td><small><?php echo $token['expires_at'] ? date('M d, Y', strtotime($token['expires_at'])) : 'Never'; ?></small></td>
                                        <td>
                                            <?php if ($token['is_active']): ?>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="action" value="revoke_token">
                                                    <input type="hidden" name="token_id" value="<?php echo $token['id']; ?>">
                                                    <button type="submit" class="btn btn-danger" onclick="return confirm('Revoke this token? It will no longer work.');">
                                                        <i class="fas fa-ban"></i> Revoke
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <span style="color: #999; font-size: 12px;">-</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="card">
                <div class="empty-state">
                    <i class="fas fa-arrow-up"></i>
                    <p>Select a user above to view and manage their tokens</p>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <footer>
        <p>&copy; <?php echo date('Y'); ?> Dardini Stock Manager</p>
    </footer>

    <script>
        function copyToClipboard(text) {
            navigator.clipboard.writeText(text).then(function() {
                alert('Token copied to clipboard!');
            }, function(err) {
                console.error('Failed to copy: ', err);
            });
        }
    </script>
</body>
</html>
