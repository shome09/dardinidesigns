ALTER TABLE `categories`
    DROP INDEX `name`,
    ADD COLUMN `parent_id` INT NULL AFTER `id`,
    ADD COLUMN `is_woo_managed` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_active`,
    ADD COLUMN `parent_scope_id` INT GENERATED ALWAYS AS (COALESCE(`parent_id`, 0)) STORED,
    ADD UNIQUE KEY `unique_category_sibling_name` (`parent_scope_id`, `is_woo_managed`, `name`),
    ADD KEY `idx_category_parent` (`parent_id`),
    ADD CONSTRAINT `fk_category_parent` FOREIGN KEY (`parent_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT;

CREATE TABLE `legacy_subcategory_category_map` (
    `subcategory_id` INT NOT NULL,
    `category_id` INT NOT NULL,
    PRIMARY KEY (`subcategory_id`),
    UNIQUE KEY `unique_migrated_category` (`category_id`),
    CONSTRAINT `fk_legacy_category_node` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `categories` (`parent_id`,`name`,`description`,`display_order`,`is_active`,`created_at`,`updated_at`)
SELECT `category_id`,`name`,`description`,`display_order`,`is_active`,`created_at`,`updated_at`
FROM `subcategories`;

INSERT INTO `legacy_subcategory_category_map` (`subcategory_id`,`category_id`)
SELECT sc.id,c.id FROM subcategories sc
JOIN categories c ON c.parent_id=sc.category_id AND c.name=sc.name;

UPDATE stock s JOIN legacy_subcategory_category_map m ON m.subcategory_id=s.subcategory_id
SET s.category_id=m.category_id;

UPDATE shipping_freight_products sfp JOIN legacy_subcategory_category_map m ON m.subcategory_id=sfp.subcategory_id
SET sfp.category_id=m.category_id;

UPDATE category_custom_fields ccf JOIN legacy_subcategory_category_map m ON m.subcategory_id=ccf.subcategory_id
SET ccf.category_id=m.category_id,ccf.subcategory_id=NULL;

UPDATE categories c JOIN legacy_subcategory_category_map m ON m.category_id=c.id
SET c.wholesale_margin_percent=NULL,c.builder_markup_percent=NULL,
    c.designer_markup_percent=NULL,c.homeowner_markup_percent=NULL;

UPDATE categories c JOIN woo_category_taxonomy_map m ON m.category_id=c.id
SET c.is_woo_managed=1,m.is_woo_managed=1;

UPDATE categories c
JOIN legacy_subcategory_category_map l ON l.category_id=c.id
JOIN woo_product_taxonomy_map p ON p.subcategory_id=l.subcategory_id AND p.is_woo_managed=1
SET c.is_active=0;

UPDATE stock SET subcategory_id=NULL;
UPDATE shipping_freight_products SET subcategory_id=NULL;

ALTER TABLE stock DROP INDEX idx_category, MODIFY category TEXT NULL, ADD KEY idx_category (category(100));

ALTER TABLE `categories`
    MODIFY `wholesale_margin_percent` DECIMAL(5,2) NULL DEFAULT NULL,
    MODIFY `builder_markup_percent` DECIMAL(5,2) NULL DEFAULT NULL,
    MODIFY `designer_markup_percent` DECIMAL(5,2) NULL DEFAULT NULL,
    MODIFY `homeowner_markup_percent` DECIMAL(5,2) NULL DEFAULT NULL;
