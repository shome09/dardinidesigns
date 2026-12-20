<?php
/**
 * OTP Service for Two-Factor Authentication
 * Handles generation, sending, and verification of OTP codes
 * Supports Email and SMS (US only) delivery methods
 */

class OTPService {
    private $conn;
    private $otp_expiry_minutes = 10; // OTP valid for 10 minutes
    private $max_attempts = 3; // Max verification attempts

    // Docket SMS Configuration
    private $sms_api_url = 'http://docketsms.io/api/sms/send';
    private $sms_bearer_token = '6|1t5eydr1cXFvbS9oCtjOw0Bqc5jKphDHPfBO2Bvw';
    private $sms_tenant_id = 1;

    // Docket Email Configuration
    private $email_api_url = 'http://docketsms.io/api/email/send';
    private $email_bearer_token = '17|1RtljsAm86NaC57TPsPPmypj4uLb9DcAb8wsAnY5';
    private $email_tenant_id = 1;

    public function __construct($database_connection) {
        $this->conn = $database_connection;
    }

    /**
     * Generate a 6-digit OTP code
     */
    private function generateOTP() {
        return str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Hash OTP code using SHA-256
     */
    private function hashOTP($code) {
        return hash('sha256', $code);
    }

    /**
     * Validate US phone number format
     * Accepts: 1234567890 or 12345678901 or +1234567890 or (123)456-7890
     */
    private function validateUSPhoneNumber($phone) {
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

        return false;
    }

    /**
     * Send OTP via Email using Docket Email API
     */
    private function sendViaEmail($email, $otp_code) {
        $payload = [
            'tenant_id' => $this->email_tenant_id,
            'to' => $email,
            'subject' => 'Your Dardini Stock Management 2FA Code',
            'body' => '
                <h2>Two-Factor Authentication</h2>
                <p>Your one-time password (OTP) is:</p>
                <h1 style="color: #d4af37; font-size: 32px; letter-spacing: 5px;">' . htmlspecialchars($otp_code) . '</h1>
                <p>This code is valid for 10 minutes.</p>
                <p>If you did not request this code, please ignore this email.</p>
                <hr>
                <p><small>Dardini Stock Management System</small></p>
            '
        ];

        $ch = curl_init($this->email_api_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->email_bearer_token
        ]);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);

        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return $http_code >= 200 && $http_code < 300;
    }

    /**
     * Send OTP via SMS using Docket SMS API (US only)
     */
    private function sendViaSMS($phone_number, $otp_code) {
        // Validate and format phone number
        $formatted_phone = $this->validateUSPhoneNumber($phone_number);
        if (!$formatted_phone) {
            return false;
        }

        $message = 'Your Dardini Stock Management 2FA code is: ' . $otp_code . '. Valid for 10 minutes.';

        $payload = [
            'tenant_id' => $this->sms_tenant_id,
            'msisdn' => intval($formatted_phone),
            'text' => $message
        ];

        $ch = curl_init($this->sms_api_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->sms_bearer_token
        ]);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);

        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return $http_code >= 200 && $http_code < 300;
    }

    /**
     * Generate and send OTP to user
     * @param $user_id - User ID
     * @param $method - Delivery method ('email' or 'sms')
     * @param $destination - Email or phone number
     * @return array - ['success' => bool, 'message' => string]
     */
    public function generateAndSendOTP($user_id, $method, $destination) {
        try {
            // Generate OTP code
            $otp_code = $this->generateOTP();
            $otp_hash = $this->hashOTP($otp_code);

            // Calculate expiry time using database time to avoid timezone issues
            $db_time_result = $this->conn->query("SELECT DATE_ADD(NOW(), INTERVAL {$this->otp_expiry_minutes} MINUTE) as expires_at");
            $db_time_row = $db_time_result->fetch_assoc();
            $expires_at = $db_time_row['expires_at'];

            // Send OTP based on method
            $sent = false;
            if ($method === 'email') {
                $sent = $this->sendViaEmail($destination, $otp_code);
            } elseif ($method === 'sms') {
                // Validate US phone number
                $formatted_phone = $this->validateUSPhoneNumber($destination);
                if (!$formatted_phone) {
                    return ['success' => false, 'message' => 'Invalid US phone number format'];
                }
                $sent = $this->sendViaSMS($formatted_phone, $otp_code);
                $destination = $formatted_phone;
            } else {
                return ['success' => false, 'message' => 'Invalid delivery method'];
            }

            if (!$sent) {
                return ['success' => false, 'message' => 'Failed to send OTP. Please try again.'];
            }

            // Store OTP in database
            $stmt = $this->conn->prepare("
                INSERT INTO otp_codes (user_id, code, code_hash, method, destination, attempts, max_attempts, expires_at)
                VALUES (?, ?, ?, ?, ?, 0, ?, ?)
            ");
            $stmt->bind_param('issssss', $user_id, $otp_code, $otp_hash, $method, $destination, $this->max_attempts, $expires_at);

            if (!$stmt->execute()) {
                return ['success' => false, 'message' => 'Error saving OTP. Please try again.'];
            }

            return [
                'success' => true,
                'message' => 'OTP sent successfully',
                'otp_id' => $this->conn->insert_id
            ];

        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
        }
    }

    /**
     * Verify OTP code
     * @param $user_id - User ID
     * @param $otp_code - Code entered by user
     * @return array - ['success' => bool, 'message' => string]
     */
    public function verifyOTP($user_id, $otp_code) {
        try {
            // Get active OTP for user (not expired, not verified)
            $stmt = $this->conn->prepare("
                SELECT id, code_hash, attempts, max_attempts, expires_at
                FROM otp_codes
                WHERE user_id = ? AND verified_at IS NULL AND expires_at > NOW()
                ORDER BY created_at DESC
                LIMIT 1
            ");
            $stmt->bind_param('i', $user_id);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows === 0) {
                return ['success' => false, 'message' => 'No valid OTP found. Please request a new one.'];
            }

            $otp_record = $result->fetch_assoc();

            // Check if max attempts exceeded
            if ($otp_record['attempts'] >= $otp_record['max_attempts']) {
                return ['success' => false, 'message' => 'Too many failed attempts. Please request a new OTP.'];
            }

            // Verify OTP code
            $otp_hash = hash('sha256', $otp_code);

            if ($otp_hash !== $otp_record['code_hash']) {
                // Increment attempts
                $new_attempts = $otp_record['attempts'] + 1;
                $update_stmt = $this->conn->prepare("
                    UPDATE otp_codes SET attempts = ? WHERE id = ?
                ");
                $update_stmt->bind_param('ii', $new_attempts, $otp_record['id']);
                $update_stmt->execute();

                $remaining = $otp_record['max_attempts'] - $new_attempts;
                return ['success' => false, 'message' => 'Invalid OTP. ' . $remaining . ' attempts remaining.'];
            }

            // OTP verified successfully
            $verify_stmt = $this->conn->prepare("
                UPDATE otp_codes SET verified_at = NOW() WHERE id = ?
            ");
            $verify_stmt->bind_param('i', $otp_record['id']);
            $verify_stmt->execute();

            return ['success' => true, 'message' => 'OTP verified successfully'];

        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
        }
    }

    /**
     * Check if user has 2FA enabled
     */
    public function is2FAEnabled($user_id) {
        $stmt = $this->conn->prepare("SELECT is_enabled FROM two_factor_auth WHERE user_id = ?");
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 0) {
            return false;
        }

        $row = $result->fetch_assoc();
        return $row['is_enabled'];
    }

    /**
     * Check if 2FA is enforced by admin for user
     */
    public function is2FAEnforced($user_id) {
        $stmt = $this->conn->prepare("SELECT is_enforced FROM two_factor_auth WHERE user_id = ?");
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 0) {
            return false;
        }

        $row = $result->fetch_assoc();
        return $row['is_enforced'];
    }

    /**
     * Get 2FA settings for user
     */
    public function get2FASettings($user_id) {
        $stmt = $this->conn->prepare("
            SELECT id, method, phone_number, is_enabled, is_enforced, created_at
            FROM two_factor_auth
            WHERE user_id = ?
        ");
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 0) {
            return null;
        }

        return $result->fetch_assoc();
    }
}
?>
