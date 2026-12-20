<?php
/**
 * Freight Tracking Update Form
 * Manual update entry for tracking shipments
 */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/status-colors.php';

// Check auth
requireLogin();
requireAnyRole(['admin', 'manager']);

$freight_id = isset($_GET['freight_id']) ? (int)$_GET['freight_id'] : (isset($_POST['freight_id']) ? (int)$_POST['freight_id'] : 0);
$form_data = $_POST; // Preserve form data on error
$tracking_form_data = null;
$success_message = '';
$error_message = '';

if (empty($_SESSION['tracking_override_csrf'])) {
    $_SESSION['tracking_override_csrf'] = bin2hex(random_bytes(32));
}

if ($freight_id > 0) {
    $tracking_form_data = getFreightTrackingFormData($conn, $freight_id);
    if ($tracking_form_data) {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $form_data = $tracking_form_data['defaults'];
        }
    }
}

$selected_freight_terminal = !empty($tracking_form_data['freight']) &&
    trackingStatusLocksUpdates($tracking_form_data['freight']['status'] ?? '');
if ($freight_id > 0 && $tracking_form_data && !$selected_freight_terminal) {
    consumeTrackingTerminalOverride($freight_id);
}
$terminal_override_token = (string)($_POST['terminal_override_token'] ?? '');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $selected_freight_terminal && hasRole('admin')) {
    $terminal_override_token = (string)(
        $_SESSION['tracking_terminal_overrides'][$freight_id]['token'] ?? ''
    );
}
$has_terminal_override = $selected_freight_terminal && hasRole('admin') &&
    hasValidTrackingTerminalOverride($freight_id, $terminal_override_token);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'confirm_terminal_override') {
    if (!hasRole('admin') || !$selected_freight_terminal) {
        http_response_code(403);
        $error_message = 'This terminal shipment cannot be overridden.';
    } elseif (!hash_equals(
        (string)$_SESSION['tracking_override_csrf'],
        (string)($_POST['csrf_token'] ?? '')
    )) {
        http_response_code(403);
        $error_message = 'The override confirmation expired. Please try again.';
    } else {
        $terminal_override_token = bin2hex(random_bytes(32));
        $_SESSION['tracking_terminal_overrides'][$freight_id] = [
            'token' => $terminal_override_token,
            'expires_at' => time() + 600,
        ];
        header('Location: update.php?freight_id=' . $freight_id, true, 303);
        exit;
    }
}

$selected_freight_locked = $selected_freight_terminal && !$has_terminal_override;

// US States list
$states = [
    'AL' => 'Alabama', 'AK' => 'Alaska', 'AZ' => 'Arizona', 'AR' => 'Arkansas',
    'CA' => 'California', 'CO' => 'Colorado', 'CT' => 'Connecticut', 'DE' => 'Delaware',
    'FL' => 'Florida', 'GA' => 'Georgia', 'HI' => 'Hawaii', 'ID' => 'Idaho',
    'IL' => 'Illinois', 'IN' => 'Indiana', 'IA' => 'Iowa', 'KS' => 'Kansas',
    'KY' => 'Kentucky', 'LA' => 'Louisiana', 'ME' => 'Maine', 'MD' => 'Maryland',
    'MA' => 'Massachusetts', 'MI' => 'Michigan', 'MN' => 'Minnesota', 'MS' => 'Mississippi',
    'MO' => 'Missouri', 'MT' => 'Montana', 'NE' => 'Nebraska', 'NV' => 'Nevada',
    'NH' => 'New Hampshire', 'NJ' => 'New Jersey', 'NM' => 'New Mexico', 'NY' => 'New York',
    'NC' => 'North Carolina', 'ND' => 'North Dakota', 'OH' => 'Ohio', 'OK' => 'Oklahoma',
    'OR' => 'Oregon', 'PA' => 'Pennsylvania', 'RI' => 'Rhode Island', 'SC' => 'South Carolina',
    'SD' => 'South Dakota', 'TN' => 'Tennessee', 'TX' => 'Texas', 'UT' => 'Utah',
    'VT' => 'Vermont', 'VA' => 'Virginia', 'WA' => 'Washington', 'WV' => 'West Virginia',
    'WI' => 'Wisconsin', 'WY' => 'Wyoming'
];

// Countries list shared with freight-origin matching.
$countries = getTrackingCountries();
foreach (['origin_country', 'destination_country', 'location_country'] as $country_field) {
    $saved_country = trim((string)($form_data[$country_field] ?? ''));
    if ($saved_country !== '' && !in_array($saved_country, $countries, true)) {
        $countries[] = $saved_country;
    }
}
sort($countries);

// Helper to get form value
function getFormValue($key, $default = '') {
    global $form_data;
    return isset($form_data[$key]) ? htmlspecialchars($form_data[$key], ENT_QUOTES, 'UTF-8') : $default;
}

function isFormValueChecked($key, $value) {
    global $form_data;
    return isset($form_data[$key]) && $form_data[$key] === $value ? 'checked' : '';
}

function isFormValueSelected($key, $value) {
    global $form_data;
    return isset($form_data[$key]) && $form_data[$key] === $value ? 'selected' : '';
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? 'add_update') === 'add_update' &&
    (!$selected_freight_terminal || $has_terminal_override)) {
    // Validate required fields
    $required = ['freight_id', 'status', 'update_date', 'update_time', 'on_time', 'timezone'];

    $uses_destination_location = trackingStatusUsesDestinationLocation($_POST['status'] ?? '');

    // Current location is derived when at sea or when the container has arrived.
    $at_sea = isset($_POST['at_sea']) && $_POST['at_sea'] === '1';
    if (!$at_sea && !$uses_destination_location) {
        $required[] = 'city';
        $required[] = 'state';
    }

    $missing = [];
    foreach ($required as $field) {
        if (!isset($_POST[$field]) || $_POST[$field] === '') {
            $missing[] = $field;
        }
    }

    if (isset($_POST['status']) && normalizeTrackingStatusForFreight($_POST['status']) === null) {
        $missing[] = 'valid status';
    }

    // Route information is editable and required for every tracking update.
    if (!isset($_POST['origin_port']) || $_POST['origin_port'] === '' ||
        !isset($_POST['origin_country']) || $_POST['origin_country'] === '' ||
        !isset($_POST['origin_date']) || $_POST['origin_date'] === '' ||
        !isset($_POST['destination_port']) || $_POST['destination_port'] === '' ||
        !isset($_POST['destination_country']) || $_POST['destination_country'] === '') {
        $missing[] = 'origin/destination fields';
    }

    if (!empty($missing)) {
        $error_message = 'Missing required fields: ' . implode(', ', $missing);
    } else {
        // Get container_number from DIMS freight table
        $freight_id = (int)$_POST['freight_id'];
        $stmt = $conn->prepare("SELECT container_number FROM shipping_freight WHERE id = ?");
        $stmt->bind_param("i", $freight_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $freight = $result->fetch_assoc();
        $stmt->close();

        if (!$freight) {
            $error_message = 'Freight not found in DIMS';
        } else {
            $location = resolveTrackingCurrentLocation(
                $_POST['status'],
                $at_sea,
                $_POST['city'] ?? '',
                $_POST['state'] ?? '',
                $_POST['location_country'] ?? '',
                $_POST['destination_port'],
                $_POST['destination_country']
            );

            // Prepare data for API call
            $post_data = [
                'freight_id' => $freight_id,
                'container_number' => $freight['container_number'],
                'status' => $_POST['status'],
                'update_date' => $_POST['update_date'],
                'update_time' => $_POST['update_time'],
                'on_time' => $_POST['on_time'],
                'city' => $location['city'],
                'state' => $location['state'],
                'location_country' => $location['location_country'],
                'timezone' => $_POST['timezone'],
                'eta_date' => $_POST['eta_date'] && $_POST['eta_date'] !== '' ? $_POST['eta_date'] : null,
                'eta_time' => null,
                'status_notes' => $_POST['status_notes'] ?? '',
                'carrier_status_notes' => $_POST['carrier_status_notes'] ?? ''
            ];

            $post_data['origin_port'] = $_POST['origin_port'];
            $post_data['origin_country'] = $_POST['origin_country'];
            $post_data['origin_date'] = $_POST['origin_date'];
            $post_data['origin_time'] = null;
            $post_data['destination_port'] = $_POST['destination_port'];
            $post_data['destination_country'] = $_POST['destination_country'];

            // Call function directly instead of via API
            try {
                // Add the tracking update
                $update_id = addTrackingUpdate($conn, $post_data, $_SESSION['user_id'], $has_terminal_override);

                if ($update_id) {
                    if ($has_terminal_override) {
                        consumeTrackingTerminalOverride($freight_id);
                    }
                    $success_message = 'Tracking update added successfully!';
                    // Redirect after 2 seconds
                    header('Refresh: 2; url=detail.php?id=' . $freight_id);
                } else {
                    $db_error = $conn->error;
                    $error_message = 'Failed to add tracking update' . ($db_error ? ': ' . $db_error : '');
                }
            } catch (Exception $e) {
                $error_message = 'Error: ' . $e->getMessage();
            }
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? 'add_update') === 'add_update') {
    $error_message = hasRole('admin')
        ? 'Please acknowledge the terminal shipment warning before adding an update.'
        : 'Tracking updates are disabled for Arrived and Delivered shipments.';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Freight Tracking - New Update</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/tracking.css">
    <style>
        .at-sea-checkbox {
            margin-top: 10px;
        }
    </style>
</head>
<body>
<?php
$user = getCurrentUser();
require_once __DIR__ . '/../includes/navigation.php';
?>

    <div class="container">
        <div class="update-container">
            <h1>Add Freight Tracking Update</h1>

            <?php if ($success_message): ?>
                <div class="message success"><?php echo htmlspecialchars($success_message, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>

            <?php if ($error_message): ?>
                <div class="message error"><?php echo htmlspecialchars($error_message, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>

            <?php if ($selected_freight_terminal && !hasRole('admin')): ?>
                <div class="message error">Tracking updates are disabled for Arrived and Delivered shipments.</div>
                <div class="form-actions">
                    <a href="detail.php?id=<?php echo $freight_id; ?>" class="btn-cancel">Back to Freight</a>
                </div>
            <?php elseif ($selected_freight_locked): ?>
                <div class="message error">
                    This container is already <?php echo htmlspecialchars(ucfirst(strtolower((string)$tracking_form_data['freight']['status'])), ENT_QUOTES, 'UTF-8'); ?>.
                    Adding another tracking update may change its final status. Do you want to continue?
                </div>
                <form method="POST" action="">
                    <input type="hidden" name="action" value="confirm_terminal_override">
                    <input type="hidden" name="freight_id" value="<?php echo $freight_id; ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['tracking_override_csrf'], ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="form-actions">
                        <button type="submit" class="btn-submit">OK</button>
                        <a href="detail.php?id=<?php echo $freight_id; ?>" class="btn-cancel">Cancel</a>
                    </div>
                </form>
            <?php else: ?>
            <form id="tracking-update-form" method="POST" action="" onsubmit="return validateLocationFields()">
                <input type="hidden" name="action" value="add_update">
                <?php if ($has_terminal_override): ?>
                    <input type="hidden" name="terminal_override_token" value="<?php echo htmlspecialchars($terminal_override_token, ENT_QUOTES, 'UTF-8'); ?>">
                <?php endif; ?>
                <!-- Select Freight Section -->
                <div class="form-section">
                    <div class="section-title">Select Freight</div>
                    <div class="form-row full">
                        <div class="form-group">
                            <label for="freight_id" class="required">Freight Number</label>
                            <select id="freight_id" name="freight_id" required onchange="freightChanged()" <?php echo $freight_id > 0 ? 'disabled' : ''; ?>>
                                <option value="">-- Select Freight --</option>
                                <?php
                                $freights = $freight_id > 0 && !empty($tracking_form_data['freight'])
                                    ? [$tracking_form_data['freight']]
                                    : getDimsFreightList($conn, 100);
                                foreach ($freights as $freight):
                                ?>
                                    <option value="<?php echo $freight['id']; ?>"
                                            <?php echo ($freight_id === $freight['id']) ? 'selected' : ''; ?>>
                                        [<?php echo htmlspecialchars($freight['container_number'], ENT_QUOTES, 'UTF-8'); ?>] -
                                        <?php echo $freight['vendor'] ? htmlspecialchars($freight['vendor'], ENT_QUOTES, 'UTF-8') : 'Unknown'; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($freight_id > 0): ?>
                                <input type="hidden" name="freight_id" value="<?php echo $freight_id; ?>">
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Origin Information Section -->
                <div class="form-section" id="origin-section">
                    <div class="section-title">Origin Information</div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="origin_port" class="required">Origin Port</label>
                            <input type="text" id="origin_port" name="origin_port"
                                   placeholder="e.g., Shanghai Port, Hong Kong Port"
                                   value="<?php echo getFormValue('origin_port'); ?>"
                                   required>
                        </div>
                        <div class="form-group">
                            <label for="origin_country" class="required">Origin Country</label>
                            <select id="origin_country" name="origin_country" required>
                                <option value="">-- Select Country --</option>
                                <?php foreach ($countries as $country): ?>
                                    <option value="<?php echo htmlspecialchars($country, ENT_QUOTES, 'UTF-8'); ?>" <?php echo isFormValueSelected('origin_country', $country); ?>><?php echo htmlspecialchars($country, ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-row full">
                        <div class="form-group">
                            <label for="origin_date" class="required">Origin Departure Date</label>
                            <input type="date" id="origin_date" name="origin_date" value="<?php echo getFormValue('origin_date'); ?>" required>
                        </div>
                    </div>
                </div>

                <!-- Destination Information Section -->
                <div class="form-section" id="destination-section">
                    <div class="section-title">Destination Information</div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="destination_port" class="required">Destination Port</label>
                            <input type="text" id="destination_port" name="destination_port"
                                   placeholder="e.g., Los Angeles Port, Seattle Port"
                                   value="<?php echo getFormValue('destination_port'); ?>"
                                   required>
                        </div>
                        <div class="form-group">
                            <label for="destination_country" class="required">Destination Country</label>
                            <select id="destination_country" name="destination_country" required>
                                <option value="">-- Select Country --</option>
                                <?php foreach ($countries as $country): ?>
                                    <option value="<?php echo htmlspecialchars($country, ENT_QUOTES, 'UTF-8'); ?>" <?php echo isFormValueSelected('destination_country', $country); ?>><?php echo htmlspecialchars($country, ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Update Status Section -->
                <div class="form-section">
                    <div class="section-title">Update Status</div>
                    <div class="form-row full">
                        <div class="form-group">
                            <label for="status" class="required">Status</label>
                            <select id="status" name="status" required onchange="toggleLocationFields()">
                                <option value="">-- Select Status --</option>
                                <?php foreach ($STATUS_COLORS as $status => $info): ?>
                                    <option value="<?php echo $status; ?>" <?php echo isFormValueSelected('status', $status); ?>><?php echo $info['label']; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Update Details Section -->
                <div class="form-section">
                    <div class="section-title">Update Details</div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="update_date" class="required">Update Date</label>
                            <input type="date" id="update_date" name="update_date" value="<?php echo getFormValue('update_date'); ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="update_time" class="required">Update Time (24hr)</label>
                            <input type="time" id="update_time" name="update_time" placeholder="HH:MM" value="<?php echo getFormValue('update_time'); ?>" required>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="required">On Time</label>
                            <div class="checkbox-group">
                                <label><input type="radio" name="on_time" value="Y" <?php echo isFormValueChecked('on_time', 'Y') ?: 'checked'; ?>> Yes</label>
                                <label><input type="radio" name="on_time" value="N" <?php echo isFormValueChecked('on_time', 'N'); ?>> No</label>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="eta_date">ETD Date</label>
                            <input type="date" id="eta_date" name="eta_date" value="<?php echo getFormValue('eta_date'); ?>">
                        </div>
                    </div>
                </div>

                <!-- Current Location Section -->
                <div class="form-section">
                    <div class="section-title">Current Location</div>
                    <div class="form-row full">
                        <div class="form-group at-sea-checkbox">
                            <label for="at_sea">
                                <input type="checkbox" id="at_sea" name="at_sea" value="1" onchange="toggleAtSea()" <?php echo isFormValueChecked('at_sea', '1'); ?>>
                                Currently at sea
                            </label>
                        </div>
                    </div>
                    <div id="location-fields">
                        <div class="form-row">
                            <div class="form-group">
                                <label for="city" class="required">City</label>
                                <input type="text" id="city" name="city" placeholder="e.g., Los Angeles, Shanghai" value="<?php echo getFormValue('city'); ?>">
                            </div>
                            <div class="form-group">
                                <label for="state" class="required">State/Province</label>
                                <input type="text" id="state" name="state" placeholder="e.g., CA, Shanghai" value="<?php echo getFormValue('state'); ?>">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="location_country" class="required">Country</label>
                                <select id="location_country" name="location_country">
                                    <option value="">-- Select Country --</option>
                                    <?php foreach ($countries as $country): ?>
                                        <option value="<?php echo htmlspecialchars($country, ENT_QUOTES, 'UTF-8'); ?>" <?php echo isFormValueSelected('location_country', $country); ?>><?php echo htmlspecialchars($country, ENT_QUOTES, 'UTF-8'); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="timezone" class="required">Time Zone</label>
                            <input type="text" id="timezone" name="timezone" placeholder="e.g., UTC, UTC+8, PST, EST" value="<?php echo getFormValue('timezone', 'UTC'); ?>" required>
                        </div>
                    </div>
                </div>

                <!-- Notes Section -->
                <div class="form-section">
                    <div class="section-title">Notes</div>
                    <div class="form-row full">
                        <div class="form-group">
                            <label for="carrier_status_notes">Carrier Status Notes</label>
                            <textarea id="carrier_status_notes" name="carrier_status_notes" placeholder="Detailed tracking notes from carrier..."><?php echo getFormValue('carrier_status_notes'); ?></textarea>
                        </div>
                    </div>
                    <div class="form-row full">
                        <div class="form-group">
                            <label for="status_notes">Internal Notes</label>
                            <textarea id="status_notes" name="status_notes" placeholder="Internal tracking information..."><?php echo getFormValue('status_notes'); ?></textarea>
                        </div>
                    </div>
                </div>

                <!-- Form Actions -->
                <div class="form-actions">
                    <button type="submit" class="btn-submit">Add Update</button>
                    <a href="dashboard.php" class="btn-cancel">Cancel</a>
                </div>
            </form>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$selected_freight_locked): ?>
    <script>
        function setSelectValue(id, value) {
            const select = document.getElementById(id);
            if (!select) return;

            const normalizedValue = value || '';
            if (normalizedValue && !Array.from(select.options).some(option => option.value === normalizedValue)) {
                select.add(new Option(normalizedValue, normalizedValue));
            }
            select.value = normalizedValue;
        }

        function applyFreightDefaults(defaults) {
            const textFields = [
                'origin_port', 'origin_date', 'destination_port',
                'update_date', 'update_time', 'city', 'state', 'timezone',
                'eta_date', 'status_notes', 'carrier_status_notes'
            ];
            textFields.forEach(id => {
                const field = document.getElementById(id);
                if (field) field.value = defaults[id] || '';
            });

            ['origin_country', 'destination_country', 'location_country', 'status'].forEach(id => {
                setSelectValue(id, defaults[id] || '');
            });

            const onTime = defaults.on_time || 'Y';
            document.querySelectorAll('input[name="on_time"]').forEach(radio => {
                radio.checked = radio.value === onTime;
            });

            document.getElementById('at_sea').checked = defaults.at_sea === '1';
            toggleAtSea(false);
        }

        function freightChanged() {
            const freight_id = document.getElementById('freight_id').value;
            if (!freight_id) {
                document.getElementById('tracking-update-form').reset();
                setDefaultDateTime();
                toggleAtSea(false);
                return;
            }

            fetch('api/freight.php?id=' + encodeURIComponent(freight_id))
                .then(response => {
                    if (!response.ok) throw new Error('Unable to load freight details');
                    return response.json();
                })
                .then(data => {
                    if (!data.defaults) throw new Error('Freight details are incomplete');
                    applyFreightDefaults(data.defaults);
                })
                .catch(e => {
                    console.error(e);
                    alert('Unable to load the selected freight details. Please try again.');
                });
        }

        function toggleAtSea(clearValues = true) {
            toggleLocationFields(clearValues);
        }

        function toggleLocationFields(clearValues = true) {
            const at_sea = document.getElementById('at_sea').checked;
            const arrived = document.getElementById('status').value === 'ARRIVED';
            const city = document.getElementById('city');
            const state = document.getElementById('state');
            const location_country = document.getElementById('location_country');
            const location_fields = document.getElementById('location-fields');
            const atSeaField = document.getElementById('at_sea');

            if (arrived) {
                atSeaField.checked = false;
                atSeaField.disabled = true;
                city.value = document.getElementById('destination_port').value;
                state.value = 'N/A';
                setSelectValue('location_country', document.getElementById('destination_country').value);
                location_fields.style.opacity = '0.5';
                location_fields.style.pointerEvents = 'none';
            } else if (at_sea) {
                atSeaField.disabled = false;
                city.value = 'At Sea';
                state.value = 'N/A';
                location_country.value = '';
                location_fields.style.opacity = '0.5';
                location_fields.style.pointerEvents = 'none';
            } else {
                atSeaField.disabled = false;
                if (clearValues) {
                    city.value = '';
                    state.value = '';
                    location_country.value = '';
                }
                location_fields.style.opacity = '1';
                location_fields.style.pointerEvents = 'auto';
            }
        }

        function validateLocationFields() {
            const at_sea = document.getElementById('at_sea').checked;
            const arrived = document.getElementById('status').value === 'ARRIVED';
            const city = document.getElementById('city').value.trim();
            const state = document.getElementById('state').value;
            const location_country = document.getElementById('location_country').value;

            // If at sea is checked, values should be set automatically
            if (at_sea || arrived) {
                return true;
            }

            // If not at sea, city, state and country are required
            if (!city) {
                alert('City is required');
                return false;
            }

            if (!state) {
                alert('State/Province is required');
                return false;
            }

            if (!location_country) {
                alert('Country is required');
                return false;
            }

            return true;
        }

        // Set today's date and current time as defaults
        function setDefaultDateTime() {
            const now = new Date();
            document.getElementById('update_date').valueAsDate = new Date(now.getFullYear(), now.getMonth(), now.getDate());

            // Format current time as HH:MM for time input
            const hours = String(now.getHours()).padStart(2, '0');
            const minutes = String(now.getMinutes()).padStart(2, '0');
            document.getElementById('update_time').value = `${hours}:${minutes}`;
        }

        // Set defaults on page load (only if fields are empty)
        window.addEventListener('load', function() {
            if (!document.getElementById('update_date').value) {
                setDefaultDateTime();
            }
            toggleAtSea(false);
        });

        document.getElementById('destination_port').addEventListener('input', function() {
            if (document.getElementById('status').value === 'ARRIVED') toggleLocationFields(false);
        });
        document.getElementById('destination_country').addEventListener('change', function() {
            if (document.getElementById('status').value === 'ARRIVED') toggleLocationFields(false);
        });
    </script>
    <?php endif; ?>

</body>
</html>
