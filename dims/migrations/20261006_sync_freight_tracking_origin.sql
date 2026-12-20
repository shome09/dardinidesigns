UPDATE `shipping_freight` sf
INNER JOIN `freight_tracking_latest` ftl ON ftl.freight_id = sf.id
SET
    sf.origin_port = CASE
        WHEN TRIM(COALESCE(sf.origin_port, '')) = ''
             AND TRIM(COALESCE(ftl.origin_port, '')) <> ''
             AND LOWER(TRIM(ftl.origin_port)) <> LOWER(TRIM(COALESCE(ftl.origin_country, sf.origin_country, '')))
        THEN TRIM(ftl.origin_port)
        ELSE sf.origin_port
    END,
    sf.origin_country = CASE
        WHEN TRIM(COALESCE(sf.origin_country, '')) = ''
             AND TRIM(COALESCE(ftl.origin_country, '')) <> ''
        THEN TRIM(ftl.origin_country)
        ELSE sf.origin_country
    END;

UPDATE `shipping_freight`
SET `country_port_origin` = CONCAT_WS(', ',
    NULLIF(TRIM(COALESCE(`origin_port`, '')), ''),
    NULLIF(TRIM(COALESCE(`origin_country`, '')), '')
)
WHERE TRIM(COALESCE(`origin_port`, '')) <> ''
   OR TRIM(COALESCE(`origin_country`, '')) <> '';
