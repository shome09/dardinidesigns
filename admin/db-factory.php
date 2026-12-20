<?php

require_once __DIR__ . '/includes/error-reporter.php';
/**
 * Database Factory - Handles MySQL primary with SQLite fallback
 */
class DatabaseFactory {

    /**
     * Create database connection with fallback
     * Attempts MySQL connection first, falls back to SQLite on failure
     *
     * @param array $config Database configuration
     * @return array ['db' => PDO instance, 'type' => 'mysql'|'sqlite']
     * @throws Exception If both MySQL and SQLite fail
     */
    public static function createConnection($config = []) {
        // Use defaults from config constants if not provided
        $config = array_merge([
            'type' => defined('DB_TYPE') ? DB_TYPE : 'mysql',
            'host' => defined('DB_HOST') ? DB_HOST : 'localhost',
            'port' => defined('DB_PORT') ? DB_PORT : 3306,
            'name' => defined('DB_NAME') ? DB_NAME : 'dardini_countertops',
            'user' => defined('DB_USER') ? DB_USER : 'root',
            'pass' => defined('DB_PASS') ? DB_PASS : '',
            'charset' => defined('DB_CHARSET') ? DB_CHARSET : 'utf8mb4',
            'sqlite_path' => defined('DB_SQLITE_PATH') ? DB_SQLITE_PATH : __DIR__ . '/../db/countertops.db',
            'enable_fallback' => defined('DB_ENABLE_FALLBACK') ? DB_ENABLE_FALLBACK : true
        ], $config);

        // Try MySQL first if enabled
        if ($config['type'] === 'mysql' || $config['enable_fallback']) {
            try {
                return self::connectMySQL($config);
            } catch (PDOException $e) {
                if (function_exists('admin_report_exception')) admin_report_exception($e);
                (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("MySQL connection failed: " . $e->getMessage());

                // If MySQL fails and fallback is enabled, try SQLite
                if ($config['enable_fallback']) {
                    (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Attempting SQLite fallback...");
                    try {
                        return self::connectSQLite($config['sqlite_path']);
                    } catch (PDOException $sqlite_error) {
                        if (function_exists('admin_report_exception')) admin_report_exception($sqlite_error);
                        (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("SQLite fallback failed: " . $sqlite_error->getMessage());
                        throw new Exception("Database connection failed: Both MySQL and SQLite unavailable");
                    }
                } else {
                    throw $e;
                }
            }
        }

        // Use SQLite directly if MySQL not configured
        return self::connectSQLite($config['sqlite_path']);
    }

    /**
     * Connect to MySQL database
     *
     * @param array $config Database configuration
     * @return array ['db' => PDO instance, 'type' => 'mysql']
     * @throws PDOException
     */
    private static function connectMySQL($config) {
        $dsn = sprintf(
            "mysql:host=%s;port=%d;dbname=%s;charset=%s",
            $config['host'],
            $config['port'],
            $config['name'],
            $config['charset']
        );

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES " . $config['charset']
        ];

        $db = new PDO($dsn, $config['user'], $config['pass'], $options);

        // Verify connection
        $db->query("SELECT 1");

        (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Connected to MySQL database: " . $config['name']);

        return [
            'db' => $db,
            'type' => 'mysql'
        ];
    }

    /**
     * Connect to SQLite database
     *
     * @param string $path Path to SQLite database file
     * @return array ['db' => PDO instance, 'type' => 'sqlite']
     * @throws PDOException
     */
    private static function connectSQLite($path) {
        $db = new PDO('sqlite:' . $path);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        // Enable foreign keys for SQLite
        $db->exec('PRAGMA foreign_keys = ON');

        (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Connected to SQLite database: " . $path);

        return [
            'db' => $db,
            'type' => 'sqlite'
        ];
    }

    /**
     * Test database connection
     *
     * @param PDO $db Database instance
     * @return bool True if connection is valid
     */
    public static function testConnection($db) {
        try {
            $db->query("SELECT 1");
            return true;
        } catch (PDOException $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Database connection test failed: " . $e->getMessage());
            return false;
        }
    }
}
?>
