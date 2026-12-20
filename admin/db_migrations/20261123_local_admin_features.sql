-- Quick Add and newsletter tables from u248707046_kA70y.sql.
-- Run against the local admin database selected in admin/.env.

CREATE TABLE IF NOT EXISTS `dd_dardini_newsletter` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `fname` varchar(100) NOT NULL,
  `lname` varchar(100) NOT NULL,
  `email` varchar(255) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `status` varchar(20) NOT NULL DEFAULT 'new',
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `dd_quick_add_items` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` bigint(20) UNSIGNED DEFAULT NULL,
  `product_name` varchar(255) NOT NULL,
  `category_id` bigint(20) UNSIGNED DEFAULT NULL,
  `category_name` varchar(255) DEFAULT NULL,
  `container_id` varchar(255) DEFAULT NULL,
  `price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `quantity` int(11) UNSIGNED NOT NULL DEFAULT 1,
  `added_date` date NOT NULL,
  `added_by` varchar(191) NOT NULL,
  `edited_by` varchar(191) DEFAULT NULL,
  `edited_at` datetime DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `added_at` datetime DEFAULT NULL,
  `woocommerce_product_id` bigint(20) UNSIGNED DEFAULT NULL,
  `deleted_by` varchar(191) DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_product_id` (`product_id`),
  KEY `idx_category_id` (`category_id`),
  KEY `idx_added_date` (`added_date`),
  KEY `idx_added_by` (`added_by`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_product_name` (`product_name`),
  KEY `idx_pending_search` (`product_name`,`category_name`,`container_id`),
  KEY `idx_status` (`status`),
  KEY `idx_added_at` (`added_at`),
  KEY `idx_deleted_by` (`deleted_by`),
  KEY `idx_deleted_at` (`deleted_at`),
  KEY `idx_edited_by` (`edited_by`),
  KEY `idx_edited_at` (`edited_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
