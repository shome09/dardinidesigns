-- Admin schema convergence, prepared 2026-12-09 17:08:58 IST (UTC+05:30).
-- Select the target Admin database before importing this entire file.
-- Repeat-safe: adds missing application tables/columns without changing existing rows.
-- This includes the four earlier feature migrations; run this bundle instead of them.
-- WordPress-owned batch tables are handled separately by the batch plugin/migration.

-- Source: 20261123_local_admin_features.sql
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

-- Source: 20261202_sale_invoice_drafts.sql
CREATE TABLE IF NOT EXISTS `dd_sale_invoice_drafts` (
    `store_key` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `order_id` bigint UNSIGNED NOT NULL,
    `fields_json` longtext NOT NULL,
    `updated_by` varchar(255) NOT NULL,
    `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`store_key`, `order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Source: 20261203_product_batches.sql
SET @dd_batch_sql = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='dd_quick_add_items' AND COLUMN_NAME='batch_mode'), 'SELECT 1', 'ALTER TABLE dd_quick_add_items ADD COLUMN batch_mode tinyint(1) NOT NULL DEFAULT 0');
PREPARE dd_batch_stmt FROM @dd_batch_sql;
EXECUTE dd_batch_stmt;
DEALLOCATE PREPARE dd_batch_stmt;

SET @dd_batch_sql = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='dd_quick_add_items' AND COLUMN_NAME='batch_id'), 'SELECT 1', 'ALTER TABLE dd_quick_add_items ADD COLUMN batch_id bigint unsigned DEFAULT NULL');
PREPARE dd_batch_stmt FROM @dd_batch_sql;
EXECUTE dd_batch_stmt;
DEALLOCATE PREPARE dd_batch_stmt;

SET @dd_batch_sql = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='dd_quick_add_items' AND COLUMN_NAME='publish_operation_id'), 'SELECT 1', 'ALTER TABLE dd_quick_add_items ADD COLUMN publish_operation_id char(32) DEFAULT NULL');
PREPARE dd_batch_stmt FROM @dd_batch_sql;
EXECUTE dd_batch_stmt;
DEALLOCATE PREPARE dd_batch_stmt;

-- Source: 20261209_newsletter_status.sql
-- Apply after 20261123_local_admin_features.sql to the selected Admin database.
-- CREATE TABLE IF NOT EXISTS does not upgrade an older newsletter table.
SET @dd_newsletter_sql = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='dd_dardini_newsletter' AND COLUMN_NAME='status'), 'SELECT 1', 'ALTER TABLE dd_dardini_newsletter ADD COLUMN status varchar(20) NOT NULL DEFAULT ''new''');
PREPARE dd_newsletter_stmt FROM @dd_newsletter_sql;
EXECUTE dd_newsletter_stmt;
DEALLOCATE PREPARE dd_newsletter_stmt;
