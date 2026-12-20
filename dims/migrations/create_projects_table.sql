-- Migration: Create projects table
-- Description: Creates dedicated projects table for better project management
-- Created: 2026-08-25

CREATE TABLE IF NOT EXISTS `projects` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `project_name` VARCHAR(255) UNIQUE NOT NULL COMMENT 'Unique project name',
    `customer_id` INT COMMENT 'Primary customer for this project',
    `description` TEXT COMMENT 'Project description',
    `status` ENUM('active', 'completed', 'cancelled') DEFAULT 'active' COMMENT 'Project status',
    `is_active` BOOLEAN DEFAULT TRUE COMMENT 'Whether project is active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `created_by` INT COMMENT 'User who created the project',

    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE SET NULL,
    FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    INDEX idx_project_name (`project_name`),
    INDEX idx_customer_id (`customer_id`),
    INDEX idx_status (`status`),
    INDEX idx_is_active (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Project tracking for sales';

-- Migrate existing project names from sales table
INSERT IGNORE INTO `projects` (`project_name`, `created_at`)
SELECT DISTINCT `project_name`, MIN(`sale_date`)
FROM `sales`
WHERE `sale_type` = 'project'
AND `project_name` IS NOT NULL
AND `project_name` != ''
GROUP BY `project_name`;

-- Add project_id foreign key to sales table
ALTER TABLE `sales`
ADD COLUMN `project_id` INT COMMENT 'Reference to projects table' AFTER `project_name`,
ADD FOREIGN KEY (`project_id`) REFERENCES `projects`(`id`) ON DELETE SET NULL,
ADD INDEX idx_project_id (`project_id`);

-- Link existing sales to projects
UPDATE `sales` s
INNER JOIN `projects` p ON s.`project_name` = p.`project_name`
SET s.`project_id` = p.`id`
WHERE s.`sale_type` = 'project' AND s.`project_name` IS NOT NULL;
