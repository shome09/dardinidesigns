<?php
require_once 'config.php';
require_once 'auth.php';
require_once 'otp_service.php';

// Check if already logged in
if (isLoggedIn()) {
    header("Location: dashboard.php");
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';

    if (empty($username) || empty($password)) {
        $error = 'Please fill in all fields';
    } else {
        // Verify username and password without creating session
        global $conn;

        $username_escaped = $conn->real_escape_string($username);
        $sql = "SELECT id, username, password, email, role FROM users WHERE username='$username_escaped'";
        $result = $conn->query($sql);

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            if (password_verify($password, $user['password'])) {
                // Check if 2FA is enabled/enforced for this user
                $otp_service = new OTPService($conn);
                $is_2fa_enabled = $otp_service->is2FAEnabled($user['id']);
                $is_2fa_enforced = $otp_service->is2FAEnforced($user['id']);

                if ($is_2fa_enabled || $is_2fa_enforced) {
                    // 2FA is required - get user's 2FA settings
                    $tfa_settings = $otp_service->get2FASettings($user['id']);

                    if ($tfa_settings) {
                        // Generate and send OTP
                        $send_result = $otp_service->generateAndSendOTP(
                            $user['id'],
                            $tfa_settings['method'],
                            $tfa_settings['method'] === 'sms' ? $tfa_settings['phone_number'] : $user['email']
                        );

                        if ($send_result['success']) {
                            // Set temporary session for 2FA verification
                            session_start();
                            $_SESSION['pending_2fa_user_id'] = $user['id'];
                            $_SESSION['pending_2fa_user_info'] = [
                                'username' => $user['username'],
                                'email' => $user['email'],
                                'role' => $user['role']
                            ];
                            $_SESSION['last_activity'] = time();

                            header("Location: verify_otp.php");
                            exit;
                        } else {
                            $error = 'Failed to send OTP code. Please try again.';
                        }
                    }
                } else {
                    // No 2FA required - complete login immediately
                    if (login($username, $password)) {
                        header("Location: dashboard.php");
                        exit;
                    }
                }
            } else {
                $error = 'Invalid username or password';
            }
        } else {
            $error = 'Invalid username or password';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dardini Stock Management - Login</title>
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
            display: flex;
            justify-content: center;
            align-items: center;
            color: #333;
        }

        .login-container {
            width: 100%;
            max-width: 400px;
            padding: 40px;
            background: white;
            border-radius: 12px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.3);
            border-left: 5px solid #d4af37;
        }

        .logo-section {
            text-align: center;
            margin-bottom: 30px;
        }

        .logo {
            font-size: 48px;
            font-weight: bold;
            margin-bottom: 10px;
        }

        .logo img {
            height: 150px;
            width: auto;
            display: block;
            margin: 0 auto;
            border-radius: 15%;
        }

        .logo-text {
            color: #666;
            font-size: 14px;
            font-weight: 500;
        }

        h2 {
            color: #1a1a1a;
            margin-bottom: 10px;
            font-size: 28px;
        }

        .subtitle {
            color: #999;
            font-size: 14px;
            margin-bottom: 25px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            color: #333;
            font-weight: 500;
            font-size: 14px;
        }

        input[type="text"],
        input[type="password"] {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 6px;
            font-size: 14px;
            transition: all 0.3s ease;
            background: #fafafa;
        }

        input[type="text"]:focus,
        input[type="password"]:focus {
            outline: none;
            border-color: #d4af37;
            background: white;
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }

        .btn-login {
            width: 100%;
            padding: 12px;
            background: linear-gradient(135deg, #d4af37 0%, #b8941e 100%);
            color: #1a1a1a;
            border: none;
            border-radius: 6px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 10px;
        }

        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(212, 175, 55, 0.3);
        }

        .btn-login:active {
            transform: translateY(0);
        }

        .error-message {
            background: #fee;
            color: #c33;
            padding: 12px 15px;
            border-radius: 6px;
            margin-bottom: 20px;
            border-left: 4px solid #c33;
            font-size: 14px;
        }

        .info-section {
            background: #f5f5f5;
            padding: 15px;
            border-radius: 6px;
            margin-top: 25px;
            font-size: 13px;
            color: #666;
        }

        .info-section h4 {
            color: #333;
            margin-bottom: 10px;
            font-weight: 600;
        }

        .credentials {
            background: white;
            padding: 10px;
            border-left: 3px solid #d4af37;
            margin: 8px 0;
            border-radius: 3px;
        }

        .credentials-item {
            margin: 5px 0;
            font-family: 'Courier New', monospace;
            font-size: 12px;
        }

        @media (max-width: 480px) {
            .login-container {
                margin: 20px;
                padding: 30px 20px;
            }

            h2 {
                font-size: 24px;
            }

            .logo img {
                height: 150px;
            }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="logo-section">
            <div class="logo"><img src="assets/img/ddlogo_white.webp" alt="Dardini Stock Manager"></div>
            <div class="logo-text">DARDINI STOCK MANAGEMENT</div>
        </div>

        <h2>Welcome</h2>
        <p class="subtitle">Sign in to your account</p>

        <?php if (!empty($error)): ?>
            <div class="error-message">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" required autofocus>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required>
            </div>

            <button type="submit" class="btn-login">Sign In</button>
        </form>
    </div>
</body>
</html>
