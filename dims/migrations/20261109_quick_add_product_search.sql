ALTER TABLE `quick_add_items`
    ADD COLUMN `matched_stock_id` INT NULL AFTER `stock_id`,
    ADD COLUMN `matched_inventory_product` TINYINT(1) NOT NULL DEFAULT 0 AFTER `matched_stock_id`,
    ADD KEY `idx_quick_add_matched_stock` (`matched_stock_id`),
    ADD CONSTRAINT `fk_quick_add_matched_stock`
        FOREIGN KEY (`matched_stock_id`) REFERENCES `stock` (`id`) ON DELETE SET NULL;
