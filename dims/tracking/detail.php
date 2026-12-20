<?php
/**
 * Freight Detail & Timeline View
 * Shows complete tracking history for a shipment
 */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/status-colors.php';
require_once __DIR__ . '/includes/findteu.php';
require_once __DIR__ . '/includes/findteu_ui.php';

// Check auth
requireLogin();
if (empty($_SESSION['findteu_csrf'])) $_SESSION['findteu_csrf'] = bin2hex(random_bytes(32));

$freight_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$freight_id) {
    header('Location: dashboard.php');
    exit;
}

// Freight remains the source for container information even after tracking starts.
$stmt = $conn->prepare("SELECT * FROM shipping_freight WHERE id = ?");
$stmt->bind_param("i", $freight_id);
$stmt->execute();
$freight = $stmt->get_result()->fetch_assoc();
$stmt->close();


// code by sonia Oct2,2026
// Get all supplier names associated with this freight
$stmt = $conn->prepare("
    SELECT s.supplier_name
    FROM shipping_freight_suppliers sfs
    INNER JOIN suppliers s 
        ON sfs.supplier_id = s.id
    WHERE sfs.freight_id = ?
    ORDER BY s.supplier_name ASC
");

$stmt->bind_param("i", $freight_id);
$stmt->execute();

$suppliers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt->close();
// code by sonia Oct2,2026

if (!$freight) {
    header('Location: dashboard.php');
    exit;
}

$latest = getLatestTracking($conn, $freight_id);
$has_tracking = (bool)$latest;

// Get timeline
$timeline = $has_tracking ? getFreightTimeline($conn, $freight_id) : [];

// Add status colors to timeline
foreach ($timeline as &$update) {
    if ($update['status']) {
        $status_info = getStatusColor($update['status']);
        $update['status_color'] = $status_info['color'];
        $update['status_label'] = $status_info['label'];
    } else {
        $update['status_color'] = '#ccc';
        $update['status_label'] = 'No Status';
    }
}

if ($latest) {
    if ($latest['status']) {
        $status_info = getStatusColor($latest['status']);
        $latest['status_color'] = $status_info['color'];
        $latest['status_label'] = $status_info['label'];
    } else {
        $latest['status_color'] = '#ccc';
        $latest['status_label'] = 'No Status';
    }
}

$effective_status = normalizeFreightStatusForTracking($freight['status'] ?? '');
if ($effective_status) {
    $effective_status_info = getStatusColor($effective_status);
} else {
    $effective_status_info = ['color' => '#ccc', 'label' => 'No Status'];
}
$can_add_tracking_update = hasRole('admin') ||
    (hasRole('manager') && !trackingStatusLocksUpdates($freight['status'] ?? ''));
$findteu_details = getFindTeuTrackingDetails($conn, $freight_id);
$archived_tracking = getFindTeuArchivedTracking($conn, $freight_id);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Freight Detail - <?php echo htmlspecialchars($freight['container_number'], ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/tracking.css">
</head>
<body>
<?php
$user = getCurrentUser();
require_once __DIR__ . '/../includes/navigation.php';
?>

    <div class="container">
        <div class="detail-container">
            <!-- Header -->
            <div class="detail-header">
                <h1 class="header-title">
                    <?php echo htmlspecialchars($freight['container_number'], ENT_QUOTES, 'UTF-8'); ?>
                </h1>
                <p class="header-subtitle">
                    Carrier: <?php echo htmlspecialchars($freight['vendor'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?>
                </p>

                <div class="header-meta">
                    <div class="meta-item">
                        <span class="meta-label">Shipment Date</span>
                        <span class="meta-value"><?php echo $freight['ship_date'] ? date('m/d/y', strtotime($freight['ship_date'])) : 'N/A'; ?></span>
                    </div>
                    <div class="meta-item">
                        <span class="meta-label">Current Status</span>
                        <span class="meta-value">
                            <span class="timeline-status" style="background-color: <?php echo $effective_status_info['color']; ?>; color: white;">
                                <?php echo htmlspecialchars($effective_status_info['label'], ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </span>
                    </div>
                    <div class="meta-item">
                        <span class="meta-label">Last Tracking Update</span>
                        <span class="meta-value"><?php echo !empty($latest['created_at']) ? date('m/d/y H:i', strtotime($latest['created_at'])) : 'Not yet'; ?></span>
                    </div>
                </div>
            </div>

            <!-- Body -->
            <div class="detail-body">
                <section class="container-info-section">
                    <h2 class="container-info-title">Container Information</h2>
                    <div class="container-info-grid">
                        <div class="container-info-item"><span>Booking/BOL Number</span><strong><?php echo htmlspecialchars($freight['entry_bol_number'] ?: '—', ENT_QUOTES, 'UTF-8'); ?></strong></div>
                        <div class="container-info-item"><span>Container Type</span><strong><?php echo htmlspecialchars($freight['container_type'] ?: '—', ENT_QUOTES, 'UTF-8'); ?></strong></div>
                        <div class="container-info-item"><span>Container Code</span><strong><?php echo htmlspecialchars($freight['container_code'] ?: '—', ENT_QUOTES, 'UTF-8'); ?></strong></div>
                        <div class="container-info-item"><span>Seal Code</span><strong><?php echo htmlspecialchars($freight['seal_code'] ?: '—', ENT_QUOTES, 'UTF-8'); ?></strong></div>
                        <div class="container-info-item"><span>Carrier</span><strong><?php echo htmlspecialchars($freight['vendor'] ?: '—', ENT_QUOTES, 'UTF-8'); ?></strong></div>
                        <div class="container-info-item"><span>Origin Port</span><strong><?php echo htmlspecialchars($freight['origin_port'] ?: '—', ENT_QUOTES, 'UTF-8'); ?></strong></div>
                        <div class="container-info-item"><span>Origin Country</span><strong><?php echo htmlspecialchars($freight['origin_country'] ?: '—', ENT_QUOTES, 'UTF-8'); ?></strong></div>
                        <div class="container-info-item"><span>Ship Date</span><strong><?php echo $freight['ship_date'] ? date('m/d/y', strtotime($freight['ship_date'])) : '—'; ?></strong></div>
                        <div class="container-info-item"><span>ETD</span><strong><?php echo $freight['eta'] ? date('m/d/y', strtotime($freight['eta'])) : '—'; ?></strong></div>
                        <div class="container-info-item">
                            <span>Suppliers</span>
                            <strong>
                                <?php if (!empty($suppliers)): ?>
                                <?php foreach ($suppliers as $supplier): ?>
                                    <div>
                                        - <?= htmlspecialchars($supplier['supplier_name']) ?>
                                    </div>
                                <?php endforeach; ?>
                                <?php else: ?>
                                        —
                                <?php endif; ?>
                            </strong>
                        </div>
                    </div>
                </section>

                <?php if (!$has_tracking): ?>
                    <div class="no-tracking">
                        <p>No tracking information available for this freight yet.</p>
                        <?php if ($can_add_tracking_update): ?>
                            <p><a href="update.php?freight_id=<?php echo $freight_id; ?>" style="color: #856404; font-weight: 600;">Add first tracking update</a></p>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <!-- Route Section -->
                    <div class="route-section">
                        <div class="route-title">Route & Location</div>
                        <div class="route-display">
                            <div class="port-info">
                                <p class="port-name"><?php echo $freight['origin_port'] ? htmlspecialchars($freight['origin_port'], ENT_QUOTES, 'UTF-8') : 'N/A'; ?></p>
                                <p class="port-country"><?php echo $freight['origin_country'] ? htmlspecialchars($freight['origin_country'], ENT_QUOTES, 'UTF-8') : ''; ?></p>
                                <p class="port-date">Departed: <?php echo $latest['origin_date'] ? date($latest['origin_time'] ? 'm/d/y H:i' : 'm/d/y', strtotime($latest['origin_date'] . ($latest['origin_time'] ? ' ' . $latest['origin_time'] : ''))) : 'N/A'; ?></p>
                            </div>
                            <div class="route-arrow">→</div>
                            <div class="port-info">
                                <p class="port-name"><?php echo $latest['destination_port'] ? htmlspecialchars($latest['destination_port'], ENT_QUOTES, 'UTF-8') : 'N/A'; ?></p>
                                <p class="port-country"><?php echo $latest['destination_country'] ? htmlspecialchars($latest['destination_country'], ENT_QUOTES, 'UTF-8') : ''; ?></p>
                                <p class="port-date">ETD: <?php echo $freight['eta'] ? date('m/d/y', strtotime($freight['eta'])) : 'N/A'; ?></p>
                            </div>
                        </div>

                        <div style="margin-top: 15px; text-align: center;">
                            <div class="current-location">
                                <div class="current-location-label">Current Location</div>
                                <div class="current-location-value">
                                    <?php if ($latest['city'] === 'At Sea'): ?>
                                        <span class="at-sea">At Sea</span>
                                    <?php elseif ($latest['city']): ?>
                                        <?php echo htmlspecialchars($latest['city'], ENT_QUOTES, 'UTF-8'); ?>, <?php echo $latest['state'] ? htmlspecialchars($latest['state'], ENT_QUOTES, 'UTF-8') : ''; ?><?php echo $latest['location_country'] ? ', ' . htmlspecialchars($latest['location_country'], ENT_QUOTES, 'UTF-8') : ''; ?>
                                    <?php else: ?>
                                        No Location
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Timeline Section -->
                    <div class="timeline-section">
                        <h2 class="timeline-title">Tracking Timeline</h2>
                        <div class="timeline">
                            <?php foreach ($timeline as $i => $update): ?>
                                <div class="timeline-item <?php echo $i === 0 ? 'latest' : ''; ?>">
                                    <div class="timeline-date">
                                        <?php echo date('m/d/y H:i', strtotime($update['update_date'] . ' ' . $update['update_time'])); ?>
                                        <?php if ($i === 0): ?><span class="latest-badge">Latest</span><?php endif; ?>
                                    </div>

                                    <div class="timeline-status" style="background-color: <?php echo $update['status_color']; ?>; color: white;">
                                        <?php echo $update['status_label']; ?>
                                    </div>
                                    <span class="findteu-source"><?php echo ($update['source'] ?? 'manual') === 'findteu' ? 'FindTEU' : 'Manual'; ?></span>

                                    <div class="timeline-location">
                                        <span class="timeline-location-label">Location:</span>
                                        <?php if ($update['city'] === 'At Sea'): ?>
                                            <span class="at-sea">At Sea</span>
                                        <?php elseif ($update['city']): ?>
                                            <?php echo htmlspecialchars($update['city'], ENT_QUOTES, 'UTF-8'); ?>, <?php echo $update['state'] ? htmlspecialchars($update['state'], ENT_QUOTES, 'UTF-8') : ''; ?><?php echo $update['location_country'] ? ', ' . htmlspecialchars($update['location_country'], ENT_QUOTES, 'UTF-8') : ''; ?>
                                        <?php else: ?>
                                            No Location
                                        <?php endif; ?>
                                    </div>

                                    <?php if ($update['eta_date']): ?>
                                        <div class="timeline-eta">
                                            ETD: <?php echo date($update['eta_time'] ? 'm/d/y H:i' : 'm/d/y', strtotime($update['eta_date'] . ($update['eta_time'] ? ' ' . $update['eta_time'] : ''))); ?>
                                        </div>
                                    <?php endif; ?>

                                    <?php if ($update['carrier_status_notes'] || $update['status_notes']): ?>
                                        <div class="timeline-notes">
                                            <?php if ($update['carrier_status_notes']): ?>
                                                <strong>Carrier:</strong> <?php echo htmlspecialchars($update['carrier_status_notes'], ENT_QUOTES, 'UTF-8'); ?><br>
                                            <?php endif; ?>
                                            <?php if ($update['status_notes']): ?>
                                                <strong>Notes:</strong> <?php echo htmlspecialchars($update['status_notes'], ENT_QUOTES, 'UTF-8'); ?>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>

                                    <?php if ($update['on_time'] === 'N'): ?>
                                        <div style="margin-top: 8px; color: #dc3545; font-weight: 600; font-size: 12px;">
                                            ⚠ Behind schedule
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($findteu_details['expected_events'])): ?>
                    <div class="timeline-section">
                        <h2 class="timeline-title">Expected Milestones <span class="findteu-source">FindTEU</span></h2>
                        <div class="timeline">
                            <?php foreach ($findteu_details['expected_events'] as $event): ?>
                                <div class="timeline-item">
                                    <div class="timeline-date"><?php echo htmlspecialchars($event['expected_date'], ENT_QUOTES, 'UTF-8'); ?> <span class="latest-badge">Expected</span></div>
                                    <div class="timeline-location"><strong><?php echo htmlspecialchars($event['event_label'], ENT_QUOTES, 'UTF-8'); ?></strong></div>
                                    <div class="timeline-location"><?php echo htmlspecialchars(implode(', ', array_filter([$event['city'], $event['country']])), ENT_QUOTES, 'UTF-8'); ?></div>
                                    <?php if ($event['terminal'] || $event['vessel']): ?>
                                        <div class="timeline-notes"><?php echo htmlspecialchars(implode(' • ', array_filter([$event['terminal'], $event['vessel']])), ENT_QUOTES, 'UTF-8'); ?></div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($archived_tracking)): ?>
                    <details class="timeline-section">
                        <summary class="timeline-title">Archived Tracking History (<?php echo count($archived_tracking); ?>)</summary>
                        <div class="timeline">
                            <?php foreach ($archived_tracking as $update): ?>
                                <div class="timeline-item">
                                    <div class="timeline-date"><?php echo htmlspecialchars($update['update_date'] . ' ' . $update['update_time'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <div class="timeline-status" style="background:#6c757d"><?php echo htmlspecialchars($update['status'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <span class="findteu-source"><?php echo htmlspecialchars(ucfirst($update['source']), ENT_QUOTES, 'UTF-8'); ?> archive</span>
                                    <div class="timeline-location"><?php echo htmlspecialchars(implode(', ', array_filter([$update['city'], $update['state'], $update['location_country']])), ENT_QUOTES, 'UTF-8'); ?></div>
                                    <?php if ($update['carrier_status_notes'] || $update['status_notes']): ?>
                                        <div class="timeline-notes"><?php echo htmlspecialchars(implode(' • ', array_filter([$update['carrier_status_notes'], $update['status_notes']])), ENT_QUOTES, 'UTF-8'); ?></div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </details>
                <?php endif; ?>

                <!-- Action Buttons -->
                <div class="action-buttons">
                    <?php if ($can_add_tracking_update): ?>
                        <a href="update.php?freight_id=<?php echo $freight_id; ?>" class="btn-action">+ Add Update</a>
                    <?php endif; ?>
                    <?php if (hasAnyRole(['admin', 'manager'])): ?>
                        <button type="button" class="btn-action btn-findteu" data-findteu-sync="<?php echo $freight_id; ?>"<?php echo isFindTeuContainerNumber($freight['container_number']) ? '' : ' disabled title="A valid four-letter, seven-digit container number is required"'; ?>>Sync FindTEU</button>
                    <?php endif; ?>
                    <button type="button" class="btn-action btn-findteu" data-findteu-details="<?php echo $freight_id; ?>"<?php echo $findteu_details['sync'] ? '' : ' hidden'; ?>>More Details</button>
                    <a href="dashboard.php" class="btn-action btn-back">← Back to Dashboard</a>
                </div>
            </div>
        </div>
    </div>

    <?php renderFindTeuInterface($_SESSION['findteu_csrf']); ?>

</body>
</html>
