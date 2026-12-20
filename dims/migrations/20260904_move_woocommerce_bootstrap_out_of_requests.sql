SET @migration_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock' AND COLUMN_NAME='woocommerce_product_id')=0,
    'ALTER TABLE stock ADD COLUMN woocommerce_product_id BIGINT UNSIGNED NULL',
    'SELECT 1'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SET @migration_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock' AND COLUMN_NAME='woo_sync_status')=0,
    'ALTER TABLE stock ADD COLUMN woo_sync_status VARCHAR(20) NOT NULL DEFAULT ''pending''',
    'SELECT 1'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SET @migration_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock' AND COLUMN_NAME='woo_sync_error')=0,
    'ALTER TABLE stock ADD COLUMN woo_sync_error TEXT NULL',
    'SELECT 1'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SET @migration_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock' AND COLUMN_NAME='woo_sync_revision')=0,
    'ALTER TABLE stock ADD COLUMN woo_sync_revision BIGINT UNSIGNED NOT NULL DEFAULT 0',
    'SELECT 1'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SET @migration_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock' AND COLUMN_NAME='woo_last_synced_at')=0,
    'ALTER TABLE stock ADD COLUMN woo_last_synced_at DATETIME NULL',
    'SELECT 1'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SET @migration_sql = IF(
    (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock' AND INDEX_NAME='uniq_woocommerce_product_id')=0,
    'ALTER TABLE stock ADD UNIQUE INDEX uniq_woocommerce_product_id (woocommerce_product_id)',
    'SELECT 1'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

CREATE TABLE IF NOT EXISTS product_sync_queue (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    stock_id INT NOT NULL,
    direction VARCHAR(20) NOT NULL DEFAULT 'dims_to_woo',
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    attempts INT NOT NULL DEFAULT 0,
    available_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_error TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_stock_direction (stock_id, direction),
    KEY idx_sync_ready (status, available_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS woo_webhook_deliveries (
    delivery_id VARCHAR(100) PRIMARY KEY,
    topic VARCHAR(100) NULL,
    processed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS product_sync_log (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    stock_id INT NULL,
    woocommerce_product_id BIGINT UNSIGNED NULL,
    direction VARCHAR(20) NOT NULL,
    status VARCHAR(20) NOT NULL,
    message TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_sync_stock (stock_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TRIGGER IF EXISTS dims_stock_sync_insert;
CREATE TRIGGER dims_stock_sync_insert AFTER INSERT ON stock FOR EACH ROW
INSERT INTO product_sync_queue (stock_id, direction, status, available_at)
VALUES (NEW.id, 'dims_to_woo', 'pending', NOW())
ON DUPLICATE KEY UPDATE status='pending', attempts=0, available_at=NOW(), last_error=NULL;

DROP TRIGGER IF EXISTS dims_stock_sync_update;
CREATE TRIGGER dims_stock_sync_update AFTER UPDATE ON stock FOR EACH ROW
INSERT INTO product_sync_queue (stock_id, direction, status, available_at)
SELECT NEW.id, 'dims_to_woo', 'pending', NOW()
WHERE COALESCE(@dims_woo_sync_suppress, 0)=0
  AND (NOT (NEW.product_name <=> OLD.product_name)
    OR NOT (NEW.stone_name <=> OLD.stone_name)
    OR NOT (NEW.description <=> OLD.description)
    OR NOT (NEW.landed_cost <=> OLD.landed_cost)
    OR NOT (NEW.quantity <=> OLD.quantity))
ON DUPLICATE KEY UPDATE status='pending', attempts=0, available_at=NOW(), last_error=NULL;

DROP TRIGGER IF EXISTS dims_sales_sync_insert;
CREATE TRIGGER dims_sales_sync_insert AFTER INSERT ON sales FOR EACH ROW
INSERT INTO product_sync_queue (stock_id, direction, status, available_at)
VALUES (NEW.stock_id, 'dims_to_woo', 'pending', NOW())
ON DUPLICATE KEY UPDATE status='pending', attempts=0, available_at=NOW(), last_error=NULL;

DROP TRIGGER IF EXISTS dims_sales_sync_update;
CREATE TRIGGER dims_sales_sync_update AFTER UPDATE ON sales FOR EACH ROW
INSERT INTO product_sync_queue (stock_id, direction, status, available_at)
VALUES (NEW.stock_id, 'dims_to_woo', 'pending', NOW()),
       (OLD.stock_id, 'dims_to_woo', 'pending', NOW())
ON DUPLICATE KEY UPDATE status='pending', attempts=0, available_at=NOW(), last_error=NULL;

DROP TRIGGER IF EXISTS dims_sales_sync_delete;
CREATE TRIGGER dims_sales_sync_delete AFTER DELETE ON sales FOR EACH ROW
INSERT INTO product_sync_queue (stock_id, direction, status, available_at)
VALUES (OLD.stock_id, 'dims_to_woo', 'pending', NOW())
ON DUPLICATE KEY UPDATE status='pending', attempts=0, available_at=NOW(), last_error=NULL;
