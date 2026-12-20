SET @dd_batch_sql = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='dd_quick_add_items' AND COLUMN_NAME='batch_mode'), 'SELECT 1', 'ALTER TABLE dd_quick_add_items ADD COLUMN batch_mode tinyint(1) NOT NULL DEFAULT 0');
PREPARE dd_batch_stmt FROM @dd_batch_sql;
EXECUTE dd_batch_stmt;
DEALLOCATE PREPARE dd_batch_stmt;

SET @dd_batch_sql = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='dd_quick_add_items' AND COLUMN_NAME='batch_id'), 'SELECT 1', 'ALTER TABLE dd_quick_add_items ADD COLUMN batch_id bigint unsigned DEFAULT NULL');
PREPARE dd_batch_stmt FROM @dd_batch_sql;
EXECUTE dd_batch_stmt;
DEALLOCATE PREPARE dd_batch_stmt;

SET @dd_batch_sql = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='dd_quick_add_items' AND COLUMN_NAME='publish_operation_id'), 'SELECT 1', 'ALTER TABLE dd_quick_add_items ADD COLUMN publish_operation_id char(32) DEFAULT NULL');
PREPARE dd_batch_stmt FROM @dd_batch_sql;
EXECUTE dd_batch_stmt;
DEALLOCATE PREPARE dd_batch_stmt;
