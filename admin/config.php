<?php

require_once __DIR__ . '/includes/error-reporter.php';
// Load configuration from config.ini
$config = [];
$configFile = __DIR__ . '/../config.ini';
if (file_exists($configFile)) {
    // Suppress parse_ini_file warnings and handle errors
    $iniConfig = @parse_ini_file($configFile);
    if ($iniConfig === false) {
        // If parse_ini_file fails, try parsing manually line by line
        $lines = file($configFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            // Skip comments and section headers
            if (empty($line) || strpos(trim($line), ';') === 0 || strpos(trim($line), '[') === 0) {
                continue;
            }

            // Parse KEY=VALUE
            if (strpos($line, '=') !== false) {
                list($key, $value) = explode('=', $line, 2);
                $key = trim($key);
                $value = trim($value);

                // Remove quotes if present
                if ((strpos($value, '"') === 0 && strrpos($value, '"') === strlen($value) - 1) ||
                    (strpos($value, "'") === 0 && strrpos($value, "'") === strlen($value) - 1)) {
                    $value = substr($value, 1, -1);
                }

                if (!empty($key) && !empty($value)) {
                    $iniConfig[$key] = $value;
                }
            }
        }
    }

    if ($iniConfig) {
        foreach ($iniConfig as $key => $value) {
            if (!empty($value)) {
                $config[$key] = $value;
            }
        }
    }
}

// Set defaults if not in config.ini
$config['DB_TYPE'] = $config['DB_TYPE'] ?? 'sqlite';
$config['DB_HOST'] = $config['DB_HOST'] ?? 'localhost';
$config['DB_PORT'] = $config['DB_PORT'] ?? 3306;
$config['DB_NAME'] = $config['DB_NAME'] ?? 'dardini_countertops';
$config['DB_USER'] = $config['DB_USER'] ?? 'root';
$config['DB_PASS'] = $config['DB_PASS'] ?? '';
$config['DB_CHARSET'] = $config['DB_CHARSET'] ?? 'utf8mb4';
$config['DB_SQLITE_PATH'] = $config['DB_SQLITE_PATH'] ?? __DIR__ . '/../db/countertops.db';
$config['DB_ENABLE_FALLBACK'] = $config['DB_ENABLE_FALLBACK'] ?? 'true';
$config['ADMIN_NOTIFICATION_EMAIL'] = $config['ADMIN_NOTIFICATION_EMAIL'] ?? '71186.sonia@gmail.com';

// Define constants from config array
if (!defined('ADMIN_NOTIFICATION_EMAIL')) {
    define('ADMIN_NOTIFICATION_EMAIL', $config['ADMIN_NOTIFICATION_EMAIL']);
}
if (!defined('DB_TYPE')) {
    define('DB_TYPE', $config['DB_TYPE']);
}
if (!defined('DB_HOST')) {
    define('DB_HOST', $config['DB_HOST']);
}
if (!defined('DB_PORT')) {
    define('DB_PORT', $config['DB_PORT']);
}
if (!defined('DB_NAME')) {
    define('DB_NAME', $config['DB_NAME']);
}
if (!defined('DB_USER')) {
    define('DB_USER', $config['DB_USER']);
}
if (!defined('DB_PASS')) {
    define('DB_PASS', $config['DB_PASS']);
}
if (!defined('DB_CHARSET')) {
    define('DB_CHARSET', $config['DB_CHARSET']);
}
if (!defined('DB_SQLITE_PATH')) {
    define('DB_SQLITE_PATH', $config['DB_SQLITE_PATH']);
}
if (!defined('DB_ENABLE_FALLBACK')) {
    define('DB_ENABLE_FALLBACK', $config['DB_ENABLE_FALLBACK']);
}

// Ensure db directory exists
if (!is_dir(__DIR__ . '/../db')) {
    mkdir(__DIR__ . '/../db', 0755, true);
}

// Load database factory
require_once __DIR__ . '/db-factory.php';
require_once __DIR__ . '/schema-manager.php';

// Store connection info globally
global $dbConnection;
$dbConnection = null;

// Create database connection
function getDBConnection() {
    global $dbConnection;

    if ($dbConnection !== null) {
        return $dbConnection;
    }

    try {
        $connection = DatabaseFactory::createConnection([
            'type' => DB_TYPE,
            'host' => DB_HOST,
            'port' => DB_PORT,
            'name' => DB_NAME,
            'user' => DB_USER,
            'pass' => DB_PASS,
            'charset' => DB_CHARSET,
            'sqlite_path' => DB_SQLITE_PATH,
            'enable_fallback' => DB_ENABLE_FALLBACK === 'true'
        ]);

        $dbConnection = [
            'db' => $connection['db'],
            'type' => $connection['type']
        ];

        return $dbConnection;
    } catch (Exception $e) {
        if (function_exists('admin_report_exception')) admin_report_exception($e);
        die('Database connection failed: ' . $e->getMessage());
    }
}

// Initialize database tables
function initializeDatabase() {
    $connection = getDBConnection();
    $db = $connection['db'];
    $dbType = $connection['type'];

    $schema = new SchemaManager($db, $dbType);

    // Check if countertops table exists
    $counterTopsExists = $schema->tableExists('countertops');

    if (!$counterTopsExists) {
        // Create countertops table
        $db->exec("
        CREATE TABLE countertops (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL UNIQUE,
            slug TEXT NOT NULL UNIQUE,
            category TEXT NOT NULL,
            price DECIMAL(10, 2),
            description TEXT,
            short_description TEXT,
            main_image TEXT NOT NULL,
            additional_images TEXT,
            product_category_label TEXT,
            badge TEXT,
            specifications TEXT,
            promo_banner TEXT,
            in_stock BOOLEAN DEFAULT 1,
            is_hidden BOOLEAN DEFAULT 0,
            category_display_order INTEGER DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");

        // Create images table for managing multiple images
        $db->exec("
            CREATE TABLE countertop_images (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                countertop_id INTEGER NOT NULL,
                image_path TEXT NOT NULL,
                alt_text TEXT,
                display_order INTEGER DEFAULT 0,
                FOREIGN KEY(countertop_id) REFERENCES countertops(id) ON DELETE CASCADE
            )
        ");

        // Create specifications table
        $db->exec("
            CREATE TABLE countertop_specifications (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                countertop_id INTEGER NOT NULL,
                spec_label TEXT NOT NULL,
                spec_value TEXT NOT NULL,
                display_order INTEGER DEFAULT 0,
                FOREIGN KEY(countertop_id) REFERENCES countertops(id) ON DELETE CASCADE
            )
        ");
    } else {
        // Add missing columns to existing countertops table
        $countertopColumns = [
            'is_hidden' => 'BOOLEAN DEFAULT 0',
            'category_display_order' => 'INTEGER DEFAULT 0'
        ];

        $existingColumns = $schema->getColumnInfo('countertops');

        foreach ($countertopColumns as $column => $columnDef) {
            if (!in_array($column, $existingColumns)) {
                $schema->addColumnIfNotExists('countertops', $column, $columnDef);
            }
        }
    }

    // Check if leads table exists
    if (!$schema->tableExists('leads')) {
        // Create leads table
        $db->exec("
            CREATE TABLE leads (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                email TEXT,
                phone TEXT,
                role TEXT,
                countertop_id INTEGER,
                email_verified BOOLEAN DEFAULT 0,
                phone_verified BOOLEAN DEFAULT 0,
                verified_method TEXT,
                inquiry_details TEXT,
                slab_type TEXT,
                preferred_colors TEXT,
                require_fabricator BOOLEAN DEFAULT NULL,
                newsletter_signup BOOLEAN DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");
    } else {
        // Add missing columns if they don't exist
        $columns = [
            'slab_type' => 'TEXT',
            'preferred_colors' => 'TEXT',
            'require_fabricator' => 'BOOLEAN DEFAULT NULL',
            'newsletter_signup' => 'BOOLEAN DEFAULT 0',
            'customer_type' => 'TEXT',
            'zip_code' => 'TEXT',
            'fabricator' => 'TEXT',
            'project_type' => 'TEXT',
            'timeline' => 'TEXT',
            'profession' => 'TEXT',
            'company_name' => 'TEXT',
            'looking_for_supplier' => 'TEXT',
            'project_description' => 'TEXT',
            'city' => 'TEXT',
            'state' => 'TEXT',
            'slab_name' => 'TEXT',
            'verification_status' => 'TEXT'
        ];

        $existingColumns = $schema->getColumnInfo('leads');

        foreach ($columns as $column => $columnDef) {
            if (!in_array($column, $existingColumns)) {
                $schema->addColumnIfNotExists('leads', $column, $columnDef);
            }
        }
    }

    // Check if pricing_matrix table exists
    if (!$schema->tableExists('pricing_matrix')) {
        // Create pricing matrix table
        $db->exec("
            CREATE TABLE pricing_matrix (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                role TEXT NOT NULL UNIQUE,
                discount_percentage DECIMAL(5, 2) DEFAULT 0,
                description TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Insert default pricing matrix values
        $db->exec("
            INSERT INTO pricing_matrix (role, discount_percentage, description) VALUES
            ('homeowner', 0, 'Homeowner - Regular Pricing'),
            ('designer', 5, 'Designer - 5% Discount'),
            ('builder', 10, 'Builder - 10% Discount'),
            ('fabricator', 15, 'Fabricator - 15% Discount + Special Offer'),
            ('trade', 20, 'Trade Professional - 20% Discount')
        ");
    }

    // Check if otp_verification table exists
    if (!$schema->tableExists('otp_verification')) {
        // Create OTP verification table
        $db->exec("
            CREATE TABLE otp_verification (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                email_or_phone TEXT NOT NULL UNIQUE,
                otp_code TEXT NOT NULL,
                type TEXT NOT NULL,
                attempts INTEGER DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                expires_at TIMESTAMP
            )
        ");
    }

    // Check if verification_tokens table exists
    if (!$schema->tableExists('verification_tokens')) {
        // Create verification tokens table for trade user verification
        $db->exec("
            CREATE TABLE verification_tokens (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                lead_id INTEGER NOT NULL,
                token_hash TEXT NOT NULL UNIQUE,
                is_used BOOLEAN DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                expires_at TIMESTAMP,
                used_at TIMESTAMP,
                FOREIGN KEY(lead_id) REFERENCES leads(id) ON DELETE CASCADE
            )
        ");
    }

    // Check if slab_categories table exists
    if (!$schema->tableExists('slab_categories')) {
        // Create slab categories table
        $db->exec("
            CREATE TABLE slab_categories (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL UNIQUE,
                slug TEXT NOT NULL UNIQUE,
                description TEXT,
                display_order INTEGER DEFAULT 0,
                is_active BOOLEAN DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Insert default categories
        $db->exec("
            INSERT INTO slab_categories (name, slug, description, display_order) VALUES
            ('Marble', 'marble', 'Natural and engineered marble slabs', 1),
            ('Granite', 'granite', 'Durable granite countertops', 2),
            ('Quartzite', 'quartzite', 'Premium engineered quartzite', 3)
        ");
    }
}

// Call initialization on first load
initializeDatabase();
?>
