<?php
require_once 'auth.php';
require_once 'db.php';

requireLogin();

$db = new CountertopsDB();
$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_column'])) {
    try {
        // Get database connection using reflection
        $reflection = new ReflectionClass($db);
        $dbProperty = $reflection->getProperty('db');
        $dbProperty->setAccessible(true);
        $pdo = $dbProperty->getValue($db);

        // Check if column already exists
        $stmt = $pdo->query("SHOW COLUMNS FROM countertops LIKE 'is_hidden'");
        $columnExists = $stmt->fetch();

        if ($columnExists) {
            $message = 'Column "is_hidden" already exists in the database.';
            $messageType = 'info';
        } else {
            // Add the column
            $pdo->exec("ALTER TABLE countertops ADD COLUMN is_hidden TINYINT(1) DEFAULT 0 AFTER in_stock");

            // Add index
            $pdo->exec("ALTER TABLE countertops ADD INDEX idx_is_hidden (is_hidden)");

            $message = 'Column "is_hidden" has been successfully added to the countertops table!';
            $messageType = 'success';
        }
    } catch (Exception $e) {
        if (function_exists('admin_report_exception')) admin_report_exception($e);
        $message = 'Error: ' . $e->getMessage();
        $messageType = 'error';
        (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')('Add column error: ' . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php if (function_exists('admin_error_reporter_script')) admin_error_reporter_script(); ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Hidden Column - Dardini Designs Admin</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Athena Light', Arial, sans-serif; background: #f2f0eb; color: #333; }
        .admin-container { max-width: 900px; margin: 0 auto; padding: 30px 20px; }
        .admin-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .admin-header h1 { font-size: 2rem; color: #b3a08e; }
        .admin-header a { padding: 10px 20px; background: #6c757d; color: white; text-decoration: none; border-radius: 5px; }
        .content { background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .message { padding: 15px; margin-bottom: 20px; border-radius: 5px; font-weight: 500; }
        .message.success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .message.error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .message.info { background: #d1ecf1; color: #0c5460; border: 1px solid #bee5eb; }
        .info-box { background: #e7f3ff; border: 1px solid #b3d9ff; padding: 15px; border-radius: 5px; margin-bottom: 20px; }
        .info-box h3 { color: #004085; margin-bottom: 10px; }
        .info-box p { color: #004085; line-height: 1.6; }
        .button-group { display: flex; gap: 10px; margin-top: 30px; }
        .btn { padding: 12px 20px; border: none; border-radius: 5px; font-size: 1rem; font-weight: 600; cursor: pointer; text-decoration: none; text-align: center; }
        .btn-add { background: #28a745; color: white; }
        .btn-add:hover { background: #218838; }
        .btn-cancel { background: #6c757d; color: white; }
        .btn-cancel:hover { background: #5a6268; }
    </style>
</head>
<body>
    <div class="admin-container">
        <div class="admin-header">
            <h1>Add Hidden Column</h1>
            <a href="index.php">← Back to Dashboard</a>
        </div>

        <?php if ($message): ?>
            <div class="message <?php echo $messageType; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="content">
            <div class="info-box">
                <h3>Database Migration</h3>
                <p>This will add the "is_hidden" column to the countertops table if it doesn't already exist.</p>
                <p style="margin-top: 10px;"><strong>Column Details:</strong></p>
                <ul style="margin-left: 20px; margin-top: 10px;">
                    <li>Column name: <code>is_hidden</code></li>
                    <li>Type: TINYINT(1)</li>
                    <li>Default value: 0 (not hidden)</li>
                    <li>Index: Added for performance</li>
                </ul>
            </div>

            <?php if (empty($message)): ?>
                <form method="POST">
                    <div class="button-group">
                        <button type="submit" name="add_column" value="1" class="btn btn-add">
                            Add is_hidden Column
                        </button>
                        <a href="index.php" class="btn btn-cancel">Cancel</a>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
