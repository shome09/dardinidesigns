-- Make latest tracking selection deterministic when updates share a timestamp.
CREATE OR REPLACE VIEW `freight_tracking_latest` AS
SELECT
    sf.id AS freight_id,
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
        ROW_NUMBER() OVER (PARTITION BY freight_id ORDER BY created_at DESC, id DESC) AS rn
    FROM freight_tracking_updates
) ftu ON sf.id = ftu.freight_id AND ftu.rn = 1
ORDER BY ftu.created_at DESC;
