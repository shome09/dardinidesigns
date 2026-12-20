-- For phpMyAdmin Import or the mysql command-line client.
-- Import this entire file into the DIMS database.
-- The PHP migration runner uses ../20261203_batch_inventory.sql instead.

SET @dd_batch_sql = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock' AND COLUMN_NAME='woo_batch_managed'), 'SELECT 1', 'ALTER TABLE stock ADD COLUMN woo_batch_managed tinyint(1) NOT NULL DEFAULT 0');
PREPARE dd_batch_stmt FROM @dd_batch_sql;
EXECUTE dd_batch_stmt;
DEALLOCATE PREPARE dd_batch_stmt;

SET @dd_batch_sql = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock' AND COLUMN_NAME='woo_batch_revision'), 'SELECT 1', 'ALTER TABLE stock ADD COLUMN woo_batch_revision bigint unsigned NOT NULL DEFAULT 0');
PREPARE dd_batch_stmt FROM @dd_batch_sql;
EXECUTE dd_batch_stmt;
DEALLOCATE PREPARE dd_batch_stmt;

DELIMITER $$

DROP TRIGGER IF EXISTS dims_batch_stock_update$$
CREATE TRIGGER dims_batch_stock_update BEFORE UPDATE ON stock FOR EACH ROW
BEGIN
    IF OLD.woo_batch_managed = 1 AND COALESCE(@dims_woo_sync_suppress, 0) <> 1
       AND (NOT (NEW.quantity <=> OLD.quantity) OR NOT (NEW.is_sold <=> OLD.is_sold)) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'WooCommerce batches own this stock. Use Admin Quick Add or Sales.';
    END IF;
END$$

DROP TRIGGER IF EXISTS dims_batch_stock_delete$$
CREATE TRIGGER dims_batch_stock_delete BEFORE DELETE ON stock FOR EACH ROW
BEGIN
    IF OLD.woo_batch_managed = 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Batch-managed stock cannot be deleted from DIMS.';
    END IF;
END$$

DROP TRIGGER IF EXISTS dims_batch_sale_insert$$
CREATE TRIGGER dims_batch_sale_insert BEFORE INSERT ON sales FOR EACH ROW
BEGIN
    IF COALESCE((SELECT woo_batch_managed FROM stock WHERE id=NEW.stock_id), 0) = 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Use the Sales batch selector for this WooCommerce-managed stock.';
    END IF;
END$$

DROP TRIGGER IF EXISTS dims_batch_sale_update$$
CREATE TRIGGER dims_batch_sale_update BEFORE UPDATE ON sales FOR EACH ROW
BEGIN
    IF (NOT (NEW.stock_id <=> OLD.stock_id) OR NOT (NEW.quantity_sold <=> OLD.quantity_sold))
       AND (COALESCE((SELECT woo_batch_managed FROM stock WHERE id=OLD.stock_id), 0) = 1
            OR COALESCE((SELECT woo_batch_managed FROM stock WHERE id=NEW.stock_id), 0) = 1) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Use the Sales batch selector to change batch-managed quantities.';
    END IF;
END$$

DROP TRIGGER IF EXISTS dims_batch_sale_delete$$
CREATE TRIGGER dims_batch_sale_delete BEFORE DELETE ON sales FOR EACH ROW
BEGIN
    IF COALESCE((SELECT woo_batch_managed FROM stock WHERE id=OLD.stock_id), 0) = 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Batch-managed stock movements must be reversed in WooCommerce.';
    END IF;
END$$

DELIMITER ;
