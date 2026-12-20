<?php
/**
 * Secure Configuration File
 * Reads environment variables from .env file
 * Never commit .env file to version control
 */

// Prevent direct access to this file
if (basename($_SERVER['PHP_SELF']) === 'config.php') {
    http_response_code(403);
    die('Access Denied');
}

// Load environment variables from .env file
function loadEnv($file = '.env') {
    if (!file_exists($file)) {
        die("Error: .env file not found. Please copy .env.example to .env and configure your settings.");
    }

    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        // Skip comments
        if (strpos(trim($line), '#') === 0) {
            continue;
        }

        // Parse the line
        list($key, $value) = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);

        // Set environment variable if not already set
        if (!empty($key)) {
            putenv("$key=$value");
        }
    }
}

// Load environment variables
loadEnv(__DIR__ . '/.env');

// Get database configuration from environment variables
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');
define('DB_NAME', getenv('DB_NAME') ?: 'stock_management');
define('APP_ENV', getenv('APP_ENV') ?: 'production');
define('APP_DEBUG', getenv('APP_DEBUG') === 'true');

$dims_request_started_at = microtime(true);
$dims_slow_request_ms = max(100, (int) (getenv('DIMS_SLOW_REQUEST_MS') ?: 1000));
register_shutdown_function(static function () use ($dims_request_started_at, $dims_slow_request_ms) {
    $duration_ms = (microtime(true) - $dims_request_started_at) * 1000;
    if ($duration_ms < $dims_slow_request_ms) {
        return;
    }

    $request_path = parse_url($_SERVER['REQUEST_URI'] ?? ($_SERVER['SCRIPT_NAME'] ?? 'cli'), PHP_URL_PATH);
    error_log(sprintf(
        'DIMS slow request: method=%s path=%s duration_ms=%.1f peak_memory_mb=%.1f',
        $_SERVER['REQUEST_METHOD'] ?? 'CLI',
        $request_path ?: 'unknown',
        $duration_ms,
        memory_get_peak_usage(true) / 1048576
    ));
});

require_once __DIR__ . '/includes/audit.php';

// Runtime configuration must stay side-effect free. Database and integration
// schema changes are applied explicitly through run_migrations.php.
try {
    $conn = new DimsAuditConnection();
    $conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 5);
    $conn->real_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME);

    if ($conn->connect_error) {
        if (APP_DEBUG) {
            die("Connection failed: " . $conn->connect_error);
        } else {
            die("Database connection failed. Please contact the administrator.");
        }
    }

    // Set charset to UTF8MB4
    $conn->set_charset("utf8mb4");

} catch (Exception $e) {
    if (APP_DEBUG) {
        die("Database Error: " . $e->getMessage());
    } else {
        die("Database connection failed. Please contact the administrator.");
    }
}

require_once __DIR__ . '/includes/batch_inventory.php';

/**
 * Log Activity Function
 * Records all user actions and changes to the activity_logs table
 *
 * @param string $action_type Type of action (add_stock, edit_stock, mark_sold, etc)
 * @param string $entity_type Type of entity (stock, category, pricing, etc)
 * @param int $entity_id ID of the affected record
 * @param string $sku_code SKU/Code for easy reference
 * @param string $description Description of the action
 * @param array $old_values Previous values (for edit operations)
 * @param array $new_values New values (for edit operations)
 * @param int|null $acting_user_id Explicit user ID for token-authenticated API requests
 */
function logActivity($action_type, $entity_type, $entity_id, $sku_code, $description, $old_values = null, $new_values = null, $acting_user_id = null) {
    global $conn;
    if ($acting_user_id !== null) {
        $user = $conn->prepare('SELECT username FROM users WHERE id=?');
        $user->bind_param('i', $acting_user_id);
        $user->execute();
        $name = $user->get_result()->fetch_assoc()['username'] ?? 'API user';
        $user->close();
        dimsAuditActor('api', (int) $acting_user_id, $name, 'authenticated_api');
    }
    $aliases = ['customer'=>'customers','supplier'=>'suppliers','category'=>'categories','shipping_freight_product'=>'shipping_freight_products'];
    $entity = $aliases[$entity_type] ?? $entity_type;
    if ($entity_id !== null) {
        $existing = $conn->prepare('SELECT id FROM activity_logs WHERE operation_id=@dims_audit_operation AND entity_type=? AND entity_id=? LIMIT 1');
        $existing->bind_param('si', $entity, $entity_id);
        $existing->execute();
        $recorded = $existing->get_result()->num_rows > 0;
        $existing->close();
        if ($recorded) return true;
    }
    return dimsWriteAudit($conn, $action_type, $entity, $entity_id, $sku_code, $description, $old_values, $new_values);
}
