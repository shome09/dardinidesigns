<?php
/**
 * Schema Manager - Database-agnostic table and schema operations
 */
class SchemaManager {
    private $db;
    private $dbType;

    public function __construct($db, $dbType = 'sqlite') {
        $this->db = $db;
        $this->dbType = $dbType;
    }

    /**
     * Check if table exists
     *
     * @param string $tableName
     * @return bool
     */
    public function tableExists($tableName) {
        try {
            if ($this->dbType === 'mysql') {
                $stmt = $this->db->prepare("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?");
                $stmt->execute([$tableName]);
                return $stmt->fetch() !== false;
            } else {
                // SQLite
                $stmt = $this->db->query(
                    "SELECT name FROM sqlite_master WHERE type='table' AND name = '{$tableName}'"
                );
                return $stmt->fetch() !== false;
            }
        } catch (PDOException $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Error checking table existence: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get auto-increment column definition
     *
     * @return string
     */
    public function getAutoIncrementSQL() {
        return $this->dbType === 'mysql'
            ? 'INT AUTO_INCREMENT PRIMARY KEY'
            : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    }

    /**
     * Get text field type
     *
     * @param int|null $maxLength Optional max length for VARCHAR
     * @return string
     */
    public function getTextType($maxLength = null) {
        if ($this->dbType === 'mysql') {
            return $maxLength ? "VARCHAR({$maxLength})" : 'TEXT';
        }
        return 'TEXT';
    }

    /**
     * Get boolean field type
     *
     * @return string
     */
    public function getBooleanType() {
        return $this->dbType === 'mysql' ? 'TINYINT(1)' : 'BOOLEAN';
    }

    /**
     * Get timestamp default
     *
     * @param bool $onUpdate Include ON UPDATE for MySQL
     * @return string
     */
    public function getTimestampDefault($onUpdate = false) {
        if ($this->dbType === 'mysql' && $onUpdate) {
            return 'TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP';
        }
        return 'TIMESTAMP DEFAULT CURRENT_TIMESTAMP';
    }

    /**
     * Get list of column names for a table
     *
     * @param string $tableName
     * @return array List of column names
     */
    public function getColumnInfo($tableName) {
        try {
            if ($this->dbType === 'mysql') {
                $stmt = $this->db->query("DESCRIBE {$tableName}");
                $columns = [];
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $columns[] = $row['Field'];
                }
                return $columns;
            } else {
                // SQLite
                $stmt = $this->db->query("PRAGMA table_info({$tableName})");
                $columns = [];
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $columns[] = $row['name'];
                }
                return $columns;
            }
        } catch (PDOException $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Error getting column info: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Add column to table (if not exists)
     *
     * @param string $tableName
     * @param string $columnName
     * @param string $columnDefinition
     * @return bool
     */
    public function addColumnIfNotExists($tableName, $columnName, $columnDefinition) {
        try {
            $columns = $this->getColumnInfo($tableName);
            if (in_array($columnName, $columns)) {
                return true; // Column already exists
            }

            $query = "ALTER TABLE {$tableName} ADD COLUMN {$columnName} {$columnDefinition}";
            $this->db->exec($query);
            (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Added column {$columnName} to {$tableName}");
            return true;
        } catch (PDOException $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Error adding column: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get database type
     *
     * @return string 'mysql' or 'sqlite'
     */
    public function getDBType() {
        return $this->dbType;
    }

    /**
     * Check if using MySQL
     *
     * @return bool
     */
    public function isMySQL() {
        return $this->dbType === 'mysql';
    }

    /**
     * Check if using SQLite
     *
     * @return bool
     */
    public function isSQLite() {
        return $this->dbType === 'sqlite';
    }

    /**
     * Enable foreign keys (MySQL does by default, SQLite needs pragma)
     *
     * @return void
     */
    public function enableForeignKeys() {
        if ($this->dbType === 'sqlite') {
            $this->db->exec('PRAGMA foreign_keys = ON');
        }
        // MySQL foreign keys are enabled by default
    }

    /**
     * Get engine info (MySQL only)
     *
     * @param string $tableName
     * @return string|null
     */
    public function getTableEngine($tableName) {
        if ($this->dbType !== 'mysql') {
            return null;
        }

        try {
            $stmt = $this->db->query("SELECT ENGINE FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = '{$tableName}'");
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ? $row['ENGINE'] : null;
        } catch (PDOException $e) {
            if (function_exists('admin_report_exception')) admin_report_exception($e);
            (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')("Error getting table engine: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Get current database/file info
     *
     * @return array Database information
     */
    public function getDatabaseInfo() {
        if ($this->dbType === 'mysql') {
            try {
                $stmt = $this->db->query("SELECT DATABASE() as db_name, VERSION() as version");
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                return [
                    'type' => 'mysql',
                    'database' => $result['db_name'],
                    'version' => $result['version']
                ];
            } catch (PDOException $e) {
                if (function_exists('admin_report_exception')) admin_report_exception($e);
                return ['type' => 'mysql', 'error' => $e->getMessage()];
            }
        } else {
            return [
                'type' => 'sqlite',
                'file' => 'countertops.db',
                'version' => SQLite3::version()['versionString'] ?? 'unknown'
            ];
        }
    }
}
?>
