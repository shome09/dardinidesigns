INSERT IGNORE INTO `categories` (`name`, `description`, `display_order`, `is_active`)
VALUES ('Uncategorized', 'Fallback category for quick-add inventory items', 999, 1);

UPDATE `categories`
SET `is_active` = 1
WHERE LOWER(TRIM(`name`)) = 'uncategorized';

CREATE TABLE IF NOT EXISTS `quick_add_items` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `stock_id` INT NULL,
    `freight_id` INT NULL,
    `container_number` VARCHAR(100) NULL,
    `category_id` INT NULL,
    `product_name` VARCHAR(255) NOT NULL,
    `quantity` INT NOT NULL DEFAULT 1,
    `unit_cost` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    `added_date` DATE NOT NULL,
    `status` VARCHAR(20) NOT NULL DEFAULT 'pending',
    `created_by` INT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `inserted_by` INT NULL,
    `inserted_at` TIMESTAMP NULL DEFAULT NULL,
    `deleted_by` INT NULL,
    `deleted_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_quick_add_status_date` (`status`, `added_date`, `id`),
    KEY `idx_quick_add_stock` (`stock_id`),
    CONSTRAINT `fk_quick_add_stock`
        FOREIGN KEY (`stock_id`) REFERENCES `stock` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_quick_add_freight`
        FOREIGN KEY (`freight_id`) REFERENCES `shipping_freight` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_quick_add_category`
        FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_quick_add_created_by`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_quick_add_inserted_by`
        FOREIGN KEY (`inserted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_quick_add_deleted_by`
        FOREIGN KEY (`deleted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `quick_add_items` (
    `id`, `stock_id`, `freight_id`, `container_number`, `category_id`,
    `product_name`, `quantity`, `unit_cost`, `added_date`, `status`,
    `created_by`, `created_at`, `updated_at`, `inserted_by`, `inserted_at`,
    `deleted_by`, `deleted_at`
)
SELECT
    `id`, `stock_id`, `freight_id`, NULLIF(`container_number`, ''),
    COALESCE(`category_id`, (
        SELECT `id` FROM `categories`
        WHERE LOWER(TRIM(`name`)) = 'uncategorized'
        ORDER BY `id` LIMIT 1
    )),
    `product_name`, `quantity_added`, `unit_cost`, DATE(`created_at`),
    CASE WHEN `reversed_at` IS NULL THEN 'inserted' ELSE 'deleted' END,
    `created_by`, `created_at`, `created_at`,
    CASE WHEN `reversed_at` IS NULL THEN `created_by` ELSE NULL END,
    CASE WHEN `reversed_at` IS NULL THEN `created_at` ELSE NULL END,
    `reversed_by`, `reversed_at`
FROM `mobile_inventory_additions`;

DROP TABLE `mobile_inventory_additions`;
