-- ============================================================================
-- Dardini Stock Manager - Database Schema
-- ============================================================================
-- This file contains the complete database schema for the Stock Management System
-- Database: stock_management
-- Charset: utf8mb4
-- ============================================================================

-- ============================================================================
-- CREATE DATABASE
-- ============================================================================
CREATE DATABASE IF NOT EXISTS `stock_management`;
USE `stock_management`;

-- ============================================================================
-- TABLE: users
-- Description: Stores user account information and roles
-- ============================================================================
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(255) UNIQUE NOT NULL COMMENT 'Unique username for login',
    `password` VARCHAR(255) NOT NULL COMMENT 'Hashed password using PASSWORD_DEFAULT',
    `email` VARCHAR(255) COMMENT 'User email address',
    `role` ENUM('admin', 'manager', 'staff') DEFAULT 'staff' COMMENT 'User role: admin (full access), manager (manage inventory), staff (view only)',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'Account creation timestamp',
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Last update timestamp',

    INDEX idx_username (`username`),
    INDEX idx_role (`role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='User accounts and authentication';

-- ============================================================================
-- TABLE: categories
-- Description: Stores main product categories for hierarchical organization
-- ============================================================================
CREATE TABLE IF NOT EXISTS `categories` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `parent_id` INT NULL COMMENT 'Recursive parent category; NULL for a root',
    `name` VARCHAR(255) NOT NULL COMMENT 'Category name (unique among siblings)',
    `description` TEXT COMMENT 'Detailed category description',
    `display_order` INT DEFAULT 0 COMMENT 'Display order for sorting',
    `is_active` BOOLEAN DEFAULT TRUE COMMENT 'Whether category is active',
    `is_woo_managed` BOOLEAN DEFAULT FALSE COMMENT 'Whether WooCommerce owns this node structure',
    `parent_scope_id` INT GENERATED ALWAYS AS (COALESCE(`parent_id`, 0)) STORED,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'Record creation timestamp',
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Last update timestamp',

    FOREIGN KEY (`parent_id`) REFERENCES `categories`(`id`) ON DELETE RESTRICT,
    INDEX idx_name (`name`),
    INDEX idx_category_parent (`parent_id`),
    UNIQUE KEY unique_category_sibling_name (`parent_scope_id`, `is_woo_managed`, `name`),
    INDEX idx_display_order (`display_order`),
    INDEX idx_is_active (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Product categories for hierarchical organization';

-- ============================================================================
-- TABLE: subcategories
-- Description: Stores subcategories that belong to categories
-- ============================================================================
CREATE TABLE IF NOT EXISTS `subcategories` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `category_id` INT NOT NULL COMMENT 'Reference to parent category',
    `name` VARCHAR(255) NOT NULL COMMENT 'Subcategory name (e.g., Laptops, Monitors)',
    `description` TEXT COMMENT 'Detailed subcategory description',
    `display_order` INT DEFAULT 0 COMMENT 'Display order within category',
    `is_active` BOOLEAN DEFAULT TRUE COMMENT 'Whether subcategory is active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'Record creation timestamp',
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Last update timestamp',

    FOREIGN KEY (`category_id`) REFERENCES `categories`(`id`) ON DELETE CASCADE,
    UNIQUE KEY unique_category_subcategory (`category_id`, `name`),
    INDEX idx_category_id (`category_id`),
    INDEX idx_name (`name`),
    INDEX idx_display_order (`display_order`),
    INDEX idx_is_active (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Subcategories within main categories';

-- ============================================================================
-- TABLE: stock
-- Description: Stores product/stock information with pricing and tracking data
-- ============================================================================
CREATE TABLE IF NOT EXISTS `stock` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `product_name` VARCHAR(255) NOT NULL COMMENT 'Name of the product',
    `sku` VARCHAR(100) NOT NULL COMMENT 'Stock Keeping Unit / Container ID (can be duplicated)',
    `category` VARCHAR(100) COMMENT 'Product category text (legacy field, use category_id for new records)',
    `category_id` INT COMMENT 'Reference to categories table for hierarchical organization',
    `subcategory_id` INT COMMENT 'Reference to subcategories table for detailed categorization',
    `quantity` INT DEFAULT 0 COMMENT 'Current quantity in stock',
    `reorder_level` INT DEFAULT 10 COMMENT 'Threshold quantity for low stock alerts',
    `price` DECIMAL(10, 2) COMMENT 'Unit price of the product',
    `supplier` VARCHAR(255) COMMENT 'Primary supplier name',
    `location` VARCHAR(100) COMMENT 'Physical storage location in warehouse',
    `description` TEXT COMMENT 'Detailed product description',

    -- Shipment Tracking Fields
    `performa_date` DATE COMMENT 'Performa invoice date',
    `ship_date` DATE COMMENT 'Date product was shipped',
    `eta` DATE COMMENT 'Estimated Time of Arrival',
    `vendor` VARCHAR(255) COMMENT 'Shipping vendor/carrier',
    `units_ordered` INT DEFAULT 0 COMMENT 'Number of units ordered',
    `deposit` DECIMAL(10, 2) DEFAULT 0 COMMENT 'Deposit amount paid',

    -- Media and Metadata
    `image_path` VARCHAR(255) COMMENT 'Path to product image file',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'Record creation timestamp',
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Last update timestamp',
    `created_by` INT COMMENT 'User ID who created the record',

    FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    FOREIGN KEY (`category_id`) REFERENCES `categories`(`id`) ON DELETE SET NULL,
    FOREIGN KEY (`subcategory_id`) REFERENCES `subcategories`(`id`) ON DELETE SET NULL,
    INDEX idx_sku (`sku`),
    INDEX idx_category (`category`),
    INDEX idx_category_id (`category_id`),
    INDEX idx_subcategory_id (`subcategory_id`),
    INDEX idx_quantity (`quantity`),
    INDEX idx_product_name (`product_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Product inventory and stock information';

-- ============================================================================
-- TABLE: stock_history
-- Description: Audit trail for all stock movements and changes
-- ============================================================================
CREATE TABLE IF NOT EXISTS `stock_history` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `stock_id` INT NOT NULL COMMENT 'Reference to stock table',
    `action` VARCHAR(50) COMMENT 'Type of action: add, subtract, adjust, etc.',
    `old_quantity` INT COMMENT 'Quantity before the change',
    `new_quantity` INT COMMENT 'Quantity after the change',
    `reason` TEXT COMMENT 'Reason for the stock movement',
    `created_by` INT COMMENT 'User ID who performed the action',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'When the action was performed',

    FOREIGN KEY (`stock_id`) REFERENCES `stock`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    INDEX idx_stock_id (`stock_id`),
    INDEX idx_created_at (`created_at`),
    INDEX idx_action (`action`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Audit trail for stock movements and changes';

-- ============================================================================
-- TABLE: api_tokens
-- Description: Stores API authentication tokens for programmatic access
-- ============================================================================
CREATE TABLE IF NOT EXISTS `api_tokens` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL COMMENT 'Reference to user who owns the token',
    `token` VARCHAR(255) UNIQUE NOT NULL COMMENT 'Full API token (shown only once at creation)',
    `token_hash` VARCHAR(255) NOT NULL COMMENT 'SHA-256 hash of token for secure storage',
    `name` VARCHAR(100) COMMENT 'Human-readable name for the token',
    `expires_at` TIMESTAMP NULL COMMENT 'Token expiration date/time (NULL = no expiration)',
    `last_used_at` TIMESTAMP NULL COMMENT 'Last time token was used for API request',
    `is_active` BOOLEAN DEFAULT TRUE COMMENT 'Whether token is currently active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'Token creation timestamp',

    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    INDEX idx_token_hash (`token_hash`),
    INDEX idx_user_id (`user_id`),
    INDEX idx_is_active (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='API authentication tokens for programmatic access';

-- ============================================================================
-- TABLE: two_factor_auth
-- Description: Stores 2FA settings for users
-- ============================================================================
CREATE TABLE IF NOT EXISTS `two_factor_auth` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL UNIQUE COMMENT 'Reference to user (one 2FA per user)',
    `method` ENUM('email', 'sms') NOT NULL COMMENT 'OTP delivery method: email or SMS',
    `phone_number` VARCHAR(20) COMMENT 'Phone number for SMS (US format: 1XXXXXXXXXX)',
    `is_enabled` BOOLEAN DEFAULT FALSE COMMENT 'Whether 2FA is currently enabled for this user',
    `is_enforced` BOOLEAN DEFAULT FALSE COMMENT 'Whether admin has enforced 2FA for this user',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'When 2FA was set up',
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Last update timestamp',

    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    INDEX idx_user_id (`user_id`),
    INDEX idx_is_enabled (`is_enabled`),
    INDEX idx_is_enforced (`is_enforced`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Two-factor authentication settings per user';

-- ============================================================================
-- TABLE: otp_codes
-- Description: Stores one-time passwords with expiration
-- ============================================================================
CREATE TABLE IF NOT EXISTS `otp_codes` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL COMMENT 'Reference to user',
    `code` VARCHAR(6) NOT NULL COMMENT '6-digit OTP code',
    `code_hash` VARCHAR(255) NOT NULL COMMENT 'SHA-256 hash of OTP code',
    `method` ENUM('email', 'sms') NOT NULL COMMENT 'Delivery method used',
    `destination` VARCHAR(255) NOT NULL COMMENT 'Email or phone number OTP was sent to',
    `attempts` INT DEFAULT 0 COMMENT 'Number of failed verification attempts',
    `max_attempts` INT DEFAULT 3 COMMENT 'Maximum allowed attempts before code expires',
    `expires_at` TIMESTAMP NOT NULL COMMENT 'When this OTP code expires',
    `verified_at` TIMESTAMP NULL COMMENT 'When this OTP was successfully verified',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'When OTP was created and sent',

    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    INDEX idx_user_id (`user_id`),
    INDEX idx_expires_at (`expires_at`),
    INDEX idx_verified_at (`verified_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='One-time password codes sent to users';

-- ============================================================================
-- TABLE: customers
-- Description: Stores customer information for sales tracking
-- ============================================================================
CREATE TABLE IF NOT EXISTS `customers` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `customer_name` VARCHAR(255) NOT NULL COMMENT 'Full name of the customer',
    `email` VARCHAR(255) COMMENT 'Customer email address',
    `phone` VARCHAR(50) COMMENT 'Customer phone number',
    `address_line1` VARCHAR(255) COMMENT 'Street address',
    `address_line2` VARCHAR(255) COMMENT 'Apartment/Suite/Unit number',
    `city` VARCHAR(100) COMMENT 'City',
    `state_province` VARCHAR(50) COMMENT 'State or Province',
    `zip_code` VARCHAR(20) COMMENT 'ZIP or Postal code',
    `country` VARCHAR(100) DEFAULT 'USA' COMMENT 'Country of residence',
    `notes` TEXT COMMENT 'Additional notes about the customer',
    `is_active` BOOLEAN DEFAULT TRUE COMMENT 'Whether customer is active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'Record creation timestamp',
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Last update timestamp',
    `created_by` INT COMMENT 'User ID who created the customer record',

    FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    INDEX idx_customer_name (`customer_name`),
    INDEX idx_email (`email`),
    INDEX idx_phone (`phone`),
    INDEX idx_is_active (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Customer information and contacts';

-- ============================================================================
-- TABLE: sales
-- Description: Links customers to sold stock items and tracks sale details
-- ============================================================================
CREATE TABLE IF NOT EXISTS `sales` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `stock_id` INT NOT NULL COMMENT 'Reference to sold stock item',
    `customer_id` INT COMMENT 'Reference to customer (NULL for anonymous sales)',
    `sale_type` ENUM('direct_sale', 'project', 'internal_use', 'restock') DEFAULT 'direct_sale' COMMENT 'Type of sale: direct_sale, project, internal_use, restock',
    `sale_amount` DECIMAL(10, 2) COMMENT 'Sale amount in dollars',
    `project_name` VARCHAR(255) COMMENT 'Project name if sale_type is project',
    `sale_date` TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'Date of sale',
    `notes` TEXT COMMENT 'Additional notes about the sale',
    `created_by` INT COMMENT 'User ID who processed the sale',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'Record creation timestamp',
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Last update timestamp',

    FOREIGN KEY (`stock_id`) REFERENCES `stock`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE SET NULL,
    FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    UNIQUE KEY unique_stock_sale (`stock_id`),
    INDEX idx_customer_id (`customer_id`),
    INDEX idx_sale_type (`sale_type`),
    INDEX idx_sale_date (`sale_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Sales transactions linking customers and stock items';

-- ============================================================================
-- NOTE: Stock Table Additional Fields (for Sold Tracking)
-- ============================================================================
-- The stock table also contains these fields (not documented in schema above):
--   - is_sold BOOLEAN DEFAULT 0 - Whether item is sold
--   - sold_at TIMESTAMP NULL - When item was marked sold
--   - sold_amount VARCHAR(255) NULL - (DEPRECATED) Sale amount (see sales table)
--   - project_name VARCHAR(255) NULL - (DEPRECATED) Project name (see sales table)
--
-- These fields are maintained for backward compatibility. New sales should use the sales table.

-- ============================================================================
-- INDEXES SUMMARY
-- ============================================================================
-- users table:
--   - PRIMARY KEY: id
--   - UNIQUE: username
--   - INDEX: username, role
--
-- categories table:
--   - PRIMARY KEY: id
--   - UNIQUE: name
--   - INDEX: name, display_order, is_active
--
-- subcategories table:
--   - PRIMARY KEY: id
--   - FOREIGN KEY: category_id -> categories(id)
--   - UNIQUE: (category_id, name)
--   - INDEX: category_id, name, display_order, is_active
--
-- stock table:
--   - PRIMARY KEY: id
--   - FOREIGN KEY: created_by -> users(id)
--   - FOREIGN KEY: category_id -> categories(id)
--   - FOREIGN KEY: subcategory_id -> subcategories(id)
--   - INDEX: sku, category, category_id, subcategory_id, quantity, product_name
--
-- stock_history table:
--   - PRIMARY KEY: id
--   - FOREIGN KEY: stock_id -> stock(id), created_by -> users(id)
--   - INDEX: stock_id, created_at, action
--
-- api_tokens table:
--   - PRIMARY KEY: id
--   - FOREIGN KEY: user_id -> users(id)
--   - UNIQUE: token
--   - INDEX: token_hash, user_id, is_active
--
-- customers table:
--   - PRIMARY KEY: id
--   - FOREIGN KEY: created_by -> users(id)
--   - INDEX: customer_name, email, phone, is_active
--
-- sales table:
--   - PRIMARY KEY: id
--   - UNIQUE: stock_id (one sale per stock item)
--   - FOREIGN KEY: stock_id -> stock(id), customer_id -> customers(id), created_by -> users(id)
--   - INDEX: customer_id, sale_type, sale_date

-- ============================================================================
-- RELATIONSHIPS
-- ============================================================================
-- users (1) ----< stock (many)
--   - A user can create many stock records
--   - When user is deleted, stock.created_by is set to NULL
--
-- users (1) ----< stock_history (many)
--   - A user can create many history records
--   - When user is deleted, history.created_by is set to NULL
--
-- users (1) ----< api_tokens (many)
--   - A user can have multiple API tokens
--   - When user is deleted, all tokens are CASCADE deleted
--
-- categories (1) ----< subcategories (many)
--   - A category can have multiple subcategories
--   - When category is deleted, subcategories are CASCADE deleted
--
-- categories (1) ----< stock (many)
--   - A category can have multiple products
--   - When category is deleted, stock.category_id is set to NULL
--
-- subcategories (1) ----< stock (many)
--   - A subcategory can have multiple products
--   - When subcategory is deleted, stock.subcategory_id is set to NULL
--
-- stock (1) ----< stock_history (many)
--   - A stock record can have many history entries
--   - When stock is deleted, related history is CASCADE deleted

-- ============================================================================
-- ROLES AND PERMISSIONS
-- ============================================================================
-- admin:   Full system access, user management, token management, all operations
-- manager: Can manage inventory (add/edit/delete products), view reports
-- staff:   View-only access to inventory

-- ============================================================================
-- DATA TYPES REFERENCE
-- ============================================================================
-- VARCHAR(255): Product names, usernames, supplier names, paths, category names
-- VARCHAR(100): SKU/Container ID, category (legacy), location, token names
-- INT: Quantities, reorder levels, units ordered, IDs
-- DECIMAL(10,2): Prices, deposits (for currency values)
-- DATE: Shipment dates
-- TIMESTAMP: Automatic tracking of created_at, updated_at, expires_at, last_used_at
-- ENUM: Role selection (restricted values: admin, manager, staff)
-- TEXT: Descriptions, reasons
-- BOOLEAN: Flags for is_active status
-- PRIMARY KEY: Auto-increment integer for each table
-- FOREIGN KEY: Links between tables with cascade rules

-- ============================================================================
-- CHARSET AND COLLATION
-- ============================================================================
-- All tables use: utf8mb4 (supports emoji and special characters)
-- Collation: utf8mb4_unicode_ci (case-insensitive, Unicode-aware)

-- ============================================================================
-- SECURITY NOTES
-- ============================================================================
-- - Passwords: Use PASSWORD_DEFAULT (bcrypt) hashing via PHP password_hash()
-- - API Tokens: Stored as SHA-256 hash, not in plain text
-- - Foreign Keys: All cascade/set null rules prevent orphaned records
-- - Indexes: Added on frequently searched columns for performance
-- - Active Flag: categories and subcategories have is_active for soft deletes

-- ============================================================================
-- END OF SCHEMA
-- ============================================================================
