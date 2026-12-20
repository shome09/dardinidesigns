<?php


/**
 * Database Migration Manager
 *
 * This script checks for tables in the database and compares them with a migration file.
 * Features:
 * - Upload and parse SQL migration files
 * - Check if tables exist in the database
 * - Compare table schemas between database and migration file
 * - Create missing tables
 * - Provide detailed comparison reports
 *
 * Usage: Access via browser and upload a .sql migration file
 */

require_once 'config.php';
require_once 'auth.php';

// Only allow access from browser or CLI for now
if (php_sapi_name() !== 'cli' && !isset($_SESSION['user_id'])) {
    // For this script, allow access without full authentication for testing
    // In production, add proper authentication
    echo("Not Allowed!!!");
    exit;
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$message = '';
$error = '';
$report = [];
$upload_success = false;
$migration_tables = [];
$input_method = ''; // Track which input method was used

// Handle file upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['migration_file']) && !empty($_FILES['migration_file']['name'])) {
    $file = $_FILES['migration_file'];

    // Validate file
    if ($file['error'] === UPLOAD_ERR_OK) {
        $filename = basename($file['name']);

        // Check if it's a SQL file
        if (pathinfo($filename, PATHINFO_EXTENSION) !== 'sql') {
            $error = "Error: Only .sql files are allowed. Uploaded file: " . htmlspecialchars($filename);
        } else if ($file['size'] > 5 * 1024 * 1024) { // 5MB limit
            $error = "Error: File size exceeds 5MB limit.";
        } else {
            // Read the SQL file
            $sql_content = file_get_contents($file['tmp_name']);

            if ($sql_content === false) {
                $error = "Error: Could not read the uploaded file.";
            } else {
                // Parse the SQL file to extract CREATE TABLE statements
                $migration_tables = parseMigrationFile($sql_content);

                if (empty($migration_tables)) {
                    $error = "Error: No CREATE TABLE statements found in the migration file.";
                } else {
                    $message = "Successfully parsed " . count($migration_tables) . " table(s) from uploaded file.";
                    $upload_success = true;
                    $input_method = 'file';

                    // Automatically perform analysis
                    $action = 'analyze';
                }
            }
        }
    } else {
        $error = "Error uploading file: " . getUploadErrorMessage($file['error']);
    }
}

// Handle SQL code paste
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['migration_sql']) && !empty(trim($_POST['migration_sql']))) {
    $sql_content = $_POST['migration_sql'];

    // Validate SQL content
    if (strlen($sql_content) > 5 * 1024 * 1024) { // 5MB limit
        $error = "Error: SQL content exceeds 5MB limit.";
    } else {
        // Parse the SQL to extract CREATE TABLE statements
        $migration_tables = parseMigrationFile($sql_content);

        if (empty($migration_tables)) {
            $error = "Error: No CREATE TABLE statements found in the pasted SQL.";
        } else {
            $message = "Successfully parsed " . count($migration_tables) . " table(s) from pasted SQL.";
            $upload_success = true;
            $input_method = 'paste';

            // Automatically perform analysis
            $action = 'analyze';
        }
    }
}

// Handle actions
if ($action === 'analyze' && !empty($migration_tables)) {
    $report = analyzeTables($migration_tables);
}

if ($action === 'sync_schema' && !empty($migration_tables)) {
    $report = syncExistingTableSchemas($migration_tables);
}

if ($action === 'create_missing' && !empty($migration_tables)) {
    $report = createMissingTables($migration_tables);
}

if ($action === 'sync_all' && !empty($migration_tables)) {
    $report = syncAllTables($migration_tables);
}

/**
 * Parse SQL migration file and extract CREATE TABLE statements
 */
function parseMigrationFile($sql_content) {
    $tables = [];

    // Remove comments and extra whitespace
    $sql_content = preg_replace('/--.*?$/m', '', $sql_content); // Remove SQL comments
    $sql_content = preg_replace('/\/\*.*?\*\//s', '', $sql_content); // Remove block comments

    // Extract CREATE TABLE statements
    $pattern = '/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?(\w+)`?\s*\((.*?)\)\s*ENGINE/is';

    if (preg_match_all($pattern, $sql_content, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $match) {
            $table_name = $match[1];
            $table_definition = $match[2];

            $tables[$table_name] = [
                'name' => $table_name,
                'definition' => $table_definition,
                'full_statement' => $match[0]
            ];
        }
    }

    return $tables;
}

/**
 * Analyze tables: compare database with migration file
 */
function analyzeTables($migration_tables) {
    global $conn;

    $report = [
        'total_migration_tables' => count($migration_tables),
        'existing_tables' => 0,
        'missing_tables' => 0,
        'schema_match' => 0,
        'schema_mismatch' => 0,
        'tables' => []
    ];

    foreach ($migration_tables as $table_name => $table_info) {
        $table_exists = tableExists($table_name);

        $table_report = [
            'name' => $table_name,
            'exists' => $table_exists,
            'status' => $table_exists ? 'EXISTS' : 'MISSING',
            'schema_match' => null,
            'differences' => []
        ];

        if ($table_exists) {
            $report['existing_tables']++;

            // Get database schema
            $db_schema = getDatabaseTableSchema($table_name);

            // Compare schemas
            $comparison = compareSchemas($db_schema, $table_info['definition']);

            $table_report['schema_match'] = $comparison['match'];
            $table_report['differences'] = $comparison['differences'];

            if ($comparison['match']) {
                $report['schema_match']++;
            } else {
                $report['schema_mismatch']++;
            }
        } else {
            $report['missing_tables']++;
        }

        $report['tables'][] = $table_report;
    }

    return $report;
}

/**
 * Sync schema for existing tables only (add missing columns)
 */
function syncExistingTableSchemas($migration_tables) {
    global $conn;

    $report = analyzeTables($migration_tables);
    $synced = 0;
    $failed = 0;

    foreach ($migration_tables as $table_name => $table_info) {
        if (tableExists($table_name)) {
            // TABLE EXISTS - CHECK AND SYNC SCHEMA
            $db_schema = getDatabaseTableSchema($table_name);
            $comparison = compareSchemas($db_schema, $table_info['definition']);

            if (!$comparison['match']) {
                // Schema mismatch detected - add missing columns
                $migration_columns = parseColumnDefinitions($table_info['definition']);

                foreach ($migration_columns as $col_name => $col_def) {
                    if (!isset($db_schema[$col_name])) {
                        // Column is missing from database - add it
                        $alter_sql = "ALTER TABLE `$table_name` ADD COLUMN " . $col_def['definition'];

                        if ($conn->query($alter_sql)) {
                            $synced++;
                            // Update report to show column was added
                            foreach ($report['tables'] as &$t) {
                                if ($t['name'] === $table_name) {
                                    $t['schema_match'] = true;
                                    $t['status'] = 'SYNCED';
                                    if (!isset($t['added_columns'])) {
                                        $t['added_columns'] = [];
                                    }
                                    $t['added_columns'][] = $col_name;
                                }
                            }
                        } else {
                            // Column add failed
                            $failed++;
                            foreach ($report['tables'] as &$t) {
                                if ($t['name'] === $table_name) {
                                    $t['status'] = 'SYNC FAILED';
                                    if (!isset($t['errors'])) {
                                        $t['errors'] = [];
                                    }
                                    $t['errors'][] = "Failed to add column $col_name: " . $conn->error;
                                }
                            }
                        }
                    }
                }
            }
        }
    }

    $report['synced_tables'] = $synced;
    $report['failed_syncs'] = $failed;

    return $report;
}

/**
 * Create missing tables and sync schema for existing tables
 */
function createMissingTables($migration_tables) {
    global $conn;

    $report = analyzeTables($migration_tables);
    $created = 0;
    $failed = 0;
    $altered = 0;

    foreach ($migration_tables as $table_name => $table_info) {
        if (!tableExists($table_name)) {
            // CREATE MISSING TABLE
            if (preg_match('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?' . $table_name . '`?\s*\((.*?)\)\s*ENGINE.*?;/is', $table_info['full_statement'] . ';', $matches)) {
                $full_sql = 'CREATE TABLE IF NOT EXISTS `' . $table_name . '` (' . $matches[1] . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';

                if ($conn->query($full_sql)) {
                    $created++;
                    // Update table report
                    foreach ($report['tables'] as &$t) {
                        if ($t['name'] === $table_name) {
                            $t['status'] = 'CREATED';
                            $t['exists'] = true;
                        }
                    }
                } else {
                    $failed++;
                    foreach ($report['tables'] as &$t) {
                        if ($t['name'] === $table_name) {
                            $t['status'] = 'FAILED TO CREATE';
                            $t['error'] = $conn->error;
                        }
                    }
                }
            }
        } else {
            // TABLE EXISTS - CHECK AND SYNC SCHEMA
            $db_schema = getDatabaseTableSchema($table_name);
            $comparison = compareSchemas($db_schema, $table_info['definition']);

            if (!$comparison['match']) {
                // Schema mismatch detected - add missing columns
                $db_columns = array_keys($db_schema);
                $migration_columns = parseColumnDefinitions($table_info['definition']);

                foreach ($migration_columns as $col_name => $col_def) {
                    if (!isset($db_schema[$col_name])) {
                        // Column is missing from database - add it
                        $alter_sql = "ALTER TABLE `$table_name` ADD COLUMN " . $col_def['definition'];

                        if ($conn->query($alter_sql)) {
                            $altered++;
                            // Update report to show column was added
                            foreach ($report['tables'] as &$t) {
                                if ($t['name'] === $table_name) {
                                    $t['schema_match'] = true;
                                    $t['status'] = 'SYNCED';
                                    if (!isset($t['added_columns'])) {
                                        $t['added_columns'] = [];
                                    }
                                    $t['added_columns'][] = $col_name;
                                }
                            }
                        } else {
                            // Column add failed
                            foreach ($report['tables'] as &$t) {
                                if ($t['name'] === $table_name) {
                                    $t['status'] = 'SYNC FAILED';
                                    if (!isset($t['errors'])) {
                                        $t['errors'] = [];
                                    }
                                    $t['errors'][] = "Failed to add column $col_name: " . $conn->error;
                                }
                            }
                        }
                    }
                }
            }
        }
    }

    $report['created_tables'] = $created;
    $report['failed_tables'] = $failed;
    $report['altered_tables'] = $altered;

    return $report;
}

/**
 * Sync all tables: create missing and show mismatches
 */
function syncAllTables($migration_tables) {
    $report = createMissingTables($migration_tables);
    return $report;
}

/**
 * Check if table exists in database
 */
function tableExists($table_name) {
    global $conn;

    $result = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table_name) . "'");
    return $result && $result->num_rows > 0;
}

/**
 * Get table schema from database
 */
function getDatabaseTableSchema($table_name) {
    global $conn;

    $result = $conn->query("DESCRIBE `" . $conn->real_escape_string($table_name) . "`");
    $schema = [];

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $schema[$row['Field']] = [
                'type' => $row['Type'],
                'null' => $row['Null'],
                'key' => $row['Key'],
                'default' => $row['Default'],
                'extra' => $row['Extra']
            ];
        }
    }

    return $schema;
}

/**
 * Compare migration definition with database schema
 */
function compareSchemas($db_schema, $migration_definition) {
    // Extract column definitions from migration
    $migration_columns = parseColumnDefinitions($migration_definition);

    $differences = [];
    $match = true;

    // Check for columns in migration that don't exist in DB
    foreach ($migration_columns as $col_name => $col_def) {
        if (!isset($db_schema[$col_name])) {
            $differences[] = "Missing column: $col_name";
            $match = false;
        }
    }

    // Check for columns in DB that don't exist in migration
    foreach ($db_schema as $col_name => $col_info) {
        if (!isset($migration_columns[$col_name])) {
            $differences[] = "Extra column in database: $col_name";
            $match = false;
        }
    }

    return [
        'match' => $match && empty($differences),
        'differences' => $differences
    ];
}

/**
 * Parse column definitions from migration file
 */
function parseColumnDefinitions($definition) {
    $columns = [];

    // Split by comma, but not inside parentheses
    $parts = preg_split('/,(?![^()]*\))/', $definition);

    foreach ($parts as $part) {
        $part = trim($part);

        // Extract column name (first word)
        if (preg_match('/^\s*`?(\w+)`?\s+/i', $part, $matches)) {
            $col_name = $col_name = $matches[1];

            // Skip constraints that aren't columns
            if (!in_array(strtoupper($col_name), ['PRIMARY', 'FOREIGN', 'UNIQUE', 'KEY', 'INDEX', 'CONSTRAINT'])) {
                $columns[$col_name] = [
                    'definition' => $part
                ];
            }
        }
    }

    return $columns;
}

/**
 * Get upload error message
 */
function getUploadErrorMessage($error_code) {
    $errors = [
        UPLOAD_ERR_OK => 'No error',
        UPLOAD_ERR_INI_SIZE => 'File exceeds server upload limit',
        UPLOAD_ERR_FORM_SIZE => 'File exceeds form upload limit',
        UPLOAD_ERR_PARTIAL => 'File was only partially uploaded',
        UPLOAD_ERR_NO_FILE => 'No file was uploaded',
        UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary directory',
        UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
        UPLOAD_ERR_EXTENSION => 'Upload stopped by extension'
    ];

    return $errors[$error_code] ?? 'Unknown upload error';
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Migration Manager</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
        }

        .header {
            background: white;
            padding: 30px;
            border-radius: 8px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .header h1 {
            color: #333;
            margin-bottom: 10px;
        }

        .header p {
            color: #666;
            font-size: 14px;
        }

        .upload-section {
            background: white;
            padding: 30px;
            border-radius: 8px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .upload-section h2 {
            color: #333;
            margin-bottom: 20px;
            font-size: 18px;
        }

        .form-group {
            margin-bottom: 15px;
        }

        label {
            display: block;
            color: #333;
            font-weight: 500;
            margin-bottom: 8px;
        }

        input[type="file"] {
            display: block;
            padding: 10px;
            border: 2px solid #ddd;
            border-radius: 4px;
            width: 100%;
            cursor: pointer;
        }

        input[type="file"]:hover {
            border-color: #667eea;
        }

        .button-group {
            display: flex;
            gap: 10px;
            margin-top: 20px;
        }

        button {
            padding: 12px 24px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-primary {
            background: #667eea;
            color: white;
        }

        .btn-primary:hover {
            background: #5568d3;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);
        }

        .btn-success {
            background: #48bb78;
            color: white;
        }

        .btn-success:hover {
            background: #38a169;
        }

        .btn-info {
            background: #4299e1;
            color: white;
        }

        .btn-info:hover {
            background: #3182ce;
        }

        .message {
            padding: 15px;
            border-radius: 4px;
            margin-bottom: 20px;
            display: none;
        }

        .message.show {
            display: block;
        }

        .message.success {
            background: #c6f6d5;
            border-left: 4px solid #48bb78;
            color: #22543d;
        }

        .message.error {
            background: #fed7d7;
            border-left: 4px solid #f56565;
            color: #742a2a;
        }

        .report-section {
            background: white;
            padding: 30px;
            border-radius: 8px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            display: none;
        }

        .report-section.show {
            display: block;
        }

        .report-section h2 {
            color: #333;
            margin-bottom: 20px;
            font-size: 18px;
            border-bottom: 2px solid #667eea;
            padding-bottom: 10px;
        }

        .summary-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 30px;
        }

        .stat-box {
            padding: 20px;
            border-radius: 4px;
            text-align: center;
        }

        .stat-box h3 {
            font-size: 14px;
            color: #666;
            margin-bottom: 10px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .stat-box .number {
            font-size: 32px;
            font-weight: bold;
        }

        .stat-box.total {
            background: #edf2f7;
            color: #2d3748;
        }

        .stat-box.success {
            background: #c6f6d5;
            color: #22543d;
        }

        .stat-box.danger {
            background: #fed7d7;
            color: #742a2a;
        }

        .stat-box.warning {
            background: #feebc8;
            color: #7c2d12;
        }

        .tables-list {
            border: 1px solid #e2e8f0;
            border-radius: 4px;
            overflow: hidden;
        }

        .table-row {
            padding: 15px;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .table-row:last-child {
            border-bottom: none;
        }

        .table-row:hover {
            background: #f7fafc;
        }

        .table-info {
            flex: 1;
        }

        .table-name {
            font-weight: 600;
            color: #2d3748;
            margin-bottom: 5px;
        }

        .table-status {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-right: 10px;
        }

        .status-exists {
            background: #c6f6d5;
            color: #22543d;
        }

        .status-missing {
            background: #fed7d7;
            color: #742a2a;
        }

        .status-created {
            background: #bee3f8;
            color: #2c5282;
        }

        .status-match {
            background: #c6f6d5;
            color: #22543d;
        }

        .status-mismatch {
            background: #feebc8;
            color: #7c2d12;
        }

        .table-differences {
            margin-top: 10px;
            padding: 10px;
            background: #fff5f5;
            border-left: 3px solid #f56565;
            border-radius: 2px;
            font-size: 12px;
            color: #742a2a;
        }

        .table-differences li {
            margin-left: 20px;
            margin-bottom: 5px;
        }

        .table-differences li:last-child {
            margin-bottom: 0;
        }

        .action-buttons {
            display: flex;
            gap: 10px;
            margin-top: 20px;
        }

        .action-buttons button {
            padding: 10px 16px;
            font-size: 13px;
        }

        .info-box {
            padding: 15px;
            background: #bee3f8;
            border-left: 4px solid #4299e1;
            color: #2c5282;
            border-radius: 4px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .connection-status {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-left: 10px;
        }

        .connection-ok {
            background: #c6f6d5;
            color: #22543d;
        }

        .connection-error {
            background: #fed7d7;
            color: #742a2a;
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <h1>🗄️ Database Migration Manager</h1>
            <p>Upload a SQL migration file to compare tables with your database and create missing tables</p>
            <p style="margin-top: 10px;">
                Database: <strong><?php echo htmlspecialchars(DB_NAME); ?></strong>
                <span class="connection-status connection-ok">✓ Connected</span>
            </p>
        </div>

        <!-- Messages -->
        <?php if (!empty($message)): ?>
            <div class="message success show">
                ✓ <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="message error show">
                ✗ <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <!-- Upload Section -->
        <div class="upload-section">
            <h2>📤 Upload or Paste Migration SQL</h2>

            <!-- Tab Navigation -->
            <div style="display: flex; gap: 10px; margin-bottom: 20px; border-bottom: 2px solid #e2e8f0; padding-bottom: 0;">
                <button type="button" onclick="switchTab('upload')" id="upload-tab" class="tab-button active" style="padding: 12px 20px; background: transparent; border: none; border-bottom: 3px solid #667eea; color: #667eea; font-weight: 600; cursor: pointer;">📤 Upload File</button>
                <button type="button" onclick="switchTab('paste')" id="paste-tab" class="tab-button" style="padding: 12px 20px; background: transparent; border: none; border-bottom: 3px solid transparent; color: #999; font-weight: 600; cursor: pointer;">📋 Paste SQL</button>
            </div>

            <!-- Upload Tab -->
            <div id="upload-content" class="tab-content" style="display: block;">
                <form method="POST" enctype="multipart/form-data">
                    <div class="form-group">
                        <label for="migration_file">Select .sql Migration File:</label>
                        <input type="file" id="migration_file" name="migration_file" accept=".sql">
                    </div>
                    <div class="button-group">
                        <button type="submit" class="btn-primary">Upload & Analyze</button>
                    </div>
                </form>
            </div>

            <!-- Paste Tab -->
            <div id="paste-content" class="tab-content" style="display: none;">
                <form method="POST">
                    <div class="form-group">
                        <label for="migration_sql">Paste SQL Migration Code:</label>
                        <textarea id="migration_sql" name="migration_sql" style="width: 100%; height: 300px; padding: 12px; border: 2px solid #ddd; border-radius: 4px; font-family: 'Courier New', monospace; font-size: 13px; resize: vertical;" placeholder="Paste your SQL migration code here (max 5MB)..."></textarea>
                    </div>
                    <div class="button-group">
                        <button type="submit" class="btn-primary">Analyze Pasted SQL</button>
                    </div>
                </form>
            </div>

            <div class="info-box" style="margin-top: 20px;">
                <strong>ℹ️ How it works:</strong>
                <ul style="margin-left: 20px; margin-top: 10px;">
                    <li>Upload a .sql file OR paste SQL code directly</li>
                    <li>The script will parse all CREATE TABLE statements</li>
                    <li>It will compare each table with your database</li>
                    <li>Missing tables can be created automatically</li>
                    <li>Schema mismatches are highlighted for review</li>
                    <li>Max size: 5MB (upload or paste)</li>
                </ul>
            </div>
        </div>

        <script>
            function switchTab(tab) {
                // Hide all content
                document.getElementById('upload-content').style.display = 'none';
                document.getElementById('paste-content').style.display = 'none';

                // Remove active state from all tabs
                document.getElementById('upload-tab').classList.remove('active');
                document.getElementById('paste-tab').classList.remove('active');

                // Show selected content
                if (tab === 'upload') {
                    document.getElementById('upload-content').style.display = 'block';
                    document.getElementById('upload-tab').classList.add('active');
                    document.getElementById('upload-tab').style.color = '#667eea';
                    document.getElementById('upload-tab').style.borderBottomColor = '#667eea';
                    document.getElementById('paste-tab').style.color = '#999';
                    document.getElementById('paste-tab').style.borderBottomColor = 'transparent';
                } else if (tab === 'paste') {
                    document.getElementById('paste-content').style.display = 'block';
                    document.getElementById('paste-tab').classList.add('active');
                    document.getElementById('paste-tab').style.color = '#667eea';
                    document.getElementById('paste-tab').style.borderBottomColor = '#667eea';
                    document.getElementById('upload-tab').style.color = '#999';
                    document.getElementById('upload-tab').style.borderBottomColor = 'transparent';
                }
            }
        </script>

        <!-- Report Section -->
        <?php if (!empty($report) && $upload_success): ?>
            <div class="report-section show">
                <h2>📊 Analysis Report</h2>

                <!-- Summary Stats -->
                <div class="summary-stats">
                    <div class="stat-box total">
                        <h3>Total Tables</h3>
                        <div class="number"><?php echo $report['total_migration_tables']; ?></div>
                    </div>
                    <div class="stat-box success">
                        <h3>Existing</h3>
                        <div class="number"><?php echo $report['existing_tables']; ?></div>
                    </div>
                    <div class="stat-box danger">
                        <h3>Missing</h3>
                        <div class="number"><?php echo $report['missing_tables']; ?></div>
                    </div>
                    <div class="stat-box warning">
                        <h3>Schema Mismatch</h3>
                        <div class="number"><?php echo $report['schema_mismatch']; ?></div>
                    </div>
                </div>

                <?php if ($action === 'sync_schema' && isset($report['synced_tables'])): ?>
                    <div class="info-box">
                        <strong>✓ Schema Sync Summary:</strong>
                        <ul style="margin-left: 20px; margin-top: 10px;">
                            <li>Columns added: <?php echo $report['synced_tables']; ?></li>
                            <li>Failed: <?php echo $report['failed_syncs']; ?></li>
                        </ul>
                    </div>
                <?php endif; ?>

                <?php if ($action === 'create_missing' && isset($report['created_tables'])): ?>
                    <div class="info-box">
                        <strong>✓ Sync Summary:</strong>
                        <ul style="margin-left: 20px; margin-top: 10px;">
                            <li>Created: <?php echo $report['created_tables']; ?> table(s)</li>
                            <li>Schema synced: <?php echo $report['altered_tables']; ?> table(s)</li>
                            <li>Failed: <?php echo $report['failed_tables']; ?> table(s)</li>
                        </ul>
                    </div>
                <?php endif; ?>

                <!-- Tables List -->
                <h3 style="color: #333; margin-bottom: 15px; margin-top: 30px;">Table Details:</h3>
                <div class="tables-list">
                    <?php foreach ($report['tables'] as $table): ?>
                        <div class="table-row">
                            <div class="table-info">
                                <div class="table-name"><?php echo htmlspecialchars($table['name']); ?></div>
                                <div>
                                    <span class="table-status status-<?php echo strtolower($table['status'] === 'EXISTS' ? 'exists' : ($table['status'] === 'MISSING' ? 'missing' : ($table['status'] === 'CREATED' ? 'created' : 'exists'))); ?>">
                                        <?php echo $table['status']; ?>
                                    </span>
                                    <?php if ($table['exists'] && $table['schema_match'] !== null): ?>
                                        <span class="table-status status-<?php echo $table['schema_match'] ? 'match' : 'mismatch'; ?>">
                                            Schema <?php echo $table['schema_match'] ? 'Match' : 'Mismatch'; ?>
                                        </span>
                                    <?php endif; ?>
                                </div>

                                <?php if (!empty($table['added_columns'])): ?>
                                    <div class="table-differences" style="background: #c6f6d5; border-left-color: #48bb78;">
                                        <strong>✓ Columns Added:</strong>
                                        <ul>
                                            <?php foreach ($table['added_columns'] as $col): ?>
                                                <li><?php echo htmlspecialchars($col); ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($table['differences']) && empty($table['added_columns'])): ?>
                                    <div class="table-differences">
                                        <strong>Differences:</strong>
                                        <ul>
                                            <?php foreach ($table['differences'] as $diff): ?>
                                                <li><?php echo htmlspecialchars($diff); ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                <?php endif; ?>

                                <?php if (isset($table['error'])): ?>
                                    <div class="table-differences" style="background: #fff5f5; border-left-color: #f56565;">
                                        <strong>Error:</strong> <?php echo htmlspecialchars($table['error']); ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($table['errors'])): ?>
                                    <div class="table-differences" style="background: #fff5f5; border-left-color: #f56565;">
                                        <strong>Sync Errors:</strong>
                                        <ul>
                                            <?php foreach ($table['errors'] as $err): ?>
                                                <li><?php echo htmlspecialchars($err); ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Action Buttons -->
                <div class="action-buttons" style="display: flex; gap: 10px; flex-wrap: wrap;">
                    <!-- Sync Existing Tables Schema Button -->
                    <?php if ($report['schema_mismatch'] > 0): ?>
                        <form method="POST" style="display: inline;">
                            <input type="hidden" name="action" value="sync_schema">
                            <button type="submit" class="btn-info" onclick="return confirm('Sync schema for ' + <?php echo $report['schema_mismatch']; ?> + ' table(s) with mismatches?\n\nThis will add missing columns to existing tables.');">
                                🔄 Sync Schema (<?php echo $report['schema_mismatch']; ?>)
                            </button>
                        </form>
                    <?php endif; ?>

                    <!-- Create Missing Tables Button -->
                    <?php if ($report['missing_tables'] > 0): ?>
                        <form method="POST" style="display: inline;">
                            <input type="hidden" name="action" value="create_missing">
                            <input type="hidden" name="create_submit" value="1">
                            <button type="submit" class="btn-success" onclick="return confirm('Create ' + <?php echo $report['missing_tables']; ?> + ' missing table(s)\n\nand sync schema for existing tables?');">
                                ✓ Create & Sync All (<?php echo $report['missing_tables']; ?> missing)
                            </button>
                        </form>
                    <?php endif; ?>

                    <!-- Refresh Button -->
                    <form method="GET" style="display: inline;">
                        <input type="hidden" name="action" value="analyze">
                        <button type="submit" class="btn-info">🔄 Refresh Report</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
