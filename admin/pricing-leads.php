<?php

require_once 'auth.php';

// Check if user is logged in
requireLogin();

// Handle logout
handleLogout();

require_once 'wc_admin_config.php';
require_once 'wc_admin_api.php';
require_once 'wc_admin_helpers.php';
/*
|--------------------------------------------------------------------------
| WordPress Pricing Leads REST API
|--------------------------------------------------------------------------
*/

$pricingLeadsApiUrl =
    rtrim(WC_STORE_URL, '/') . '/wp-json/dardini/v1/pricing-leads';


function fetchPricingLeads($apiUrl)
{
    $ch = curl_init($apiUrl);

    curl_setopt_array($ch, [

        CURLOPT_RETURNTRANSFER => true,

        CURLOPT_TIMEOUT => 15,

        CURLOPT_FOLLOWLOCATION => true,

        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
        ],

    ]);

    $response = curl_exec($ch);

    if ($response === false) {

        $error = curl_error($ch);

        curl_close($ch);

        throw new Exception(
            'Pricing Leads API request failed: ' . $error
        );
    }

    $httpCode = curl_getinfo(
        $ch,
        CURLINFO_HTTP_CODE
    );

    curl_close($ch);

    if ($httpCode < 200 || $httpCode >= 300) {

        throw new Exception(
            'Pricing Leads API returned HTTP ' . $httpCode
        );
    }

    $data = json_decode($response, true);

    if (
        !is_array($data) ||
        empty($data['success']) ||
        !isset($data['leads'])
    ) {

        throw new Exception(
            'Invalid Pricing Leads API response.'
        );
    }

    return $data;
}


/*
|--------------------------------------------------------------------------
| Get Leads + Stats
|--------------------------------------------------------------------------
*/

try {

    $pricingLeadsData =
        fetchPricingLeads(
            $pricingLeadsApiUrl
        );

    $leads =
        $pricingLeadsData['leads'];

    $pricingStats =
        $pricingLeadsData['stats'];
?>
<script>
window.pricingLeads = <?php
echo json_encode(
    $leads,
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT
);
?>;
</script>

<?php

    $apiError = '';

} catch (Exception $e) {
    if (function_exists('admin_report_exception')) admin_report_exception($e);

    $leads = [];

    $pricingStats = [
        'total_leads' => 0,
        'email_verified' => 0,
        'phone_verified' => 0,
        'homeowners' => 0,
        'trade_professionals' => 0,
        'pending_trade' => 0,
    ];

    $apiError = $e->getMessage();
}

$sql = "
    SELECT
        id,
        name,
        email,
        phone,
        subject,
        message,
        status,
        ip_address,
        created_at
    FROM dd_contact_entries
    ORDER BY id DESC
";

$result = $conn->query($sql);

if (!$result) {
    die('Database query failed: ' . $conn->error);
}




?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php if (function_exists('admin_error_reporter_script')) admin_error_reporter_script(); ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leads Dashboard - Dardini Designs Admin</title>
    <link rel="stylesheet" href="/admin/css/filters.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Athena Light', Arial, sans-serif;
            background: #f2f0eb;
            color: #333;
        }

        .admin-container {
            max-width: 100%;
            margin: 0 auto;
            padding: 30px 20px;
        }

        .admin-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        .admin-header h1 {
            font-size: 2rem;
            color: #b3a08e;
        }

        .admin-header a {
            display: inline-block;
            padding: 10px 20px;
            background: #b3a08e;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            transition: all 0.3s ease;
        }

        .admin-header a:hover {
            background: #a58877;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            text-align: center;
        }

        .stat-card.pending {
            border-left: 4px solid #ff9800;
        }

        .stat-label {
            color: #666;
            font-size: 0.9rem;
            margin-bottom: 10px;
        }

        .stat-value {
            font-size: 2rem;
            color: #b3a08e;
            font-weight: 600;
        }

        .stat-card[data-stat] {
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .stat-card[data-stat]:hover {
            transform: translateY(-2px);
        }

        .stat-card[data-stat].active {
            box-shadow: 0 0 0 2px #b5a18e;
            transform: translateY(-2px);
        }
        .action-buttons {
            display: flex;
            gap: 8px;
            margin-top: 10px;
        }

        .btn-edit {
            padding: 6px 12px;
            background: #0c5a7a;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            transition: all 0.3s ease;
        }

        .btn-edit:hover {
            background: #094761;
            transform: translateY(-1px);
            box-shadow: 0 2px 4px rgba(0,0,0,0.2);
        }

        .btn-approve {
            padding: 6px 12px;
            background: #4caf50;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            transition: all 0.3s ease;
        }

        .btn-approve:hover {
            background: #45a049;
        }

        .btn-reject {
            padding: 6px 12px;
            background: #f44336;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            transition: all 0.3s ease;
        }

        .btn-reject:hover {
            background: #da190b;
        }

        .btn-delete,.view-contact-btn {
            padding: 6px 12px;
            background: #9e9e9e;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            transition: all 0.3s ease;
        }

        .btn-delete:hover {
            background: #757575;
        }

        .verification-badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .verification-badge.pending {
            background: #fff3cd;
            color: #856404;
        }

        .verification-badge.approved {
            background: #d4edda;
            color: #155724;
        }

        .verification-badge.rejected {
            background: #f8d7da;
            color: #721c24;
        }

        .modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }

        .modal-overlay.active {
            display: flex;
        }

        .modal-content {
            background: white;
            padding: 30px;
            border-radius: 8px;
            max-width: 500px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.2);
        }

        .modal-content h3 {
            margin-bottom: 20px;
            color: #333;
        }

        .modal-content p {
            margin-bottom: 15px;
            color: #666;
        }

        .modal-buttons {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            margin-top: 20px;
        }

        .btn-cancel {
            padding: 10px 20px;
            background: #e0e0e0;
            color: #333;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-weight: 600;
        }

        .btn-confirm {
            padding: 10px 20px;
            background: #4caf50;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-weight: 600;
        }

        .btn-reject-modal {
            padding: 10px 20px;
            background: #f44336;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-weight: 600;
        }

        .filters-container.collapsed .filters-row,
        .filters-container.collapsed .filter-results {
            display: none;
        }

        .filters-container .toggle-icon {
            display: inline-block;
            transition: transform 0.2s ease;
        }

        .filters-container.collapsed .toggle-icon {
            transform: rotate(-90deg);
        }

        table {
            width: 100%;
            background: white;
            border-collapse: collapse;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        table thead {
            background: #b3a08e;
            color: white;
        }

        table th {
            padding: 5px;
            font-size:14px;
            text-align: left;
            font-weight: 600;
        }

        table td {
            padding: 5px;
            border-bottom: 1px solid #eee;
            font-size:14px;
        }

        table tbody tr:hover {
            background: #f9f9f9;
        }

        .badge {
            display: inline-block;
            padding: 5px 8px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 500;
        }

        .badge.verified {
            background: #d4edda;
            color: #155724;
        }

        .badge.unverified {
            background: #fff3cd;
            color: #856404;
        }

        .role-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 0.85rem;
            font-weight: 500;
            text-transform: capitalize;
        }

        .role-homeowner {
            background: #e3f2fd;
            color: #1976d2;
        }

        .role-designer {
            background: #f3e5f5;
            color: #7b1fa2;
        }

        .role-builder {
            background: #fff3e0;
            color: #e65100;
        }

        .role-fabricator {
            background: #e8f5e9;
            color: #2e7d32;
        }

        .empty-state {
            text-align: center;
            padding: 40px;
            background: white;
            border-radius: 8px;
        }

        .empty-state p {
            color: #666;
            margin-bottom: 20px;
        }

        .verification-status {
            display: flex;
            gap: 10px;
            font-size: 0.9rem;
        }

        .customer-type-badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 5px;
            font-size: 0.85rem;
            font-weight: 500;
            text-transform: capitalize;
        }

        .customer-type-homeowner {
            background: #c8e6c9;
            color: #2e7d32;
        }

        .customer-type-trade {
            background: #bbdefb;
            color: #1565c0;
        }

        .profession-badge {
            background: #ffe0b2;
            color: #e65100;
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 11px;
            text-transform: capitalize;
        }

        .table-responsive {
            overflow-x: auto;
        }

        table th.responsive-hidden,
        table td.responsive-hidden {
            display: none;
        }
        .crp-approve-user {
            background: #edb028 !important;
            border-color: #edb028 !important;
            margin: 0;
            padding: 4px 16px;
            border:none;
            text-transform: uppercase;
            cursor: pointer;
            font-size: 11px;
            font-weight: 500 !important;
            border-radius: 2px;
        }
        .crp-resend-token {
            background: #4caf50 !important;
            color: #fff !important;
            border-color: #4caf50 !important;
        }
        .crp-convert-homeowner {
            padding: 5px 5px;
            color: #fff;
            background: #c1154c;
            border-radius: 2px;
            /*width: 139px;*/
            display: inline-block;
        }
        .crp-edit-user,.crp-delete-user,.crp-convert-homeowner,.crp-resend-token{
            display: inline-block;
            text-decoration: none;
            font-size: 11px;
            font-weight: 500;
            line-height: 2;
            min-height: 20px;
            margin: 0;
            padding: 0 10px;
            cursor: pointer;
            border-width: 1px;
            border-style: solid;
            -webkit-appearance: none;
            border-radius: 2px;
            white-space: nowrap;
            box-sizing: border-box;
        }
        .crp-edit-user{
            background:#3858e9;
            color:#ffffff;
            border:none;
        }
        .crp-delete-user{
            background:#bb1111;
            color:#fff;
            border:none;
        }
        .verification-badge {
            background: #d4edda;
            color: #155724;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
        }

        /* =========================================================
           VERIFY MODAL
        ========================================================= */

        .custom-verify-modal {
            position: fixed;
            inset: 0;

            z-index: 999999;
        }

        .custom-verify-modal-overlay {
            position: absolute;

            inset: 0;

            background: rgba(0, 0, 0, 0.65);
        }


        /* =========================================================
           CONFIRMATION BOX
        ========================================================= */

        .custom-verify-modal-box {

            position: relative;

            z-index: 2;

            width: 600px;
            max-width: calc(100% - 40px);

            margin: 10vh auto 0;

            background: #ffffff;

            border-radius: 8px;

            padding: 30px;

            box-shadow:
                0 15px 45px rgba(0, 0, 0, 0.25);
        }


        .custom-verify-modal-box h2 {

            margin: 0 0 15px;

            font-size: 20px;

            color: #222;
        }


        .custom-verify-modal-box p {

            margin: 0 0 25px;

            font-size: 14px;

            color: #555;
        }


        /* =========================================================
           BUTTONS
        ========================================================= */

        .custom-verify-modal-actions {

            display: flex;

            gap: 5px;

            align-items: center;
        }


        .custom-verify-primary-btn ,.contact-leads-btn{

            background: #3f5bea;

            color: #fff;

            border: 1px solid #3f5bea;

            padding: 11px 18px;

            border-radius: 2px;

            font-size: 14px;

            font-weight: 600;

            cursor: pointer;
        }

        .contact-leads-btn{
            display:table;
            text-decoration: none;
            margin-bottom:20px;
        }
        .custom-verify-primary-btn:hover {

            background: #304bd1;
        }


        .custom-verify-cancel-btn {

            background: #fff;

            color: #3f5bea;

            border: 1px solid #3f5bea;

            padding: 11px 20px;

            border-radius: 2px;

            font-size: 14px;

            cursor: pointer;
        }


        /* =========================================================
           SUCCESS BOX
        ========================================================= */

        .custom-verify-success-box {

            position: relative;

            z-index: 2;

            width: 660px;

            max-width: calc(100% - 40px);

            margin: 4vh auto 0;

            background: #fff;

            border-radius: 12px;

            padding: 30px;

            box-shadow:
                0 20px 60px rgba(0,0,0,.3);
        }


        .custom-verify-success-box h2 {

            margin: 0 0 18px;

            font-size: 20px;

            color: #222;
        }


        .custom-verify-email-message {

            color: #555;

            font-size: 14px;

            margin-bottom: 20px;
        }


        .custom-verify-x {

            position: absolute;

            top: 10px;

            right: 15px;

            border: 0;

            background: transparent;

            font-size: 28px;

            color: #777;

            cursor: pointer;
        }


        /* =========================================================
           TOKEN
        ========================================================= */

        .custom-token-display,
        .custom-link-display {

            background: #f5f5f5;

            border-radius: 6px;

            padding: 14px;

            margin-top: 14px;

            font-size: 14px;
        }


        .custom-token-value {

            margin-top: 8px;

            word-break: break-all;

            font-family: monospace;

            color: #444;
        }


        .custom-link-value {

            margin-top: 8px;

            word-break: break-all;

            color: #2867c7;

            font-size: 13px;
        }


        /* =========================================================
           SUCCESS CLOSE
        ========================================================= */

        .custom-success-close-btn {

            margin-top: 20px;

            background: #3f5bea;

            color: #fff;

            border: 0;

            padding: 10px 18px;

            border-radius: 2px;

            cursor: pointer;

            font-weight: 600;
        }

        .lead-tabs {
            display: flex;
            gap: 5px;
            margin-bottom: 25px;
            border-bottom: 1px solid #ddd;
        }

        .lead-tab {
            border: none;
            background: #e9e5df;
            color: #555;
            padding: 12px 25px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            border-radius: 4px 4px 0 0;
        }

        .lead-tab:hover {
            background: #ddd6ce;
        }

        .lead-tab.active {
            background: #b3a08e;
            color: #fff;
        }

        .lead-tab-content {
            display: none;
        }

        .lead-tab-content.active {
            display: block;
        }

        .contact-status {
            display: inline-block;
            padding: 4px 9px;
            border-radius: 4px;
            background: #fff3cd;
            color: #856404;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
        }

        .contact-view-btn {
            background: #3f5bea;
            color: #fff;
            border: none;
            padding: 6px 12px;
            border-radius: 2px;
            cursor: pointer;
            font-size: 11px;
            font-weight: 600;
        }

        .contact-view-btn:hover {
            background: #304bd1;
        }


        .contact-modal {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 99999;
        }

        .contact-modal.active {
            display: block;
        }

        .contact-modal-overlay {
            position: absolute;
            inset: 0;
            background: rgba(0, 0, 0, 0.55);
        }

        .contact-modal-content {
            position: relative;
            width: 600px;
            max-width: calc(100% - 40px);
            max-height: calc(100vh - 80px);
            margin: 40px auto;
            background: #ffffff;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2);
        }

        .contact-modal-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 20px 25px;
            border-bottom: 1px solid #eeeeee;
        }

        .contact-modal-header h2 {
            margin: 0;
            font-size: 22px;
        }

        .contact-modal-close {
            border: 0;
            background: none;
            font-size: 30px;
            cursor: pointer;
            line-height: 1;
        }

        .contact-modal-body {
            padding: 25px;
            overflow-y: auto;
            max-height: calc(100vh - 180px);
        }

        .contact-detail {
            margin-bottom: 20px;
        }

        .contact-detail label {
            display: block;
            margin-bottom: 6px;
            font-size: 12px;
            font-weight: 600;
            color: #777777;
            text-transform: uppercase;
        }

        .contact-detail > div {
            font-size: 15px;
            color: #222222;
        }

        .contact-message {
            padding: 15px;
            background: #f7f7f7;
            border-radius: 6px;
            line-height: 1.6;
            white-space: pre-wrap;
            word-break: break-word;
        }
        .contact-filters {
            display: flex;
            gap: 10px;
            align-items: center;
            margin-bottom: 15px;
        }

        .contact-search {
            flex: 1;
        }

        .contact-search input {
            width: 100%;
            box-sizing: border-box;
            padding: 11px 14px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
        }

        .contact-status-filter select {
            min-width: 150px;
            padding: 11px 14px;
            border: 1px solid #ddd;
            border-radius: 4px;
            background: #fff;
            font-size: 14px;
        }

        .contact-clear-btn {
            padding: 11px 18px;
            border: none;
            border-radius: 4px;
            background: #b3a08e;
            color: #fff;
            cursor: pointer;
        }

        .contact-clear-btn:hover {
            opacity: 0.9;
        }

        .contact-results-info {
            margin-bottom: 12px;
            color: #777;
            font-size: 13px;
        }

        .contact-status {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
        }

        .contact-status.new {
            background: #fff3cd;
            color: #856404;
        }

        .contact-status.read {
            background: #dbeafe;
            color: #1e40af;
        }

        @media (max-width: 1200px) {
            table {
                font-size: 0.9rem;
            }

            table th, table td {
                padding: 10px;
            }
        }
    </style>
</head>
<body>
<div class="admin-container">
        <div class="admin-header">
            <h1>Leads Dashboard</h1>
            <a href="products.php">← Back to Dashboard</a>
        </div>

        <div class="lead-tabs">

            <button
                type="button"
                class="lead-tab active"
                data-tab="pricing-leads"
            >
                Leads
            </button>

            <button
                type="button"
                class="lead-tab"
                data-tab="contact-entries"
            >
                Contact Entries
            </button>

            <button
                type="button"
                class="lead-tab"
                data-tab="newsletter-subscribers"
            >
                Newsletter Subscribers
            </button>

        </div>


        <div id="pricing-leads-tab" class="lead-tab-content active">
            <!-- edited by sonia -->new code added<!-- edited by sonia -->
        <?php

        // Calculate stats

        $total_Leads =
            $pricingStats['total_leads'];

        $emailVerified =
            $pricingStats['email_verified'];

        $phoneVerified =
            $pricingStats['phone_verified'];

        $homeowners =
            $pricingStats['homeowners'];

        $tradeProfessionals =
            $pricingStats['trade_professionals'];

        $pendingTrade =
            $pricingStats['pending_trade'];


        /*
        |--------------------------------------------------------------------------
        | Pending Trade Professionals
        |--------------------------------------------------------------------------
        |
        | customer_type = trade
        | AND
        | user_role = designer / fabricator / builder
        |
        */

        $pendingTradeUsers =
            count(
                array_filter(
                    $leads,
                    function ($lead) {

                        $customerType =
                            strtolower(
                                trim(
                                    $lead['customer_type'] ?? ''
                                )
                            );

                        $userRole =
                            strtolower(
                                trim(
                                    $lead['user_role'] ?? ''
                                )
                            );

                        $verificationStatus =
                            $lead['verification_status']
                            ?? null;

                        return (
                            $customerType === 'trade' &&
                            in_array(
                                $userRole,
                                [
                                    'designer',
                                    'fabricator',
                                    'builder'
                                ],
                                true
                            ) &&
                            (
                                $verificationStatus === 'pending' ||
                                $verificationStatus === null
                            )
                        );

                    }
                )
            );

        ?>

        <div class="stats">
            <div class="stat-card" data-stat="total-leads">
                <div class="stat-label">Total Leads</div>
                <div class="stat-value"><?php echo $total_Leads; ?></div>
            </div>
            <div class="stat-card" data-stat="email-verified">
                <div class="stat-label">Email Verified</div>
                <div class="stat-value">
                    <?php echo $emailVerified; ?>
                </div>
            </div>
            <div class="stat-card" data-stat="phone-verified">
                <div class="stat-label">Phone Verified</div>
                <div class="stat-value">
                    <?php echo $phoneVerified; ?>
                </div>
            </div>
            <div class="stat-card" data-stat="homeowners">
                <div class="stat-label">Homeowners</div>
                <div class="stat-value">
                    <?php echo $homeowners; ?>
                </div>
            </div>
            <div class="stat-card" data-stat="trade-professionals">
                <div class="stat-label">Trade Professionals</div>
                <div class="stat-value">
                    <?php echo $tradeProfessionals; ?>
                </div>
            </div>
            <div class="stat-card <?php echo $pendingTradeUsers > 0 ? 'pending' : ''; ?>" data-stat="pending-trade-approval">
                <div class="stat-label">Pending Trade Approval</div>
                <div class="stat-value">
                    <?php echo $pendingTradeUsers; ?>
                </div>
            </div>
        </div>

        <!-- Filter Bar -->
        <?php if (!empty($leads)): ?>
        <div class="filters-container" id="filtersContainer">
            <div class="filters-header" onclick="toggleFilters(event)">
                <h3>Filters</h3>
                <div class="toggle-filters">
                    <button type="button" class="btn-clear-filters">
                        Clear All
                    </button>
                    <span class="toggle-icon">▼</span>
                </div>
            </div>
            <div class="filters-row">
                <div class="filter-group filter-search">
                    <label for="searchLeads">Search</label>
                    <input type="text" id="searchLeads" placeholder="Search name, email, phone, company...">
                </div>
                <div class="filter-group">
                    <label for="filterCustomerType">Customer Type</label>
                    <select id="filterCustomerType">
                        <option value="">All</option>
                        <option value="homeowner">Homeowner</option>
                        <option value="trade">Trade Professional</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Verification</label>
                    <div class="checkbox-group">
                        <label><input type="checkbox" id="filterEmailVerified"> Email Verified</label>
                        <label><input type="checkbox" id="filterPhoneVerified"> Phone Verified</label>
                    </div>
                </div>
                <div class="filter-group">
                    <label for="filterTradeStatus">Trade Status</label>
                    <select id="filterTradeStatus">
                        <option value="">All</option>
                        <option value="pending">Pending Review</option>
                        <option value="approved">Approved</option>
                        <option value="rejected">Rejected</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label for="dateFrom">Date From</label>
                    <input type="date" id="dateFrom">
                </div>
                <div class="filter-group">
                    <label for="dateTo">Date To</label>
                    <input type="date" id="dateTo">
                </div>
            </div>
            <div class="filter-results">
                <span id="recordCount">Showing all leads</span>
            </div>
        </div>
        <?php endif; ?>
        <!-- <div>
            <a href="website-contact-entries.php" class="contact-leads-btn">Website Leads</a>
        </div> -->

        <?php if (empty($leads)): ?>
            <div class="empty-state">
                <p>No leads yet. Leads will appear here when users request pricing quotes.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th class="sortable" data-sort-column="name">Name <span class="sort-indicator"></span></th>
                            <th class="sortable" data-sort-column="email">Email <span class="sort-indicator"></span></th>
                            <th class="sortable" data-sort-column="phone">Phone <span class="sort-indicator"></span></th>
                            <th class="sortable" data-sort-column="customer_type">Type <span class="sort-indicator"></span></th>
                            <th>Profession/Zipcode</th>
                            
                            <th>Company</th>
                            <th>Verification Method</th>
                            <th class="sortable" data-sort-column="verification_status">Verification Status <span class="sort-indicator"></span></th>
                            <th>Actions</th>
                            <th>Followed Up</th>
                            <th class="sortable" data-sort-column="created_at">Date <span class="sort-indicator"></span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($leads as $lead): ?>
                            <tr data-lead-id="<?php echo (int) $lead['id']; ?>">
                                <td><strong><?php echo htmlspecialchars($lead['name']); ?></strong></td>
                                <td><?php echo htmlspecialchars($lead['email'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($lead['phone'] ?? 'N/A'); ?></td>
                                <td>
                                    <?php if($lead['customer_type'] === 'homeowner'): ?>
                                <span class="homeowner-span" style="background:#d4edda;color:#155724;padding: 4px 8px; border-radius: 4px; font-size: 11px; font-weight: 600; text-transform: uppercase;">Homeowner</span>
                                <?php else: ?>
                                    <span class="trade-span" style="background:#b3d9ff;color:#003f87;padding: 4px 8px; border-radius: 4px; font-size: 11px; font-weight: 600; text-transform: uppercase;">Trade</span>
                                <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($lead['customer_type'] === 'trade' && $lead['profession']): ?>
                                        <span class="profession-badge"><?php echo htmlspecialchars($lead['profession']); ?></span>
                                        <?php if ($lead['city'] || $lead['state']): ?>
                                            <br><small><?php echo htmlspecialchars($lead['city'] ?? ''); ?>
                                            <?php echo ($lead['city'] && $lead['state']) ? ', ' : ''; ?>
                                            <?php echo htmlspecialchars($lead['state'] ?? ''); ?></small>
                                        <?php endif; ?>
                                    <?php elseif ($lead['customer_type'] === 'homeowner' && $lead['zip_code']): ?>
                                        <small>ZIP: <?php echo htmlspecialchars($lead['zip_code']); ?></small>
                                    <?php else: ?>
                                        <span style="color: #999;">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($lead['customer_type'] === 'trade' && $lead['company_name']): ?>
                                        <strong><?php echo htmlspecialchars($lead['company_name']); ?></strong>
                                    <?php elseif ($lead['customer_type'] === 'homeowner' && $lead['project_type']): ?>
                                        <span style="font-size: 0.85rem;">—</span>
                                    <?php else: ?>
                                        <span style="color: #999;">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="verification-status">
                                       <!--  <?php //if ($lead['verification_method']): ?>
                                            <span class="badge verified">✓ <?php //echo ucfirst($lead['verification_method']); ?></span>
                                        <?php //endif; ?> -->
                                        <?php if ($lead['email_verified']): ?>
                                            <span class="badge verified">✓ Email</span>
                                        <?php endif; ?>
                                        <?php if ($lead['phone_verified']): ?>
                                            <span class="badge verified">✓ Phone</span>
                                        <?php endif; ?>
                                        <?php if (!$lead['email_verified'] && !$lead['phone_verified']): ?>
                                            <span class="badge unverified">Pending</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>

                                    <?php if($lead['approval_status'] !== 'approved'): ?>
                                        <button class="button button-primary crp-approve-user" data-user-id="<?php echo (int) $lead['id']; ?>">
                                            Verify
                                        </button>
                                    <?php else: ?>
                                        <span class="verification-badge">Approved</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <button class="button button-primary crp-edit-user" data-user='<?php echo json_encode($lead); ?>'>
                                        Edit
                                    </button>
                                    <?php if($lead['customer_type'] === 'trade' && $lead['approval_status'] === 'approved') : ?>
                                    <button class="button crp-resend-token" data-user-id="<?php echo (int) $lead['id']; ?>"
                                    >
                                        Resend Token
                                    </button>
                                    <?php endif; ?>
                                    <?php if($lead['customer_type'] === 'trade') : ?>
                                        <a href="#"
                                           class="crp-convert-homeowner"
                                           data-user-id="<?php echo (int) $lead['id']; ?>">
                                           Convert to Homeowner
                                        </a>
                                    <?php endif; ?>
                                    <button class="button button-secondary crp-delete-user" data-user-id="<?php echo (int) $lead['id']; ?>">
                                        Delete
                                    </button>
                                </td>
                                <td>
                                    <?php
                                    $followup_status = $lead['follow_up_status'] ?? 'New';
                                    ?>

                                    <select
                                        class="crp-followup-status"
                                        data-user-id="<?php echo (int) $lead['id']; ?>"
                                        data-previous-value="<?php echo htmlspecialchars($followup_status, ENT_QUOTES, 'UTF-8'); ?>"
                                    >
                                        <option value="New"
                                            <?php echo ($followup_status === 'New') ? 'selected' : ''; ?>>
                                            New
                                        </option>

                                        <option value="Contacted"
                                            <?php echo ($followup_status === 'Contacted') ? 'selected' : ''; ?>>
                                            Contacted
                                        </option>
                                    </select>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($lead['created_at'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <div id="contact-entries-tab" class="lead-tab-content">
                <div class="table-responsive">
                    <div class="contact-filters">

                    <div class="contact-search">
                        <input
                            type="text"
                            id="contactSearch"
                            placeholder="Search name, email, phone, subject..."
                            autocomplete="off"
                        >
                    </div>


                    <div class="contact-status-filter">

                        <select id="contactStatus">

                            <option value="">All Status</option>

                            <option value="new">New</option>

                            <option value="read">Read</option>

                        </select>

                    </div>


                    <button
                        type="button"
                        id="clearContactFilters"
                        class="contact-clear-btn"
                    >
                        Clear
                    </button>

                </div>


                <div class="contact-results-info">

                    Showing
                    <span id="contactResultCount">0</span>
                    entries

                </div>
                <table id="contactEntriesTable">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Subject</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody id="contactEntriesBody">
                    <?php if ($result->num_rows > 0): ?>

                            <?php while ($row = $result->fetch_assoc()): ?>

                                <tr>

                                    <td>
                                        <?php echo (int) $row['id']; ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($row['name']); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($row['email']); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($row['phone']); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($row['subject']); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($row['status']); ?>
                                    </td>

                                    <td>
                                        <?php
                                        echo htmlspecialchars(
                                            date(
                                                'Y-m-d H:i:s',
                                                strtotime($row['created_at'])
                                            )
                                        );
                                        ?>
                                    </td>
                                    <td>
                                        <button
                                            type="button"
                                            class="view-contact-btn"
                                            data-id="<?php echo (int) $row['id']; ?>"
                                            data-name="<?php echo htmlspecialchars($row['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                            data-email="<?php echo htmlspecialchars($row['email'], ENT_QUOTES, 'UTF-8'); ?>"
                                            data-phone="<?php echo htmlspecialchars($row['phone'], ENT_QUOTES, 'UTF-8'); ?>"
                                            data-subject="<?php echo htmlspecialchars($row['subject'], ENT_QUOTES, 'UTF-8'); ?>"
                                            data-message="<?php echo htmlspecialchars($row['message'], ENT_QUOTES, 'UTF-8'); ?>"
                                            data-status="<?php echo htmlspecialchars($row['status'], ENT_QUOTES, 'UTF-8'); ?>"
                                            data-date="<?php echo htmlspecialchars($row['created_at'], ENT_QUOTES, 'UTF-8'); ?>"
                                        > View
                                        </button>
                                    </td>

                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="7">
                                    No contact entries found.
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>
                <div id="contactModal" class="contact-modal">

                    <div class="contact-modal-overlay"></div>

                    <div class="contact-modal-content">

                        <div class="contact-modal-header">
                            <h2>Contact Enquiry</h2>

                            <button
                                type="button"
                                id="closeContactModal"
                                class="contact-modal-close"
                            >
                                &times;
                            </button>
                        </div>


                        <div class="contact-modal-body">

                            <div class="contact-detail">
                                <label>Name</label>
                                <div id="contactName"></div>
                            </div>

                            <div class="contact-detail">
                                <label>Email</label>
                                <div id="contactEmail"></div>
                            </div>

                            <div class="contact-detail">
                                <label>Phone</label>
                                <div id="contactPhone"></div>
                            </div>

                            <div class="contact-detail">
                                <label>Subject</label>
                                <div id="contactSubject"></div>
                            </div>

                            <div class="contact-detail">
                                <label>Message</label>
                                <div id="contactMessage" class="contact-message"></div>
                            </div>

                            <div class="contact-detail">
                                <label>Status</label>
                                <div id="contactDetailStatus"></div>
                            </div>

                            <div class="contact-detail">
                                <label>Submitted</label>
                                <div id="contactDate"></div>
                            </div>

                        </div>

                    </div>

                </div>
            </div>
    </div>

    <div id="newsletter-subscribers-tab" class="lead-tab-content">
        <div class="table-responsive">

            <div class="contact-filters">

                <div class="contact-search">
                    <input
                        type="text"
                        id="newsletterSearch"
                        placeholder="Search first name, last name, email..."
                        autocomplete="off"
                    >
                </div>

                <button
                    type="button"
                    id="clearNewsletterFilters"
                    class="contact-clear-btn"
                >
                    Clear
                </button>

            </div>

            <div class="contact-results-info">
                Showing
                <span id="newsletterResultCount">0</span>
                subscribers
            </div>

            <table id="newsletterSubscribersTable">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>First Name</th>
                        <th>Last Name</th>
                        <th>Email</th>
                        <th>Status</th>
                        <th>Subscribed Date</th>
                    </tr>
                </thead>

                <tbody id="newsletterSubscribersBody">
                    <tr>
                        <td colspan="6" style="text-align:center;padding:25px;">
                            Loading...
                        </td>
                    </tr>
                </tbody>
            </table>

        </div>
    </div>
</div>

    <!-- Modals -->
    <!-- =========================================================
         VERIFY CONFIRMATION POPUP
    ========================================================= -->

    <div
        id="custom-verify-confirm-popup"
        class="custom-verify-modal"
        style="display:none;"
    >

        <div class="custom-verify-modal-overlay"></div>

        <div class="custom-verify-modal-box">

            <h2>
                Send Verification Email?
            </h2>

            <p>
                This will generate a secure token and send verification link to the user email.
            </p>

            <div class="custom-verify-modal-actions">

                <button
                    type="button"
                    id="custom-confirm-verify"
                    class="custom-verify-primary-btn"
                >
                    Approve &amp; Send Email
                </button>

                <button
                    type="button"
                    id="custom-cancel-verify"
                    class="custom-verify-cancel-btn"
                >
                    Cancel
                </button>

            </div>

        </div>

    </div>


    <!-- =========================================================
         VERIFY SUCCESS POPUP
    ========================================================= -->

    <div
        id="custom-verify-success-popup"
        class="custom-verify-modal"
        style="display:none;"
    >

        <div class="custom-verify-modal-overlay"></div>

        <div class="custom-verify-success-box">

            <button
                type="button"
                id="custom-close-success"
                class="custom-verify-x"
            >
                &times;
            </button>


            <h2>
                ✓ Verified Successfully!
            </h2>


            <p class="custom-verify-email-message">

                Verification link sent to:

                <strong id="custom-success-email"></strong>

            </p>


            <p>
                Token expires:

                <strong id="custom-success-expiry"></strong>

            </p>


            <div class="custom-token-display">

                <strong>Token:</strong>

                <div
                    id="custom-success-token"
                    class="custom-token-value"
                ></div>

            </div>


            <div class="custom-link-display">

                <strong>Link:</strong>

                <div
                    id="custom-success-link"
                    class="custom-link-value"
                ></div>

            </div>


            <button
                type="button"
                id="custom-success-close-btn"
                class="custom-success-close-btn"
            >
                Close
            </button>

        </div>

    </div>
    <!-- <div class="modal-overlay" id="approveModal">
        <div class="modal-content">
            <h3>Approve Trade User</h3>
            <p>Are you sure you want to approve this trade user? They will receive an email with access to trade pricing.</p>
            <p><strong>User: <span id="approveUserName"></span></strong></p>
            <p><strong>Email: <span id="approveUserEmail"></span></strong></p>
            <div id="tokenInfo" style="display: none; background: #f5f5f5; padding: 15px; border-radius: 6px; margin: 15px 0;">
                <p><strong>✓ Verified Successfully!</strong></p>
                <p>Verification link sent to: <span id="tokenEmail"></span></p>
                <p>Token expires: <span id="tokenExpiry"></span></p>
                <div style="word-break: break-all; background: white; padding: 10px; border-radius: 4px; margin: 10px 0; font-family: monospace; font-size: 0.85rem;">
                    <strong>Token:</strong> <span id="tokenValue"></span>
                </div>
                <div style="word-break: break-all; background: white; padding: 10px; border-radius: 4px; font-family: monospace; font-size: 0.85rem;">
                    <strong>Link:</strong> <span id="tokenLink"></span>
                </div>
            </div>
            <div class="modal-buttons">
                <button class="btn-cancel" onclick="closeModal('approveModal')">Close</button>
                <button class="btn-confirm" id="approveConfirmBtn" onclick="confirmApprove()">Approve & Send Email</button>
            </div>
        </div>
    </div> -->

    <div class="modal-overlay" id="resendModal">
        <div class="modal-content">
            <h3>Resend Verification Token</h3>
            <p>Send a fresh verification token to the trade user. If their previous token expired, this will generate a new one.</p>
            <p><strong>User: <span id="resendUserName"></span></strong></p>
            <p><strong>Email: <span id="resendUserEmail"></span></strong></p>
            <div id="resendTokenInfo" style="display: none; background: #f5f5f5; padding: 15px; border-radius: 6px; margin: 15px 0;">
                <p><strong>✓ Token Sent!</strong></p>
                <p>Verification email sent to: <span id="resendTokenEmail"></span></p>
                <p>Token expires: <span id="resendTokenExpiry"></span></p>
                <div style="word-break: break-all; background: white; padding: 10px; border-radius: 4px; margin: 10px 0; font-family: monospace; font-size: 0.85rem;">
                    <strong>Token:</strong> <span id="resendTokenValue"></span>
                </div>
                <div style="word-break: break-all; background: white; padding: 10px; border-radius: 4px; font-family: monospace; font-size: 0.85rem;">
                    <strong>Link:</strong> <span id="resendTokenLink"></span>
                </div>
            </div>
            <div class="modal-buttons">
                <button class="btn-cancel" onclick="closeModal('resendModal')">Close</button>
                <button class="btn-confirm" id="resendConfirmBtn" onclick="confirmResend()">Resend Token</button>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="rejectModal">
        <div class="modal-content">
            <h3>Reject Trade User</h3>
            <p><strong>User: <span id="rejectUserName"></span></strong></p>
            <p>Are you sure you want to reject this trade user?</p>
            <div style="margin: 15px 0;">
                <label for="rejectReason">Reason (optional):</label>
                <input type="text" id="rejectReason" placeholder="e.g., Incomplete information, invalid company, etc." style="width: 100%; padding: 8px; margin-top: 5px; border: 1px solid #ddd; border-radius: 4px;">
            </div>
            <div class="modal-buttons">
                <button class="btn-cancel" onclick="closeModal('rejectModal')">Cancel</button>
                <button class="btn-reject-modal" onclick="confirmReject()">Reject</button>
            </div>
        </div>
    </div>

    <!-- Edit Modal -->
    <div class="modal-overlay" id="editModal">
        <div class="modal-content" style="max-width: 650px;">
            <h3 style="margin-bottom: 25px; color: #2c3e50; font-size: 1.5rem;">Edit Lead Information</h3>
            <form id="editForm">
                <!-- Contact Info Section -->
                <div style="background: #f8f9fa; padding: 20px; border-radius: 6px; margin-bottom: 25px;">
                    <h4 style="margin: 0 0 15px 0; color: #555; font-size: 0.95rem; text-transform: uppercase; letter-spacing: 0.5px; font-weight: 600;">Contact Information</h4>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 15px;">
                        <div>
                            <label style="display: block; font-weight: 600; margin-bottom: 6px; color: #333; font-size: 0.9rem;">Name</label>
                            <input type="text" id="editName" readonly style="width: 100%; padding: 10px 12px; background-color: #e8e8e8; color: #666; border: 1px solid #ddd; border-radius: 4px; cursor: not-allowed; font-size: 0.9rem;">
                        </div>
                        <div>
                            <label style="display: block; font-weight: 600; margin-bottom: 6px; color: #333; font-size: 0.9rem;">Phone</label>
                            <input type="tel" id="editPhone" readonly style="width: 100%; padding: 10px 12px; background-color: #e8e8e8; color: #666; border: 1px solid #ddd; border-radius: 4px; cursor: not-allowed; font-size: 0.9rem;">
                        </div>
                    </div>
                    <div>
                        <label style="display: block; font-weight: 600; margin-bottom: 6px; color: #333; font-size: 0.9rem;">Email</label>
                        <input type="email" id="editEmail" readonly style="width: 100%; padding: 10px 12px; background-color: #e8e8e8; color: #666; border: 1px solid #ddd; border-radius: 4px; cursor: not-allowed; font-size: 0.9rem;">
                    </div>
                </div>

                <!-- Homeowner Fields -->
                <div id="homeownerFields" style="display: none;">
                    <h4 style="margin: 0 0 15px 0; color: #555; font-size: 0.95rem; text-transform: uppercase; letter-spacing: 0.5px; font-weight: 600;">Homeowner Details</h4>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 25px;">
                        <div>
                            <label style="display: block; font-weight: 600; margin-bottom: 6px; color: #333; font-size: 0.9rem;">Zip Code</label>
                            <input type="text" id="editZipCode" placeholder="e.g., 12345" style="width: 100%; padding: 10px 12px; border: 1px solid #ddd; border-radius: 4px; font-size: 0.9rem;">
                        </div>
                        <div>
                            <label style="display: block; font-weight: 600; margin-bottom: 6px; color: #333; font-size: 0.9rem;">Fabricator</label>
                            <div style="display: flex; gap: 25px; margin-top: 8px;">
                                <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.9rem;"><input type="radio" name="editFabricator" value="yes"> Yes</label>
                                <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.9rem;"><input type="radio" name="editFabricator" value="no"> No</label>
                            </div>
                        </div>
                    </div>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 0;">
                        <div>
                            <label style="display: block; font-weight: 600; margin-bottom: 6px; color: #333; font-size: 0.9rem;">Project Type</label>
                            <select id="editProjectType" style="width: 100%; padding: 10px 12px; border: 1px solid #ddd; border-radius: 4px; font-size: 0.9rem;">
                                <option value="">-- Select --</option>
                                <option value="kitchen">Kitchen</option>
                                <option value="bath">Bathroom</option>
                                <option value="fireplace">Fireplace</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                        <div>
                            <label style="display: block; font-weight: 600; margin-bottom: 6px; color: #333; font-size: 0.9rem;">Timeline</label>
                            <select id="editTimeline" style="width: 100%; padding: 10px 12px; border: 1px solid #ddd; border-radius: 4px; font-size: 0.9rem;">
                                <option value="">-- Select --</option>
                                <option value="now">Starting Now</option>
                                <option value="1-3-months">1 to 3 Months</option>
                                <option value="browsing">Just Browsing</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Trade Fields -->
                <div id="tradeFields" style="display: none;">
                    <h4 style="margin: 0 0 15px 0; color: #555; font-size: 0.95rem; text-transform: uppercase; letter-spacing: 0.5px; font-weight: 600;">Trade Professional Details</h4>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 15px;">
                        <div>
                            <label style="display: block; font-weight: 600; margin-bottom: 6px; color: #333; font-size: 0.9rem;">Profession</label>
                            <select id="editProfession" style="width: 100%; padding: 10px 12px; border: 1px solid #ddd; border-radius: 4px; font-size: 0.9rem;">
                                <option value="">-- Select --</option>
                                <option value="designer">Designer</option>
                                <option value="builder">Builder</option>
                                <option value="fabricator">Fabricator</option>
                            </select>
                        </div>
                        <div>
                            <label style="display: block; font-weight: 600; margin-bottom: 6px; color: #333; font-size: 0.9rem;">Company Name</label>
                            <input type="text" id="editCompanyName" placeholder="Company Name" style="width: 100%; padding: 10px 12px; border: 1px solid #ddd; border-radius: 4px; font-size: 0.9rem;">
                        </div>
                    </div>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 15px;">
                        <div>
                            <label style="display: block; font-weight: 600; margin-bottom: 6px; color: #333; font-size: 0.9rem;">City</label>
                            <input type="text" id="editCity" placeholder="City" style="width: 100%; padding: 10px 12px; border: 1px solid #ddd; border-radius: 4px; font-size: 0.9rem;">
                        </div>
                        <div>
                            <label style="display: block; font-weight: 600; margin-bottom: 6px; color: #333; font-size: 0.9rem;">State</label>
                            <input type="text" id="editState" placeholder="State or Province" style="width: 100%; padding: 10px 12px; border: 1px solid #ddd; border-radius: 4px; font-size: 0.9rem;">
                        </div>
                    </div>
                    <div style="margin-bottom: 15px;">
                        <label style="display: block; font-weight: 600; margin-bottom: 8px; color: #333; font-size: 0.9rem;">Looking for Supplier</label>
                        <div style="display: flex; gap: 25px;">
                            <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.9rem;"><input type="radio" name="editSupplier" value="yes"> Yes</label>
                            <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.9rem;"><input type="radio" name="editSupplier" value="no"> No</label>
                        </div>
                    </div>
                    <div>
                        <label style="display: block; font-weight: 600; margin-bottom: 6px; color: #333; font-size: 0.9rem;">Project Description</label>
                        <textarea id="editProjectDescription" placeholder="Describe the project..." style="width: 100%; min-height: 100px; padding: 10px 12px; border: 1px solid #ddd; border-radius: 4px; font-family: Arial, sans-serif; font-size: 0.9rem; resize: vertical;"></textarea>
                    </div>
                </div>
            </form>

            <div class="modal-buttons" style="margin-top: 30px; display: flex; gap: 12px; justify-content: flex-end;">
                <button class="btn-cancel" onclick="closeEditModal()" style="padding: 11px 24px; background: #e0e0e0; color: #333; border: none; border-radius: 4px; cursor: pointer; font-size: 0.9rem; font-weight: 600; transition: all 0.3s;">Cancel</button>
                <button class="btn-approve" onclick="saveEditedLeadfunction()" style="padding: 11px 28px; background: #4caf50; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 0.9rem; font-weight: 600; transition: all 0.3s;">Save Changes</button>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="deleteModal">
        <div class="modal-content">
            <h3>Delete Lead</h3>
            <p style="color: #d32f2f; font-weight: 600; margin-bottom: 15px;">⚠ This action cannot be undone!</p>
            <p><strong>User: <span id="deleteUserName"></span></strong></p>
            <p><strong>Email: <span id="deleteUserEmail"></span></strong></p>
            <p style="margin-top: 15px; color: #666;">Deleting this lead will:</p>
            <ul style="margin: 10px 0 15px 20px; color: #666;">
                <li>Remove all associated data</li>
                <li>Clear the email-to-user-type mapping</li>
                <li>Delete any verification tokens</li>
            </ul>
            <p style="margin-top: 15px;">Are you sure you want to proceed?</p>
            <div class="modal-buttons">
                <button class="btn-cancel" onclick="closeModal('deleteModal')">Cancel</button>
                <button type="button" id="crp-confirm-delete" class="btn-confirm">
                    Delete Lead
                </button>
            </div>
        </div>
    </div>

    <script>
    const pricingLeadsApiUrl = <?php echo json_encode($pricingLeadsApiUrl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

    /* =========================================================
       PRICING LEADS - VERIFY FLOW
    ========================================================= */

    let customVerifyUserId = null;

    let currentEditingLead = null;


    /*
    |--------------------------------------------------------------------------
    | STEP 1
    | Click Verify
    |--------------------------------------------------------------------------
    */

    document.addEventListener('click', function (event) {

        const button =
            event.target.closest('.crp-approve-user');

        if (!button) {
            return;
        }

        event.preventDefault();


        customVerifyUserId =
            button.getAttribute('data-user-id');


        if (!customVerifyUserId) {

            alert('Lead ID is missing.');

            return;
        }


        /*
        |--------------------------------------------------------------------------
        | Show Confirmation Popup
        |--------------------------------------------------------------------------
        */

        const confirmPopup =
            document.getElementById(
                'custom-verify-confirm-popup'
            );


        confirmPopup.style.display =
            'block';

    });

    /* =========================================================
       STEP 2
       Approve & Send Email
    ========================================================= */

    document.addEventListener('click', function (event) {

        if (
            event.target.id !==
            'custom-confirm-verify'
        ) {
            return;
        }


        if (!customVerifyUserId) {

            alert('Lead ID is missing.');

            return;
        }


        const button =
            event.target;


        const originalText =
            button.textContent;


        button.disabled = true;

        button.textContent =
            'Approving...';


        /*
        |--------------------------------------------------------------------------
        | Close Confirmation Popup
        |--------------------------------------------------------------------------
        */

        document.getElementById(
            'custom-verify-confirm-popup'
        ).style.display = 'none';


        /*
        |--------------------------------------------------------------------------
        | Call WordPress REST API
        |--------------------------------------------------------------------------
        */

        fetch(
            pricingLeadsApiUrl + '/verify',
            {
                method: 'POST',

                headers: {

                    'Content-Type':
                        'application/json',

                    'Accept':
                        'application/json'
                },

                body: JSON.stringify({

                    user_id:
                        parseInt(
                            customVerifyUserId,
                            10
                        )

                })
            }
        )

        .then(async response => {

            const data =
                await response.json();


            if (
                !response.ok ||
                !data.success
            ) {

                throw new Error(
                    data.message ||
                    'Unable to approve this lead.'
                );
            }


            return data;
        })


        .then(data => {

            console.log(
                'Verify API response:',
                data
            );


            /*
            |--------------------------------------------------------------------------
            | Populate Success Popup
            |--------------------------------------------------------------------------
            */

            document.getElementById(
                'custom-success-email'
            ).textContent =
                data.email || '';


            document.getElementById(
                'custom-success-expiry'
            ).textContent =
                data.expiry || '';


            document.getElementById(
                'custom-success-token'
            ).textContent =
                data.token || '';


            document.getElementById(
                'custom-success-link'
            ).textContent =
                data.link || '';


            /*
            |--------------------------------------------------------------------------
            | Show Success Popup
            |--------------------------------------------------------------------------
            */

            document.getElementById(
                'custom-verify-success-popup'
            ).style.display =
                'block';


            /*
            |--------------------------------------------------------------------------
            | Reset Button
            |--------------------------------------------------------------------------
            */

            button.disabled = false;

            button.textContent =
                originalText;

        })


        .catch(error => {

            console.error(
                'Verify error:',
                error
            );


            /*
            |--------------------------------------------------------------------------
            | Re-open Confirmation Popup
            |--------------------------------------------------------------------------
            */

            document.getElementById(
                'custom-verify-confirm-popup'
            ).style.display =
                'block';


            button.disabled = false;

            button.textContent =
                originalText;


            alert(
                error.message ||
                'Unable to approve pricing lead.'
            );

        });

    });

    /* =========================================================
       CLOSE SUCCESS POPUP
    ========================================================= */

    function closeCustomVerifySuccess() {

        document.getElementById(
            'custom-verify-success-popup'
        ).style.display =
            'none';


        customVerifyUserId =
            null;


        /*
        |--------------------------------------------------------------------------
        | Refresh Custom Admin
        |--------------------------------------------------------------------------
        |
        | This fetches the latest WordPress data and changes
        | Verify -> Approved.
        |
        */

        window.location.reload();
    }


    document.addEventListener('click', function (event) {

        if (
            event.target.id ===
            'custom-close-success' ||

            event.target.id ===
            'custom-success-close-btn'
        ) {

            closeCustomVerifySuccess();

        }

    });


    /*
    |--------------------------------------------------------------------------
    | OPEN EDIT MODAL
    |--------------------------------------------------------------------------
    */

    document.addEventListener('click', function (event) {

        const button =
            event.target.closest('.crp-edit-user');

        if (!button) {
            return;
        }

        event.preventDefault();


        /*
        |--------------------------------------------------------------------------
        | Get Lead Data
        |--------------------------------------------------------------------------
        |
        | Your table/API already puts the complete lead object
        | on the Edit button.
        |
        */

        let user = null;


        /*
        |--------------------------------------------------------------------------
        | Read data-user
        |--------------------------------------------------------------------------
        */

        const userData =
            button.getAttribute('data-user');


        if (userData) {

            try {

                user =
                    JSON.parse(userData);

            } catch (error) {

                console.error(
                    'Unable to parse lead data:',
                    error
                );
            }

        }


        /*
        |--------------------------------------------------------------------------
        | If no data-user, stop
        |--------------------------------------------------------------------------
        */

        if (!user) {

            alert(
                'Unable to load lead information.'
            );

            return;
        }


        currentEditingLead = user;


        /*
        |--------------------------------------------------------------------------
        | Common Fields
        |--------------------------------------------------------------------------
        */

        document.getElementById(
            'editName'
        ).value =
            user.name || '';


        document.getElementById(
            'editPhone'
        ).value =
            user.phone || '';


        document.getElementById(
            'editEmail'
        ).value =
            user.email || '';


        /*
        |--------------------------------------------------------------------------
        | Hide Both Sections First
        |--------------------------------------------------------------------------
        */

        document.getElementById(
            'homeownerFields'
        ).style.display =
            'none';


        document.getElementById(
            'tradeFields'
        ).style.display =
            'none';


        /*
        |--------------------------------------------------------------------------
        | HOMEOWNER
        |--------------------------------------------------------------------------
        */

        if (
            user.customer_type ===
            'homeowner'
        ) {

            document.getElementById(
                'homeownerFields'
            ).style.display =
                'block';


            document.getElementById(
                'editZipCode'
            ).value =
                user.zip_code || '';


            /*
            |--------------------------------------------------------------------------
            | Fabricator
            |--------------------------------------------------------------------------
            */

            document
                .querySelectorAll(
                    'input[name="editFabricator"]'
                )
                .forEach(function (radio) {

                    radio.checked =
                        (
                            radio.value ===
                            user.has_fabricator
                        );

                });


            /*
            |--------------------------------------------------------------------------
            | Project Type
            |--------------------------------------------------------------------------
            */

            document.getElementById(
                'editProjectType'
            ).value =
                user.project_type || '';


            /*
            |--------------------------------------------------------------------------
            | Timeline
            |--------------------------------------------------------------------------
            */

            const timeline =
                user.timeline || '';


            const timelineMap = {

                'Starting now':
                    'now',

                '1 to 3 months':
                    '1-3-months',

                'Just browsing':
                    'browsing'

            };


            document.getElementById(
                'editTimeline'
            ).value =
                timelineMap[timeline] ||
                timeline;

        }


        /*
        |--------------------------------------------------------------------------
        | TRADE
        |--------------------------------------------------------------------------
        */

        else {

            document.getElementById(
                'tradeFields'
            ).style.display =
                'block';


            document.getElementById(
                'editProfession'
            ).value =
                user.profession || '';


            document.getElementById(
                'editCompanyName'
            ).value =
                user.company_name || '';


            document.getElementById(
                'editCity'
            ).value =
                user.city || '';


            document.getElementById(
                'editState'
            ).value =
                user.state || '';


            /*
            |--------------------------------------------------------------------------
            | Supplier
            |--------------------------------------------------------------------------
            */

            document
                .querySelectorAll(
                    'input[name="editSupplier"]'
                )
                .forEach(function (radio) {

                    radio.checked =
                        (
                            radio.value ===
                            user.looking_for_supplier
                        );

                });


            /*
            |--------------------------------------------------------------------------
            | Project Description
            |--------------------------------------------------------------------------
            */

            document.getElementById(
                'editProjectDescription'
            ).value =
                user.project_description || '';

        }


        /*
        |--------------------------------------------------------------------------
        | Open Modal
        |--------------------------------------------------------------------------
        */

        document.getElementById(
            'editModal'
        ).style.display =
            'flex';

    });

    function closeEditModal() {

        document.getElementById(
            'editModal'
        ).style.display =
            'none';


        currentEditingLead =
            null;
    }

    async function saveEditedLeadfunction() {

        if (!currentEditingLead) {

            alert(
                'No lead selected.'
            );

            return;
        }


        const userId =
            parseInt(
                currentEditingLead.id,
                10
            );


        /*
        |--------------------------------------------------------------------------
        | Determine Customer Type
        |--------------------------------------------------------------------------
        */

        const isHomeowner =
            currentEditingLead.customer_type ===
            'homeowner';


        /*
        |--------------------------------------------------------------------------
        | Build Data
        |--------------------------------------------------------------------------
        */

        const payload = {

            user_id:
                userId

        };


        /*
        |--------------------------------------------------------------------------
        | HOMEOWNER DATA
        |--------------------------------------------------------------------------
        */

        if (isHomeowner) {

            const fabricator =
                document.querySelector(
                    'input[name="editFabricator"]:checked'
                );


            payload.zip_code =
                document.getElementById(
                    'editZipCode'
                ).value;


            payload.has_fabricator =
                fabricator
                    ? fabricator.value
                    : '';


            payload.project_type =
                document.getElementById(
                    'editProjectType'
                ).value;


            /*
            |--------------------------------------------------------------------------
            | Convert UI value back to WordPress value
            |--------------------------------------------------------------------------
            */

            const timelineValue =
                document.getElementById(
                    'editTimeline'
                ).value;


            const timelineMap = {

                'now':
                    'Starting now',

                '1-3-months':
                    '1 to 3 months',

                'browsing':
                    'Just browsing'

            };


            payload.timeline =
                timelineMap[timelineValue] ||
                timelineValue;

        }


        /*
        |--------------------------------------------------------------------------
        | TRADE DATA
        |--------------------------------------------------------------------------
        */

        else {

            const supplier =
                document.querySelector(
                    'input[name="editSupplier"]:checked'
                );


            payload.profession =
                document.getElementById(
                    'editProfession'
                ).value;


            payload.company_name =
                document.getElementById(
                    'editCompanyName'
                ).value;


            payload.city =
                document.getElementById(
                    'editCity'
                ).value;


            payload.state =
                document.getElementById(
                    'editState'
                ).value;


            payload.looking_for_supplier =
                supplier
                    ? supplier.value
                    : '';


            payload.project_description =
                document.getElementById(
                    'editProjectDescription'
                ).value;

        }


        /*
        |--------------------------------------------------------------------------
        | Save Button
        |--------------------------------------------------------------------------
        */

        const saveButton =
            document.querySelector(
                '#editModal .btn-approve'
            );


        const originalText =
            saveButton
                ? saveButton.textContent
                : 'Save Changes';


        if (saveButton) {

            saveButton.disabled =
                true;

            saveButton.textContent =
                'Saving...';
        }


        /*
        |--------------------------------------------------------------------------
        | REST API
        |--------------------------------------------------------------------------
        */

        try {

            const response =
                await fetch(

                    pricingLeadsApiUrl + '/edit',

                    {

                        method:
                            'POST',

                        headers: {

                            'Content-Type':
                                'application/json',

                            'Accept':
                                'application/json'

                        },

                        body:
                            JSON.stringify(
                                payload
                            )

                    }

                );


            const data =
                await response.json();


            if (
                !response.ok ||
                !data.success
            ) {

                throw new Error(

                    data.message ||
                    'Unable to update lead.'

                );

            }


            /*
            |--------------------------------------------------------------------------
            | Success
            |--------------------------------------------------------------------------
            */

            alert(
                'Lead updated successfully.'
            );


            closeEditModal();


            /*
            |--------------------------------------------------------------------------
            | Refresh
            |--------------------------------------------------------------------------
            */

            window.location.reload();


        } catch (error) {

            console.error(
                'Edit lead error:',
                error
            );


            alert(
                error.message ||
                'Unable to update lead.'
            );


        } finally {

            if (saveButton) {

                saveButton.disabled =
                    false;

                saveButton.textContent =
                    originalText;
            }

        }

    }

/*
|--------------------------------------------------------------------------
| RESEND TOKEN - CURRENT USER
|--------------------------------------------------------------------------
*/

let resendUserId = null;


/*
|--------------------------------------------------------------------------
| OPEN RESEND TOKEN MODAL
|--------------------------------------------------------------------------
*/

document.addEventListener('click', async function (event) {

    const button =
        event.target.closest('.crp-resend-token');

    if (!button) {
        return;
    }

    event.preventDefault();


    resendUserId =
        button.getAttribute('data-user-id');


    if (!resendUserId) {

        alert('User ID is missing.');

        return;
    }


    /*
    |--------------------------------------------------------------------------
    | Reset Previous Token Information
    |--------------------------------------------------------------------------
    */

    const tokenInfo =
        document.getElementById(
            'resendTokenInfo'
        );

    if (tokenInfo) {

        tokenInfo.style.display =
            'none';

    }


    const confirmButton =
        document.getElementById(
            'resendConfirmBtn'
        );

    if (confirmButton) {

        confirmButton.disabled =
            false;

        confirmButton.textContent =
            'Resend Token';

    }


    /*
    |--------------------------------------------------------------------------
    | Open Modal
    |--------------------------------------------------------------------------
    */

    const modal =
        document.getElementById(
            'resendModal'
        );

    if (modal) {

        modal.style.display =
            'flex';

    }


    /*
    |--------------------------------------------------------------------------
    | Load Current Lead From WordPress REST API
    |--------------------------------------------------------------------------
    */

    try {

        const response =
            await fetch(
                pricingLeadsApiUrl,
                {
                    method: 'GET',

                    headers: {
                        'Accept':
                            'application/json'
                    }
                }
            );


        const data =
            await response.json();


        if (
            !response.ok ||
            !data.success ||
            !Array.isArray(data.leads)
        ) {

            throw new Error(
                'Unable to load pricing lead information.'
            );
        }


        /*
        |--------------------------------------------------------------------------
        | Find Selected Lead
        |--------------------------------------------------------------------------
        */

        const user =
            data.leads.find(function (lead) {

                return parseInt(
                    lead.id,
                    10
                ) === parseInt(
                    resendUserId,
                    10
                );

            });


        if (!user) {

            throw new Error(
                'Selected pricing lead was not found.'
            );
        }


        /*
        |--------------------------------------------------------------------------
        | Populate User Name
        |--------------------------------------------------------------------------
        */

        const nameElement =
            document.getElementById(
                'resendUserName'
            );


        if (nameElement) {

            nameElement.textContent =
                user.name || '';

        }


        /*
        |--------------------------------------------------------------------------
        | Populate User Email
        |--------------------------------------------------------------------------
        */

        const emailElement =
            document.getElementById(
                'resendUserEmail'
            );


        if (emailElement) {

            emailElement.textContent =
                user.email || '';

        }


    } catch (error) {

        console.error(
            'Unable to load lead:',
            error
        );


        alert(
            error.message ||
            'Unable to load lead information.'
        );


        if (modal) {

            modal.style.display =
                'none';

        }


        resendUserId =
            null;

    }

});


/*
|--------------------------------------------------------------------------
| CONFIRM RESEND
|--------------------------------------------------------------------------
*/

async function confirmResend() {

    if (!resendUserId) {

        alert(
            'No user selected.'
        );

        return;
    }


    const button =
        document.getElementById(
            'resendConfirmBtn'
        );


    if (!button) {
        return;
    }


    const originalText =
        button.textContent;


    button.disabled =
        true;

    button.textContent =
        'Sending...';


    try {

        /*
        |--------------------------------------------------------------------------
        | Call WordPress REST API
        |--------------------------------------------------------------------------
        */

        const response =
            await fetch(

                pricingLeadsApiUrl + '/resend-token',

                {

                    method:
                        'POST',

                    headers: {

                        'Content-Type':
                            'application/json',

                        'Accept':
                            'application/json'

                    },

                    body:
                        JSON.stringify({

                            user_id:
                                parseInt(
                                    resendUserId,
                                    10
                                )

                        })

                }

            );


        const data =
            await response.json();


        /*
        |--------------------------------------------------------------------------
        | API Error
        |--------------------------------------------------------------------------
        */

        if (
            !response.ok ||
            !data.success
        ) {

            throw new Error(

                data.message ||
                'Unable to resend verification token.'

            );

        }


        /*
        |--------------------------------------------------------------------------
        | Show Token Information
        |--------------------------------------------------------------------------
        */

        const tokenInfo =
            document.getElementById(
                'resendTokenInfo'
            );


        if (tokenInfo) {

            tokenInfo.style.display =
                'block';

        }


        /*
        |--------------------------------------------------------------------------
        | Email
        |--------------------------------------------------------------------------
        */

        const tokenEmail =
            document.getElementById(
                'resendTokenEmail'
            );


        if (tokenEmail) {

            tokenEmail.textContent =
                data.email || '';

        }


        /*
        |--------------------------------------------------------------------------
        | Expiry
        |--------------------------------------------------------------------------
        */

        const tokenExpiry =
            document.getElementById(
                'resendTokenExpiry'
            );


        if (tokenExpiry) {

            tokenExpiry.textContent =
                data.expiry || '';

        }


        /*
        |--------------------------------------------------------------------------
        | Token
        |--------------------------------------------------------------------------
        */

        const tokenValue =
            document.getElementById(
                'resendTokenValue'
            );


        if (tokenValue) {

            tokenValue.textContent =
                data.token || '';

        }


        /*
        |--------------------------------------------------------------------------
        | Verification Link
        |--------------------------------------------------------------------------
        */

        const tokenLink =
            document.getElementById(
                'resendTokenLink'
            );


        if (tokenLink) {

            tokenLink.textContent =
                data.link || '';

        }


        /*
        |--------------------------------------------------------------------------
        | Email Failure
        |--------------------------------------------------------------------------
        */

        if (data.email_sent === false) {

            alert(

                'The token was regenerated, but the email could not be sent.\n\n' +

                (
                    data.email_error ||
                    'Unknown email error.'
                )

            );

        }


        /*
        |--------------------------------------------------------------------------
        | Update Button
        |--------------------------------------------------------------------------
        */

        button.disabled =
            false;

        button.textContent =
            'Token Resent';


    } catch (error) {

        console.error(
            'Resend token error:',
            error
        );


        alert(

            error.message ||
            'Unable to resend verification token.'

        );


        button.disabled =
            false;

        button.textContent =
            originalText;

    }

}


/*
|--------------------------------------------------------------------------
| CLOSE MODAL
|--------------------------------------------------------------------------
*/

function closeModal(modalId) {

    const modal =
        document.getElementById(
            modalId
        );


    if (!modal) {
        return;
    }


    modal.style.display =
        'none';


    if (
        modalId ===
        'resendModal'
    ) {

        resendUserId =
            null;


        const tokenInfo =
            document.getElementById(
                'resendTokenInfo'
            );


        if (tokenInfo) {

            tokenInfo.style.display =
                'none';

        }


        const button =
            document.getElementById(
                'resendConfirmBtn'
            );


        if (button) {

            button.disabled =
                false;

            button.textContent =
                'Resend Token';

        }

    }

}
    
/*
|--------------------------------------------------------------------------
| CONVERT TO HOMEOWNER
|--------------------------------------------------------------------------
*/

document.addEventListener('click', function (event) {

    const button =
        event.target.closest('.crp-convert-homeowner');

    if (!button) {
        return;
    }

    event.preventDefault();


    /*
    |--------------------------------------------------------------------------
    | User ID
    |--------------------------------------------------------------------------
    */

    const userId =
        button.getAttribute('data-user-id');


    if (!userId) {

        alert(
            'User ID is missing.'
        );

        return;
    }


    /*
    |--------------------------------------------------------------------------
    | Confirmation
    |--------------------------------------------------------------------------
    */

    const confirmed =
        window.confirm(
            'Are you sure you want to convert this trade user to a homeowner?'
        );


    if (!confirmed) {
        return;
    }


    /*
    |--------------------------------------------------------------------------
    | Button State
    |--------------------------------------------------------------------------
    */

    const originalText =
        button.textContent;


    button.disabled =
        true;

    button.textContent =
        'Converting...';


    /*
    |--------------------------------------------------------------------------
    | REST API
    |--------------------------------------------------------------------------
    */

    fetch(
        pricingLeadsApiUrl + '/convert-to-homeowner',
        {

            method:
                'POST',

            headers: {

                'Content-Type':
                    'application/json',

                'Accept':
                    'application/json'

            },

            body:
                JSON.stringify({

                    user_id:
                        parseInt(
                            userId,
                            10
                        )

                })

        }
    )

    .then(async response => {

        const data =
            await response.json();


        if (
            !response.ok ||
            !data.success
        ) {

            throw new Error(

                data.message ||
                'Unable to convert user.'

            );

        }


        return data;

    })


    .then(data => {

        /*
        |--------------------------------------------------------------------------
        | Same basic behavior as WordPress
        |--------------------------------------------------------------------------
        */

        alert(
            'User converted to homeowner successfully.\n\n' +
            'Homeowner pricing access email has been sent to:\n' +
            data.email
        );


        /*
        |--------------------------------------------------------------------------
        | Refresh
        |--------------------------------------------------------------------------
        */

        window.location.reload();

    })


    .catch(error => {

        console.error(
            'Convert to homeowner error:',
            error
        );


        alert(

            error.message ||
            'Unable to convert user to homeowner.'

        );


        button.disabled =
            false;


        button.textContent =
            originalText;

    });

});


let deleteUserId = null;


/*
|--------------------------------------------------------------------------
| OPEN DELETE MODAL
|--------------------------------------------------------------------------
*/

document.addEventListener('click', async function (event) {

    const button = event.target.closest('.crp-delete-user');

    if (!button) {
        return;
    }

    event.preventDefault();

    deleteUserId = button.getAttribute('data-user-id');

    if (!deleteUserId) {
        alert('User ID is missing.');
        return;
    }


    /*
    |--------------------------------------------------------------------------
    | Get User From WordPress API
    |--------------------------------------------------------------------------
    */

    try {

        const response = await fetch(
            pricingLeadsApiUrl,
            {
                method: 'GET',
                headers: {
                    'Accept': 'application/json'
                }
            }
        );

        const data = await response.json();

        if (
            !response.ok ||
            !data.success ||
            !Array.isArray(data.leads)
        ) {
            throw new Error(
                'Unable to load lead information.'
            );
        }


        /*
        |--------------------------------------------------------------------------
        | Find Selected Lead
        |--------------------------------------------------------------------------
        */

        const user = data.leads.find(function (lead) {

            return parseInt(lead.id, 10) ===
                   parseInt(deleteUserId, 10);

        });


        if (!user) {
            throw new Error(
                'Selected lead could not be found.'
            );
        }


        /*
        |--------------------------------------------------------------------------
        | Put Name / Email Into Modal
        |--------------------------------------------------------------------------
        */

        const nameElement =
            document.getElementById('deleteUserName');

        const emailElement =
            document.getElementById('deleteUserEmail');


        if (nameElement) {
            nameElement.textContent =
                user.name || '';
        }


        if (emailElement) {
            emailElement.textContent =
                user.email || '';
        }


        /*
        |--------------------------------------------------------------------------
        | Open Modal
        |--------------------------------------------------------------------------
        */

        const modal =
            document.getElementById('deleteModal');

        if (modal) {
            modal.style.display = 'flex';
        }


    } catch (error) {

        console.error(
            'Delete modal error:',
            error
        );

        alert(
            error.message ||
            'Unable to load lead information.'
        );

        deleteUserId = null;

    }

});


/*
|--------------------------------------------------------------------------
| CANCEL DELETE
|--------------------------------------------------------------------------
*/

document.addEventListener('click', function (event) {

    if (
        event.target.closest('#crp-cancel-delete') ||
        event.target.closest('#deleteModal .modal-overlay')
    ) {

        closeDeleteModal();

    }

});


/*
|--------------------------------------------------------------------------
| CONFIRM DELETE
|--------------------------------------------------------------------------
*/

document.addEventListener('click', async function (event) {

    const button =
        event.target.closest('#crp-confirm-delete');

    if (!button) {
        return;
    }

    event.preventDefault();


    if (!deleteUserId) {

        alert('No user selected.');

        return;
    }


    const originalText =
        button.textContent;


    button.disabled = true;
    button.textContent = 'Deleting...';


    try {

        const response = await fetch(

            pricingLeadsApiUrl + '/delete',

            {
                method: 'POST',

                headers: {
                    'Content-Type':
                        'application/json',

                    'Accept':
                        'application/json'
                },

                body: JSON.stringify({

                    user_id:
                        parseInt(
                            deleteUserId,
                            10
                        )

                })
            }

        );


        const data =
            await response.json();


        if (
            !response.ok ||
            !data.success
        ) {

            throw new Error(
                data.message ||
                'Unable to delete pricing lead.'
            );

        }


        closeDeleteModal();


        alert(
            'Pricing lead deleted successfully.'
        );


        window.location.reload();


    } catch (error) {

        console.error(
            'Delete error:',
            error
        );


        alert(
            error.message ||
            'Unable to delete pricing lead.'
        );


        button.disabled = false;
        button.textContent = originalText;

    }

});


/*
|--------------------------------------------------------------------------
| CLOSE DELETE MODAL
|--------------------------------------------------------------------------
*/

function closeDeleteModal() {

    const modal =
        document.getElementById('deleteModal');

    if (modal) {
        modal.style.display = 'none';
    }

    deleteUserId = null;

}

document.addEventListener('click', function (event) {

    const tab = event.target.closest('.lead-tab');

    if (!tab) {
        return;
    }

    const tabName = tab.getAttribute('data-tab');

    document.querySelectorAll('.lead-tab').forEach(function (item) {
        item.classList.remove('active');
    });

    document.querySelectorAll('.lead-tab-content').forEach(function (content) {
        content.classList.remove('active');
    });

    tab.classList.add('active');

    const content = document.getElementById(
        tabName + '-tab'
    );

    if (content) {
        content.classList.add('active');
    }

});

</script>
<script>
        document.addEventListener('DOMContentLoaded', function () {

        const modal = document.getElementById('contactModal');
        const closeBtn = document.getElementById('closeContactModal');

        const contactName = document.getElementById('contactName');
        const contactEmail = document.getElementById('contactEmail');
        const contactPhone = document.getElementById('contactPhone');
        const contactSubject = document.getElementById('contactSubject');
        const contactMessage = document.getElementById('contactMessage');
        const contactStatus = document.getElementById('contactStatus');
        const contactDate = document.getElementById('contactDate');


        // Open modal

        document.querySelectorAll('.view-contact-btn').forEach(function (button) {

            button.addEventListener('click', function () {

                contactName.textContent = this.dataset.name || '-';

                contactEmail.textContent = this.dataset.email || '-';

                contactPhone.textContent = this.dataset.phone || '-';

                contactSubject.textContent = this.dataset.subject || '-';

                contactMessage.textContent = this.dataset.message || '-';

                contactStatus.textContent = this.dataset.status || '-';

                contactDate.textContent = this.dataset.date || '-';

                modal.classList.add('active');

            });

        });


        // Close button

        closeBtn.addEventListener('click', function () {

            modal.classList.remove('active');

        });


        // Click outside modal

        document.querySelector('.contact-modal-overlay')
            .addEventListener('click', function () {

                modal.classList.remove('active');

            });


        // ESC key

        document.addEventListener('keydown', function (e) {

            if (e.key === 'Escape') {

                modal.classList.remove('active');

            }

        });

    });

</script>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="js/pricing-lead-filters.js?v=<?php echo time(); ?>"></script>

</body>
</html>
