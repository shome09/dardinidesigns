<?php

require_once __DIR__ . '/includes/error-reporter.php';
require_once 'config.php';

class CountertopsDB {
    private $db;
    private $dbType;

    // Docket SMS Configuration
    private $sms_api_url = 'http://docketsms.io/api/sms/send';
    private $sms_bearer_token = '6|1t5eydr1cXFvbS9oCtjOw0Bqc5jKphDHPfBO2Bvw';
    private $sms_tenant_id = 1;

    // Docket Email Configuration
    private $email_api_url = 'http://docketsms.io/api/email/send';
    private $email_bearer_token = '17|1RtljsAm86NaC57TPsPPmypj4uLb9DcAb8wsAnY5';
    private $email_tenant_id = 1;

    public function __construct() {
        $connection = getDBConnection();
        $this->db = $connection['db'];
        $this->dbType = $connection['type'];
    }

    // // Get all countertops
    // public function getAllCountertops($orderBy = 'created_at DESC') {
    //     $query = "SELECT * FROM countertops ORDER BY {$orderBy}";
    //     return $this->db->query($query)->fetchAll(PDO::FETCH_ASSOC);
    // }

        public function getAllCountertops($orderBy = 'created_at DESC') {
        $query = "SELECT * FROM countertops ORDER BY in_stock DESC, {$orderBy}";

        return $this->db->query($query)->fetchAll(PDO::FETCH_ASSOC);
    }

    // Get countertop by ID
    public function getCountertopById($id) {
        $stmt = $this->db->prepare("SELECT * FROM countertops WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // Get countertop by slug
    public function getCountertopBySlug($slug) {
        $stmt = $this->db->prepare("SELECT * FROM countertops WHERE slug = ?");
        $stmt->execute([$slug]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // Get countertop by name
    public function getCountertopByName($name) {
        $stmt = $this->db->prepare("SELECT * FROM countertops WHERE name = ?");
        $stmt->execute([$name]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // Get countertops by category
    public function getCountertopsByCategory($category) {
        $stmt = $this->db->prepare("SELECT * FROM countertops WHERE category = ? ORDER BY created_at DESC");
        $stmt->execute([$category]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Get all visible countertops (public gallery)
    public function getAllCountertopsPublic($orderBy = 'created_at DESC') {
        $query = "SELECT * FROM countertops WHERE is_hidden = 0 ORDER BY {$orderBy}";
        return $this->db->query($query)->fetchAll(PDO::FETCH_ASSOC);
    }

    // Get countertop by slug (public - check visibility)
    public function getCountertopBySlugPublic($slug) {
        $stmt = $this->db->prepare("SELECT * FROM countertops WHERE slug = ? AND is_hidden = 0");
        $stmt->execute([$slug]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // Get visible countertops by category (public gallery)
    public function getCountertopsByCategoryPublic($category) {
        $stmt = $this->db->prepare("SELECT * FROM countertops WHERE category = ? AND is_hidden = 0 ORDER BY created_at DESC");
        $stmt->execute([$category]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Get countertops with filters and sorting (for API/dashboard filters)
    public function getCountertopsFiltered($filters = [], $orderBy = 'created_at DESC') {
        $query = "SELECT * FROM countertops WHERE 1=1";
        $params = [];

        // Search filter (name or description)
        if (!empty($filters['search'])) {
            $query .= " AND (name LIKE ? OR description LIKE ? OR short_description LIKE ?)";
            $searchTerm = '%' . $filters['search'] . '%';
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }

        // Category filter
        if (!empty($filters['category'])) {
            $query .= " AND category = ?";
            $params[] = $filters['category'];
        }

        // Stock status filter
        if (isset($filters['stock_status']) && $filters['stock_status'] !== '') {
            if ($filters['stock_status'] === 'in-stock') {
                $query .= " AND in_stock = 1";
            } elseif ($filters['stock_status'] === 'out-of-stock') {
                $query .= " AND in_stock = 0";
            }
        }

        // Price range filters
        if (isset($filters['price_min']) && $filters['price_min'] !== '') {
            $query .= " AND price >= ?";
            $params[] = floatval($filters['price_min']);
        }

        if (isset($filters['price_max']) && $filters['price_max'] !== '') {
            $query .= " AND price <= ?";
            $params[] = floatval($filters['price_max']);
        }

        // Add ordering
        //$query .= " ORDER BY " . $orderBy;
        $query .= " ORDER BY in_stock DESC, " . $orderBy;

        $stmt = $this->db->prepare($query);
        try {
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            throw new Exception('Failed to fetch filtered countertops: ' . $e->getMessage());
        }
    }

    // Create new countertop
    public function createCountertop($data) {
        $stmt = $this->db->prepare("
            INSERT INTO countertops
            (name, slug, category, price, description, short_description, main_image,
             product_category_label, badge, promo_banner, in_stock, is_hidden)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $slug = $this->generateSlug($data['name']);

        try {
            $stmt->execute([
                $data['name'],
                $slug,
                $data['category'],
                $data['price'] ?? null,
                $data['description'] ?? '',
                $data['short_description'] ?? '',
                $data['main_image'],
                $data['product_category_label'] ?? '',
                $data['badge'] ?? '',
                $data['promo_banner'] ?? '',
                $data['in_stock'] ? 1 : 0,
                $data['is_hidden'] ? 1 : 0
            ]);

            return $this->db->lastInsertId();
        } catch (PDOException $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            throw new Exception('Failed to create countertop: ' . $e->getMessage());
        }
    }

    // Update countertop
    public function updateCountertop($id, $data) {
        $fields = [];
        $values = [];

        $allowedFields = ['name', 'category', 'price', 'description', 'short_description',
                         'main_image', 'product_category_label', 'badge', 'promo_banner', 'in_stock', 'is_hidden'];

        foreach ($allowedFields as $field) {
            if (isset($data[$field])) {
                $fields[] = "$field = ?";
                if ($field === 'in_stock' || $field === 'is_hidden') {
                    $values[] = $data[$field] ? 1 : 0;
                } else {
                    $values[] = $data[$field];
                }
            }
        }

        // Update slug if name changed
        if (isset($data['name'])) {
            $fields[] = "slug = ?";
            $values[] = $this->generateSlug($data['name']);
        }

        $fields[] = "updated_at = ?";
        $values[] = date('Y-m-d H:i:s');

        $values[] = $id;

        $query = "UPDATE countertops SET " . implode(', ', $fields) . " WHERE id = ?";
        $stmt = $this->db->prepare($query);

        try {
            $stmt->execute($values);
            return $stmt->rowCount();
        } catch (PDOException $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            throw new Exception('Failed to update countertop: ' . $e->getMessage());
        }
    }

    // Delete countertop
    public function deleteCountertop($id) {
        $stmt = $this->db->prepare("DELETE FROM countertops WHERE id = ?");
        try {
            $stmt->execute([$id]);
            return $stmt->rowCount();
        } catch (PDOException $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            throw new Exception('Failed to delete countertop: ' . $e->getMessage());
        }
    }

    // Add image to countertop
    public function addImage($countertopId, $imagePath, $altText = '', $order = 0) {
        $stmt = $this->db->prepare("
            INSERT INTO countertop_images (countertop_id, image_path, alt_text, display_order)
            VALUES (?, ?, ?, ?)
        ");

        try {
            $stmt->execute([$countertopId, $imagePath, $altText, $order]);
            return $this->db->lastInsertId();
        } catch (PDOException $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            throw new Exception('Failed to add image: ' . $e->getMessage());
        }
    }

    // Get images for countertop
    public function getImages($countertopId) {
        $stmt = $this->db->prepare("
            SELECT * FROM countertop_images
            WHERE countertop_id = ?
            ORDER BY display_order ASC
        ");
        $stmt->execute([$countertopId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Delete image
    public function deleteImage($imageId) {
        $stmt = $this->db->prepare("DELETE FROM countertop_images WHERE id = ?");
        try {
            $stmt->execute([$imageId]);
            return $stmt->rowCount();
        } catch (PDOException $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            throw new Exception('Failed to delete image: ' . $e->getMessage());
        }
    }

    // Add specification
    public function addSpecification($countertopId, $label, $value, $order = 0) {
        $stmt = $this->db->prepare("
            INSERT INTO countertop_specifications (countertop_id, spec_label, spec_value, display_order)
            VALUES (?, ?, ?, ?)
        ");

        try {
            $stmt->execute([$countertopId, $label, $value, $order]);
            return $this->db->lastInsertId();
        } catch (PDOException $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            throw new Exception('Failed to add specification: ' . $e->getMessage());
        }
    }

    // Get specifications for countertop
    public function getSpecifications($countertopId) {
        $stmt = $this->db->prepare("
            SELECT * FROM countertop_specifications
            WHERE countertop_id = ?
            ORDER BY display_order ASC
        ");
        $stmt->execute([$countertopId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Delete specification
    public function deleteSpecification($specId) {
        $stmt = $this->db->prepare("DELETE FROM countertop_specifications WHERE id = ?");
        try {
            $stmt->execute([$specId]);
            return $stmt->rowCount();
        } catch (PDOException $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            throw new Exception('Failed to delete specification: ' . $e->getMessage());
        }
    }

    // Generate URL-friendly slug
    private function generateSlug($text) {
        $text = strtolower(trim($text));
        $text = preg_replace('/[^a-z0-9]+/', '-', $text);
        $text = trim($text, '-');
        return $text;
    }

    // Check if slug exists
    public function slugExists($slug, $excludeId = null) {
        if ($excludeId) {
            $stmt = $this->db->prepare("SELECT COUNT(*) FROM countertops WHERE slug = ? AND id != ?");
            $stmt->execute([$slug, $excludeId]);
        } else {
            $stmt = $this->db->prepare("SELECT COUNT(*) FROM countertops WHERE slug = ?");
            $stmt->execute([$slug]);
        }
        return $stmt->fetchColumn() > 0;
    }

    // ===== LEADS MANAGEMENT =====

    // Create a new lead
    public function createLead($name, $email, $phone, $countertopId = null) {
        $stmt = $this->db->prepare("
            INSERT INTO leads (name, email, phone, countertop_id)
            VALUES (?, ?, ?, ?)
        ");
        try {
            $stmt->execute([$name, $email, $phone, $countertopId]);
            return $this->db->lastInsertId();
        } catch (PDOException $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            throw new Exception('Failed to create lead: ' . $e->getMessage());
        }
    }

    // Get all leads
    public function getAllLeads() {
        $stmt = $this->db->prepare("SELECT * FROM leads ORDER BY created_at DESC");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Get lead by ID
    public function getLeadById($id) {
        $stmt = $this->db->prepare("SELECT * FROM leads WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // Get lead by email
    public function getLeadByEmail($email) {
        $stmt = $this->db->prepare("SELECT * FROM leads WHERE email = ? OR phone = ?");
        $stmt->execute([$email, $email]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // Check if email already has a different customer type registered
    public function checkEmailConflict($email, $requestedCustomerType) {
        $stmt = $this->db->prepare("
            SELECT customer_type FROM leads
            WHERE (email = ? OR phone = ?)
            AND customer_type IS NOT NULL
            AND customer_type != ?
            LIMIT 1
        ");
        $stmt->execute([$email, $email, $requestedCustomerType]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ? $result['customer_type'] : null;
    }

    // Update lead role and verification
    public function updateLead($id, $data) {
        $updates = [];
        $params = [];

        // Map of allowed fields that can be updated
        $allowedFields = [
            'role', 'email_verified', 'phone_verified', 'verified_method',
            'slab_type', 'preferred_colors', 'require_fabricator', 'newsletter_signup',
            'customer_type', 'zip_code', 'fabricator', 'project_type', 'timeline',
            'profession', 'company_name', 'looking_for_supplier', 'project_description',
            'city', 'state', 'slab_name', 'verification_status'
        ];

        foreach ($data as $key => $value) {
            if (in_array($key, $allowedFields)) {
                $updates[] = "$key = ?";
                $params[] = $value;
            }
        }

        if (empty($updates)) return false;

        $updates[] = 'updated_at = CURRENT_TIMESTAMP';
        $params[] = $id;

        $stmt = $this->db->prepare("UPDATE leads SET " . implode(', ', $updates) . " WHERE id = ?");
        try {
            $stmt->execute($params);
            return $stmt->rowCount();
        } catch (PDOException $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            throw new Exception('Failed to update lead: ' . $e->getMessage());
        }
    }

    // Delete a lead (removes email-to-user-type mapping and verification tokens via CASCADE)
    public function deleteLead($id) {
        $stmt = $this->db->prepare("DELETE FROM leads WHERE id = ?");
        try {
            $stmt->execute([$id]);
            return $stmt->rowCount();
        } catch (PDOException $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            throw new Exception('Failed to delete lead: ' . $e->getMessage());
        }
    }

    // Get leads with filters and sorting (for API/dashboard filters)
    public function getLeadsFiltered($filters = [], $orderBy = 'created_at DESC') {
        $query = "SELECT * FROM leads WHERE 1=1";
        $params = [];

        // Search filter (name, email, phone, company, city)
        if (!empty($filters['search'])) {
            $query .= " AND (name LIKE ? OR email LIKE ? OR phone LIKE ? OR company_name LIKE ? OR city LIKE ?)";
            $searchTerm = '%' . $filters['search'] . '%';
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }

        // Customer type filter
        if (!empty($filters['customer_type'])) {
            $query .= " AND customer_type = ?";
            $params[] = $filters['customer_type'];
        }

        // Trade approval status filter
        if (!empty($filters['trade_status'])) {
            if ($filters['trade_status'] === 'pending') {
                $query .= " AND (verification_status = 'pending_admin' OR verification_status IS NULL)";
            } elseif ($filters['trade_status'] === 'approved') {
                $query .= " AND verification_status = 'approved'";
            } elseif ($filters['trade_status'] === 'rejected') {
                $query .= " AND verification_status = 'rejected'";
            }
        }

        // Email verification filter
        if (isset($filters['email_verified']) && $filters['email_verified'] === '1') {
            $query .= " AND email_verified = 1";
        }

        // Phone verification filter
        if (isset($filters['phone_verified']) && $filters['phone_verified'] === '1') {
            $query .= " AND phone_verified = 1";
        }

        // Date range filters
        if (!empty($filters['date_from'])) {
            $query .= " AND created_at >= ?";
            $params[] = $filters['date_from'] . ' 00:00:00';
        }

        if (!empty($filters['date_to'])) {
            $query .= " AND created_at <= ?";
            $params[] = $filters['date_to'] . ' 23:59:59';
        }

        // Add ordering
        $query .= " ORDER BY " . $orderBy;

        $stmt = $this->db->prepare($query);
        try {
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            throw new Exception('Failed to fetch filtered leads: ' . $e->getMessage());
        }
    }

    // ===== PRICING MATRIX =====

    // Get all pricing matrix
    public function getPricingMatrix() {
        $stmt = $this->db->prepare("SELECT * FROM pricing_matrix ORDER BY discount_percentage DESC");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Get pricing for specific role
    public function getPricingByRole($role) {
        $stmt = $this->db->prepare("SELECT * FROM pricing_matrix WHERE role = ?");
        $stmt->execute([$role]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // Update pricing
    public function updatePricing($role, $discountPercentage) {
        $stmt = $this->db->prepare("
            UPDATE pricing_matrix
            SET discount_percentage = ?, updated_at = CURRENT_TIMESTAMP
            WHERE role = ?
        ");
        try {
            $stmt->execute([$discountPercentage, $role]);
            return $stmt->rowCount();
        } catch (PDOException $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            throw new Exception('Failed to update pricing: ' . $e->getMessage());
        }
    }

    // Calculate discounted price
    public function calculateDiscountedPrice($basePrice, $role) {
        $pricing = $this->getPricingByRole($role);
        if (!$pricing) {
            return $basePrice;
        }
        $discount = ($basePrice * $pricing['discount_percentage']) / 100;
        return $basePrice - $discount;
    }

    // ===== OTP VERIFICATION =====

    // Generate and save OTP
    /**
     * Send OTP via Email using Docket Email API
     */
    private function sendViaEmail($email, $otp_code) {
        /* email otp template code */
        $otp_email_template = '<!DOCTYPE html>
            <html>
            <head>
            <meta charset="UTF-8">
            </head>

            <body style="margin:0;padding:0;background:#f4f4f4;font-family:Arial,sans-serif;">

            <table width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f4;padding:40px 0;">
            <tr>
            <td align="center">

            <table width="600" cellpadding="0" cellspacing="0" style="background:#ffffff;border-radius:12px;overflow:hidden;">

                <!-- Header -->
                <tr>
                    <td style="background:#2D2926;padding:30px;text-align:center;">
                        <h1 style="margin:0;color:#ffffff;font-size:28px;font-weight:700;">
                             <img src="https://dardinidesigns.com/assets/dardini_logo_header.png" style="width:280px;height:auto"/>
                        </h1>
                    </td>
                </tr>

                <!-- Body -->
                <tr>
                    <td style="padding:40px;text-align:center;">

                        <h2 style="margin-top:0;color:#111111;">
                            OTP Verification
                        </h2>

                        <p style="font-size:16px;line-height:1.7;color:#555555;">
                            Use the following OTP to verify your account:
                        </p>

                        <div style="text-align:center;margin:35px 0;">

                            <span style="
                                display:inline-block;
                                background:#111111;
                                color:#ffffff;
                                padding:16px 34px;
                                font-size:34px;
                                font-weight:bold;
                                letter-spacing:8px;
                                border-radius:8px;
                            ">
                                ' . htmlspecialchars($otp_code) . '
                            </span>

                        </div>

                        <p style="font-size:15px;color:#777777;">
                            This OTP will expire in 10 minutes.
                        </p>

                    </td>
                </tr>

                <!-- Footer -->
                <tr>
                    <td style="background:#f8f8f8;padding:20px;text-align:center;">
                        <p style="margin:0;font-size:13px;color:#999999;">
                            © 2026 Dardini Design
                        </p>
                    </td>
                </tr>

            </table>

            </td>
            </tr>
            </table>

            </body>
            </html>';
        /* email otp template code */
        $payload = [
            'tenant_id' => $this->email_tenant_id,
            'to' => $email,
            'subject' => 'Your Dardini Designs Verification Code',
            // 'body' => '
            //     <h2>Verify Your Email</h2>
            //     <p>Your one-time password (OTP) is:</p>
            //     <h1 style="color: #d4af37; font-size: 32px; letter-spacing: 5px;">' . htmlspecialchars($otp_code) . '</h1>
            //     <p>This code is valid for 10 minutes.</p>
            //     <p>If you did not request this code, please ignore this email.</p>
            //     <hr>
            //     <p><small>Dardini Designs</small></p>'
            'body' => $otp_email_template,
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
        $curl_error = curl_error($ch);
        curl_close($ch);

        if ($http_code < 200 || $http_code >= 300) {
            (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Docket Email API error (HTTP $http_code): " . $response);
            return false;
        }

        return true;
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

        $message = 'Your Dardini Designs verification code is: ' . $otp_code . '. Valid for 10 minutes.';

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
        $curl_error = curl_error($ch);
        curl_close($ch);

        if ($http_code < 200 || $http_code >= 300) {
            (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Docket SMS API error (HTTP $http_code): " . $response);
            return false;
        }

        return true;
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

    public function generateOTP($emailOrPhone, $type) {
        $otp = str_pad(rand(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresAt = date('Y-m-d H:i:s', strtotime('+10 minutes'));

        // Delete old OTP if exists
        $stmt = $this->db->prepare("DELETE FROM otp_verification WHERE email_or_phone = ?");
        $stmt->execute([$emailOrPhone]);

        // Send OTP via appropriate channel
        $sent = false;
        if ($type === 'email') {
            $sent = $this->sendViaEmail($emailOrPhone, $otp);
        } elseif ($type === 'phone') {
            $sent = $this->sendViaSMS($emailOrPhone, $otp);
        } else {
            throw new InvalidArgumentException('Invalid delivery method. Must be "email" or "phone"');
        }

        if (!$sent) {
            throw new Exception('Failed to send OTP. Please try again.');
        }

        // Insert new OTP
        $stmt = $this->db->prepare("
            INSERT INTO otp_verification (email_or_phone, otp_code, type, expires_at)
            VALUES (?, ?, ?, ?)
        ");
        try {
            $stmt->execute([$emailOrPhone, $otp, $type, $expiresAt]);
            return $otp;
        } catch (PDOException $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            throw new Exception('Failed to generate OTP: ' . $e->getMessage());
        }
    }

    // Verify OTP
    public function verifyOTP($emailOrPhone, $otpCode) {
        $stmt = $this->db->prepare("
            SELECT * FROM otp_verification
            WHERE email_or_phone = ? AND otp_code = ?
        ");
        $stmt->execute([$emailOrPhone, $otpCode]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($result) {
            // Check if OTP is not expired
            $expiresAt = strtotime($result['expires_at']);
            $now = time();

            if ($expiresAt > $now) {
                // OTP is valid - delete and return true
                $stmt = $this->db->prepare("DELETE FROM otp_verification WHERE id = ?");
                $stmt->execute([$result['id']]);
                return true;
            }
        }
        return false;
    }

    // ===== VERIFICATION TOKENS =====

    /**
     * Generate a verification token for trade users (SHA-256 hash)
     * Returns array with token and expires_at timestamp
     */
    public function generateVerificationToken($leadId, $expiryDays = 30) {
        // Generate a unique token string
        $tokenString = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $tokenString);
        $expiresAt = date('Y-m-d H:i:s', strtotime("+{$expiryDays} days"));

        // Store the hash in database (never store raw token)
        $stmt = $this->db->prepare("
            INSERT INTO verification_tokens (lead_id, token_hash, expires_at)
            VALUES (?, ?, ?)
        ");

        try {
            $stmt->execute([$leadId, $tokenHash, $expiresAt]);

            // Return the raw token (not the hash) to send to user
            return [
                'token' => $tokenString,
                'expires_at' => $expiresAt,
                'token_id' => $this->db->lastInsertId()
            ];
        } catch (PDOException $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            throw new Exception('Failed to generate verification token: ' . $e->getMessage());
        }
    }

    /**
     * Validate a verification token and return lead details if valid
     */
    public function validateVerificationToken($tokenString) {
        // Hash the provided token
        $tokenHash = hash('sha256', $tokenString);

        $stmt = $this->db->prepare("
            SELECT vt.id as token_id, vt.lead_id, vt.expires_at, vt.is_used, l.*
            FROM verification_tokens vt
            JOIN leads l ON vt.lead_id = l.id
            WHERE vt.token_hash = ? AND vt.expires_at > CURRENT_TIMESTAMP AND vt.is_used = 0
        ");

        try {
            $stmt->execute([$tokenHash]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($result) {
                return $result;
            }

            return false;
        } catch (PDOException $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            throw new Exception('Failed to validate token: ' . $e->getMessage());
        }
    }

    /**
     * Mark a verification token as used
     */
    public function markTokenAsUsed($tokenId) {
        $stmt = $this->db->prepare("
            UPDATE verification_tokens
            SET is_used = 1, used_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");

        try {
            $stmt->execute([$tokenId]);
            return $stmt->rowCount();
        } catch (PDOException $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            throw new Exception('Failed to mark token as used: ' . $e->getMessage());
        }
    }

    /**
     * Get lead by verification token
     */
    public function getLeadByVerificationToken($tokenString) {
        $result = $this->validateVerificationToken($tokenString);
        if ($result) {
            return [
                'token_id' => $result['token_id'],
                'lead' => array_filter($result, fn($key) => !in_array($key, ['token_id', 'lead_id', 'token_hash', 'expires_at', 'is_used', 'used_at']), ARRAY_FILTER_USE_KEY)
            ];
        }
        return false;
    }

    /**
     * Get valid (non-expired, unused) verification token for a lead
     */
    public function getValidVerificationToken($leadId) {
        $stmt = $this->db->prepare("
            SELECT id, token_hash, expires_at
            FROM verification_tokens
            WHERE lead_id = ? AND expires_at > CURRENT_TIMESTAMP AND is_used = 0
            ORDER BY created_at DESC
            LIMIT 1
        ");
        $stmt->execute([$leadId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Get the raw token string (used only for sending to user)
     * This is stored separately or regenerated on demand
     */
    public function getTokenStringForHash($tokenHash) {
        // Note: We don't store the raw token, only the hash
        // So we need to generate a new one if needed
        // This method is a placeholder - in practice, we regenerate on each send
        return null;
    }

    /**
     * Send verification token to a trade user after admin approval
     * This is called by the admin when they approve a trade user
     * If user already has a valid token, reuse it; otherwise generate new one
     * Sends via Docket Email API
     */
    public function sendVerificationTokenToTradeUser($leadId, $siteUrl = null) {
        // Get lead details
        $lead = $this->getLeadById($leadId);
        if (!$lead) {
            throw new InvalidArgumentException('Lead not found');
        }

        // Only for trade customers
        if ($lead['customer_type'] !== 'trade') {
            throw new InvalidArgumentException('This function is only for trade users');
        }

        // Check if user already has a valid token
        $existingToken = $this->getValidVerificationToken($leadId);

        if ($existingToken) {
            // Reuse existing valid token - but we can't retrieve raw token
            // So we'll generate a new one (this is the secure approach)
            // Delete the old one and create a new one
            (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Existing valid token found for lead $leadId, generating new one");
            $this->markTokenAsUsed($existingToken['id']);
        }

        // Generate new verification token for trade users (30 day expiry)
        $tokenData = $this->generateVerificationToken($leadId, 30);

        // Build verification link
        if (!$siteUrl) {
            $siteUrl = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'dardinidesigns.com');
        }
        $verificationLink = $siteUrl . '/countertops-gallery.php?verify_token=' . urlencode($tokenData['token']);

        // Send verification email via Docket Email API
        $emailSent = $this->sendVerificationTokenViaEmail($lead, $verificationLink, $tokenData);

        if (!$emailSent) {
            (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Failed to send verification email for trade lead ID: $leadId");
            throw new Exception('Failed to send verification email');
        }

        // Mark lead as verified by admin
        $this->updateLead($leadId, [
            'verification_status' => 'approved'
        ]);

        return [
            'success' => true,
            'token' => $tokenData['token'],
            'link' => $verificationLink,
            'expires_at' => $tokenData['expires_at'],
            'email_sent' => true
        ];
    }

    /**
     * Send verification token email via Docket Email API
     */
    private function sendVerificationTokenViaEmail($lead, $verificationLink, $tokenData) {
        if (!$lead['email']) {
            (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("No email address for lead ID: " . $lead['id']);
            return false;
        }

        // Create professional HTML email for trade user
        $emailSubject = 'Dardini Designs - Trade Pricing Access Approved';
        $emailHTML = "
        <!DOCTYPE html>
        <html>
        <head>
        <meta charset='UTF-8'>
        </head>

        <body style='margin:0;padding:0;background:#f4f4f4;font-family:Arial,sans-serif;'>

        <table width='100%' cellpadding='0' cellspacing='0' style='background:#f4f4f4;padding:40px 0;'>
        <tr>
        <td align='center'>

        <table width='600' cellpadding='0' cellspacing='0' style='background:#ffffff;border-radius:12px;overflow:hidden;'>
        <table width='600' border='0' cellspacing='0' cellpadding='0' style='background:#ffffff;border-radius:12px;overflow:hidden;'>

        <!-- Header -->
        <tr>
            <td style='background:#2D2926;padding:30px;text-align:center;'>
                <h1 style='margin:0;color:#ffffff;font-size:28px;font-weight:700;'>
                     <img src='https://dardinidesigns.com/assets/dardini_logo_header.png' style='width:280px;height:auto'/>
                </h1>
            </td>
        </tr>
        <tr>
            <td style='padding:40px;text-align:center;'>
                <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
                    <div style='padding: 20px; text-align: center;'>
                        <h2 style='margin: 0;'>Trade Pricing Access Approved</h2>   
                    </div>
                    <div style='padding: 30px;'>
                        <p>Dear <strong>" . htmlspecialchars($lead['name']) . "</strong>,</p>

                        <p>Congratulations! Your trade professional account has been verified and approved. You now have access to our exclusive trade pricing for all countertop products.</p>

                        <div style='background: white; padding: 20px; border-left: 4px solid #b3a08e; margin: 20px 0;'>
                            <h3 style='margin-top: 0;'>Company Information</h3>
                            <p><strong>Company:</strong> " . htmlspecialchars($lead['company_name']) . "</p>
                            <p><strong>Profession:</strong> " . htmlspecialchars(ucfirst($lead['profession'])) . "</p>
                            " . (!empty($lead['city']) ? "<p><strong>Location:</strong> " . htmlspecialchars($lead['city']) . ", " . htmlspecialchars($lead['state']) . "</p>" : "") . "
                        </div>

                        <h3>Access Your Trade Pricing</h3>
                        <p>Click the button below to view our complete trade pricing catalog:</p>

                        <div style='text-align: center; margin: 30px 0;'>
                            <a href='" . htmlspecialchars($verificationLink) . "' style='display: inline-block; padding: 15px 40px; background: #b3a08e; color: white; text-decoration: none; border-radius: 5px; font-weight: bold;'>
                                View Trade Pricing
                            </a>
                        </div>

                        <p style='color: #666; font-size: 12px;'>
                            Or copy and paste this link in your browser:<br>
                            <code style='background: #f0f0f0; padding: 10px; display: block; word-break: break-all;'>" . htmlspecialchars($verificationLink) . "</code>
                        </p>

                        <div style='background: #fff3cd; padding: 15px; border-radius: 5px; margin: 20px 0;'>
                            <p style='margin: 0; color: #856404;'>
                                <strong>⏰ Important:</strong> This access link expires on <strong>" . date('F d, Y', strtotime($tokenData['expires_at'])) . "</strong>.
                                If you need a new link after this date, please contact us.
                            </p>
                        </div>

                        <p>If you have any questions about our trade pricing or products, please don't hesitate to reach out.</p>

                        <p>Best regards,<br>
                        <strong>Dardini Designs Team</strong></p>
                    </div>

                </div>
                </td>
            </tr>
            <tr>
                    <td style='background:#f8f8f8;padding:20px;text-align:center;'>
                        <p style='margin:0;font-size:13px;color:#999999;'>Dardini Designs | Premium Countertops</p>
                        <p style='margin: 5px 0;font-size:13px;color:#999999;'>Phone: (800) 123-4567 | Email: contact@dardinidesigns.com</p>
                    </td>
            </tr>
        </table>
        </td>
        </tr>
        </table>
        </body>
        </html>";

        // Send via Docket Email API
        $payload = [
            'tenant_id' => $this->email_tenant_id,
            'to' => $lead['email'],
            'subject' => $emailSubject,
            'body' => $emailHTML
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
        $curl_error = curl_error($ch);
        curl_close($ch);

        // Log the full request and response for debugging
        (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Docket Email API Request - URL: " . $this->email_api_url);
        (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Docket Email API Request - Payload: " . json_encode($payload));
        (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Docket Email API Response - HTTP Code: $http_code");
        (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Docket Email API Response - Body: " . $response);
        if ($curl_error) {
            (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Docket Email API Curl Error: " . $curl_error);
        }

        if ($http_code < 200 || $http_code >= 300) {
            (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Docket Email API error for verification token (HTTP $http_code): " . $response);
            return false;
        }

        return true;
    }

    /**
     * Send user information email notification via Docket API
     */
    public function sendUserInfoEmail($userEmail, $userData) {


        // Email configuration
        $adminEmail = defined('ADMIN_NOTIFICATION_EMAIL') ? ADMIN_NOTIFICATION_EMAIL : 'contact@dardinidesigns.com';
        $siteEmail = 'noreply@dardinidesigns.com';

        // Build email body
        $emailBody = '
            <!DOCTYPE html>
        <html>
            <head>
            <meta charset="UTF-8">
            </head>

            <body style="margin:0;padding:0;background:#f4f4f4;font-family:Arial,sans-serif;">

            <table width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f4;padding:40px 0;">
            <tr>
                <td align="center">

                <table width="600" cellpadding="0" cellspacing="0" style="background:#ffffff;border-radius:12px;overflow:hidden;">
                    <table width="600" border="0" cellspacing="0" cellpadding="0" style="background:#ffffff;border-radius:12px;overflow:hidden;">
                        <!-- Header -->
                        <tr>
                            <td style="background:#2D2926;padding:30px;text-align:center;">
                                <h1 style="margin:0;color:#ffffff;font-size:28px;font-weight:700;">
                                     <img src="https://dardinidesigns.com/assets/dardini_logo_header.png" style="width:280px;height:auto"/>
                                </h1>
                            </td>
                        </tr>
                        <tr>
                            <td>
                            <h2 style="color: #b3a08e;">New User Information Submission</h2>
                            <p>A user has submitted their information. Here are the details:</p>

                            <h3>Personal Information</h3>
                            <table style="width: 100%; border-collapse: collapse;">
                                <tr style="background: #f9f9f9;">
                                    <td style="padding: 10px; border: 1px solid #ddd;"><strong>Name:</strong></td>
                                    <td style="padding: 10px; border: 1px solid #ddd;">' . htmlspecialchars($userData['name'] ?? 'N/A') . '</td>
                                </tr>
                                <tr>
                                    <td style="padding: 10px; border: 1px solid #ddd;"><strong>Email:</strong></td>
                                    <td style="padding: 10px; border: 1px solid #ddd;">' . htmlspecialchars($userData['email'] ?? 'N/A') . '</td>
                                </tr>
                                <tr style="background: #f9f9f9;">
                                    <td style="padding: 10px; border: 1px solid #ddd;"><strong>Phone:</strong></td>
                                    <td style="padding: 10px; border: 1px solid #ddd;">' . htmlspecialchars($userData['phone'] ?? 'N/A') . '</td>
                                </tr>
                            </table>
                            </td>
                        </tr>

                        <tr>
                            <td>
                                <h3 style="margin-top: 20px;">Professional Information</h3>
                                <table style="width: 100%; border-collapse: collapse;">
                                    <tr style="background: #f9f9f9;">
                                        <td style="padding: 10px; border: 1px solid #ddd;"><strong>Role:</strong></td>
                                        <td style="padding: 10px; border: 1px solid #ddd;">' . htmlspecialchars(ucfirst($userData['role'] ?? 'N/A'))  . '</td>
                                    </tr>
                                    
                                </table>

                                <hr style="margin: 20px 0; border: none; border-top: 1px solid #ddd;">
                                <p style="color: #999; font-size: 0.9rem;">
                                    <strong>Submitted at:</strong> ' . date('Y-m-d H:i:s') . '<br>
                                    <strong>User Email:</strong> ' . htmlspecialchars($userData['email'] ?? 'N/A') . '
                                </p>
                            </td>
                        </tr>
                        <!-- Footer -->
                        <tr>
                            <td style="background:#f8f8f8;padding:20px;text-align:center;">
                                <p style="margin:0;font-size:13px;color:#999999;">
                                    © 2026 Dardini Design
                                </p>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
            </table>
            </body>
        </html>';

        // Send email via Docket API
        $payload = [
            'tenant_id' => $this->email_tenant_id,
            'to' => $adminEmail,
            'subject' => 'New User Information Submission - ' . htmlspecialchars($userData['name'] ?? 'New User'),
            'body' => $emailBody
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
        $curl_error = curl_error($ch);
        curl_close($ch);

        if ($http_code < 200 || $http_code >= 300) {
            (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Docket Email API error (HTTP $http_code): " . $response);
            return false;
        }

        return true;
    }

    // ===== IMAGE UPLOAD & MANAGEMENT =====

    /**
     * Validate uploaded file (type, size, authenticity)
     * Returns array with 'valid' boolean and optional 'error' message
     */
    public function validateImageFile($file) {
        // File size limits
        $maxImageSize = 10 * 1024 * 1024; // 10MB for images
        $maxVideoSize = 50 * 1024 * 1024; // 50MB for videos

        // Check if file exists
        if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return ['valid' => false, 'error' => 'Invalid file upload'];
        }

        // Check file size
        if ($file['size'] > $maxVideoSize) {
            return ['valid' => false, 'error' => 'File too large. Maximum size is 50MB'];
        }

        if ($file['size'] == 0) {
            return ['valid' => false, 'error' => 'File is empty'];
        }

        // Allowed file types with MIME types
        $allowedTypes = [
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'webp' => ['image/webp'],
            'mp4' => ['video/mp4'],
            'mov' => ['video/quicktime']
        ];

        // Get file extension
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        // Validate extension
        if (!array_key_exists($ext, $allowedTypes)) {
            return ['valid' => false, 'error' => 'File type not allowed. Allowed: JPG, PNG, WebP, MP4, MOV'];
        }

        // Validate MIME type
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        if (!in_array($mimeType, $allowedTypes[$ext])) {
            (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("MIME type mismatch for $ext: got=$mimeType");
            return ['valid' => false, 'error' => 'Invalid file type. Expected ' . implode(' or ', $allowedTypes[$ext]) . ', got ' . $mimeType];
        }

        return ['valid' => true];
    }

    /**
     * Sanitize filename - remove special characters and spaces
     */
    private function sanitizeFilename($filename) {
        // Get extension
        $ext = pathinfo($filename, PATHINFO_EXTENSION);
        $name = pathinfo($filename, PATHINFO_FILENAME);

        // Remove special characters, keep only alphanumeric, dash, underscore
        $name = preg_replace('/[^a-z0-9\-_]/i', '', $name);
        $name = preg_replace('/[\s]+/', '_', $name);
        $name = trim($name, '-_');

        if (empty($name)) {
            $name = 'file_' . time();
        }

        return $name . '.' . $ext;
    }

    /**
     * Optimize image - resize if needed and save as optimized JPEG/WebP
     * Returns array with 'success' boolean, 'path', 'size', and optional 'error'
     */
    public function optimizeImage($sourcePath, $maxWidth = 1920) {
        $ext = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION));

        // Check if GD library is available
        if (!extension_loaded('gd')) {
            (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("GD library not available, skipping optimization");
            return ['success' => true, 'path' => $sourcePath, 'optimized' => false];
        }

        try {
            // Only optimize images, not videos
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
                return ['success' => true, 'path' => $sourcePath, 'optimized' => false];
            }

            // Load image based on type
            switch ($ext) {
                case 'jpeg':
                case 'jpg':
                    $image = imagecreatefromjpeg($sourcePath);
                    break;
                case 'png':
                    $image = imagecreatefrompng($sourcePath);
                    break;
                case 'webp':
                    if (function_exists('imagecreatefromwebp')) {
                        $image = imagecreatefromwebp($sourcePath);
                    } else {
                        return ['success' => true, 'path' => $sourcePath, 'optimized' => false];
                    }
                    break;
                default:
                    return ['success' => true, 'path' => $sourcePath, 'optimized' => false];
            }

            if (!$image) {
                return ['success' => true, 'path' => $sourcePath, 'optimized' => false];
            }

            $width = imagesx($image);
            $height = imagesy($image);

            // Resize if width exceeds max
            if ($width > $maxWidth) {
                $ratio = $maxWidth / $width;
                $newHeight = (int)($height * $ratio);
                $resized = imagecreatetruecolor($maxWidth, $newHeight);

                // Preserve transparency for PNG
                if ($ext === 'png') {
                    imagealphablending($resized, false);
                    imagesavealpha($resized, true);
                }

                imagecopyresampled($resized, $image, 0, 0, 0, 0, $maxWidth, $newHeight, $width, $height);
                imagedestroy($image);
                $image = $resized;
            }

            // Save as JPEG with quality 85
            imagejpeg($image, $sourcePath, 85);
            imagedestroy($image);

            // Get optimized file size
            $newSize = filesize($sourcePath);

            return [
                'success' => true,
                'path' => $sourcePath,
                'optimized' => true,
                'size' => $newSize
            ];

        } catch (Exception $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Image optimization error: " . $e->getMessage());
            return ['success' => true, 'path' => $sourcePath, 'optimized' => false];
        }
    }

    /**
     * Upload slab image and save to filesystem
     * Creates directory structure: assets/slabs/{slab-slug}/
     * Returns array with 'success', 'path', 'thumb_path', and optional 'error'
     */
    public function uploadSlabImage($file, $slabSlug, $countertopId = null) {
        // Validate file
        $validation = $this->validateImageFile($file);
        if (!$validation['valid']) {
            return ['success' => false, 'error' => $validation['error']];
        }

        try {
            // Create directory path
            $baseDir = __DIR__ . '/../assets/slabs/' . $slabSlug;

            // Create directory if it doesn't exist
            if (!is_dir($baseDir)) {
                if (!mkdir($baseDir, 0755, true)) {
                    throw new Exception("Failed to create directory: $baseDir");
                }
            }

            // Check directory permissions
            if (!is_writable($baseDir)) {
                throw new Exception("Directory is not writable: $baseDir");
            }

            // Sanitize filename
            $originalName = $this->sanitizeFilename($file['name']);
            $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

            // Generate unique filename to avoid collisions
            $baseName = pathinfo($originalName, PATHINFO_FILENAME);
            $finalName = $baseName . '.' . $ext;
            $counter = 1;
            $finalPath = $baseDir . '/' . $finalName;

            while (file_exists($finalPath)) {
                $finalName = $baseName . '-' . $counter . '.' . $ext;
                $finalPath = $baseDir . '/' . $finalName;
                $counter++;
            }

            // Move uploaded file
            if (!move_uploaded_file($file['tmp_name'], $finalPath)) {
                throw new Exception("Failed to move uploaded file");
            }

            // Set file permissions
            chmod($finalPath, 0644);

            // Optimize image (if it's an image file)
            $optimized = false;
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
                $optimizeResult = $this->optimizeImage($finalPath);
                $optimized = $optimizeResult['optimized'] ?? false;
            }

            // Store relative path
            $relativePath = 'assets/slabs/' . $slabSlug . '/' . $finalName;

            // Generate thumbnail path for preview (same file, GD handles it)
            $thumbPath = $relativePath;

            // Save to database if countertop_id is provided
            $imageId = null;
            if ($countertopId) {
                $imageId = $this->addImage($countertopId, $relativePath, '', 0);
            }

            return [
                'success' => true,
                'path' => $relativePath,
                'thumb_path' => $thumbPath,
                'optimized' => $optimized,
                'size' => filesize($finalPath),
                'ext' => $ext,
                'image_id' => $imageId
            ];

        } catch (Exception $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Image upload error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Delete image file from filesystem and database
     */
    public function deleteImageFile($imagePath, $imageId = null) {
        try {
            // Convert relative path to absolute
            $absolutePath = __DIR__ . '/../' . ltrim($imagePath, '/');

            // Verify file is within assets directory (security check)
            $realPath = realpath($absolutePath);
            $baseDir = realpath(__DIR__ . '/../assets');

            if (!$realPath || !$baseDir || strpos($realPath, $baseDir) !== 0) {
                throw new InvalidArgumentException("Invalid image path");
            }

            // Delete file if it exists
            if (file_exists($realPath)) {
                if (!unlink($realPath)) {
                    throw new Exception("Failed to delete file");
                }
            }

            // Delete database record if imageId provided
            if ($imageId) {
                $stmt = $this->db->prepare("DELETE FROM countertop_images WHERE id = ?");
                $stmt->execute([$imageId]);
            }

            return ['success' => true];

        } catch (Exception $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Image delete error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Set image as main image for countertop
     */
    public function setMainImage($countertopId, $imagePath) {
        try {
            $stmt = $this->db->prepare("
                UPDATE countertops
                SET main_image = ?, updated_at = CURRENT_TIMESTAMP
                WHERE id = ?
            ");
            $stmt->execute([$imagePath, $countertopId]);
            return ['success' => true];
        } catch (PDOException $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Set main image error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Reorder images for a countertop
     * Expects array of: [{'id' => imageId, 'order' => orderNumber}, ...]
     */
    public function reorderImages($imageOrderArray) {
        try {
            $this->db->beginTransaction();

            foreach ($imageOrderArray as $item) {
                $stmt = $this->db->prepare("
                    UPDATE countertop_images
                    SET display_order = ?
                    WHERE id = ?
                ");
                $stmt->execute([$item['order'], $item['id']]);
            }

            $this->db->commit();
            return ['success' => true];

        } catch (Exception $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            $this->db->rollBack();
            (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Reorder images error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    // ===== SLAB CATEGORY MANAGEMENT =====

    /**
     * Get all slab categories
     */
    public function getAllCategories($orderBy = 'display_order ASC') {
        $stmt = $this->db->prepare("SELECT * FROM slab_categories WHERE is_active = 1 ORDER BY {$orderBy}");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get all categories including inactive
     */
    public function getAllCategoriesWithInactive() {
        $stmt = $this->db->prepare("SELECT * FROM slab_categories ORDER BY display_order ASC");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get category by ID
     */
    public function getCategoryById($id) {
        $stmt = $this->db->prepare("SELECT * FROM slab_categories WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Get category by name
     */
    public function getCategoryByName($name) {
        $stmt = $this->db->prepare("SELECT * FROM slab_categories WHERE name = ?");
        $stmt->execute([$name]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Get category by slug
     */
    public function getCategoryBySlug($slug) {
        $stmt = $this->db->prepare("SELECT * FROM slab_categories WHERE slug = ?");
        $stmt->execute([$slug]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Add new category
     */
    public function addCategory($name, $description = '') {
        try {
            // Check if category already exists
            if ($this->getCategoryByName($name)) {
                throw new InvalidArgumentException('Category already exists');
            }

            // Generate slug from name
            $slug = $this->generateSlug($name);

            // Check if slug already exists
            if ($this->getCategoryBySlug($slug)) {
                throw new InvalidArgumentException('A category with this name already exists');
            }

            // Get max display order
            $stmt = $this->db->prepare("SELECT MAX(display_order) as max_order FROM slab_categories");
            $stmt->execute();
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $nextOrder = ($result['max_order'] ?? 0) + 1;

            // Insert category
            $stmt = $this->db->prepare("
                INSERT INTO slab_categories (name, slug, description, display_order, is_active)
                VALUES (?, ?, ?, ?, 1)
            ");
            $stmt->execute([$name, $slug, $description, $nextOrder]);

            return [
                'success' => true,
                'id' => $this->db->lastInsertId(),
                'message' => 'Category added successfully'
            ];

        } catch (Exception $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Add category error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Update category
     */
    public function updateCategory($id, $data) {
        try {
            $updates = [];
            $params = [];

            $allowedFields = ['name', 'description', 'display_order', 'is_active'];

            // Check if name is being changed and if it already exists
            if (isset($data['name']) && $data['name'] !== '') {
                $existing = $this->getCategoryByName($data['name']);
                if ($existing && $existing['id'] != $id) {
                    throw new InvalidArgumentException('Category name already exists');
                }
            }

            foreach ($allowedFields as $field) {
                if (isset($data[$field])) {
                    $updates[] = "$field = ?";
                    $params[] = $data[$field];
                }
            }

            if (empty($updates)) return ['success' => true, 'message' => 'No changes'];

            $updates[] = 'updated_at = CURRENT_TIMESTAMP';
            $params[] = $id;

            $stmt = $this->db->prepare("UPDATE slab_categories SET " . implode(', ', $updates) . " WHERE id = ?");
            $stmt->execute($params);

            return ['success' => true, 'message' => 'Category updated successfully'];

        } catch (Exception $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Update category error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Delete category (soft delete - mark as inactive)
     */
    public function deleteCategory($id) {
        try {
            // Check if category is used by any countertops
            $stmt = $this->db->prepare("SELECT COUNT(*) as count FROM countertops WHERE category = (SELECT name FROM slab_categories WHERE id = ?)");
            $stmt->execute([$id]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($result['count'] > 0) {
                throw new Exception("Cannot delete category: {$result['count']} products use this category");
            }

            // Soft delete
            $stmt = $this->db->prepare("UPDATE slab_categories SET is_active = 0 WHERE id = ?");
            $stmt->execute([$id]);

            return ['success' => true, 'message' => 'Category deleted successfully'];

        } catch (Exception $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Delete category error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Restore deleted category
     */
    public function restoreCategory($id) {
        try {
            $stmt = $this->db->prepare("UPDATE slab_categories SET is_active = 1 WHERE id = ?");
            $stmt->execute([$id]);
            return ['success' => true, 'message' => 'Category restored successfully'];
        } catch (Exception $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Restore category error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Reorder categories
     */
    public function reorderCategories($categoryOrderArray) {
        try {
            $this->db->beginTransaction();

            foreach ($categoryOrderArray as $item) {
                $stmt = $this->db->prepare("
                    UPDATE slab_categories
                    SET display_order = ?
                    WHERE id = ?
                ");
                $stmt->execute([$item['order'], $item['id']]);
            }

            $this->db->commit();
            return ['success' => true];

        } catch (Exception $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            $this->db->rollBack();
            (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Reorder categories error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Get category names for dropdown (generate slug from name)
     */
    public function getCategoryNames() {
        $categories = $this->getAllCategories();
        return array_column($categories, 'name');
    }
}
?>
