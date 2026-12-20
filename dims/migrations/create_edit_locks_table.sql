-- Migration: Create edit_locks table
-- Implements concurrent edit locking to prevent data conflicts

CREATE TABLE IF NOT EXISTS `edit_locks` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `entity_type` VARCHAR(50) NOT NULL COMMENT 'Type of entity being locked (e.g., freight, stock, customer)',
    `entity_id` INT NOT NULL COMMENT 'ID of the entity being locked',
    `user_id` INT NOT NULL COMMENT 'ID of user who holds the lock',
    `locked_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'When lock was acquired',
    `expires_at` TIMESTAMP NOT NULL COMMENT 'When lock expires (30 min from last refresh)',
    `lock_token` VARCHAR(64) NOT NULL UNIQUE COMMENT 'Unique token for this lock session',
    UNIQUE KEY `entity_lock` (`entity_type`, `entity_id`),
    KEY `idx_user_id` (`user_id`),
    KEY `idx_expires_at` (`expires_at`),
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Tracks concurrent edit locks on entities';

-- Add index for cleanup queries
CREATE INDEX idx_expired_locks ON edit_locks(expires_at);
