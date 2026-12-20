-- Migration: Add stock tracking to shipping_freight_products
-- Purpose: Track which freight products have been inserted to inventory
-- Author: DIMS Development
-- Date: 2026-07-22

ALTER TABLE `shipping_freight_products`
ADD COLUMN `inserted_to_stock` BOOLEAN DEFAULT 0 COMMENT 'Whether product has been inserted to inventory',
ADD COLUMN `stock_id` INT NULL COMMENT 'Reference to stock.id if inserted',
ADD INDEX `idx_inserted_to_stock` (`inserted_to_stock`);
