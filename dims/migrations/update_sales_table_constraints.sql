-- Migration: Update sales table with proper customer foreign key
-- Description: Ensures sales table has proper FK constraint to customers table
-- Created: 2026-07-01

-- First, ensure sales table exists with proper structure
CREATE TABLE IF NOT EXISTS `sales` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `stock_id` INT NOT NULL,
    `customer_id` INT DEFAULT NULL COMMENT 'Nullable for project/restock sale types',
    `sale_type` ENUM('direct_sale', 'project', 'internal_use', 'restock') NOT NULL DEFAULT 'direct_sale',
    `sale_amount` DECIMAL(10,2) DEFAULT NULL,
    `project_name` VARCHAR(255) DEFAULT NULL,
    `sale_date` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `notes` TEXT DEFAULT NULL,
    `created_by` INT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `unique_stock_sale` (`stock_id`),
    KEY `idx_customer_id` (`customer_id`),
    KEY `idx_sale_type` (`sale_type`),
    KEY `idx_sale_date` (`sale_date`),
    KEY `fk_sales_stock_id` (`stock_id`),
    KEY `fk_sales_created_by` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Drop existing foreign key if it exists (to recreate with proper ON DELETE behavior)
SET @fk_exists = (
    SELECT COUNT(*)
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND TABLE_NAME = 'sales'
    AND CONSTRAINT_NAME = 'fk_sales_customer_id'
);

SET @sql = IF(@fk_exists > 0,
    'ALTER TABLE `sales` DROP FOREIGN KEY `fk_sales_customer_id`',
    'SELECT "FK does not exist, skipping drop"'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Add foreign key constraint with proper ON DELETE behavior
ALTER TABLE `sales`
ADD CONSTRAINT `fk_sales_customer_id`
FOREIGN KEY (`customer_id`)
REFERENCES `customers` (`id`)
ON DELETE SET NULL;

-- Add foreign key for stock_id if not exists
SET @fk_stock_exists = (
    SELECT COUNT(*)
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND TABLE_NAME = 'sales'
    AND CONSTRAINT_NAME = 'fk_sales_stock_id'
);

SET @sql_stock = IF(@fk_stock_exists = 0,
    'ALTER TABLE `sales` ADD CONSTRAINT `fk_sales_stock_id` FOREIGN KEY (`stock_id`) REFERENCES `stock` (`id`) ON DELETE CASCADE',
    'SELECT "Stock FK already exists"'
);
PREPARE stmt_stock FROM @sql_stock;
EXECUTE stmt_stock;
DEALLOCATE PREPARE stmt_stock;

-- Add foreign key for created_by if not exists
SET @fk_user_exists = (
    SELECT COUNT(*)
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND TABLE_NAME = 'sales'
    AND CONSTRAINT_NAME = 'fk_sales_created_by'
);

SET @sql_user = IF(@fk_user_exists = 0,
    'ALTER TABLE `sales` ADD CONSTRAINT `fk_sales_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL',
    'SELECT "User FK already exists"'
);
PREPARE stmt_user FROM @sql_user;
EXECUTE stmt_user;
DEALLOCATE PREPARE stmt_user;
