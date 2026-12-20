-- Shared invoice T&C templates, isolated by WooCommerce store.
-- Repeat-safe. Apply to the target Admin database before deploying template management.
CREATE TABLE IF NOT EXISTS `dd_sale_invoice_terms_templates` (
    `store_key` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `template_key` varchar(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `terms_text` text NOT NULL,
    `updated_by` varchar(255) NOT NULL,
    `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`store_key`, `template_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
