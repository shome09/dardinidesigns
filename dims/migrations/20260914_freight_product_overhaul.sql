-- Freight product identity, classification, and inherited specifications.

ALTER TABLE `shipping_freight_products`
    ADD COLUMN `stone_name` varchar(255) DEFAULT NULL AFTER `freight_id`,
    ADD COLUMN `category_id` int DEFAULT NULL AFTER `stone_name`,
    ADD COLUMN `subcategory_id` int DEFAULT NULL AFTER `category_id`,
    ADD INDEX `idx_freight_product_stone_name` (`stone_name`),
    ADD INDEX `idx_freight_product_category` (`category_id`),
    ADD INDEX `idx_freight_product_subcategory` (`subcategory_id`);

UPDATE `shipping_freight_products`
SET `stone_name` = `product_name`
WHERE (`stone_name` IS NULL OR TRIM(`stone_name`) = '')
  AND TRIM(COALESCE(`product_name`, '')) <> '';

UPDATE `shipping_freight_products` sfp
JOIN `stock` s ON s.id = sfp.stock_id
SET sfp.category_id = COALESCE(sfp.category_id, s.category_id),
    sfp.subcategory_id = COALESCE(sfp.subcategory_id, s.subcategory_id)
WHERE sfp.stock_id IS NOT NULL;

ALTER TABLE `category_custom_fields`
    ADD COLUMN `subcategory_id` int DEFAULT NULL AFTER `category_id`,
    ADD COLUMN `default_value` longtext DEFAULT NULL AFTER `field_options`;

ALTER TABLE `category_custom_fields`
    DROP INDEX `unique_category_field_name`,
    ADD COLUMN `spec_scope_subcategory_id` int GENERATED ALWAYS AS (COALESCE(`subcategory_id`, 0)) STORED,
    ADD UNIQUE KEY `unique_scoped_specification` (`category_id`, `spec_scope_subcategory_id`, `field_name`),
    ADD KEY `idx_specification_subcategory` (`subcategory_id`);

CREATE TABLE IF NOT EXISTS `shipping_freight_product_spec_values` (
    `id` int NOT NULL AUTO_INCREMENT,
    `freight_product_id` int NOT NULL,
    `category_custom_field_id` int DEFAULT NULL,
    `field_name` varchar(255) NOT NULL,
    `field_label` varchar(255) NOT NULL,
    `field_value` longtext,
    `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `unique_freight_product_spec` (`freight_product_id`, `field_name`),
    KEY `idx_freight_spec_definition` (`category_custom_field_id`),
    CONSTRAINT `fk_freight_spec_product`
        FOREIGN KEY (`freight_product_id`) REFERENCES `shipping_freight_products` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_freight_spec_definition`
        FOREIGN KEY (`category_custom_field_id`) REFERENCES `category_custom_fields` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `shipping_freight_product_spec_values`
    (`freight_product_id`, `field_name`, `field_label`, `field_value`)
SELECT id, 'material', 'Material', material_components
FROM shipping_freight_products
WHERE TRIM(COALESCE(material_components, '')) <> ''
ON DUPLICATE KEY UPDATE field_value = VALUES(field_value);

UPDATE stock s
JOIN (
    SELECT MIN(sc.id) AS subcategory_id, MIN(sc.category_id) AS category_id,
           LOWER(REGEXP_REPLACE(TRIM(sc.name), '[[:space:]]+', ' ')) AS normalized_name
    FROM subcategories sc
    WHERE sc.is_active = 1
    GROUP BY LOWER(REGEXP_REPLACE(TRIM(sc.name), '[[:space:]]+', ' '))
    HAVING COUNT(*) = 1
) matched ON matched.normalized_name = LOWER(REGEXP_REPLACE(TRIM(s.stone_name), '[[:space:]]+', ' '))
SET s.category_id = COALESCE(s.category_id, matched.category_id),
    s.subcategory_id = COALESCE(s.subcategory_id, matched.subcategory_id)
WHERE s.category_id IS NULL OR s.subcategory_id IS NULL;

UPDATE shipping_freight_products sfp
JOIN (
    SELECT MIN(sc.id) AS subcategory_id, MIN(sc.category_id) AS category_id,
           MIN(sc.name) AS canonical_name,
           LOWER(REGEXP_REPLACE(TRIM(sc.name), '[[:space:]]+', ' ')) AS normalized_name
    FROM subcategories sc
    WHERE sc.is_active = 1
    GROUP BY LOWER(REGEXP_REPLACE(TRIM(sc.name), '[[:space:]]+', ' '))
    HAVING COUNT(*) = 1
) matched ON matched.normalized_name = LOWER(REGEXP_REPLACE(TRIM(sfp.stone_name), '[[:space:]]+', ' '))
SET sfp.stone_name = matched.canonical_name,
    sfp.product_name = matched.canonical_name,
    sfp.category_id = COALESCE(sfp.category_id, matched.category_id),
    sfp.subcategory_id = COALESCE(sfp.subcategory_id, matched.subcategory_id)
WHERE sfp.category_id IS NULL OR sfp.subcategory_id IS NULL;

INSERT INTO `shipping_freight_product_spec_values`
    (`freight_product_id`, `field_name`, `field_label`, `field_value`)
SELECT id, 'color_finish', 'Color / Finish', color_finish
FROM shipping_freight_products
WHERE TRIM(COALESCE(color_finish, '')) <> ''
ON DUPLICATE KEY UPDATE field_value = VALUES(field_value);

INSERT INTO `shipping_freight_product_spec_values`
    (`freight_product_id`, `field_name`, `field_label`, `field_value`)
SELECT id, 'tariff_hs_code', 'Tariff / HS Code', tariff_hs_code
FROM shipping_freight_products
WHERE TRIM(COALESCE(tariff_hs_code, '')) <> ''
ON DUPLICATE KEY UPDATE field_value = VALUES(field_value);

INSERT INTO `shipping_freight_product_spec_values`
    (`freight_product_id`, `field_name`, `field_label`, `field_value`)
SELECT id, 'gross_weight', 'Gross Weight (kg)', CAST(gross_weight_unit AS CHAR)
FROM shipping_freight_products
WHERE gross_weight_unit > 0
ON DUPLICATE KEY UPDATE field_value = VALUES(field_value);

INSERT INTO `shipping_freight_product_spec_values`
    (`freight_product_id`, `field_name`, `field_label`, `field_value`)
SELECT id, 'net_weight', 'Net Weight (kg)', CAST(net_weight_unit AS CHAR)
FROM shipping_freight_products
WHERE net_weight_unit > 0
ON DUPLICATE KEY UPDATE field_value = VALUES(field_value);

INSERT INTO `shipping_freight_product_spec_values`
    (`freight_product_id`, `field_name`, `field_label`, `field_value`)
SELECT id, 'box_dimensions', 'Box Dimensions', box_dimensions
FROM shipping_freight_products
WHERE TRIM(COALESCE(box_dimensions, '')) <> ''
ON DUPLICATE KEY UPDATE field_value = VALUES(field_value);
