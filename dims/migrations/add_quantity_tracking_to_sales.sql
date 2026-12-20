-- Migration: Add quantity tracking to sales table
-- Allows tracking multiple sales per stock item by quantity

-- Remove UNIQUE constraint on stock_id if it exists
SET @exist := (SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'sales'
    AND index_name = 'stock_id' AND non_unique = 0);
SET @sqlstmt := IF(@exist > 0, 'ALTER TABLE `sales` DROP INDEX `stock_id`', 'SELECT "Index does not exist"');
PREPARE stmt FROM @sqlstmt;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Add quantity_sold field if it doesn't exist
SET @exist := (SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'sales'
    AND column_name = 'quantity_sold');
SET @sqlstmt := IF(@exist = 0,
    'ALTER TABLE `sales` ADD COLUMN `quantity_sold` INT NOT NULL DEFAULT 1 COMMENT "Number of units sold in this transaction" AFTER `sale_amount`',
    'SELECT "Column already exists"');
PREPARE stmt FROM @sqlstmt;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Add index for stock_id (non-unique) if it doesn't exist
SET @exist := (SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'sales'
    AND index_name = 'idx_stock_id');
SET @sqlstmt := IF(@exist = 0,
    'ALTER TABLE `sales` ADD INDEX `idx_stock_id` (`stock_id`)',
    'SELECT "Index already exists"');
PREPARE stmt FROM @sqlstmt;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Add view to calculate available quantity per stock item
CREATE OR REPLACE VIEW stock_availability AS
SELECT
    s.id AS stock_id,
    s.sku,
    s.stone_name,
    s.quantity AS total_quantity,
    COALESCE(SUM(sa.quantity_sold), 0) AS quantity_sold,
    s.quantity - COALESCE(SUM(sa.quantity_sold), 0) AS quantity_available,
    CASE
        WHEN s.quantity - COALESCE(SUM(sa.quantity_sold), 0) = 0 THEN 1
        ELSE 0
    END AS is_fully_sold
FROM stock s
LEFT JOIN sales sa ON s.id = sa.stock_id
GROUP BY s.id, s.sku, s.stone_name, s.quantity;
