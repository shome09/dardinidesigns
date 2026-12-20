-- Migration: Add shipping_freight_product_notes table
-- Purpose: Store production notes for individual freight products with full history
-- Author: DIMS Development
-- Date: 2026-07-22

CREATE TABLE IF NOT EXISTS `shipping_freight_product_notes` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `product_id` INT NOT NULL COMMENT 'Reference to shipping_freight_products.id',
    `freight_id` INT NOT NULL COMMENT 'Reference to shipping_freight.id for easier queries',
    `note` TEXT NOT NULL COMMENT 'Production note content',
    `created_by` INT DEFAULT NULL COMMENT 'User who created the note',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_product_id` (`product_id`),
    INDEX `idx_freight_id` (`freight_id`),
    INDEX `idx_created_at` (`created_at`),
    FOREIGN KEY (`product_id`) REFERENCES `shipping_freight_products`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`freight_id`) REFERENCES `shipping_freight`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Production notes for freight products with full history';
