-- ============================================================================
-- PRODUCTION DATABASE MIGRATION SCRIPT
-- Generated: 2026-07-29
-- Purpose: Bring production schema (u248707046_staging_dims) to match local schema (stock_manage)
-- ============================================================================

-- Database: u248707046_staging_dims
USE u248707046_staging_dims;

-- ============================================================================
-- SECTION 1: ADD MISSING TABLES
-- ============================================================================

-- Table: edit_locks
-- Description: Tracks concurrent edit locks on entities
CREATE TABLE IF NOT EXISTS `edit_locks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `entity_type` varchar(50) NOT NULL COMMENT 'Type of entity being locked (e.g., freight, stock, customer)',
  `entity_id` int(11) NOT NULL COMMENT 'ID of the entity being locked',
  `user_id` int(11) NOT NULL COMMENT 'ID of user who holds the lock',
  `locked_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'When lock was acquired',
  `expires_at` timestamp NOT NULL COMMENT 'When lock expires (30 min from last refresh)',
  `lock_token` varchar(64) NOT NULL COMMENT 'Unique token for this lock session',
  PRIMARY KEY (`id`),
  UNIQUE KEY `lock_token` (`lock_token`),
  UNIQUE KEY `entity_lock` (`entity_type`,`entity_id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_expires_at` (`expires_at`),
  KEY `idx_expired_locks` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Tracks concurrent edit locks on entities';

-- Add foreign key constraint for edit_locks
ALTER TABLE `edit_locks`
  ADD CONSTRAINT `edit_locks_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

-- Table: shipping_freight_product_notes
-- Description: Production notes for freight products with full history
CREATE TABLE IF NOT EXISTS `shipping_freight_product_notes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL COMMENT 'Reference to shipping_freight_products.id',
  `freight_id` int(11) NOT NULL COMMENT 'Reference to shipping_freight.id for easier queries',
  `note` text NOT NULL COMMENT 'Production note content',
  `created_by` int(11) DEFAULT NULL COMMENT 'User who created the note',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_product_id` (`product_id`),
  KEY `idx_freight_id` (`freight_id`),
  KEY `idx_created_at` (`created_at`),
  KEY `created_by` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Production notes for freight products with full history';

-- Add foreign key constraints for shipping_freight_product_notes
ALTER TABLE `shipping_freight_product_notes`
  ADD CONSTRAINT `shipping_freight_product_notes_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `shipping_freight_products` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `shipping_freight_product_notes_ibfk_2` FOREIGN KEY (`freight_id`) REFERENCES `shipping_freight` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `shipping_freight_product_notes_ibfk_3` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

-- ============================================================================
-- SECTION 2: ADD MISSING COLUMNS TO EXISTING TABLES
-- ============================================================================

-- Table: sales
-- Add quantity_sold and reference_number columns
ALTER TABLE `sales`
  ADD COLUMN IF NOT EXISTS `quantity_sold` int(11) NOT NULL DEFAULT 1 COMMENT 'Number of units sold in this transaction' AFTER `sale_amount`,
  ADD COLUMN IF NOT EXISTS `reference_number` varchar(100) DEFAULT NULL AFTER `sale_date`;

-- Table: shipping_freight_products
-- Add inserted_to_stock and stock_id columns
ALTER TABLE `shipping_freight_products`
  ADD COLUMN IF NOT EXISTS `inserted_to_stock` tinyint(1) DEFAULT 0 COMMENT 'Whether product has been inserted to inventory' AFTER `created_at`,
  ADD COLUMN IF NOT EXISTS `stock_id` int(11) DEFAULT NULL COMMENT 'Reference to stock.id if inserted' AFTER `inserted_to_stock`;

-- Add index for inserted_to_stock
ALTER TABLE `shipping_freight_products`
  ADD INDEX IF NOT EXISTS `idx_inserted_to_stock` (`inserted_to_stock`);

-- ============================================================================
-- SECTION 3: CONVERT freight_tracking_latest FROM TABLE TO VIEW
-- ============================================================================

-- Drop the existing TABLE freight_tracking_latest
-- WARNING: This will delete any data in this table
DROP TABLE IF EXISTS `freight_tracking_latest`;

-- Create freight_tracking_latest as a VIEW
CREATE OR REPLACE VIEW `freight_tracking_latest` AS
SELECT 
  sf.id AS freight_id,
  sf.container_number,
  sf.vendor,
  sf.ship_date,
  ftu.origin_port,
  ftu.origin_country,
  ftu.origin_date,
  ftu.origin_time,
  ftu.destination_port,
  ftu.destination_country,
  ftu.status,
  ftu.update_date,
  ftu.update_time,
  ftu.city,
  ftu.state,
  ftu.location_country,
  ftu.timezone,
  ftu.eta_date,
  ftu.eta_time,
  ftu.on_time,
  ftu.status_notes,
  ftu.carrier_status_notes,
  ftu.created_at
FROM shipping_freight sf
LEFT JOIN (
  SELECT 
    freight_id,
    origin_port,
    origin_country,
    origin_date,
    origin_time,
    destination_port,
    destination_country,
    status,
    update_date,
    update_time,
    city,
    state,
    location_country,
    timezone,
    eta_date,
    eta_time,
    on_time,
    status_notes,
    carrier_status_notes,
    created_at,
    ROW_NUMBER() OVER (PARTITION BY freight_id ORDER BY created_at DESC, id DESC) AS rn
  FROM freight_tracking_updates
) ftu ON sf.id = ftu.freight_id AND ftu.rn = 1
ORDER BY ftu.created_at DESC;

-- ============================================================================
-- SECTION 4: ADD MISSING VIEW
-- ============================================================================

-- Create stock_availability VIEW
CREATE OR REPLACE VIEW `stock_availability` AS
SELECT 
  s.id AS stock_id,
  s.sku,
  s.stone_name,
  s.quantity AS total_quantity,
  COALESCE(SUM(sa.quantity_sold), 0) AS quantity_sold,
  (s.quantity - COALESCE(SUM(sa.quantity_sold), 0)) AS quantity_available,
  CASE 
    WHEN (s.quantity - COALESCE(SUM(sa.quantity_sold), 0)) = 0 THEN 1 
    ELSE 0 
  END AS is_fully_sold
FROM stock s
LEFT JOIN sales sa ON s.id = sa.stock_id
GROUP BY s.id, s.sku, s.stone_name, s.quantity;

--Alter sales table to drop index
ALTER TABLE u248707046_staging_dims.sales DROP INDEX IF EXISTS unique_stock_sale;

-- ============================================================================
-- MIGRATION COMPLETE
-- ============================================================================
