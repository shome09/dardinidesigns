<?php
/**
 * Freight Tracking Helper Functions
 */
require_once __DIR__ . '/status-colors.php';

/**
 * Countries available in tracking country selectors.
 */
function getTrackingCountries() {
    $countries = [
        'China', 'Japan', 'South Korea', 'Vietnam', 'Thailand', 'Singapore', 'India',
        'Hong Kong', 'Taiwan', 'Malaysia', 'Indonesia', 'Philippines', 'Bangladesh',
        'Pakistan', 'Sri Lanka', 'Myanmar', 'Cambodia', 'Laos', 'Mongolia',
        'United States', 'Canada', 'Mexico', 'Brazil', 'Argentina', 'United Kingdom',
        'Germany', 'France', 'Italy', 'Spain', 'Netherlands', 'Belgium',
        'Sweden', 'Norway', 'Denmark', 'Finland', 'Poland', 'Russia',
        'Australia', 'New Zealand'
    ];
    sort($countries);
    return $countries;
}

/**
 * Return the canonically cased country option for an exact normalized match.
 */
function matchTrackingCountry($value) {
    $normalized_value = mb_strtolower(preg_replace('/\s+/u', ' ', trim((string)$value)), 'UTF-8');
    if ($normalized_value === '') {
        return null;
    }

    foreach (getTrackingCountries() as $country) {
        if (mb_strtolower($country, 'UTF-8') === $normalized_value) {
            return $country;
        }
    }

    return null;
}

/**
 * Whether a tracking status places the container at its destination.
 */
function trackingStatusUsesDestinationLocation($status) {
    return strtoupper(trim((string)$status)) === 'ARRIVED';
}

/**
 * Whether the freight's current status prevents further tracking updates.
 */
function trackingStatusLocksUpdates($status) {
    return in_array(strtoupper(trim((string)$status)), ['ARRIVED', 'DELIVERED'], true);
}

/**
 * Whether the current session has acknowledged a terminal-status override.
 */
function hasValidTrackingTerminalOverride($freight_id, $token) {
    $override = $_SESSION['tracking_terminal_overrides'][(int)$freight_id] ?? null;
    if (!is_array($override) || empty($token)) {
        return false;
    }

    if (($override['expires_at'] ?? 0) < time()) {
        unset($_SESSION['tracking_terminal_overrides'][(int)$freight_id]);
        return false;
    }

    return hash_equals((string)($override['token'] ?? ''), (string)$token);
}

/**
 * Consume a terminal-status override after it has been used successfully.
 */
function consumeTrackingTerminalOverride($freight_id) {
    unset($_SESSION['tracking_terminal_overrides'][(int)$freight_id]);
}

/**
 * Resolve the stored current location for a tracking update.
 */
function resolveTrackingCurrentLocation($status, $at_sea, $city, $state, $country, $destination_port, $destination_country) {
    if (trackingStatusUsesDestinationLocation($status)) {
        return [
            'city' => trim((string)$destination_port),
            'state' => 'N/A',
            'location_country' => trim((string)$destination_country),
        ];
    }

    if ($at_sea) {
        return ['city' => 'At Sea', 'state' => 'N/A', 'location_country' => null];
    }

    return [
        'city' => trim((string)$city),
        'state' => trim((string)$state),
        'location_country' => trim((string)$country),
    ];
}

/**
 * Check if freight has existing tracking record
 */
function hasTrackingRecord($conn, $freight_id) {
    $stmt = $conn->prepare("
        SELECT COUNT(*) as count FROM freight_tracking_updates
        WHERE freight_id = ?
    ");
    $stmt->bind_param("i", $freight_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();
    return $row['count'] > 0;
}

/**
 * Get latest tracking for a freight
 */
function getLatestTracking($conn, $freight_id) {
    $stmt = $conn->prepare("
        SELECT ftu.*, sf.vendor, sf.ship_date
        FROM freight_tracking_updates ftu
        INNER JOIN shipping_freight sf ON sf.id = ftu.freight_id
        WHERE ftu.freight_id = ?
        ORDER BY ftu.created_at DESC, ftu.id DESC
        LIMIT 1
    ");
    $stmt->bind_param("i", $freight_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $tracking = $result->fetch_assoc();
    $stmt->close();
    return $tracking;
}

/**
 * Build editable tracking form defaults from current freight data and its latest update.
 */
function getFreightTrackingFormData($conn, $freight_id) {
    $stmt = $conn->prepare("
        SELECT id, container_number, vendor, country_port_origin, origin_port, origin_country, status,
               ship_date, eta, notes
        FROM shipping_freight
        WHERE id = ?
    ");
    $stmt->bind_param('i', $freight_id);
    $stmt->execute();
    $freight = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$freight) {
        return null;
    }

    $has_tracking = hasTrackingRecord($conn, $freight_id);
    $latest = $has_tracking ? getLatestTracking($conn, $freight_id) : null;
    $freight_origin = trim((string)($freight['country_port_origin'] ?? ''));
    $matched_origin_country = matchTrackingCountry($freight_origin);
    $defaults = [
        'origin_port' => trim((string)($freight['origin_port'] ?? '')) ?: ($matched_origin_country ? '' : $freight_origin),
        'origin_country' => trim((string)($freight['origin_country'] ?? '')) ?: ($matched_origin_country ?? ''),
        'origin_date' => (string)($freight['ship_date'] ?? ''),
        'origin_time' => '',
        'destination_port' => '',
        'destination_country' => '',
        'status' => normalizeFreightStatusForTracking($freight['status'] ?? '') ?? 'PENDING',
        'update_date' => date('Y-m-d'),
        'update_time' => date('H:i'),
        'on_time' => 'Y',
        'city' => '',
        'state' => '',
        'location_country' => '',
        'timezone' => 'UTC',
        'eta_date' => (string)($freight['eta'] ?? ''),
        'eta_time' => '',
        'status_notes' => (string)($freight['notes'] ?? ''),
        'carrier_status_notes' => '',
        'at_sea' => '',
    ];

    if ($latest) {
        foreach (array_keys($defaults) as $field) {
            if (!in_array($field, [
                'at_sea', 'update_date', 'update_time', 'eta_date', 'status',
                'origin_port', 'origin_country',
            ], true) &&
                array_key_exists($field, $latest)) {
                $defaults[$field] = (string)($latest[$field] ?? '');
            }
        }
        $defaults['at_sea'] = ($latest['city'] ?? '') === 'At Sea' ? '1' : '';
    }

    return [
        'freight' => $freight,
        'has_tracking' => $has_tracking,
        'latest' => $latest,
        'defaults' => $defaults,
    ];
}

/**
 * Get all tracking history for a freight
 */
function getFreightTimeline($conn, $freight_id) {
    $stmt = $conn->prepare("
        SELECT * FROM freight_tracking_updates
        WHERE freight_id = ?
        ORDER BY created_at DESC, id DESC
    ");
    $stmt->bind_param("i", $freight_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $timeline = [];
    while ($row = $result->fetch_assoc()) {
        $timeline[] = $row;
    }
    $stmt->close();
    return $timeline;
}

/**
 * Add a tracking update and synchronise the freight's current route, status and ETD.
 */
function addTrackingUpdate($conn, $data, $user_id, $allow_terminal_override = false) {
    $freight_status = normalizeTrackingStatusForFreight($data['status']);
    if ($freight_status === null) {
        throw new InvalidArgumentException('Invalid tracking status');
    }

    $conn->begin_transaction();

    try {
        $stmt = $conn->prepare("SELECT status FROM shipping_freight WHERE id = ? FOR UPDATE");
        $stmt->bind_param("i", $data['freight_id']);
        $stmt->execute();
        $freight = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$freight) {
            throw new InvalidArgumentException('Freight not found in DIMS');
        }

        if (!$allow_terminal_override && trackingStatusLocksUpdates($freight['status'] ?? '')) {
            throw new DomainException('Tracking updates are disabled for Arrived and Delivered shipments.');
        }

        $stmt = $conn->prepare("
            INSERT INTO freight_tracking_updates (
                freight_id, container_number,
                origin_port, origin_country, origin_date, origin_time,
                destination_port, destination_country,
                status, update_date, update_time, on_time,
                city, state, location_country, timezone,
                eta_date, eta_time,
                status_notes, carrier_status_notes,
                created_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $stmt->bind_param(
            "isssssssssssssssssssi",
            $data['freight_id'],
            $data['container_number'],
            $data['origin_port'],
            $data['origin_country'],
            $data['origin_date'],
            $data['origin_time'],
            $data['destination_port'],
            $data['destination_country'],
            $data['status'],
            $data['update_date'],
            $data['update_time'],
            $data['on_time'],
            $data['city'],
            $data['state'],
            $data['location_country'],
            $data['timezone'],
            $data['eta_date'],
            $data['eta_time'],
            $data['status_notes'],
            $data['carrier_status_notes'],
            $user_id
        );

        if (!$stmt->execute()) {
            $stmt->close();
            $conn->rollback();
            return false;
        }

        $update_id = $conn->insert_id;
        $stmt->close();

        $country_port_origin = implode(', ', array_filter([
            trim((string)$data['origin_port']),
            trim((string)$data['origin_country']),
        ], static fn($part) => $part !== ''));
        $stmt = $conn->prepare("
            UPDATE shipping_freight
            SET eta = ?, status = ?, origin_port = ?, origin_country = ?,
                country_port_origin = ?, updated_at = NOW()
            WHERE id = ?
        ");
        $stmt->bind_param(
            "sssssi",
            $data['eta_date'],
            $freight_status,
            $data['origin_port'],
            $data['origin_country'],
            $country_port_origin,
            $data['freight_id']
        );
        if (!$stmt->execute()) {
            $stmt->close();
            $conn->rollback();
            return false;
        }
        $stmt->close();

        $conn->commit();
        return $update_id;
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

/**
 * Get DIMS freight for dropdown
 */
function getDimsFreightList($conn, $limit = 100) {
    $stmt = $conn->prepare("
        SELECT id, container_number, vendor
        FROM shipping_freight
        WHERE status IS NULL OR UPPER(TRIM(status)) NOT IN ('ARRIVED', 'DELIVERED')
        ORDER BY id DESC
        LIMIT ?
    ");
    $stmt->bind_param("i", $limit);
    $stmt->execute();
    $result = $stmt->get_result();
    $freights = [];
    while ($row = $result->fetch_assoc()) {
        $freights[] = $row;
    }
    $stmt->close();
    return $freights;
}

/**
 * Format date/time for display
 */
function formatDateTime($date, $time) {
    if (!$date || !$time) return '-';
    $dt = new DateTime($date . ' ' . $time);
    return $dt->format('m/d/y H:i');
}

/**
 * Calculate days in transit
 */
function daysInTransit($origin_date, $current_date) {
    if (!$origin_date || !$current_date) return 0;
    $d1 = new DateTime($origin_date);
    $d2 = new DateTime($current_date);
    return $d2->diff($d1)->days;
}

/**
 * Format location string
 */
function formatLocation($city, $state) {
    if ($city === 'At Sea' && $state === 'N/A') {
        return 'At Sea';
    }
    return "{$city}, {$state}";
}

/**
 * Validate freight belongs to DIMS
 */
function validateFreightExists($conn, $freight_id) {
    $stmt = $conn->prepare("
        SELECT id FROM shipping_freight WHERE id = ?
    ");
    $stmt->bind_param("i", $freight_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $exists = $result->num_rows > 0;
    $stmt->close();
    return $exists;
}

/**
 * Get all tracking records (paginated)
 */
function getAllTrackingRecords($conn, $page = 1, $per_page = 10, $filters = []) {
    $offset = ($page - 1) * $per_page;

    // Freight fields provide the current origin, status and ETD. Tracking data
    // remains the fallback for freight records that predate origin syncing.
    $tracking_source = "(
        SELECT
            sf.id AS freight_id,
            sf.container_number,
            sf.vendor,
            sf.ship_date,
            COALESCE(NULLIF(sf.origin_port, ''), NULLIF(ftl.origin_port, ''),
                CASE WHEN sf.origin_country IS NULL OR sf.origin_country = '' THEN NULLIF(sf.country_port_origin, '') END) AS origin_port,
            COALESCE(NULLIF(sf.origin_country, ''), NULLIF(ftl.origin_country, '')) AS origin_country,
            COALESCE(ftl.origin_date, sf.ship_date) AS origin_date,
            ftl.origin_time,
            ftl.destination_port,
            ftl.destination_country,
            CASE sf.status
                WHEN 'at_origin' THEN 'AT_ORIGIN'
                WHEN 'pending' THEN 'PENDING'
                WHEN 'in_transit' THEN 'IN_TRANSIT'
                WHEN 'arrived' THEN 'ARRIVED'
                WHEN 'delayed' THEN 'DELAYED'
                WHEN 'seized' THEN 'SEIZED'
                WHEN 'cancelled' THEN 'CANCELLED'
                WHEN 'customs_cleared' THEN 'CUSTOMS_CLEARANCE'
                WHEN 'out_for_delivery' THEN 'OUT_FOR_DELIVERY'
                WHEN 'delivered' THEN 'DELIVERED'
                WHEN 'warehouse' THEN 'WAREHOUSE'
                WHEN 'port' THEN 'PORT'
                WHEN 'inspection' THEN 'INSPECTION'
                ELSE NULL
            END AS status,
            ftl.update_date,
            ftl.update_time,
            ftl.city,
            ftl.state,
            ftl.location_country,
            ftl.timezone,
            sf.eta AS eta_date,
            CASE WHEN ftl.eta_date <=> sf.eta THEN ftl.eta_time ELSE NULL END AS eta_time,
            ftl.on_time,
            ftl.status_notes,
            ftl.carrier_status_notes,
            COALESCE(ftl.created_at, sf.updated_at, sf.created_at) AS created_at
        FROM shipping_freight sf
        LEFT JOIN freight_tracking_latest ftl ON ftl.freight_id = sf.id
    ) tracking_records";

    // Build WHERE clause from filters
    $where_clauses = [];
    $params = [];
    $types = '';

    if (!empty($filters['container_id'])) {
        $where_clauses[] = "freight_id = ?";
        $params[] = (int) $filters['container_id'];
        $types .= 'i';
    }

    // Container number search
    if (!empty($filters['search'])) {
        $where_clauses[] = "container_number LIKE ?";
        $params[] = '%' . $filters['search'] . '%';
        $types .= 's';
    }

    // Status filter
    if (!empty($filters['status']) && $filters['status'] !== 'all') {
        $where_clauses[] = "status = ?";
        $params[] = $filters['status'];
        $types .= 's';
    }

    // On-time filter
    if (!empty($filters['on_time']) && $filters['on_time'] !== 'all') {
        $where_clauses[] = "on_time = ?";
        $params[] = $filters['on_time'];
        $types .= 's';
    }

    // Origin port filter
    if (!empty($filters['origin_port'])) {
        $where_clauses[] = "origin_port LIKE ?";
        $params[] = '%' . $filters['origin_port'] . '%';
        $types .= 's';
    }

    // Origin country filter
    if (!empty($filters['origin_country'])) {
        $where_clauses[] = "origin_country LIKE ?";
        $params[] = '%' . $filters['origin_country'] . '%';
        $types .= 's';
    }

    // Destination port filter
    if (!empty($filters['destination_port'])) {
        $where_clauses[] = "destination_port LIKE ?";
        $params[] = '%' . $filters['destination_port'] . '%';
        $types .= 's';
    }

    // Destination country filter
    if (!empty($filters['destination_country'])) {
        $where_clauses[] = "destination_country LIKE ?";
        $params[] = '%' . $filters['destination_country'] . '%';
        $types .= 's';
    }

    // ETA date range filter
    if (!empty($filters['eta_from'])) {
        $where_clauses[] = "eta_date >= ?";
        $params[] = $filters['eta_from'];
        $types .= 's';
    }

    if (!empty($filters['eta_to'])) {
        $where_clauses[] = "eta_date <= ?";
        $params[] = $filters['eta_to'];
        $types .= 's';
    }

    $where_sql = '';
    if (!empty($where_clauses)) {
        $where_sql = ' WHERE ' . implode(' AND ', $where_clauses);
    }

    // Get total count with filters
    $count_query = "SELECT COUNT(*) as total FROM " . $tracking_source . $where_sql;
    if (!empty($params)) {
        $count_stmt = $conn->prepare($count_query);
        if (!empty($types)) {
            $count_stmt->bind_param($types, ...$params);
        }
        $count_stmt->execute();
        $count_result = $count_stmt->get_result();
        $total = $count_result->fetch_assoc()['total'];
        $count_stmt->close();
    } else {
        $count_result = $conn->query($count_query);
        $total = $count_result->fetch_assoc()['total'];
    }

    // Get paginated results with filters
    $query = "SELECT * FROM " . $tracking_source . $where_sql . "
        ORDER BY CASE
            WHEN UPPER(TRIM(status)) = 'IN_TRANSIT' THEN 1
            WHEN status IS NOT NULL
                 AND TRIM(status) <> ''
                 AND UPPER(TRIM(status)) NOT IN ('ARRIVED', 'CANCELLED') THEN 2
            WHEN status IS NULL OR TRIM(status) = '' THEN 3
            WHEN UPPER(TRIM(status)) = 'ARRIVED' THEN 4
            WHEN UPPER(TRIM(status)) = 'CANCELLED' THEN 5
            ELSE 3
        END,
        created_at DESC,
        freight_id DESC
        LIMIT ? OFFSET ?";
    $stmt = $conn->prepare($query);

    // Add pagination params
    $params[] = $per_page;
    $params[] = $offset;
    $types .= 'ii';

    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    $records = [];
    while ($row = $result->fetch_assoc()) {
        $records[] = $row;
    }
    $stmt->close();

    return [
        'records' => $records,
        'total' => $total,
        'page' => $page,
        'per_page' => $per_page,
        'total_pages' => ceil($total / $per_page),
        'active_filters' => count($where_clauses)
    ];
}
