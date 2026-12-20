CREATE TABLE IF NOT EXISTS `mobile_inventory_additions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `stock_id` INT NULL,
    `freight_id` INT NULL,
    `container_number` VARCHAR(100) NOT NULL,
    `category_id` INT NULL,
    `product_name` VARCHAR(255) NOT NULL,
    `quantity_added` INT NOT NULL,
    `unit_cost` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    `previous_quantity` INT NOT NULL DEFAULT 0,
    `previous_landed_cost` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    `resulting_quantity` INT NOT NULL,
    `resulting_landed_cost` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    `created_new_stock` TINYINT(1) NOT NULL DEFAULT 0,
    `stock_history_id` INT NULL,
    `created_by` INT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `reversed_at` TIMESTAMP NULL DEFAULT NULL,
    `reversed_by` INT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_mobile_inventory_stock` (`stock_id`, `reversed_at`),
    KEY `idx_mobile_inventory_created` (`created_at`),
    CONSTRAINT `fk_mobile_inventory_stock`
        FOREIGN KEY (`stock_id`) REFERENCES `stock` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_mobile_inventory_freight`
        FOREIGN KEY (`freight_id`) REFERENCES `shipping_freight` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_mobile_inventory_category`
        FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_mobile_inventory_history`
        FOREIGN KEY (`stock_history_id`) REFERENCES `stock_history` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_mobile_inventory_created_by`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_mobile_inventory_reversed_by`
        FOREIGN KEY (`reversed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
