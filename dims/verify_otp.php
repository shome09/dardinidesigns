<?php
require_once 'config.php';
require_once 'auth.php';
require_once 'otp_service.php';

// Check if user has started 2FA process (temporary session set by login.php)
if (!isset($_SESSION['pending_2fa_user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['pending_2fa_user_id'];
$otp_service = new OTPService($conn);
$message = '';
$message_type = '';
$attempts_remaining = 3;

// Check if 2FA is actually enforced/enabled for this user
$tfa_settings = $otp_service->get2FASettings($user_id);
if (!$tfa_settings || (!$tfa_settings['is_enforced'] && !$tfa_settings['is_enabled'])) {
    // 2FA not set up, complete login
    $_SESSION['user_id'] = $user_id;
    unset($_SESSION['pending_2fa_user_id']);
    header("Location: dashboard.php");
    exit;
}

// Handle OTP verification
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['otp_code'])) {
    $otp_code = trim($_POST['otp_code'] ?? '');

    if (empty($otp_code)) {
        $message = 'Please enter the OTP code';
        $message_type = 'error';
    } elseif (strlen($otp_code) !== 6 || !ctype_digit($otp_code)) {
        $message = 'OTP code must be 6 digits';
        $message_type = 'error';
    } else {
        $result = $otp_service->verifyOTP($user_id, $otp_code);

        if ($result['success']) {
            // OTP verified successfully - complete login
            // Get full user info to populate session
            global $conn;
            $user_stmt = $conn->prepare("SELECT id, username, email, role FROM users WHERE id = ?");
            $user_stmt->bind_param('i', $user_id);
            $user_stmt->execute();
            $user_result = $user_stmt->get_result();

            if ($user_result->num_rows > 0) {
                $user_data = $user_result->fetch_assoc();
                $_SESSION['user_id'] = $user_data['id'];
                $_SESSION['username'] = $user_data['username'];
                $_SESSION['email'] = $user_data['email'];
                $_SESSION['role'] = $user_data['role'];
                $_SESSION['last_activity'] = time();

                // Update last_login timestamp
                $update_stmt = $conn->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
                $update_stmt->bind_param('i', $user_data['id']);
                $update_stmt->execute();
            }

            unset($_SESSION['pending_2fa_user_id']);
            unset($_SESSION['pending_2fa_user_info']);
            header("Location: dashboard.php");
            exit;
        } else {
            $message = $result['message'];
            $message_type = 'error';
        }
    }
}

// Get 2FA method for display
$method = $tfa_settings['method'] ?? 'email';
$destination = $method === 'sms' ?
    substr_replace($tfa_settings['phone_number'], '****', 3, 4) :
    preg_replace('/(.{2})(.*)(@.*)/', '$1***$3', $tfa_settings['phone_number'] ?? 'email');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Your Identity - Dardini Stock Management</title>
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
            display: flex;
            justify-content: center;
            align-items: center;
            color: #333;
        }

        .verify-container {
            width: 100%;
            max-width: 450px;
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
            margin-bottom: 15px;
        }

        .logo img {
            height: 80px;
            width: auto;
            display: block;
            margin: 0 auto;
            border-radius: 15%;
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

        .security-icon {
            width: 70px;
            height: 70px;
            background: linear-gradient(135deg, #d4af37 0%, #b8941e 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 32px;
            margin: 0 auto 20px;
        }

        .info-box {
            background: #f5f5f5;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 25px;
            border-left: 4px solid #d4af37;
        }

        .info-box p {
            font-size: 14px;
            color: #666;
            margin: 5px 0;
        }

        .info-box strong {
            color: #333;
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

        input[type="text"] {
            width: 100%;
            padding: 15px;
            border: 2px solid #e0e0e0;
            border-radius: 6px;
            font-size: 24px;
            letter-spacing: 8px;
            text-align: center;
            font-weight: bold;
            transition: all 0.3s ease;
            background: #fafafa;
            font-family: 'Courier New', monospace;
        }

        input[type="text"]:focus {
            outline: none;
            border-color: #d4af37;
            background: white;
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }

        .btn-verify {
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

        .btn-verify:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(212, 175, 55, 0.3);
        }

        .btn-verify:active {
            transform: translateY(0);
        }

        .message {
            padding: 12px 15px;
            border-radius: 6px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 14px;
        }

        .message-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
            border-left: 4px solid #155724;
        }

        .message-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
            border-left: 4px solid #721c24;
        }

        .back-link {
            text-align: center;
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid #e0e0e0;
        }

        .back-link a {
            color: #d4af37;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .back-link a:hover {
            text-decoration: underline;
        }

        .helper-text {
            font-size: 12px;
            color: #999;
            margin-top: 8px;
            text-align: center;
        }

        @media (max-width: 480px) {
            .verify-container {
                margin: 20px;
                padding: 30px 20px;
            }

            h2 {
                font-size: 24px;
            }

            input[type="text"] {
                font-size: 20px;
                letter-spacing: 4px;
            }
        }
    </style>
</head>
<body>
    <div class="verify-container">
        <div class="logo-section">
            <div class="security-icon">
                <i class="fas fa-shield-alt"></i>
            </div>
            <h2>Verify Your Identity</h2>
            <p class="subtitle">Two-Factor Authentication Required</p>
        </div>

        <?php if (!empty($message)): ?>
            <div class="message message-<?php echo $message_type; ?>">
                <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
                <span><?php echo htmlspecialchars($message); ?></span>
            </div>
        <?php endif; ?>

        <div class="info-box">
            <p><strong><i class="fas fa-envelope"></i> How to receive code:</strong></p>
            <p>We've sent a 6-digit code to your registered <?php echo ucfirst($method); ?>:</p>
            <p style="margin-top: 10px; color: #d4af37; font-weight: 600;">
                <?php echo htmlspecialchars($destination); ?>
            </p>
        </div>

        <form method="POST" action="">
            <div class="form-group">
                <label for="otp_code">Enter the 6-digit code:</label>
                <input
                    type="text"
                    id="otp_code"
                    name="otp_code"
                    maxlength="6"
                    placeholder="000000"
                    required
                    autofocus
                    inputmode="numeric"
                    pattern="[0-9]{6}"
                >
                <p class="helper-text">Enter the code exactly as shown</p>
            </div>

            <button type="submit" class="btn-verify">
                <i class="fas fa-check"></i> Verify Code
            </button>
        </form>

        <div class="back-link">
            <a href="login.php"><i class="fas fa-arrow-left"></i> Back to Login</a>
        </div>
    </div>

    <script>
        // Auto-format OTP input to only accept digits
        document.getElementById('otp_code').addEventListener('input', function(e) {
            this.value = this.value.replace(/[^0-9]/g, '').slice(0, 6);
        });

        // Auto-submit when 6 digits are entered (optional)
        document.getElementById('otp_code').addEventListener('input', function(e) {
            if (this.value.length === 6) {
                // Uncomment to auto-submit:
                // this.form.submit();
            }
        });
    </script>
</body>
</html>
