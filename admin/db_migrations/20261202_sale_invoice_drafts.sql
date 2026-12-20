CREATE TABLE IF NOT EXISTS `dd_sale_invoice_drafts` (
    `store_key` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `order_id` bigint UNSIGNED NOT NULL,
    `fields_json` longtext NOT NULL,
    `updated_by` varchar(255) NOT NULL,
    `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`store_key`, `order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
