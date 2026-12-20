<?php
/**
 * Add tracking update
 * POST /tracking/api/update.php
 */

require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../includes/functions.php';

// Check auth
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

// Check role
if (!hasAnyRole(['admin', 'manager'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden - Manager or Admin role required']);
    exit;
}

header('Content-Type: application/json');

try {
    // Check if at_sea flag is set
    $at_sea = isset($_POST['at_sea']) && $_POST['at_sea'] === '1';
    $uses_destination_location = trackingStatusUsesDestinationLocation($_POST['status'] ?? '');

    // Validate required fields
    $required = ['freight_id', 'status', 'update_date', 'update_time', 'on_time', 'timezone'];

    // Current location is derived when at sea or when the container has arrived.
    if (!$at_sea && !$uses_destination_location) {
        $required[] = 'city';
        $required[] = 'state';
    }

    foreach ($required as $field) {
        if (!isset($_POST[$field]) || $_POST[$field] === '') {
            http_response_code(400);
            echo json_encode(['error' => "Missing required field: {$field}"]);
            exit;
        }
    }

    $freight_id = (int)$_POST['freight_id'];
    $status = $_POST['status'];
    $update_date = $_POST['update_date'];
    $update_time = $_POST['update_time'];
    $on_time = $_POST['on_time'];
    $timezone = $_POST['timezone'];
    $eta_date = isset($_POST['eta_date']) ? $_POST['eta_date'] : null;
    $status_notes = isset($_POST['status_notes']) ? $_POST['status_notes'] : '';
    $carrier_status_notes = isset($_POST['carrier_status_notes']) ? $_POST['carrier_status_notes'] : '';

    if (normalizeTrackingStatusForFreight($status) === null) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid tracking status']);
        exit;
    }

    // Validate freight exists in DIMS
    if (!validateFreightExists($conn, $freight_id)) {
        http_response_code(404);
        echo json_encode(['error' => 'Freight not found in DIMS']);
        exit;
    }

    // Get freight details for container_number
    $stmt = $conn->prepare("SELECT container_number FROM shipping_freight WHERE id = ?");
    $stmt->bind_param("i", $freight_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $freight = $result->fetch_assoc();
    $stmt->close();

    if (!$freight) {
        http_response_code(404);
        echo json_encode(['error' => 'Freight container number not found']);
        exit;
    }

    $container_number = $freight['container_number'];

    $required_route = ['origin_port', 'origin_country', 'origin_date', 'destination_port', 'destination_country'];
    foreach ($required_route as $field) {
        if (!isset($_POST[$field]) || $_POST[$field] === '') {
            http_response_code(400);
            echo json_encode(['error' => "Missing required route field: {$field}"]);
            exit;
        }
    }

    $location = resolveTrackingCurrentLocation(
        $status,
        $at_sea,
        $_POST['city'] ?? '',
        $_POST['state'] ?? '',
        $_POST['location_country'] ?? '',
        $_POST['destination_port'],
        $_POST['destination_country']
    );

    // Prepare data
    $data = [
        'freight_id' => $freight_id,
        'container_number' => $container_number,
        'origin_port' => $_POST['origin_port'],
        'origin_country' => $_POST['origin_country'],
        'origin_date' => isset($_POST['origin_date']) ? $_POST['origin_date'] : '',
        'origin_time' => null,
        'destination_port' => $_POST['destination_port'],
        'destination_country' => $_POST['destination_country'],
        'status' => $status,
        'update_date' => $update_date,
        'update_time' => $update_time,
        'on_time' => $on_time,
        'city' => $location['city'],
        'state' => $location['state'],
        'location_country' => $location['location_country'],
        'timezone' => $timezone,
        'eta_date' => $eta_date,
        'eta_time' => null,
        'status_notes' => $status_notes,
        'carrier_status_notes' => $carrier_status_notes
    ];

    // Add tracking update. Admins need a live acknowledgement token for terminal shipments.
    $terminal_override_token = (string)($_POST['terminal_override_token'] ?? '');
    $has_terminal_override = hasRole('admin') &&
        hasValidTrackingTerminalOverride($freight_id, $terminal_override_token);
    $update_id = addTrackingUpdate($conn, $data, $_SESSION['user_id'], $has_terminal_override);

    if ($update_id) {
        if ($has_terminal_override) {
            consumeTrackingTerminalOverride($freight_id);
        }
        echo json_encode([
            'success' => true,
            'message' => 'Tracking update added',
            'update_id' => $update_id
        ]);
    } else {
        http_response_code(500);
        $db_error = $conn->error;
        echo json_encode(['error' => 'Failed to add tracking update' . ($db_error ? ': ' . $db_error : '')]);
    }

} catch (DomainException $e) {
    http_response_code(409);
    echo json_encode(['error' => $e->getMessage()]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
