<?php
require_once 'config.php';
require_once 'auth.php';

// Check if user is admin
if (!isLoggedIn() || !hasRole('admin')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized - Admin access required']);
    exit;
}

require_once __DIR__ . '/includes/audit_query.php';
require_once __DIR__ . '/includes/audit_retention.php';
if (empty($_SESSION['audit_purge_csrf'])) $_SESSION['audit_purge_csrf'] = bin2hex(random_bytes(32));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['action'] ?? '') !== 'purge_audit' || !hash_equals($_SESSION['audit_purge_csrf'], (string) ($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        exit('Session expired. Reload the audit page and try again.');
    }
    $referenceTime = $_SESSION['audit_purge_reference'] ?? null;
    if (!$referenceTime || !hash_equals($referenceTime, (string) ($_POST['purge_reference'] ?? ''))) {
        http_response_code(400);
        exit('Reload the audit page to preview expired records before purging.');
    }
    unset($_SESSION['audit_purge_reference']);
    $_SESSION['audit_purge_csrf'] = bin2hex(random_bytes(32));
    try {
        $purged = dimsPurgeAudit($conn, true, $referenceTime);
        $_SESSION['audit_purge_message'] = $purged['deleted_count'] . ' audit records older than ' . $purged['cutoff'] . ' UTC were permanently deleted.';
    } catch (Throwable $error) {
        error_log('Manual audit purge failed: ' . $error->getMessage());
        $_SESSION['audit_purge_message'] = 'The purge did not complete. Earlier batches may have completed; reload to see the remaining count.';
    }
    header('Location: logs.php', true, 303);
    exit;
}
$purgeMessage = $_SESSION['audit_purge_message'] ?? '';
unset($_SESSION['audit_purge_message']);
$_SESSION['audit_purge_reference'] = gmdate('Y-m-d H:i:s');
$purgePreview = dimsPurgeAudit($conn, false, $_SESSION['audit_purge_reference']);
try {
    $filters = dimsAuditQuery($_GET);
} catch (InvalidArgumentException $error) {
    http_response_code(400);
    exit(htmlspecialchars($error->getMessage(), ENT_QUOTES, 'UTF-8'));
}
$action_filter = (string) ($_GET['action'] ?? '');
$user_filter = (string) ($_GET['user'] ?? '');
$date_from = (string) ($_GET['date_from'] ?? '');
$date_to = (string) ($_GET['date_to'] ?? '');
$search = (string) ($_GET['search'] ?? '');
$sort = $filters['sort'];
$order = $filters['order'];
$page = max(1, (int) ($_GET['page'] ?? 1));
$per_page = 50;
$offset = ($page - 1) * $per_page;
$where_clause = $filters['where'] ? 'WHERE ' . implode(' AND ', $filters['where']) : '';
$params = $filters['params'];
$param_types = $filters['types'];
$count_stmt = $conn->prepare('SELECT COUNT(*) FROM activity_logs al LEFT JOIN users u ON u.id=al.user_id ' . $where_clause);
if ($params) $count_stmt->bind_param($param_types, ...$params);
$count_stmt->execute();
$total_records = (int) $count_stmt->get_result()->fetch_row()[0];
$count_stmt->close();
$total_pages = (int) ceil($total_records / $per_page);
$sort_expression = $filters['sort_expression'];
$stmt = $conn->prepare("SELECT al.*,COALESCE(al.actor_name,u.username,'Unknown') username FROM activity_logs al LEFT JOIN users u ON u.id=al.user_id $where_clause ORDER BY $sort_expression $order,al.id $order LIMIT ? OFFSET ?");
$bind_params = array_merge($params, [$per_page,$offset]);
$stmt->bind_param($param_types . 'ii', ...$bind_params);
$stmt->execute();
$logs = $stmt->get_result();

// Get unique action types for filter dropdown
$actions_result = $conn->query("SELECT DISTINCT action_type FROM activity_logs ORDER BY action_type");
$actions = [];
while ($action = $actions_result->fetch_assoc()) {
    $actions[] = $action['action_type'];
}

// Get users for filter dropdown
$users_result = $conn->query("SELECT DISTINCT al.user_id, COALESCE(al.actor_name,u.username,'System') username FROM activity_logs al
                              LEFT JOIN users u ON al.user_id = u.id
                              ORDER BY username");
$users = [];
while ($user = $users_result->fetch_assoc()) {
    $users[] = $user;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Activity Logs - DIMS</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #1a1a1a;
            color: #e0e0e0;
            padding: 20px;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
        }

        h1 {
            color: #d4af37;
            margin-bottom: 30px;
            font-size: 32px;
        }

        .filters-section {
            background-color: #2a2a2a;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 30px;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
        }

        .filter-group label {
            font-size: 12px;
            color: #999;
            margin-bottom: 5px;
            text-transform: uppercase;
            font-weight: 600;
        }

        .filter-group input,
        .filter-group select {
            padding: 10px;
            border: 1px solid #444;
            background-color: #1a1a1a;
            color: #e0e0e0;
            border-radius: 4px;
            font-size: 14px;
        }

        .filter-group input::placeholder {
            color: #666;
        }

        .filter-group input:focus,
        .filter-group select:focus {
            outline: none;
            border-color: #d4af37;
            background-color: #222;
        }

        .filter-buttons {
            display: flex;
            gap: 10px;
            grid-column: 1 / -1;
            justify-content: flex-start;
        }

        button {
            padding: 10px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s ease;
            font-size: 14px;
        }

        .btn-filter {
            background-color: #d4af37;
            color: #1a1a1a;
        }

        .btn-filter:hover {
            background-color: #e5c158;
            transform: translateY(-2px);
        }

        .btn-reset {
            background-color: #444;
            color: #e0e0e0;
        }

        .btn-reset:hover {
            background-color: #555;
        }

        .logs-table {
            width: 100%;
            border-collapse: collapse;
            background-color: #2a2a2a;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.3);
        }

        .logs-table thead {
            background-color: #1a1a1a;
            border-bottom: 2px solid #444;
        }

        .logs-table th {
            padding: 15px;
            text-align: left;
            color: #d4af37;
            font-weight: 600;
            font-size: 13px;
            text-transform: uppercase;
            cursor: pointer;
        }

        .logs-table th:hover {
            background-color: #333;
        }

        .logs-table th a {
            color: #d4af37;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .logs-table td {
            padding: 12px 15px;
            border-bottom: 1px solid #444;
            font-size: 13px;
        }

        .logs-table tbody tr:hover {
            background-color: #333;
        }

        .action-badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
        }

        .action-add { background-color: #2d5016; color: #7cfc00; }
        .action-edit { background-color: #1a4d6d; color: #00bfff; }
        .action-delete { background-color: #5c1a1a; color: #ff6b6b; }
        .action-mark { background-color: #4d3e1a; color: #ffd700; }
        .action-upload { background-color: #3d2d4d; color: #da70d6; }
        .action-lock { background-color: #1a3d3d; color: #20b2aa; }
        .action-other { background-color: #444; color: #bbb; }

        .timestamp {
            color: #999;
            font-size: 12px;
        }

        .username {
            color: #d4af37;
            font-weight: 600;
        }

        .sku-code {
            color: #7cfc00;
            font-weight: 600;
            font-family: 'Courier New', monospace;
            min-width: 120px;
            white-space: nowrap;
        }

        .logs-table td.sku-cell {
            min-width: 130px;
            white-space: nowrap;
        }

        .description {
            color: #ccc;
            max-width: 300px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .pagination {
            margin-top: 30px;
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 10px;
        }

        .pagination a,
        .pagination span {
            padding: 8px 12px;
            border: 1px solid #444;
            border-radius: 4px;
            cursor: pointer;
            text-decoration: none;
            color: #e0e0e0;
            background-color: #2a2a2a;
            transition: all 0.3s ease;
        }

        .pagination a:hover {
            background-color: #d4af37;
            color: #1a1a1a;
            border-color: #d4af37;
        }

        .pagination .current {
            background-color: #d4af37;
            color: #1a1a1a;
            border-color: #d4af37;
            font-weight: 600;
        }

        .pagination .disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .stats {
            color: #999;
            margin-bottom: 20px;
            font-size: 13px;
        }

        .no-records {
            text-align: center;
            padding: 40px;
            color: #666;
        }

        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.8);
        }

        .modal.show {
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .modal-content {
            background-color: #2a2a2a;
            padding: 30px;
            border-radius: 8px;
            max-width: 600px;
            max-height: 80vh;
            overflow-y: auto;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.5);
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            border-bottom: 1px solid #444;
            padding-bottom: 15px;
        }

        .modal-header h2 {
            color: #d4af37;
            margin: 0;
        }

        .close-btn {
            background: none;
            border: none;
            color: #d4af37;
            font-size: 24px;
            cursor: pointer;
            padding: 0;
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .close-btn:hover {
            color: #e5c158;
        }

        .modal-body {
            color: #e0e0e0;
            line-height: 1.6;
        }

        .modal-body label {
            color: #d4af37;
            font-weight: 600;
            margin-top: 15px;
            display: block;
        }

        .modal-body pre {
            background-color: #1a1a1a;
            padding: 12px;
            border-radius: 4px;
            overflow-x: auto;
            border: 1px solid #444;
            margin-top: 5px;
            font-size: 12px;
            color: #7cfc00;
        }

        .view-details-btn {
            background-color: #d4af37;
            color: #1a1a1a;
            padding: 4px 8px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .view-details-btn:hover {
            background-color: #e5c158;
        }
    </style>
</head>
<body>
<?php require_once 'includes/navigation.php'; ?>

    <div class="container">
        <h1>📋 Activity Logs</h1>
        <?php if ($purgeMessage !== ''): ?><p role="status"><?php echo htmlspecialchars($purgeMessage, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
        <form method="post" action="logs.php" style="margin-bottom:20px" onsubmit="if (!confirm('Permanently delete the audit records older than three years shown below? This cannot be undone.')) return false; this.querySelector('button').disabled = true;">
            <input type="hidden" name="action" value="purge_audit">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['audit_purge_csrf'], ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="purge_reference" value="<?php echo htmlspecialchars($_SESSION['audit_purge_reference'], ENT_QUOTES, 'UTF-8'); ?>">
            <p><?php echo (int) $purgePreview['expired_count']; ?> records older than <?php echo htmlspecialchars($purgePreview['cutoff'], ENT_QUOTES, 'UTF-8'); ?> UTC are eligible. This applies to all audit logs, regardless of the filters below.</p>
            <button class="btn-reset" type="submit" <?php echo $purgePreview['expired_count'] === 0 ? 'disabled' : ''; ?>>Purge logs older than 3 years</button>
        </form>
        <p>Timestamps are shown in UTC. <a class="btn-filter" href="export_audit.php?<?php echo htmlspecialchars(http_build_query(array_intersect_key($_GET, array_flip(['action','user','module','entity_id','actor_type','source','outcome','operation_id','date_from','date_to','search','sort','order']))), ENT_QUOTES, 'UTF-8'); ?>">Export CSV</a></p>

        <div class="filters-section">
            <div class="filter-group">
                <label>Search (SKU, Description, User)</label>
                <input type="text" id="search" placeholder="Enter search term..." value="<?php echo htmlspecialchars($search); ?>">
            </div>

            <div class="filter-group">
                <label>Action Type</label>
                <select id="action">
                    <option value="">All Actions</option>
                    <?php foreach ($actions as $action): ?>
                        <option value="<?php echo htmlspecialchars($action, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $action === $action_filter ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $action)), ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-group">
                <label>User</label>
                <select id="user">
                    <option value="">All Users</option>
                    <?php foreach ($users as $user): ?>
                        <option value="<?php echo $user['user_id']; ?>" <?php echo $user['user_id'] == $user_filter ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($user['username'] ?? 'Unknown'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-group">
                <label>From Date</label>
                <input type="date" id="date_from" value="<?php echo htmlspecialchars($date_from); ?>">
            </div>

            <div class="filter-group">
                <label>To Date</label>
                <input type="date" id="date_to" value="<?php echo htmlspecialchars($date_to); ?>">
            </div>

            <?php foreach (['module'=>'Module / table','entity_id'=>'Record ID','actor_type'=>'Actor type','source'=>'Source','outcome'=>'Outcome','operation_id'=>'Operation ID'] as $key=>$label): ?>
            <div class="filter-group"><label><?php echo $label; ?></label><input id="<?php echo $key; ?>" value="<?php echo htmlspecialchars((string) ($_GET[$key] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"></div>
            <?php endforeach; ?>
            <div class="filter-buttons">
                <button class="btn-filter" onclick="applyFilters()">🔍 Filter</button>
                <button class="btn-reset" onclick="resetFilters()">↻ Reset</button>
            </div>
        </div>

        <div class="stats">
            Showing <?php echo min($per_page, $total_records); ?> of <?php echo $total_records; ?> records
            (Page <?php echo $page; ?> of <?php echo max(1, $total_pages); ?>)
        </div>

        <?php if ($logs->num_rows > 0): ?>
            <table class="logs-table">
                <thead>
                    <tr>
                        <th><a href="?<?php echo buildSortLink('created_at'); ?>">Timestamp</a></th>
                        <th><a href="?<?php echo buildSortLink('user_id'); ?>">User</a></th>
                        <th><a href="?<?php echo buildSortLink('action_type'); ?>">Action</a></th>
                        <th><a href="?<?php echo buildSortLink('sku_code'); ?>">SKU/Code</a></th>
                        <th>Description</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($log = $logs->fetch_assoc()): ?>
                        <tr>
                            <td class="timestamp"><?php echo date('Y-m-d H:i:s', strtotime($log['created_at'])); ?></td>
                            <td class="username"><?php echo htmlspecialchars($log['username'] ?? 'Unknown'); ?></td>
                            <td>
                                <span class="action-badge action-<?php echo htmlspecialchars(str_replace('_', '-', explode('_', $log['action_type'])[0]), ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $log['action_type'])), ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </td>
                            <td class="sku-code sku-cell"><?php echo htmlspecialchars($log['sku_code'] ?? '-'); ?></td>
                            <td class="description"><?php echo htmlspecialchars($log['description']); ?></td>
                            <td>
                                <?php if ($log['old_values'] || $log['new_values'] || $log['related_context']): ?>
                                    <button class="view-details-btn" onclick="showDetails(<?php echo $log['id']; ?>)">View</button>
                                <?php else: ?>
                                    <span style="color: #666;">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>

            <?php if ($total_pages > 1): ?>
                <div class="pagination">
                    <?php if ($page > 1): ?>
                        <a href="?page=1<?php echo buildQueryParams(); ?>">« First</a>
                        <a href="?page=<?php echo $page - 1; ?><?php echo buildQueryParams(); ?>">‹ Previous</a>
                    <?php else: ?>
                        <span class="disabled">« First</span>
                        <span class="disabled">‹ Previous</span>
                    <?php endif; ?>

                    <?php
                    $start_page = max(1, $page - 2);
                    $end_page = min($total_pages, $page + 2);
                    if ($start_page > 1): ?>
                        <span>...</span>
                    <?php endif;

                    for ($i = $start_page; $i <= $end_page; $i++):
                        if ($i === $page):
                            echo '<span class="current">' . $i . '</span>';
                        else:
                            echo '<a href="?page=' . $i . htmlspecialchars(buildQueryParams()) . '">' . $i . '</a>';
                        endif;
                    endfor;

                    if ($end_page < $total_pages): ?>
                        <span>...</span>
                    <?php endif; ?>

                    <?php if ($page < $total_pages): ?>
                        <a href="?page=<?php echo $page + 1; ?><?php echo buildQueryParams(); ?>">Next ›</a>
                        <a href="?page=<?php echo $total_pages; ?><?php echo buildQueryParams(); ?>">Last »</a>
                    <?php else: ?>
                        <span class="disabled">Next ›</span>
                        <span class="disabled">Last »</span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="no-records">
                📭 No activity logs found matching your filters.
            </div>
        <?php endif; ?>
    </div>

    <!-- Details Modal -->
    <div id="detailsModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Activity Details</h2>
                <button class="close-btn" onclick="closeModal()">×</button>
            </div>
            <div class="modal-body" id="modalBody">
                <!-- Populated by JavaScript -->
            </div>
        </div>
    </div>

    <script>
        // Store log details for modal
        const logDetails = {};

        <?php
        $logs->data_seek(0);
        while ($log = $logs->fetch_assoc()):
            $details = [
                'action' => $log['action_type'],
                'entity' => $log['entity_type'],
                'sku' => $log['sku_code'],
                'description' => $log['description'],
                'old_values' => $log['old_values'],
                'new_values' => $log['new_values'],
                'ip' => $log['ip_address'],
                'timestamp' => $log['created_at'],
                'actor_type' => $log['actor_type'], 'source' => $log['source'], 'outcome' => $log['outcome'], 'operation_id' => $log['operation_id'], 'related_context' => $log['related_context']
            ];
        ?>
            logDetails[<?php echo $log['id']; ?>] = <?php echo json_encode($details, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE); ?>;
        <?php endwhile; ?>

        function showDetails(logId) {
            const details = logDetails[logId];
            if (!details) return;

            const body = document.getElementById('modalBody');
            body.replaceChildren();
            const decode = value => {
                try {
                    const parsed = JSON.parse(value || '{}');
                    return parsed && typeof parsed === 'object' ? parsed : {value: parsed};
                } catch { return {value}; }
            };
            if (details.old_values || details.new_values) {
                const before = decode(details.old_values);
                const after = decode(details.new_values);
                const table = document.createElement('table');
                table.className = 'logs-table';
                const header = table.insertRow();
                for (const label of ['Field', 'Before', 'After']) {
                    const cell = document.createElement('th');
                    cell.textContent = label;
                    header.appendChild(cell);
                }
                for (const field of new Set([...Object.keys(before), ...Object.keys(after)])) {
                    const row = table.insertRow();
                    for (const value of [field, before[field], after[field]]) {
                        const cell = row.insertCell();
                        cell.textContent = value === undefined ? '—' : JSON.stringify(value);
                    }
                }
                body.appendChild(table);
            }
            for (const [key, value] of Object.entries(details)) {
                if (key === 'old_values' || key === 'new_values') continue;
                if (value === null || value === '') continue;
                const label = document.createElement('label');
                label.textContent = key.replaceAll('_', ' ');
                const content = document.createElement('pre');
                let displayed = value;
                if (['old_values', 'new_values', 'related_context'].includes(key)) {
                    try { displayed = JSON.stringify(JSON.parse(value), null, 2); } catch {}
                }
                content.textContent = String(displayed);
                body.append(label, content);
            }
            document.getElementById('detailsModal').classList.add('show');
        }

        function closeModal() {
            document.getElementById('detailsModal').classList.remove('show');
        }

        function applyFilters() {
            const search = document.getElementById('search').value;
            const action = document.getElementById('action').value;
            const user = document.getElementById('user').value;
            const dateFrom = document.getElementById('date_from').value;
            const dateTo = document.getElementById('date_to').value;

            let url = '?page=1';
            if (search) url += '&search=' + encodeURIComponent(search);
            if (action) url += '&action=' + encodeURIComponent(action);
            if (user) url += '&user=' + encodeURIComponent(user);
            if (dateFrom) url += '&date_from=' + encodeURIComponent(dateFrom);
            if (dateTo) url += '&date_to=' + encodeURIComponent(dateTo);

            for (const key of ['module','entity_id','actor_type','source','outcome','operation_id']) {
                const value = document.getElementById(key).value;
                if (value) url += '&' + key + '=' + encodeURIComponent(value);
            }
            window.location.href = url;
        }

        function resetFilters() {
            window.location.href = '?';
        }

        // Close modal when clicking outside
        document.getElementById('detailsModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });
    </script>
</body>
</html>

<?php
function buildSortLink($column) {
    global $sort, $order;
    $params = $_GET;
    unset($params['page']);
    $params['sort'] = $column;
    $params['order'] = $sort === $column && $order === 'ASC' ? 'DESC' : 'ASC';
    return htmlspecialchars(http_build_query($params), ENT_QUOTES, 'UTF-8');
}

function buildQueryParams() {
    $params = $_GET;
    unset($params['page']);
    return $params ? '&amp;' . htmlspecialchars(http_build_query($params), ENT_QUOTES, 'UTF-8') : '';
}
?>
