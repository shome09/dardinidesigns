<?php
/**
 * Status to Color Mapping
 * Used for displaying status badges with appropriate colors
 */

$STATUS_COLORS = [
    'AT_ORIGIN' => [
        'color' => '#95a5a6',
        'text_color' => 'white',
        'label' => 'At Origin',
        'description' => 'At origin port, awaiting departure'
    ],
    'PENDING' => [
        'color' => '#6c757d',
        'text_color' => 'white',
        'label' => 'Pending',
        'description' => 'Awaiting shipment to begin'
    ],
    'IN_TRANSIT' => [
        'color' => '#007bff',
        'text_color' => 'white',
        'label' => 'In Transit',
        'description' => 'Actively moving in transit'
    ],
    'ARRIVED' => [
        'color' => '#28a745',
        'text_color' => 'white',
        'label' => 'Arrived',
        'description' => 'Reached destination city/port'
    ],
    'DELAYED' => [
        'color' => '#fd7e14',
        'text_color' => 'white',
        'label' => 'Delayed',
        'description' => 'Behind original schedule'
    ],
    'SEIZED' => [
        'color' => '#dc3545',
        'text_color' => 'white',
        'label' => 'Seized',
        'description' => 'Customs/legal hold, cannot proceed'
    ],
    'CANCELLED' => [
        'color' => '#343a40',
        'text_color' => 'white',
        'label' => 'Cancelled',
        'description' => 'Shipment cancelled/aborted'
    ],
    'CUSTOMS_CLEARANCE' => [
        'color' => '#ffc107',
        'text_color' => 'black',
        'label' => 'Customs Clearance',
        'description' => 'Undergoing customs inspection'
    ],
    'OUT_FOR_DELIVERY' => [
        'color' => '#17a2b8',
        'text_color' => 'white',
        'label' => 'Out for Delivery',
        'description' => 'Final mile delivery stage'
    ],
    'DELIVERED' => [
        'color' => '#155724',
        'text_color' => 'white',
        'label' => 'Delivered',
        'description' => 'Successfully delivered'
    ],
    'WAREHOUSE' => [
        'color' => '#6f42c1',
        'text_color' => 'white',
        'label' => 'Warehouse',
        'description' => 'In warehouse/storage'
    ],
    'PORT' => [
        'color' => '#20c997',
        'text_color' => 'white',
        'label' => 'Port',
        'description' => 'At port/terminal facility'
    ],
    'INSPECTION' => [
        'color' => '#ff9800',
        'text_color' => 'white',
        'label' => 'Inspection',
        'description' => 'Quality/safety inspection'
    ]
];

/**
 * Convert a tracking status to its freight workflow value.
 */
function normalizeTrackingStatusForFreight($status) {
    global $STATUS_COLORS;

    $tracking_status = strtoupper(trim((string)$status));
    if (!isset($STATUS_COLORS[$tracking_status])) {
        return null;
    }

    return $tracking_status === 'CUSTOMS_CLEARANCE' ? 'customs_cleared' : strtolower($tracking_status);
}

/**
 * Convert a freight workflow status to the tracking status vocabulary.
 */
function normalizeFreightStatusForTracking($status) {
    global $STATUS_COLORS;

    $freight_status = strtolower(trim((string)$status));
    foreach (array_keys($STATUS_COLORS) as $tracking_status) {
        if (normalizeTrackingStatusForFreight($tracking_status) === $freight_status) {
            return $tracking_status;
        }
    }

    return null;
}

/**
 * Return freight status values keyed in the shared display order.
 */
function getFreightStatusOptions() {
    global $STATUS_COLORS;

    $options = [];
    foreach (array_keys($STATUS_COLORS) as $tracking_status) {
        $options[normalizeTrackingStatusForFreight($tracking_status)] = $tracking_status;
    }
    return $options;
}

/**
 * Get color info for a status
 */
function getStatusColor($status) {
    global $STATUS_COLORS;
    return isset($STATUS_COLORS[$status]) ? $STATUS_COLORS[$status] : $STATUS_COLORS['PENDING'];
}

/**
 * Get CSS class for status
 */
function getStatusClass($status) {
    return 'status-' . strtolower(str_replace('_', '-', $status));
}

/**
 * Get status label
 */
function getStatusLabel($status) {
    $color_info = getStatusColor($status);
    return $color_info['label'] ?? $status;
}
