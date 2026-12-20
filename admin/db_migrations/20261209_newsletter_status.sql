-- Apply after 20261123_local_admin_features.sql to the selected Admin database.
-- CREATE TABLE IF NOT EXISTS does not upgrade an older newsletter table.
SET @dd_newsletter_sql = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='dd_dardini_newsletter' AND COLUMN_NAME='status'), 'SELECT 1', 'ALTER TABLE dd_dardini_newsletter ADD COLUMN status varchar(20) NOT NULL DEFAULT ''new''');
PREPARE dd_newsletter_stmt FROM @dd_newsletter_sql;
EXECUTE dd_newsletter_stmt;
DEALLOCATE PREPARE dd_newsletter_stmt;
