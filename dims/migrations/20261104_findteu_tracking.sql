ALTER TABLE `freight_tracking_updates`
    ADD COLUMN `source` VARCHAR(20) NOT NULL DEFAULT 'manual' AFTER `carrier_status_notes`,
    ADD COLUMN `provider_event_key` CHAR(64) NULL AFTER `source`,
    ADD COLUMN `source_sequence` INT NULL AFTER `provider_event_key`,
    ADD COLUMN `sync_run_id` BIGINT UNSIGNED NULL AFTER `source_sequence`,
    ADD KEY `idx_tracking_source` (`freight_id`, `source`),
    ADD KEY `idx_tracking_sync_run` (`sync_run_id`);

CREATE TABLE `freight_tracking_sync_runs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `freight_id` INT NOT NULL,
    `provider` VARCHAR(30) NOT NULL DEFAULT 'findteu',
    `container_number` VARCHAR(50) NOT NULL,
    `status` VARCHAR(20) NOT NULL DEFAULT 'running',
    `provider_updated_at` DATETIME NULL,
    `response_hash` CHAR(64) NULL,
    `parsed_payload` LONGTEXT NULL,
    `error_message` TEXT NULL,
    `requested_by` INT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `completed_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_findteu_sync_freight` (`freight_id`, `created_at`),
    CONSTRAINT `fk_findteu_sync_freight`
        FOREIGN KEY (`freight_id`) REFERENCES `shipping_freight` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_findteu_sync_user`
        FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `freight_tracking_update_archive` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `sync_run_id` BIGINT UNSIGNED NOT NULL,
    `original_update_id` INT NOT NULL,
    `freight_id` INT NOT NULL,
    `container_number` VARCHAR(50) NOT NULL,
    `origin_port` VARCHAR(100) NOT NULL,
    `origin_country` VARCHAR(100) NOT NULL,
    `origin_date` DATE NOT NULL,
    `origin_time` TIME NULL,
    `destination_port` VARCHAR(100) NOT NULL,
    `destination_country` VARCHAR(100) NOT NULL,
    `status` VARCHAR(30) NOT NULL,
    `update_date` DATE NOT NULL,
    `update_time` TIME NOT NULL,
    `on_time` CHAR(1) NOT NULL DEFAULT 'Y',
    `city` VARCHAR(100) NOT NULL,
    `state` VARCHAR(50) NOT NULL,
    `location_country` VARCHAR(100) NULL,
    `timezone` VARCHAR(50) NOT NULL DEFAULT 'UTC',
    `eta_date` DATE NULL,
    `eta_time` TIME NULL,
    `status_notes` LONGTEXT NULL,
    `carrier_status_notes` TEXT NULL,
    `source` VARCHAR(20) NOT NULL DEFAULT 'manual',
    `provider_event_key` CHAR(64) NULL,
    `source_sequence` INT NULL,
    `original_sync_run_id` BIGINT UNSIGNED NULL,
    `created_by` INT NULL,
    `original_created_at` TIMESTAMP NULL,
    `original_updated_at` TIMESTAMP NULL,
    `archived_by` INT NULL,
    `archived_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_tracking_archive_freight` (`freight_id`, `archived_at`),
    KEY `idx_tracking_archive_run` (`sync_run_id`),
    CONSTRAINT `fk_tracking_archive_freight`
        FOREIGN KEY (`freight_id`) REFERENCES `shipping_freight` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tracking_archive_run`
        FOREIGN KEY (`sync_run_id`) REFERENCES `freight_tracking_sync_runs` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tracking_archive_user`
        FOREIGN KEY (`archived_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `freight_tracking_expected_events` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `freight_id` INT NOT NULL,
    `sync_run_id` BIGINT UNSIGNED NOT NULL,
    `event_key` CHAR(64) NOT NULL,
    `event_label` VARCHAR(255) NOT NULL,
    `city` VARCHAR(100) NOT NULL,
    `country` VARCHAR(100) NULL,
    `terminal` VARCHAR(255) NULL,
    `vessel` VARCHAR(255) NULL,
    `expected_date` DATE NOT NULL,
    `source_sequence` INT NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_expected_event` (`freight_id`, `event_key`),
    KEY `idx_expected_freight_date` (`freight_id`, `expected_date`),
    CONSTRAINT `fk_expected_freight`
        FOREIGN KEY (`freight_id`) REFERENCES `shipping_freight` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_expected_sync_run`
        FOREIGN KEY (`sync_run_id`) REFERENCES `freight_tracking_sync_runs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
