ALTER TABLE `shipping_freight`
    ADD COLUMN `origin_port` VARCHAR(100) DEFAULT NULL COMMENT 'Port of origin' AFTER `country_port_origin`,
    ADD COLUMN `origin_country` VARCHAR(100) DEFAULT NULL COMMENT 'Country of origin' AFTER `origin_port`;

UPDATE `shipping_freight`
SET `origin_country` = TRIM(`country_port_origin`)
WHERE TRIM(COALESCE(`country_port_origin`, '')) IN (
    'Argentina', 'Australia', 'Bangladesh', 'Belgium', 'Brazil', 'Cambodia', 'Canada',
    'China', 'Denmark', 'Finland', 'France', 'Germany', 'Hong Kong', 'India',
    'Indonesia', 'Italy', 'Japan', 'Laos', 'Malaysia', 'Mexico', 'Mongolia', 'Myanmar',
    'Netherlands', 'New Zealand', 'Norway', 'Pakistan', 'Philippines', 'Poland',
    'Russia', 'Singapore', 'South Korea', 'Spain', 'Sri Lanka', 'Sweden', 'Taiwan',
    'Thailand', 'United Kingdom', 'United States', 'Vietnam'
);

UPDATE `shipping_freight`
SET `origin_port` = TRIM(`country_port_origin`)
WHERE TRIM(COALESCE(`country_port_origin`, '')) <> ''
  AND `origin_country` IS NULL;
