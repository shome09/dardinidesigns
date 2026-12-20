-- Tracking updates now collect departure and ETA dates without requiring times.

ALTER TABLE `freight_tracking_updates`
    MODIFY COLUMN `origin_time` TIME NULL DEFAULT NULL,
    MODIFY COLUMN `eta_time` TIME NULL DEFAULT NULL;
