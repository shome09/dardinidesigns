-- Freight Tracking Service Migration
-- Create tables and views for freight tracking

-- ====================================
-- Table: freight_tracking_updates
-- ====================================
CREATE TABLE IF NOT EXISTS freight_tracking_updates (
    id INT AUTO_INCREMENT PRIMARY KEY,

    -- Reference to DIMS shipping_freight
    freight_id INT NOT NULL,
    container_number VARCHAR(50) NOT NULL,

    -- Origin (Port of Departure)
    origin_port VARCHAR(100) NOT NULL,
    origin_country VARCHAR(100) NOT NULL,
    origin_date DATE NOT NULL,
    origin_time TIME NOT NULL,

    -- Destination (Port of Arrival)
    destination_port VARCHAR(100) NOT NULL,
    destination_country VARCHAR(100) NOT NULL,

    -- Status & Tracking
    status ENUM('AT_ORIGIN', 'PENDING', 'IN_TRANSIT', 'ARRIVED', 'DELAYED', 'SEIZED',
                'CANCELLED', 'CUSTOMS_CLEARANCE', 'OUT_FOR_DELIVERY',
                'DELIVERED', 'WAREHOUSE', 'PORT', 'INSPECTION') NOT NULL,

    -- Current Update Details
    update_date DATE NOT NULL,
    update_time TIME NOT NULL,
    on_time ENUM('Y', 'N') DEFAULT 'Y',

    -- Current Location (can be "At Sea" with state "N/A")
    city VARCHAR(100) NOT NULL,
    state VARCHAR(50) NOT NULL,
    location_country VARCHAR(100),
    timezone VARCHAR(50) DEFAULT 'UTC',

    -- ETA (Destination)
    eta_date DATE,
    eta_time TIME,

    -- Notes
    status_notes LONGTEXT,
    carrier_status_notes TEXT,

    -- Metadata
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    -- Indexes
    INDEX idx_freight_id (freight_id),
    INDEX idx_container_number (container_number),
    INDEX idx_status (status),
    INDEX idx_update_date (update_date),
    INDEX idx_origin_country (origin_country),
    INDEX idx_created_at (created_at),

    FOREIGN KEY (freight_id) REFERENCES shipping_freight(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ====================================
-- View: freight_tracking_latest
-- ====================================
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
