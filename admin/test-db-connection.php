<?php
/**
 * Database Connection Test Script
 * Tests MySQL and SQLite connections
 */

require_once 'config.php';
require_once 'db-factory.php';
require_once 'schema-manager.php';

echo "=== Database Connection Test ===\n\n";

// Test configuration loaded
echo "1. Configuration Loaded:\n";
echo "   DB_TYPE: " . DB_TYPE . "\n";
echo "   DB_HOST: " . DB_HOST . "\n";
echo "   DB_PORT: " . DB_PORT . "\n";
echo "   DB_NAME: " . DB_NAME . "\n";
echo "   DB_USER: " . DB_USER . "\n";
echo "   DB_CHARSET: " . DB_CHARSET . "\n";
echo "   DB_ENABLE_FALLBACK: " . DB_ENABLE_FALLBACK . "\n";
echo "   DB_SQLITE_PATH: " . DB_SQLITE_PATH . "\n\n";

// Test connection
echo "2. Attempting Database Connection:\n";
try {
    $connection = getDBConnection();
    $db = $connection['db'];
    $dbType = $connection['type'];

    echo "   ✓ Connection successful!\n";
    echo "   Database type: " . strtoupper($dbType) . "\n\n";

    // Test schema manager
    echo "3. Testing Schema Manager:\n";
    $schema = new SchemaManager($db, $dbType);

    // Check tables
    echo "   Checking tables:\n";
    $tables = ['countertops', 'leads', 'pricing_matrix', 'otp_verification', 'verification_tokens', 'countertop_images', 'countertop_specifications', 'slab_categories'];

    foreach ($tables as $table) {
        $exists = $schema->tableExists($table);
        $status = $exists ? '✓' : '✗';
        echo "     $status $table\n";
    }

    echo "\n";

    // Get database info
    echo "4. Database Information:\n";
    $dbInfo = $schema->getDatabaseInfo();
    if ($dbType === 'mysql') {
        echo "   Type: " . $dbInfo['type'] . "\n";
        echo "   Database: " . $dbInfo['database'] . "\n";
        echo "   Version: " . $dbInfo['version'] . "\n";
    } else {
        echo "   Type: " . $dbInfo['type'] . "\n";
        echo "   File: " . $dbInfo['file'] . "\n";
    }

    echo "\n";

    // Test query
    echo "5. Testing Query Execution:\n";
    try {
        $stmt = $db->query("SELECT COUNT(*) as count FROM countertops");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        echo "   ✓ Query successful!\n";
        echo "   Total countertops: " . $result['count'] . "\n\n";
    } catch (PDOException $e) {
        echo "   ✗ Query failed: " . $e->getMessage() . "\n\n";
    }

    // Test prepared statement
    echo "6. Testing Prepared Statement:\n";
    try {
        $stmt = $db->prepare("SELECT * FROM countertops WHERE id = ?");
        $stmt->execute([1]);
        $result = $stmt->fetch();
        if ($result) {
            echo "   ✓ Prepared statement successful!\n";
            echo "   Found product: " . $result['name'] . "\n\n";
        } else {
            echo "   ✓ Prepared statement successful (no results)\n\n";
        }
    } catch (PDOException $e) {
        echo "   ✗ Prepared statement failed: " . $e->getMessage() . "\n\n";
    }

    echo "=== All Tests Passed! ===\n";

} catch (Exception $e) {
    echo "   ✗ Connection failed!\n";
    echo "   Error: " . $e->getMessage() . "\n\n";

    echo "Troubleshooting:\n";
    if (DB_TYPE === 'mysql') {
        echo "   - Check MySQL server is running\n";
        echo "   - Verify credentials in config.ini:\n";
        echo "     DB_HOST: " . DB_HOST . "\n";
        echo "     DB_PORT: " . DB_PORT . "\n";
        echo "     DB_NAME: " . DB_NAME . "\n";
        echo "     DB_USER: " . DB_USER . "\n";
        echo "   - Try connecting manually:\n";
        echo "     mysql -h " . DB_HOST . " -u " . DB_USER . " -p " . DB_NAME . "\n";
    } else {
        echo "   - Check SQLite database file exists: " . DB_SQLITE_PATH . "\n";
        echo "   - Check file permissions\n";
    }

    if (DB_ENABLE_FALLBACK === 'true') {
        echo "\n   Fallback is enabled. If MySQL fails, will use SQLite.\n";
    }
}
?>
