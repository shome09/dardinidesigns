ALTER TABLE `shipping_freight`
    MODIFY COLUMN `status` ENUM(
        'at_origin', 'pending', 'in_transit', 'arrived', 'delayed', 'seized',
        'cancelled', 'customs_cleared', 'out_for_delivery', 'delivered',
        'warehouse', 'port', 'inspection'
    ) DEFAULT 'pending';

UPDATE `shipping_freight` sf
INNER JOIN `freight_tracking_latest` ftl ON ftl.freight_id = sf.id
SET sf.status = CASE ftl.status
    WHEN 'AT_ORIGIN' THEN 'at_origin'
    WHEN 'PENDING' THEN 'pending'
    WHEN 'IN_TRANSIT' THEN 'in_transit'
    WHEN 'ARRIVED' THEN 'arrived'
    WHEN 'DELAYED' THEN 'delayed'
    WHEN 'SEIZED' THEN 'seized'
    WHEN 'CANCELLED' THEN 'cancelled'
    WHEN 'CUSTOMS_CLEARANCE' THEN 'customs_cleared'
    WHEN 'OUT_FOR_DELIVERY' THEN 'out_for_delivery'
    WHEN 'DELIVERED' THEN 'delivered'
    WHEN 'WAREHOUSE' THEN 'warehouse'
    WHEN 'PORT' THEN 'port'
    WHEN 'INSPECTION' THEN 'inspection'
END
WHERE ftl.status IS NOT NULL;
