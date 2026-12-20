CREATE TABLE IF NOT EXISTS `woo_category_taxonomy_map` (
    `woocommerce_category_id` BIGINT UNSIGNED NOT NULL,
    `category_id` INT NOT NULL,
    `is_woo_managed` TINYINT(1) NOT NULL DEFAULT 0,
    `last_woo_name` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`woocommerce_category_id`),
    KEY `idx_mapped_category` (`category_id`),
    CONSTRAINT `fk_woo_category_taxonomy_category`
        FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `woo_product_taxonomy_map` (
    `woocommerce_product_id` BIGINT UNSIGNED NOT NULL,
    `subcategory_id` INT NOT NULL,
    `is_woo_managed` TINYINT(1) NOT NULL DEFAULT 0,
    `last_woo_name` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`woocommerce_product_id`),
    KEY `idx_mapped_subcategory` (`subcategory_id`),
    CONSTRAINT `fk_woo_product_taxonomy_subcategory`
        FOREIGN KEY (`subcategory_id`) REFERENCES `subcategories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `woo_specification_taxonomy_map` (
    `woocommerce_product_id` BIGINT UNSIGNED NOT NULL,
    `source_key` VARCHAR(191) NOT NULL,
    `category_custom_field_id` INT NOT NULL,
    `is_woo_managed` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`woocommerce_product_id`, `source_key`),
    KEY `idx_mapped_specification` (`category_custom_field_id`),
    CONSTRAINT `fk_woo_specification_taxonomy_field`
        FOREIGN KEY (`category_custom_field_id`) REFERENCES `category_custom_fields` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
