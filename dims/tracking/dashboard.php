<?php
/**
 * Freight Tracking Dashboard
 * Live board view with all shipments
 */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/container_filter.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/status-colors.php';
require_once __DIR__ . '/includes/findteu.php';
require_once __DIR__ . '/includes/findteu_ui.php';

// Check auth
requireLogin();
if (empty($_SESSION['findteu_csrf'])) $_SESSION['findteu_csrf'] = bin2hex(random_bytes(32));

// Get page from query
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;

// Get filter parameters
$filters = [];
$filters['search'] = isset($_GET['search']) ? trim($_GET['search']) : '';
$containers = dimsGetContainerFilterOptions($conn);
$selected_container = dimsFindContainerFilterOption($containers, intval($_GET['container_id'] ?? 0));
$filters['container_id'] = (int) ($selected_container['id'] ?? 0);
$filters['status'] = isset($_GET['status']) ? trim($_GET['status']) : 'all';
$filters['on_time'] = isset($_GET['on_time']) ? trim($_GET['on_time']) : 'all';
$filters['origin_port'] = isset($_GET['origin_port']) ? trim($_GET['origin_port']) : '';
$filters['origin_country'] = isset($_GET['origin_country']) ? trim($_GET['origin_country']) : '';
$filters['destination_port'] = isset($_GET['destination_port']) ? trim($_GET['destination_port']) : '';
$filters['destination_country'] = isset($_GET['destination_country']) ? trim($_GET['destination_country']) : '';
$filters['eta_from'] = isset($_GET['eta_from']) ? trim($_GET['eta_from']) : '';
$filters['eta_to'] = isset($_GET['eta_to']) ? trim($_GET['eta_to']) : '';

// Get tracking records with filters
$result = getAllTrackingRecords($conn, $page, 10, $filters);
$records = $result['records'];
$total_pages = $result['total_pages'];
$total_records = $result['total'];
$active_filters = $result['active_filters'];
$findteu_synced = [];
$findteu_result = $conn->query("SELECT DISTINCT freight_id FROM freight_tracking_sync_runs WHERE status = 'success'");
while ($findteu_row = $findteu_result->fetch_assoc()) $findteu_synced[(int)$findteu_row['freight_id']] = true;

// Add status colors
foreach ($records as &$record) {
    if ($record['status']) {
        $status_info = getStatusColor($record['status']);
        $record['status_color'] = $status_info['color'];
        $record['status_label'] = $status_info['label'];
    } else {
        $record['status_color'] = '#ccc';
        $record['status_label'] = 'No Status';
    }
}
unset($record); // Break reference to last element
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Freight Tracking - Live Board</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/tracking.css">
</head>
<body>
<?php
$user = getCurrentUser();
require_once __DIR__ . '/../includes/navigation.php';
?>

    <div class="container">
        <div class="tracking-header">
            <h1>Freight Tracking Live Board</h1>
            <div class="tracking-controls">
                <?php if (hasAnyRole(['admin', 'manager'])): ?>
                    <a href="update.php" class="btn" style="padding: 8px 15px;">+ New Update</a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Filters Form -->
        <form method="GET" action="dashboard.php" class="filters-form">
            <div class="filter-row">
                <div class="filter-group">
                    <input type="text" name="search" placeholder="Search Freight #..." value="<?php echo htmlspecialchars($filters['search']); ?>">
                </div>

                <div class="filter-group">
                    <?php dimsRenderContainerFilter($containers, $selected_container, 'tracking_container'); ?>
                </div>

                <div class="filter-group">
                    <select name="status">
                        <option value="all" <?php echo $filters['status'] === 'all' ? 'selected' : ''; ?>>All Statuses</option>
                        <?php foreach ($STATUS_COLORS as $tracking_status => $status_info): ?>
                            <option value="<?php echo $tracking_status; ?>" <?php echo $filters['status'] === $tracking_status ? 'selected' : ''; ?>><?php echo htmlspecialchars($status_info['label'], ENT_QUOTES, 'UTF-8'); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-group">
                    <select name="on_time">
                        <option value="all" <?php echo $filters['on_time'] === 'all' ? 'selected' : ''; ?>>All Shipments</option>
                        <option value="Y" <?php echo $filters['on_time'] === 'Y' ? 'selected' : ''; ?>>On Time</option>
                        <option value="N" <?php echo $filters['on_time'] === 'N' ? 'selected' : ''; ?>>Delayed</option>
                    </select>
                </div>

                <div class="filter-group">
                    <button type="submit" class="btn btn-primary">Apply Filters</button>
                    <a href="dashboard.php" class="btn btn-secondary">Clear</a>
                </div>
            </div>

            <!-- Additional Filters Row -->
            <div class="filter-row filter-row-additional">
                <div class="filter-group">
                    <input type="text" name="origin_port" placeholder="Origin Port..." value="<?php echo htmlspecialchars($filters['origin_port']); ?>">
                </div>

                <div class="filter-group">
                    <input type="text" name="origin_country" placeholder="Origin Country..." value="<?php echo htmlspecialchars($filters['origin_country']); ?>">
                </div>

                <div class="filter-group">
                    <input type="text" name="destination_port" placeholder="Destination Port..." value="<?php echo htmlspecialchars($filters['destination_port']); ?>">
                </div>

                <div class="filter-group">
                    <input type="text" name="destination_country" placeholder="Destination Country..." value="<?php echo htmlspecialchars($filters['destination_country']); ?>">
                </div>

                <div class="filter-group filter-date">
                    <label for="eta_from">ETD From:</label>
                    <input type="date" id="eta_from" name="eta_from" value="<?php echo htmlspecialchars($filters['eta_from']); ?>">
                </div>

                <div class="filter-group filter-date">
                    <label for="eta_to">ETD To:</label>
                    <input type="date" id="eta_to" name="eta_to" value="<?php echo htmlspecialchars($filters['eta_to']); ?>">
                </div>
            </div>

            <?php if ($active_filters > 0): ?>
                <div class="filter-badges">
                    Active Filters:
                    <?php if (!empty($filters['search'])): ?>
                        <span class="filter-badge">Search: <?php echo htmlspecialchars($filters['search']); ?> <a href="?<?php echo http_build_query(array_merge($_GET, ['search' => ''])); ?>">×</a></span>
                    <?php endif; ?>
                    <?php if ($selected_container !== null): ?>
                        <span class="filter-badge">Container: <?php echo htmlspecialchars($selected_container['container_number'], ENT_QUOTES, 'UTF-8'); ?> <a href="?<?php echo http_build_query(array_merge($_GET, ['container_id' => ''])); ?>">×</a></span>
                    <?php endif; ?>
                    <?php if ($filters['status'] !== 'all'): ?>
                        <span class="filter-badge">Status: <?php echo htmlspecialchars($filters['status']); ?> <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'all'])); ?>">×</a></span>
                    <?php endif; ?>
                    <?php if ($filters['on_time'] !== 'all'): ?>
                        <span class="filter-badge">On-Time: <?php echo $filters['on_time'] === 'Y' ? 'Yes' : 'No'; ?> <a href="?<?php echo http_build_query(array_merge($_GET, ['on_time' => 'all'])); ?>">×</a></span>
                    <?php endif; ?>
                    <?php if (!empty($filters['origin_port'])): ?>
                        <span class="filter-badge">Origin Port: <?php echo htmlspecialchars($filters['origin_port']); ?> <a href="?<?php echo http_build_query(array_merge($_GET, ['origin_port' => ''])); ?>">×</a></span>
                    <?php endif; ?>
                    <?php if (!empty($filters['origin_country'])): ?>
                        <span class="filter-badge">Origin Country: <?php echo htmlspecialchars($filters['origin_country']); ?> <a href="?<?php echo http_build_query(array_merge($_GET, ['origin_country' => ''])); ?>">×</a></span>
                    <?php endif; ?>
                    <?php if (!empty($filters['destination_port'])): ?>
                        <span class="filter-badge">Dest Port: <?php echo htmlspecialchars($filters['destination_port']); ?> <a href="?<?php echo http_build_query(array_merge($_GET, ['destination_port' => ''])); ?>">×</a></span>
                    <?php endif; ?>
                    <?php if (!empty($filters['destination_country'])): ?>
                        <span class="filter-badge">Dest Country: <?php echo htmlspecialchars($filters['destination_country']); ?> <a href="?<?php echo http_build_query(array_merge($_GET, ['destination_country' => ''])); ?>">×</a></span>
                    <?php endif; ?>
                    <?php if (!empty($filters['eta_from'])): ?>
                        <span class="filter-badge">ETD From: <?php echo htmlspecialchars($filters['eta_from']); ?> <a href="?<?php echo http_build_query(array_merge($_GET, ['eta_from' => ''])); ?>">×</a></span>
                    <?php endif; ?>
                    <?php if (!empty($filters['eta_to'])): ?>
                        <span class="filter-badge">ETD To: <?php echo htmlspecialchars($filters['eta_to']); ?> <a href="?<?php echo http_build_query(array_merge($_GET, ['eta_to' => ''])); ?>">×</a></span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </form>

        <!-- Results Count -->
        <div class="results-count">
            Showing <?php echo number_format($total_records); ?> shipment<?php echo $total_records !== 1 ? 's' : ''; ?>
            <?php if ($active_filters > 0): ?>
                (<?php echo $active_filters; ?> filter<?php echo $active_filters !== 1 ? 's' : ''; ?> active)
            <?php endif; ?>
        </div>

        <div class="board-container">
            <?php if (empty($records)): ?>
                <div class="empty-state">
                    <p>No freight tracking records found.</p>
                    <?php if (hasAnyRole(['admin', 'manager'])): ?>
                        <p><a href="update.php" style="color: #007bff;">Add the first tracking update</a></p>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <table class="tracking-table">
                    <thead>
                        <tr>
                            <th>Freight #</th>
                            <th>Origin</th>
                            <!-- <th>Destination</th>
                            <th>Current Location</th> -->
                            <th>Carrier</th>
                            <th>Status</th>
                            <th>ETD</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($records as $row_index => $record): ?>
                            <tr data-freight-id="<?php echo $record['freight_id']; ?>" data-row-index="<?php echo $row_index; ?>">
                                <td>
                                    <a href="detail.php?id=<?php echo $record['freight_id']; ?>" class="freight-link">
                                        <?php echo htmlspecialchars($record['container_number'], ENT_QUOTES, 'UTF-8'); ?>
                                    </a>
                                </td>
                                <td>
                                    <?php if ($record['origin_port']): ?>
                                        <?php echo htmlspecialchars($record['origin_port'], ENT_QUOTES, 'UTF-8'); ?><?php echo $record['origin_country'] ? ',' : ''; ?><br>
                                        <?php echo $record['origin_country'] ? htmlspecialchars($record['origin_country'], ENT_QUOTES, 'UTF-8') : ''; ?>
                                    <?php elseif ($record['origin_country']): ?>
                                        <?php echo htmlspecialchars($record['origin_country'], ENT_QUOTES, 'UTF-8'); ?>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <!-- <td>
                                    <?php //echo $record['destination_port'] ? htmlspecialchars($record['destination_port'], ENT_QUOTES, 'UTF-8') . ',' : '-'; ?><br>
                                    <?php //echo $record['destination_country'] ? htmlspecialchars($record['destination_country'], ENT_QUOTES, 'UTF-8') : ''; ?>
                                </td> -->
                                <!-- <td>
                                    <?php //if ($record['city'] === 'At Sea'): ?>
                                        <span class="at-sea">At Sea</span>
                                    <?php //elseif ($record['city']): ?>
                                        <?php //echo htmlspecialchars($record['city'], ENT_QUOTES, 'UTF-8'); ?>,<br>
                                        <?php //echo $record['state'] ? htmlspecialchars($record['state'], ENT_QUOTES, 'UTF-8') : ''; ?><?php //echo $record['location_country'] ? ', ' . htmlspecialchars($record['location_country'], ENT_QUOTES, 'UTF-8') : ''; ?>
                                    <?php //else: ?>
                                        -
                                    <?php //endif; ?>
                                </td> -->
                                <td>
                                    <?php echo $record['vendor'] ? htmlspecialchars($record['vendor'], ENT_QUOTES, 'UTF-8') : '-'; ?>
                                </td>
                                <td>
                                    <span class="status-badge" style="background-color: <?php echo $record['status_color']; ?>; color: white;">
                                        <?php echo $record['status_label']; ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($record['eta_date']): ?>
                                        <?php echo date($record['eta_time'] ? 'm/d/y H:i' : 'm/d/y', strtotime($record['eta_date'] . ($record['eta_time'] ? ' ' . $record['eta_time'] : ''))); ?>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <a href="detail.php?id=<?php echo $record['freight_id']; ?>" class="btn-small">View</a>
                                        <?php if (hasRole('admin') || (hasRole('manager') && !trackingStatusLocksUpdates($record['status'] ?? ''))): ?>
                                            <a href="update.php?freight_id=<?php echo $record['freight_id']; ?>" class="btn-small">Update</a>
                                        <?php endif; ?>
                                        <?php if (hasAnyRole(['admin', 'manager'])): ?>
                                            <button type="button" class="btn-small btn-findteu" data-findteu-sync="<?php echo (int)$record['freight_id']; ?>"<?php echo isFindTeuContainerNumber($record['container_number']) ? '' : ' disabled title="A valid four-letter, seven-digit container number is required"'; ?>>Sync FindTEU</button>
                                        <?php endif; ?>
                                        <button type="button" class="btn-small btn-findteu" data-findteu-details="<?php echo (int)$record['freight_id']; ?>"<?php echo isset($findteu_synced[(int)$record['freight_id']]) ? '' : ' hidden'; ?>>More Details</button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                    <?php
                    // Build query string with filters
                    $query_params = $_GET;
                    function buildPaginationUrl($page_num, $params) {
                        $params['page'] = $page_num;
                        return '?' . http_build_query($params);
                    }
                    ?>
                    <div class="pagination">
                        <?php if ($page > 1): ?>
                            <a href="<?php echo buildPaginationUrl(1, $query_params); ?>">« First</a>
                            <a href="<?php echo buildPaginationUrl($page - 1, $query_params); ?>">‹ Prev</a>
                        <?php else: ?>
                            <span class="disabled">« First</span>
                            <span class="disabled">‹ Prev</span>
                        <?php endif; ?>

                        <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                            <?php if ($i === $page): ?>
                                <span class="active"><?php echo $i; ?></span>
                            <?php else: ?>
                                <a href="<?php echo buildPaginationUrl($i, $query_params); ?>"><?php echo $i; ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>

                        <?php if ($page < $total_pages): ?>
                            <a href="<?php echo buildPaginationUrl($page + 1, $query_params); ?>">Next ›</a>
                            <a href="<?php echo buildPaginationUrl($total_pages, $query_params); ?>">Last »</a>
                        <?php else: ?>
                            <span class="disabled">Next ›</span>
                            <span class="disabled">Last »</span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <div class="last-updated">
                    Last updated: <?php echo date('m/d/y g:i A'); ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php renderFindTeuInterface($_SESSION['findteu_csrf']); ?>

</body>
</html>
