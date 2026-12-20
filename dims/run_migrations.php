<?php
/**
 * Database Migration Runner
 * Executes SQL migration files from the migrations/ directory
 * Reads database connection from .env file
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Load environment variables from .env
function loadEnv($path = __DIR__ . '/.env') {
    if (!file_exists($path)) {
        die("Error: .env file not found at {$path}\n");
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        // Skip comments
        if (strpos(trim($line), '#') === 0) {
            continue;
        }

        // Parse KEY=VALUE
        if (strpos($line, '=') !== false) {
            list($key, $value) = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);

            // Remove quotes if present
            if (preg_match('/^(["\'])(.*)\1$/', $value, $matches)) {
                $value = $matches[2];
            }

            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
        }
    }
}

// Load environment variables
loadEnv();

// Get database connection details from .env
$db_host = getenv('DB_HOST') ?: 'localhost';
$db_user = getenv('DB_USER') ?: 'root';
$db_pass = getenv('DB_PASS') ?: '';
$db_name = getenv('DB_NAME') ?: 'stock_manage';

echo "===========================================\n";
echo "  Database Migration Runner\n";
echo "===========================================\n\n";
echo "Database: {$db_name}\n";
echo "Host: {$db_host}\n\n";

// Connect to database
mysqli_report(MYSQLI_REPORT_OFF);
$conn = new mysqli($db_host, $db_user, $db_pass, $db_name);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error . "\n");
}

echo "✓ Connected to database successfully\n\n";

// Create migrations tracking table if it doesn't exist
$tracking_table_sql = "
CREATE TABLE IF NOT EXISTS `migration_history` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `migration_file` VARCHAR(255) NOT NULL UNIQUE,
    `executed_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_migration_file` (`migration_file`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
";

if ($conn->query($tracking_table_sql) === FALSE) {
    die("Error creating migration_history table: " . $conn->error . "\n");
}

// Get list of already executed migrations
$executed_migrations = [];
$result = $conn->query("SELECT migration_file FROM migration_history");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $executed_migrations[] = $row['migration_file'];
    }
}

// Get all migration files from migrations/ directory
$migrations_dir = __DIR__ . '/migrations/';
if (!is_dir($migrations_dir)) {
    die("Error: migrations/ directory not found\n");
}

$migration_files = glob($migrations_dir . '*.sql');
sort($migration_files); // Execute in alphabetical order

$options = getopt('', ['only:']);
if (!empty($options['only'])) {
    $only = basename((string) $options['only']);
    $migration_files = array_values(array_filter(
        $migration_files,
        static fn($path) => basename($path) === $only
    ));
    if (empty($migration_files)) {
        die("Error: migration not found: {$only}\n");
    }
}

if (empty($migration_files)) {
    echo "No migration files found in {$migrations_dir}\n";
    exit(0);
}

echo "Found " . count($migration_files) . " migration file(s)\n";
echo "-------------------------------------------\n\n";

$executed_count = 0;
$skipped_count = 0;
$failed_count = 0;

foreach ($migration_files as $file_path) {
    $filename = basename($file_path);

    // Skip if already executed
    if (in_array($filename, $executed_migrations)) {
        echo "⊘ SKIP: {$filename} (already executed)\n";
        $skipped_count++;
        continue;
    }

    echo "→ EXECUTING: {$filename}\n";

    // Read SQL file
    $sql = file_get_contents($file_path);
    if ($sql === false) {
        echo "  ✗ ERROR: Could not read file\n\n";
        $failed_count++;
        continue;
    }

    // Execute multi-query
    if ($conn->multi_query($sql)) {
        // Process all result sets
        do {
            if ($result = $conn->store_result()) {
                $result->free();
            }
        } while ($conn->more_results() && $conn->next_result());

        // Check for errors after processing all results
        if ($conn->error) {
            echo "  ✗ ERROR: " . $conn->error . "\n\n";
            $failed_count++;
            continue;
        }

        // Record successful migration
        $stmt = $conn->prepare("INSERT INTO migration_history (migration_file) VALUES (?)");
        $stmt->bind_param("s", $filename);

        if ($stmt->execute()) {
            echo "  ✓ SUCCESS\n\n";
            $executed_count++;
        } else {
            echo "  ✗ ERROR: Could not record migration: " . $stmt->error . "\n\n";
            $failed_count++;
        }

        $stmt->close();
    } else {
        echo "  ✗ ERROR: " . $conn->error . "\n\n";
        $failed_count++;
    }
}

echo "===========================================\n";
echo "  Migration Summary\n";
echo "===========================================\n";
echo "Executed: {$executed_count}\n";
echo "Skipped:  {$skipped_count}\n";
echo "Failed:   {$failed_count}\n";
echo "Total:    " . count($migration_files) . "\n";

if ($failed_count > 0) {
    echo "\n⚠ Some migrations failed. Please review errors above.\n";
    exit(1);
} else {
    echo "\n✓ All migrations completed successfully!\n";
    exit(0);
}

$conn->close();
