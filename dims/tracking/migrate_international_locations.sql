-- Migrate to International Location Support
-- Add location_country column and update timezone field

-- Add location_country column if it doesn't exist
ALTER TABLE freight_tracking_updates ADD COLUMN location_country VARCHAR(100) AFTER state;

-- Change timezone from ENUM to VARCHAR for international support
ALTER TABLE freight_tracking_updates MODIFY COLUMN timezone VARCHAR(50) DEFAULT 'UTC';

-- Recreate the view with location_country
DROP VIEW IF EXISTS freight_tracking_latest;

CREATE VIEW freight_tracking_latest AS
SELECT
    sf.id as freight_id,
    sf.container_number,
    sf.vendor,
    sf.ship_date,
    ftu.origin_port,
    ftu.origin_country,
    ftu.origin_date,
    ftu.origin_time,
    ftu.destination_port,
    ftu.destination_country,
    ftu.status,
    ftu.update_date,
    ftu.update_time,
    ftu.city,
    ftu.state,
    ftu.location_country,
    ftu.timezone,
    ftu.eta_date,
    ftu.eta_time,
    ftu.on_time,
    ftu.status_notes,
    ftu.carrier_status_notes,
    ftu.created_at
FROM shipping_freight sf
LEFT JOIN (
    SELECT
        freight_id,
        origin_port,
        origin_country,
        origin_date,
        origin_time,
        destination_port,
        destination_country,
        status,
        update_date,
        update_time,
        city,
        state,
        location_country,
        timezone,
        eta_date,
        eta_time,
        on_time,
        status_notes,
        carrier_status_notes,
        created_at,
        ROW_NUMBER() OVER (PARTITION BY freight_id ORDER BY created_at DESC, id DESC) as rn
    FROM freight_tracking_updates
) ftu ON sf.id = ftu.freight_id AND ftu.rn = 1
ORDER BY ftu.created_at DESC;

ALTER TABLE freight_tracking_updates CHANGE COLUMN timezone timezone VARCHAR(50) DEFAULT 'UTC';
