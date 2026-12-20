-- Dardini Designs MySQL Schema
-- Database: dardini_countertops
-- This schema should be imported into MySQL before running the application

SET NAMES utf8mb4;
SET CHARACTER SET utf8mb4;

-- =====================================================
-- Table: slab_categories
-- =====================================================
CREATE TABLE IF NOT EXISTS slab_categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    slug VARCHAR(100) NOT NULL UNIQUE,
    description TEXT,
    display_order INT DEFAULT 0,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_slug (slug),
    INDEX idx_is_active (is_active),
    INDEX idx_display_order (display_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- Table: countertops
-- =====================================================
CREATE TABLE IF NOT EXISTS countertops (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL UNIQUE,
    slug VARCHAR(255) NOT NULL UNIQUE,
    category VARCHAR(100) NOT NULL,
    price DECIMAL(10, 2),
    description LONGTEXT,
    short_description TEXT,
    main_image VARCHAR(500) NOT NULL,
    additional_images LONGTEXT,
    product_category_label VARCHAR(100),
    badge VARCHAR(50),
    specifications LONGTEXT,
    promo_banner TEXT,
    in_stock TINYINT(1) DEFAULT 1,
    is_hidden TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_category (category),
    INDEX idx_slug (slug),
    INDEX idx_created_at (created_at),
    INDEX idx_in_stock (in_stock),
    INDEX idx_is_hidden (is_hidden),
    FOREIGN KEY (category) REFERENCES slab_categories(name) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- Table: countertop_images
-- =====================================================
CREATE TABLE IF NOT EXISTS countertop_images (
    id INT AUTO_INCREMENT PRIMARY KEY,
    countertop_id INT NOT NULL,
    image_path VARCHAR(500) NOT NULL,
    alt_text VARCHAR(255),
    display_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_countertop_id (countertop_id),
    INDEX idx_display_order (display_order),
    FOREIGN KEY (countertop_id) REFERENCES countertops(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- Table: countertop_specifications
-- =====================================================
CREATE TABLE IF NOT EXISTS countertop_specifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    countertop_id INT NOT NULL,
    spec_label VARCHAR(100) NOT NULL,
    spec_value VARCHAR(255) NOT NULL,
    display_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_countertop_id (countertop_id),
    INDEX idx_display_order (display_order),
    FOREIGN KEY (countertop_id) REFERENCES countertops(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- Table: pricing_matrix
-- =====================================================
CREATE TABLE IF NOT EXISTS pricing_matrix (
    id INT AUTO_INCREMENT PRIMARY KEY,
    role VARCHAR(50) NOT NULL UNIQUE,
    discount_percentage DECIMAL(5, 2) DEFAULT 0,
    description VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- Table: leads
-- =====================================================
CREATE TABLE IF NOT EXISTS leads (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255),
    phone VARCHAR(20),
    role VARCHAR(50),
    countertop_id INT,
    email_verified TINYINT(1) DEFAULT 0,
    phone_verified TINYINT(1) DEFAULT 0,
    verified_method VARCHAR(50),
    inquiry_details LONGTEXT,
    slab_type VARCHAR(100),
    preferred_colors VARCHAR(255),
    require_fabricator TINYINT(1) DEFAULT NULL,
    newsletter_signup TINYINT(1) DEFAULT 0,
    customer_type VARCHAR(50),
    zip_code VARCHAR(10),
    fabricator VARCHAR(255),
    project_type VARCHAR(50),
    timeline VARCHAR(50),
    profession VARCHAR(100),
    company_name VARCHAR(255),
    looking_for_supplier VARCHAR(10),
    project_description LONGTEXT,
    city VARCHAR(100),
    state VARCHAR(100),
    slab_name VARCHAR(255),
    verification_status VARCHAR(50),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_email (email),
    INDEX idx_phone (phone),
    INDEX idx_customer_type (customer_type),
    INDEX idx_verification_status (verification_status),
    INDEX idx_created_at (created_at),
    INDEX idx_email_verified (email_verified),
    INDEX idx_phone_verified (phone_verified)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- Table: otp_verification
-- =====================================================
CREATE TABLE IF NOT EXISTS otp_verification (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email_or_phone VARCHAR(255) NOT NULL UNIQUE,
    otp_code VARCHAR(10) NOT NULL,
    type VARCHAR(20) NOT NULL,
    attempts INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expires_at TIMESTAMP NULL,
    INDEX idx_email_or_phone (email_or_phone),
    INDEX idx_expires_at (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- Table: verification_tokens
-- =====================================================
CREATE TABLE IF NOT EXISTS verification_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    lead_id INT NOT NULL,
    token_hash VARCHAR(255) NOT NULL UNIQUE,
    is_used TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expires_at TIMESTAMP NULL,
    used_at TIMESTAMP NULL,
    INDEX idx_lead_id (lead_id),
    INDEX idx_token_hash (token_hash),
    INDEX idx_is_used (is_used),
    INDEX idx_expires_at (expires_at),
    FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- Insert Default Data
-- =====================================================

-- Insert default categories (if not exists)
INSERT IGNORE INTO slab_categories (name, slug, description, display_order) VALUES
('Marble', 'marble', 'Natural and engineered marble slabs', 1),
('Granite', 'granite', 'Durable granite countertops', 2),
('Quartzite', 'quartzite', 'Premium engineered quartzite', 3);

-- Insert default pricing matrix (if not exists)
INSERT IGNORE INTO pricing_matrix (role, discount_percentage, description) VALUES
('homeowner', 0, 'Homeowner - Regular Pricing'),
('designer', 5, 'Designer - 5% Discount'),
('builder', 10, 'Builder - 10% Discount'),
('fabricator', 15, 'Fabricator - 15% Discount + Special Offer'),
('trade', 20, 'Trade Professional - 20% Discount');
