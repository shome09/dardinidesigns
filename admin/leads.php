<?php
// require_once 'auth.php';
// require_once 'db.php';

// // Check if user is logged in
// requireLogin();

// // Handle logout
// handleLogout();

// $db = new CountertopsDB();

// // Get all leads
// $leads = $db->getAllLeads();
header('Location: pricing-leads.php');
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
            max-width: 1400px;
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

        .btn-delete {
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
            padding: 15px;
            text-align: left;
            font-weight: 600;
        }

        table td {
            padding: 15px;
            border-bottom: 1px solid #eee;
        }

        table tbody tr:hover {
            background: #f9f9f9;
        }

        .badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.85rem;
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
            font-size: 0.8rem;
            text-transform: capitalize;
        }

        .table-responsive {
            overflow-x: auto;
        }

        table th.responsive-hidden,
        table td.responsive-hidden {
            display: none;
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
            <a href="index.php">← Back to Dashboard</a>
        </div>

        <?php
        // Calculate stats
        $totalLeads = count($leads);
        $emailVerified = count(array_filter($leads, fn($l) => $l['email_verified']));
        $phoneVerified = count(array_filter($leads, fn($l) => $l['phone_verified']));
        $homeowners = count(array_filter($leads, fn($l) => $l['customer_type'] === 'homeowner'));
        $tradeProfessionals = count(array_filter($leads, fn($l) => $l['customer_type'] === 'trade'));
        $pendingTradeUsers = count(array_filter($leads, fn($l) =>
            $l['customer_type'] === 'trade' &&
            ($l['verification_status'] === 'pending_admin' || $l['verification_status'] === null)
        ));
        ?>

        <div class="stats">
            <div class="stat-card" data-stat="total-leads">
                <div class="stat-label">Total Leads</div>
                <div class="stat-value"><?php echo $totalLeads; ?></div>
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
                    <button class="btn-clear-filters" onclick="event.stopPropagation();">Clear All</button>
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
                            <th class="sortable" data-sort-column="created_at">Date <span class="sort-indicator"></span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($leads as $lead): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($lead['name']); ?></strong></td>
                                <td><?php echo htmlspecialchars($lead['email'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($lead['phone'] ?? 'N/A'); ?></td>
                                <td>
                                    <?php
                                    $displayType = $lead['customer_type'] ?? $lead['role'] ?? $lead['profession'] ?? null;
                                    $isTrade = $lead['customer_type'] === 'trade' || in_array($displayType, ['designer', 'builder', 'fabricator']);
                                    if ($displayType):
                                    ?>
                                        <span class="badge" style="background: <?php echo $isTrade ? '#b3d9ff' : '#d4edda'; ?>; color: <?php echo $isTrade ? '#003f87' : '#155724'; ?>; padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; font-weight: 600; text-transform: uppercase;">
                                            <?php echo htmlspecialchars(ucfirst($displayType)); ?>
                                        </span>
                                    <?php else: ?>
                                        <span style="color: #999;">—</span>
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
                                        <span style="font-size: 0.85rem;"><?php echo htmlspecialchars(ucfirst($lead['project_type'])); ?></span>
                                    <?php else: ?>
                                        <span style="color: #999;">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="verification-status">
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
                                    <?php
                                    $status = $lead['verification_status'] ?? 'none';
                                    if ($lead['customer_type'] === 'trade'): ?>
                                        <span class="verification-badge <?php echo htmlspecialchars($status === 'pending_admin' || $status === null ? 'pending' : $status); ?>">
                                            <?php
                                            if ($status === 'pending_admin' || $status === null) {
                                                echo 'Pending Review';
                                            } else {
                                                echo htmlspecialchars(ucfirst(str_replace('_', ' ', $status)));
                                            }
                                            ?>
                                        </span>
                                    <?php else: ?>
                                        <span style="color: #999;">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <button class="btn-edit" onclick="showEditModal(<?php echo json_encode([
                                            'id' => $lead['id'],
                                            'name' => $lead['name'],
                                            'email' => $lead['email'],
                                            'phone' => $lead['phone'],
                                            'customer_type' => $lead['customer_type'],
                                            'profession' => $lead['profession'] ?? '',
                                            'company_name' => $lead['company_name'] ?? '',
                                            'city' => $lead['city'] ?? '',
                                            'state' => $lead['state'] ?? '',
                                            'zip_code' => $lead['zip_code'] ?? '',
                                            'fabricator' => $lead['fabricator'] ?? '',
                                            'project_type' => $lead['project_type'] ?? '',
                                            'timeline' => $lead['timeline'] ?? '',
                                            'looking_for_supplier' => $lead['looking_for_supplier'] ?? '',
                                            'project_description' => $lead['project_description'] ?? ''
                                        ]); ?>)">
                                            Edit
                                        </button>
                                        <?php if ($lead['customer_type'] === 'trade'): ?>
                                            <?php if ($lead['verification_status'] === 'pending_admin' || $lead['verification_status'] === null): ?>
                                                <button class="btn-approve" onclick="approveTrade(<?php echo json_encode(['id' => $lead['id'], 'name' => $lead['name'], 'email' => $lead['email']]); ?>)">
                                                    Approve
                                                </button>
                                                <button class="btn-reject" onclick="showRejectModal(<?php echo json_encode(['id' => $lead['id'], 'name' => $lead['name']]); ?>)">
                                                    Reject
                                                </button>
                                            <?php elseif ($lead['verification_status'] === 'approved'): ?>
                                                <button class="btn-approve" onclick="resendToken(<?php echo json_encode(['id' => $lead['id'], 'name' => $lead['name'], 'email' => $lead['email']]); ?>)">
                                                    Resend Token
                                                </button>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        <button class="btn-delete" onclick="showDeleteModal(<?php echo json_encode(['id' => $lead['id'], 'name' => $lead['name'], 'email' => $lead['email']]); ?>)">
                                            Delete
                                        </button>
                                    </div>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($lead['created_at'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- Modals -->
    <div class="modal-overlay" id="approveModal">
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
    </div>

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
                <button class="btn-approve" onclick="saveEditedLead()" style="padding: 11px 28px; background: #4caf50; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 0.9rem; font-weight: 600; transition: all 0.3s;">Save Changes</button>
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
                <button class="btn-reject-modal" onclick="confirmDelete()">Delete Lead</button>
            </div>
        </div>
    </div>

    <script>
        let currentLeadId = null;
        let approvalJustCompleted = false;

        function approveTrade(leadData) {
            currentLeadId = leadData.id;
            document.getElementById('approveUserName').textContent = leadData.name;
            document.getElementById('approveUserEmail').textContent = leadData.email;
            document.getElementById('tokenInfo').style.display = 'none';
            document.getElementById('approveConfirmBtn').style.display = 'block';
            document.getElementById('approveModal').classList.add('active');
        }

        function resendToken(leadData) {
            currentLeadId = leadData.id;
            document.getElementById('resendUserName').textContent = leadData.name;
            document.getElementById('resendUserEmail').textContent = leadData.email;
            document.getElementById('resendTokenInfo').style.display = 'none';
            document.getElementById('resendConfirmBtn').style.display = 'block';
            document.getElementById('resendModal').classList.add('active');
        }

        function showRejectModal(leadData) {
            currentLeadId = leadData.id;
            document.getElementById('rejectUserName').textContent = leadData.name;
            document.getElementById('rejectReason').value = '';
            document.getElementById('rejectModal').classList.add('active');
        }

        function showDeleteModal(leadData) {
            currentLeadId = leadData.id;
            document.getElementById('deleteUserName').textContent = leadData.name;
            document.getElementById('deleteUserEmail').textContent = leadData.email;
            document.getElementById('deleteModal').classList.add('active');
        }

        // Edit Modal Functions
        function showEditModal(leadData) {
            currentLeadId = leadData.id;

            // Populate read-only fields
            document.getElementById('editName').value = leadData.name;
            document.getElementById('editEmail').value = leadData.email;
            document.getElementById('editPhone').value = leadData.phone;

            // Show/hide fields based on customer type
            if (leadData.customer_type === 'homeowner') {
                document.getElementById('homeownerFields').style.display = 'block';
                document.getElementById('tradeFields').style.display = 'none';

                // Populate homeowner fields
                document.getElementById('editZipCode').value = leadData.zip_code || '';
                if (leadData.fabricator) {
                    document.querySelector(`input[name="editFabricator"][value="${leadData.fabricator}"]`).checked = true;
                }
                document.getElementById('editProjectType').value = leadData.project_type || '';
                document.getElementById('editTimeline').value = leadData.timeline || '';
            } else {
                document.getElementById('homeownerFields').style.display = 'none';
                document.getElementById('tradeFields').style.display = 'block';

                // Populate trade fields
                document.getElementById('editProfession').value = leadData.profession || '';
                document.getElementById('editCompanyName').value = leadData.company_name || '';
                document.getElementById('editCity').value = leadData.city || '';
                document.getElementById('editState').value = leadData.state || '';
                if (leadData.looking_for_supplier) {
                    document.querySelector(`input[name="editSupplier"][value="${leadData.looking_for_supplier}"]`).checked = true;
                }
                document.getElementById('editProjectDescription').value = leadData.project_description || '';
            }

            document.getElementById('editModal').classList.add('active');
        }

        function closeEditModal() {
            document.getElementById('editModal').classList.remove('active');
        }

        function saveEditedLead() {
            const customerType = document.getElementById('editEmail') ?
                (document.getElementById('homeownerFields').style.display !== 'none' ? 'homeowner' : 'trade') : null;

            const updateData = {
                id: currentLeadId,
                customer_type: customerType
            };

            // Gather form data based on type
            if (customerType === 'homeowner') {
                updateData.zip_code = document.getElementById('editZipCode').value;
                updateData.fabricator = document.querySelector('input[name="editFabricator"]:checked')?.value || '';
                updateData.project_type = document.getElementById('editProjectType').value;
                updateData.timeline = document.getElementById('editTimeline').value;
            } else {
                updateData.profession = document.getElementById('editProfession').value;
                updateData.company_name = document.getElementById('editCompanyName').value;
                updateData.city = document.getElementById('editCity').value;
                updateData.state = document.getElementById('editState').value;
                updateData.looking_for_supplier = document.querySelector('input[name="editSupplier"]:checked')?.value || '';
                updateData.project_description = document.getElementById('editProjectDescription').value;
            }

            // Send to API
            const formData = new FormData();
            formData.append('action', 'update_lead');
            for (let key in updateData) {
                formData.append(key, updateData[key]);
            }

            fetch('/api/admin-api.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Lead updated successfully!');
                    closeEditModal();
                    location.reload();
                } else {
                    alert('Error updating lead: ' + (data.message || 'Unknown error'));
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Error updating lead: ' + error.message);
            });
        }

        function closeModal(modalId) {
            document.getElementById(modalId).classList.remove('active');

            // Reload page if approval was just completed
            if (approvalJustCompleted && modalId === 'approveModal') {
                location.reload();
            }

            currentLeadId = null;
            approvalJustCompleted = false;
        }

        function confirmApprove() {
            if (!currentLeadId) return;

            const formData = new FormData();
            formData.append('action', 'approve_trade_user');
            formData.append('lead_id', currentLeadId);

            // Show loading state
            document.getElementById('approveConfirmBtn').disabled = true;
            document.getElementById('approveConfirmBtn').textContent = 'Processing...';

            fetch('/api/admin-api.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Show token info
                    document.getElementById('tokenEmail').textContent = data.lead_email;
                    document.getElementById('tokenExpiry').textContent = data.expires_at;
                    document.getElementById('tokenValue').textContent = data.token;
                    document.getElementById('tokenLink').textContent = data.link;
                    document.getElementById('tokenInfo').style.display = 'block';
                    document.getElementById('approveConfirmBtn').style.display = 'none';

                    // Set flag to reload page when modal is closed
                    approvalJustCompleted = true;
                } else {
                    alert('Error: ' + data.message);
                    document.getElementById('approveConfirmBtn').disabled = false;
                    document.getElementById('approveConfirmBtn').textContent = 'Approve & Send Email';
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred while processing the request.');
                document.getElementById('approveConfirmBtn').disabled = false;
                document.getElementById('approveConfirmBtn').textContent = 'Approve & Send Email';
            });
        }

        function confirmResend() {
            if (!currentLeadId) return;

            const formData = new FormData();
            formData.append('action', 'approve_trade_user');
            formData.append('lead_id', currentLeadId);

            // Show loading state
            document.getElementById('resendConfirmBtn').disabled = true;
            document.getElementById('resendConfirmBtn').textContent = 'Processing...';

            fetch('/api/admin-api.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Show token info
                    document.getElementById('resendTokenEmail').textContent = data.lead_email;
                    document.getElementById('resendTokenExpiry').textContent = data.expires_at;
                    document.getElementById('resendTokenValue').textContent = data.token;
                    document.getElementById('resendTokenLink').textContent = data.link;
                    document.getElementById('resendTokenInfo').style.display = 'block';
                    document.getElementById('resendConfirmBtn').style.display = 'none';

                    // Keep modal open - don't auto-reload
                } else {
                    alert('Error: ' + data.message);
                    document.getElementById('resendConfirmBtn').disabled = false;
                    document.getElementById('resendConfirmBtn').textContent = 'Resend Token';
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred while processing the request.');
                document.getElementById('resendConfirmBtn').disabled = false;
                document.getElementById('resendConfirmBtn').textContent = 'Resend Token';
            });
        }

        function confirmReject() {
            if (!currentLeadId) return;

            const reason = document.getElementById('rejectReason').value;

            const formData = new FormData();
            formData.append('action', 'reject_trade_user');
            formData.append('lead_id', currentLeadId);
            formData.append('reason', reason);

            fetch('/api/admin-api.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Trade user rejected.');
                    location.reload();
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred while processing the request.');
            });

            closeModal('rejectModal');
        }

        function confirmDelete() {
            if (!currentLeadId) return;

            const formData = new FormData();
            formData.append('action', 'delete_user');
            formData.append('lead_id', currentLeadId);

            fetch('/api/admin-api.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Lead deleted successfully. Email mapping has been cleared.');
                    location.reload();
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred while processing the request.');
            });

            closeModal('deleteModal');
        }

        // Close modal when clicking outside of it
        document.querySelectorAll('.modal-overlay').forEach(modal => {
            modal.addEventListener('click', function(e) {
                if (e.target === this) {
                    this.classList.remove('active');
                    currentLeadId = null;
                }
            });
        });

        // Toggle filter visibility
        function toggleFilters(event) {
            event.preventDefault();
            const container = document.getElementById('filtersContainer');
            if (container) {
                container.classList.toggle('collapsed');
                localStorage.setItem('filtersCollapsed', container.classList.contains('collapsed'));
            }
        }

        // Restore filter state on page load
        document.addEventListener('DOMContentLoaded', function() {
            const container = document.getElementById('filtersContainer');
            if (container && localStorage.getItem('filtersCollapsed') === 'true') {
                container.classList.add('collapsed');
            }
        });
    </script>
    <script src="/admin/js/lead-filters.js"></script>
</body>
</html>
