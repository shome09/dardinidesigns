-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1:3306
-- Generation Time: Nov 19, 2026 at 04:37 AM
-- Server version: 11.8.9-MariaDB-log
-- PHP Version: 7.2.34

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `u248707046_stock_manage`
--

-- --------------------------------------------------------

--
-- Table structure for table `activity_logs`
--

CREATE TABLE `activity_logs` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `action_type` varchar(50) NOT NULL COMMENT 'add_stock, edit_stock, delete_stock, mark_sold, bulk_upload, lock_margins, etc',
  `entity_type` varchar(50) NOT NULL COMMENT 'stock, category, pricing, etc',
  `entity_id` int(11) DEFAULT NULL COMMENT 'ID of the affected record (stock.id, category.id, etc)',
  `sku_code` varchar(100) DEFAULT NULL COMMENT 'SKU/Code for easy reference',
  `description` text NOT NULL COMMENT 'Detailed description of what changed',
  `old_values` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'Previous values for edit operations' CHECK (json_valid(`old_values`)),
  `new_values` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'New values for edit operations' CHECK (json_valid(`new_values`)),
  `ip_address` varchar(45) DEFAULT NULL COMMENT 'Client IP address',
  `user_agent` varchar(255) DEFAULT NULL COMMENT 'Browser user agent',
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Audit trail of all user actions and changes';

-- --------------------------------------------------------

--
-- Table structure for table `api_tokens`
--

CREATE TABLE `api_tokens` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL COMMENT 'Reference to user who owns the token',
  `token` varchar(255) NOT NULL COMMENT 'Full API token (shown only once at creation)',
  `token_hash` varchar(255) NOT NULL COMMENT 'SHA-256 hash of token for secure storage',
  `name` varchar(100) DEFAULT NULL COMMENT 'Human-readable name for the token',
  `expires_at` timestamp NULL DEFAULT NULL COMMENT 'Token expiration date/time (NULL = no expiration)',
  `last_used_at` timestamp NULL DEFAULT NULL COMMENT 'Last time token was used for API request',
  `is_active` tinyint(1) DEFAULT 1 COMMENT 'Whether token is currently active',
  `created_at` timestamp NULL DEFAULT current_timestamp() COMMENT 'Token creation timestamp'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='API authentication tokens for programmatic access';

-- --------------------------------------------------------

--
-- Table structure for table `categories`
--

CREATE TABLE `categories` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL COMMENT 'Category name (e.g., Electronics, Furniture)',
  `description` text DEFAULT NULL COMMENT 'Detailed category description',
  `display_order` int(11) DEFAULT 0 COMMENT 'Display order for sorting',
  `is_active` tinyint(1) DEFAULT 1 COMMENT 'Whether category is active',
  `created_at` timestamp NULL DEFAULT current_timestamp() COMMENT 'Record creation timestamp',
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Last update timestamp',
  `wholesale_margin_percent` decimal(5,2) DEFAULT 150.00 COMMENT 'Wholesale margin percentage applied to landing cost',
  `builder_markup_percent` decimal(5,2) DEFAULT 50.00 COMMENT 'Builder markup percentage applied to approved wholesale price',
  `designer_markup_percent` decimal(5,2) DEFAULT 80.00 COMMENT 'Designer markup percentage applied to approved wholesale price',
  `homeowner_markup_percent` decimal(5,2) DEFAULT 250.00 COMMENT 'Homeowner markup percentage applied to approved wholesale price'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Product categories for hierarchical organization';

-- --------------------------------------------------------

--
-- Table structure for table `category_custom_fields`
--

CREATE TABLE `category_custom_fields` (
  `id` int(11) NOT NULL,
  `category_id` int(11) NOT NULL COMMENT 'Reference to parent category',
  `subcategory_id` int(11) DEFAULT NULL,
  `field_name` varchar(255) NOT NULL COMMENT 'Internal field name (for form processing)',
  `field_label` varchar(255) NOT NULL COMMENT 'Display label for the field',
  `field_type` enum('text','textarea','number','date','select','radio','checkbox') NOT NULL DEFAULT 'text' COMMENT 'Type of input field',
  `field_options` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'Options for select/radio/checkbox types as JSON array' CHECK (json_valid(`field_options`)),
  `default_value` longtext DEFAULT NULL,
  `field_order` int(11) DEFAULT 0 COMMENT 'Display order of fields',
  `is_required` tinyint(1) DEFAULT 0 COMMENT 'Whether field is required',
  `is_active` tinyint(1) DEFAULT 1 COMMENT 'Whether field is active',
  `created_at` timestamp NULL DEFAULT current_timestamp() COMMENT 'Record creation timestamp',
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Last update timestamp',
  `spec_scope_subcategory_id` int(11) GENERATED ALWAYS AS (coalesce(`subcategory_id`,0)) STORED
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Custom field definitions per category';

-- --------------------------------------------------------

--
-- Table structure for table `customers`
--

CREATE TABLE `customers` (
  `id` int(11) NOT NULL,
  `customer_name` varchar(255) NOT NULL,
  `email` varchar(255) DEFAULT NULL,
  `phone` varchar(50) NOT NULL,
  `address_line1` varchar(255) DEFAULT NULL,
  `address_line2` varchar(255) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `state_province` varchar(50) DEFAULT NULL,
  `zip_code` varchar(20) DEFAULT NULL,
  `country` varchar(100) DEFAULT 'USA',
  `notes` text DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `edit_locks`
--

CREATE TABLE `edit_locks` (
  `id` int(11) NOT NULL,
  `entity_type` varchar(50) NOT NULL COMMENT 'Type of entity being locked (e.g., freight, stock, customer)',
  `entity_id` int(11) NOT NULL COMMENT 'ID of the entity being locked',
  `user_id` int(11) NOT NULL COMMENT 'ID of user who holds the lock',
  `locked_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'When lock was acquired',
  `expires_at` timestamp NOT NULL COMMENT 'When lock expires (30 min from last refresh)',
  `lock_token` varchar(64) NOT NULL COMMENT 'Unique token for this lock session'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Tracks concurrent edit locks on entities';

-- --------------------------------------------------------

--
-- Stand-in structure for view `freight_tracking_latest`
-- (See below for the actual view)
--
CREATE TABLE `freight_tracking_latest` (
`freight_id` int(11)
,`container_number` varchar(50)
,`vendor` varchar(150)
,`ship_date` date
,`origin_port` varchar(100)
,`origin_country` varchar(100)
,`origin_date` date
,`origin_time` time
,`destination_port` varchar(100)
,`destination_country` varchar(100)
,`status` enum('AT_ORIGIN','PENDING','IN_TRANSIT','ARRIVED','DELAYED','SEIZED','CANCELLED','CUSTOMS_CLEARANCE','OUT_FOR_DELIVERY','DELIVERED','WAREHOUSE','PORT','INSPECTION')
,`update_date` date
,`update_time` time
,`city` varchar(100)
,`state` varchar(50)
,`location_country` varchar(100)
,`timezone` varchar(50)
,`eta_date` date
,`eta_time` time
,`on_time` enum('Y','N')
,`status_notes` longtext
,`carrier_status_notes` text
,`created_at` timestamp
);

-- --------------------------------------------------------

--
-- Table structure for table `freight_tracking_updates`
--

CREATE TABLE `freight_tracking_updates` (
  `id` int(11) NOT NULL,
  `freight_id` int(11) NOT NULL,
  `container_number` varchar(50) NOT NULL,
  `origin_port` varchar(100) NOT NULL,
  `origin_country` varchar(100) NOT NULL,
  `origin_date` date NOT NULL,
  `origin_time` time DEFAULT NULL,
  `destination_port` varchar(100) NOT NULL,
  `destination_country` varchar(100) NOT NULL,
  `status` enum('AT_ORIGIN','PENDING','IN_TRANSIT','ARRIVED','DELAYED','SEIZED','CANCELLED','CUSTOMS_CLEARANCE','OUT_FOR_DELIVERY','DELIVERED','WAREHOUSE','PORT','INSPECTION') NOT NULL,
  `update_date` date NOT NULL,
  `update_time` time NOT NULL,
  `on_time` enum('Y','N') DEFAULT 'Y',
  `city` varchar(100) NOT NULL,
  `state` varchar(50) NOT NULL,
  `location_country` varchar(100) DEFAULT NULL,
  `timezone` varchar(50) DEFAULT 'UTC',
  `eta_date` date DEFAULT NULL,
  `eta_time` time DEFAULT NULL,
  `status_notes` longtext DEFAULT NULL,
  `carrier_status_notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `otp_codes`
--

CREATE TABLE `otp_codes` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL COMMENT 'Reference to user',
  `code` varchar(6) NOT NULL COMMENT '6-digit OTP code',
  `code_hash` varchar(255) NOT NULL COMMENT 'SHA-256 hash of OTP code',
  `method` enum('email','sms') NOT NULL COMMENT 'Delivery method used',
  `destination` varchar(255) NOT NULL COMMENT 'Email or phone number OTP was sent to',
  `attempts` int(11) DEFAULT 0 COMMENT 'Number of failed verification attempts',
  `max_attempts` int(11) DEFAULT 3 COMMENT 'Maximum allowed attempts before code expires',
  `expires_at` timestamp NOT NULL COMMENT 'When this OTP code expires',
  `verified_at` timestamp NULL DEFAULT NULL COMMENT 'When this OTP was successfully verified',
  `created_at` timestamp NULL DEFAULT current_timestamp() COMMENT 'When OTP was created and sent'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='One-time password codes sent to users';

-- --------------------------------------------------------

--
-- Table structure for table `pricing_margin_history`
--

CREATE TABLE `pricing_margin_history` (
  `id` int(11) NOT NULL,
  `stock_id` int(11) NOT NULL COMMENT 'Reference to stock item',
  `action` varchar(50) NOT NULL COMMENT 'Type of action: margin_override, margin_lock, margin_unlock',
  `old_wholesale_margin_percent` decimal(5,2) DEFAULT NULL COMMENT 'Previous wholesale margin %',
  `old_builder_markup_percent` decimal(5,2) DEFAULT NULL COMMENT 'Previous builder markup %',
  `old_designer_markup_percent` decimal(5,2) DEFAULT NULL COMMENT 'Previous designer markup %',
  `old_homeowner_markup_percent` decimal(5,2) DEFAULT NULL COMMENT 'Previous homeowner markup %',
  `new_wholesale_margin_percent` decimal(5,2) DEFAULT NULL COMMENT 'New wholesale margin %',
  `new_builder_markup_percent` decimal(5,2) DEFAULT NULL COMMENT 'New builder markup %',
  `new_designer_markup_percent` decimal(5,2) DEFAULT NULL COMMENT 'New designer markup %',
  `new_homeowner_markup_percent` decimal(5,2) DEFAULT NULL COMMENT 'New homeowner markup %',
  `old_approved_wholesale` decimal(10,2) DEFAULT NULL COMMENT 'Previous approved wholesale price',
  `old_builder_price` decimal(10,2) DEFAULT NULL COMMENT 'Previous builder price',
  `old_designer_price` decimal(10,2) DEFAULT NULL COMMENT 'Previous designer price',
  `old_homeowner_price` decimal(10,2) DEFAULT NULL COMMENT 'Previous homeowner price',
  `new_approved_wholesale` decimal(10,2) DEFAULT NULL COMMENT 'New approved wholesale price',
  `new_builder_price` decimal(10,2) DEFAULT NULL COMMENT 'New builder price',
  `new_designer_price` decimal(10,2) DEFAULT NULL COMMENT 'New designer price',
  `new_homeowner_price` decimal(10,2) DEFAULT NULL COMMENT 'New homeowner price',
  `locked_for` varchar(50) DEFAULT NULL COMMENT 'What was locked: item, category, none',
  `created_by` int(11) DEFAULT NULL COMMENT 'User ID who made the change',
  `created_at` timestamp NULL DEFAULT current_timestamp() COMMENT 'When the change was made'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Audit trail for pricing margin changes and locks';

-- --------------------------------------------------------

--
-- Table structure for table `product_custom_field_values`
--

CREATE TABLE `product_custom_field_values` (
  `id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL COMMENT 'Reference to stock record',
  `category_custom_field_id` int(11) NOT NULL COMMENT 'Reference to field definition',
  `field_value` longtext DEFAULT NULL COMMENT 'Actual value stored for this field',
  `created_at` timestamp NULL DEFAULT current_timestamp() COMMENT 'Record creation timestamp',
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Last update timestamp'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Custom field values for products';

-- --------------------------------------------------------

--
-- Table structure for table `product_sync_log`
--

CREATE TABLE `product_sync_log` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `stock_id` int(11) DEFAULT NULL,
  `woocommerce_product_id` bigint(20) UNSIGNED DEFAULT NULL,
  `direction` varchar(20) NOT NULL,
  `status` varchar(20) NOT NULL,
  `message` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `product_sync_queue`
--

CREATE TABLE `product_sync_queue` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `stock_id` int(11) NOT NULL,
  `direction` varchar(20) NOT NULL DEFAULT 'dims_to_woo',
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `attempts` int(11) NOT NULL DEFAULT 0,
  `available_at` datetime NOT NULL DEFAULT current_timestamp(),
  `last_error` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `projects`
--

CREATE TABLE `projects` (
  `id` int(11) NOT NULL,
  `project_name` varchar(255) NOT NULL COMMENT 'Unique project name',
  `customer_id` int(11) DEFAULT NULL COMMENT 'Primary customer for this project',
  `description` text DEFAULT NULL COMMENT 'Project description',
  `status` enum('active','completed','cancelled') DEFAULT 'active' COMMENT 'Project status',
  `is_active` tinyint(1) DEFAULT 1 COMMENT 'Whether project is active',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` int(11) DEFAULT NULL COMMENT 'User who created the project'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Project tracking for sales';

-- --------------------------------------------------------

--
-- Table structure for table `sales`
--

CREATE TABLE `sales` (
  `id` int(11) NOT NULL,
  `stock_id` int(11) NOT NULL,
  `customer_id` int(11) DEFAULT NULL COMMENT 'Nullable for project/restock sale types',
  `sale_type` enum('direct_sale','project','internal_use','restock') NOT NULL DEFAULT 'direct_sale',
  `sale_amount` decimal(10,2) DEFAULT NULL,
  `quantity_sold` int(11) NOT NULL DEFAULT 1 COMMENT 'Number of units sold in this transaction',
  `project_name` varchar(255) DEFAULT NULL,
  `project_id` int(11) DEFAULT NULL COMMENT 'Reference to projects table',
  `sale_date` timestamp NULL DEFAULT current_timestamp(),
  `reference_number` varchar(100) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Triggers `sales`
--
DELIMITER $$
CREATE TRIGGER `dims_sales_sync_delete` AFTER DELETE ON `sales` FOR EACH ROW INSERT INTO product_sync_queue (stock_id, direction, status, available_at)
VALUES (OLD.stock_id, 'dims_to_woo', 'pending', NOW())
ON DUPLICATE KEY UPDATE status='pending', attempts=0, available_at=NOW(), last_error=NULL
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `dims_sales_sync_insert` AFTER INSERT ON `sales` FOR EACH ROW INSERT INTO product_sync_queue (stock_id, direction, status, available_at)
VALUES (NEW.stock_id, 'dims_to_woo', 'pending', NOW())
ON DUPLICATE KEY UPDATE status='pending', attempts=0, available_at=NOW(), last_error=NULL
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `dims_sales_sync_update` AFTER UPDATE ON `sales` FOR EACH ROW INSERT INTO product_sync_queue (stock_id, direction, status, available_at)
VALUES (NEW.stock_id, 'dims_to_woo', 'pending', NOW()),
       (OLD.stock_id, 'dims_to_woo', 'pending', NOW())
ON DUPLICATE KEY UPDATE status='pending', attempts=0, available_at=NOW(), last_error=NULL
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `shipping_freight`
--

CREATE TABLE `shipping_freight` (
  `id` int(11) NOT NULL,
  `container_number` varchar(50) NOT NULL,
  `container_type` varchar(50) DEFAULT NULL,
  `container_code` varchar(50) DEFAULT NULL,
  `seal_code` varchar(50) DEFAULT NULL,
  `entry_bol_number` varchar(50) DEFAULT NULL COMMENT 'Entry # / BOL #',
  `po_strategy` varchar(100) DEFAULT NULL COMMENT 'PO #STRATEGY',
  `order_date` date DEFAULT NULL,
  `ship_date` date DEFAULT NULL,
  `eta` date DEFAULT NULL COMMENT 'Estimated Time of Arrival',
  `country_port_origin` varchar(100) DEFAULT NULL COMMENT 'Country / Port of Origin',
  `origin_port` varchar(100) DEFAULT NULL COMMENT 'Port of origin',
  `origin_country` varchar(100) DEFAULT NULL COMMENT 'Country of origin',
  `vendor` varchar(150) DEFAULT NULL,
  `supplier_id` int(11) DEFAULT NULL COMMENT 'Reference to suppliers table',
  `product_name` varchar(150) DEFAULT NULL,
  `description` text DEFAULT NULL COMMENT 'Product description',
  `material_components` varchar(255) DEFAULT NULL,
  `color_finish` varchar(100) DEFAULT NULL,
  `tariff_hs_code` varchar(50) DEFAULT NULL,
  `gross_weight_unit` decimal(10,2) DEFAULT NULL COMMENT 'Gross weight per unit in kg',
  `net_weight_unit` decimal(10,2) DEFAULT NULL COMMENT 'Net Weight per Unit in kg',
  `units_per_carton` int(11) DEFAULT NULL,
  `cartons_per_container` int(11) DEFAULT NULL,
  `box_dimensions` varchar(100) DEFAULT NULL COMMENT 'Box dimensions (L x W x H cm)',
  `cbm_in_container` decimal(10,2) DEFAULT NULL COMMENT 'Cubic Meters in Container',
  `declared_customs_value` decimal(12,2) DEFAULT NULL COMMENT 'Declared Customs Value ($)',
  `incoterm` varchar(20) DEFAULT NULL COMMENT 'Incoterm (FOB / EXW / CIF)',
  `units_ordered` int(11) DEFAULT NULL,
  `unit_cost` decimal(12,2) DEFAULT NULL,
  `total_product_cost` decimal(12,2) DEFAULT NULL,
  `freight_cost` decimal(12,2) DEFAULT NULL,
  `duty_tariff_cost` decimal(12,2) DEFAULT NULL,
  `other_fees` decimal(12,2) DEFAULT NULL,
  `total_landed_cost` decimal(12,2) DEFAULT NULL COMMENT 'Total Landed Cost ($)',
  `paid_to_vendor` varchar(20) DEFAULT NULL COMMENT 'Yes/No',
  `paid_by_whom` varchar(100) DEFAULT NULL,
  `owed_to` varchar(100) DEFAULT NULL,
  `reimbursed` varchar(20) DEFAULT NULL COMMENT 'Yes/No',
  `reimbursement_date` date DEFAULT NULL,
  `invoice_number` varchar(100) DEFAULT NULL,
  `invoice_link` varchar(255) DEFAULT NULL,
  `final_payment_status` varchar(50) DEFAULT NULL COMMENT 'Status of final payment',
  `proforma_invoice_link` varchar(255) DEFAULT NULL,
  `status` enum('at_origin','pending','in_transit','arrived','delayed','seized','cancelled','customs_cleared','out_for_delivery','delivered','warehouse','port','inspection') DEFAULT 'pending',
  `notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `bol_document_path` varchar(255) DEFAULT NULL COMMENT 'Path to BOL (Bill of Lading) PDF document',
  `invoice_document_path` varchar(255) DEFAULT NULL COMMENT 'Path to Invoice PDF document',
  `fob_cost_from_supplier` decimal(10,2) DEFAULT 0.00 COMMENT 'FOB cost from supplier',
  `entry_fee` decimal(10,2) DEFAULT 0.00 COMMENT 'Entry fee',
  `inspection_fee` decimal(10,2) DEFAULT 0.00 COMMENT 'Inspection fee',
  `isf_fee` decimal(10,2) DEFAULT 0.00 COMMENT 'ISF (Importer Security Filing) fee',
  `transportation_fee` decimal(10,2) DEFAULT 0.00 COMMENT 'Transportation fee',
  `fuel_fee` decimal(10,2) DEFAULT 0.00 COMMENT 'Fuel surcharge fee',
  `labor_fee` decimal(10,2) DEFAULT 0.00 COMMENT 'Labor fee',
  `container_fee` decimal(10,2) DEFAULT 0.00 COMMENT 'Container fee',
  `other_container_cost` decimal(10,2) DEFAULT 0.00 COMMENT 'Other container costs',
  `total_container_cost` decimal(10,2) DEFAULT 0.00 COMMENT 'Total container costs (auto-calculated)',
  `stone_total` decimal(10,2) DEFAULT 0.00 COMMENT 'Total stone cost (slabs only, calculated)',
  `extra_cost_total` decimal(10,2) DEFAULT 0.00 COMMENT 'Sum of all container costs (calculated)',
  `slab_count_total` int(11) DEFAULT 0 COMMENT 'Total slab count for allocation (calculated)'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `shipping_freight_documents`
--

CREATE TABLE `shipping_freight_documents` (
  `id` int(11) NOT NULL,
  `freight_id` int(11) NOT NULL COMMENT 'Reference to shipping_freight table',
  `document_type` varchar(50) NOT NULL COMMENT 'BOL, INVOICE, ISL, PACKING_LIST, or OTHER',
  `document_name` varchar(255) NOT NULL COMMENT 'Custom name or display name for the document',
  `file_path` varchar(500) NOT NULL COMMENT 'Relative path to the PDF file',
  `file_size` bigint(20) DEFAULT NULL COMMENT 'File size in bytes',
  `uploaded_by` int(11) DEFAULT NULL COMMENT 'User ID who uploaded the file',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='PDF documents associated with freight shipments';

-- --------------------------------------------------------

--
-- Table structure for table `shipping_freight_history`
--

CREATE TABLE `shipping_freight_history` (
  `id` int(11) NOT NULL,
  `freight_id` int(11) NOT NULL,
  `action` varchar(50) DEFAULT NULL COMMENT 'add/edit/delete/status_change',
  `field_changed` varchar(100) DEFAULT NULL COMMENT 'Which field was changed',
  `old_value` text DEFAULT NULL,
  `new_value` text DEFAULT NULL,
  `reason` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `shipping_freight_products`
--

CREATE TABLE `shipping_freight_products` (
  `id` int(11) NOT NULL,
  `freight_id` int(11) NOT NULL COMMENT 'Reference to shipping_freight table',
  `stone_name` varchar(255) DEFAULT NULL,
  `category_id` int(11) DEFAULT NULL,
  `subcategory_id` int(11) DEFAULT NULL,
  `product_name` varchar(150) NOT NULL,
  `material_components` varchar(255) DEFAULT NULL,
  `color_finish` varchar(100) DEFAULT NULL,
  `tariff_hs_code` varchar(50) DEFAULT NULL,
  `gross_weight_unit` decimal(10,2) DEFAULT NULL COMMENT 'Gross weight per unit in kg',
  `net_weight_unit` decimal(10,2) DEFAULT NULL COMMENT 'Net weight per unit in kg',
  `units_per_carton` int(11) DEFAULT NULL,
  `cartons_per_container` int(11) DEFAULT NULL,
  `box_dimensions` varchar(100) DEFAULT NULL COMMENT 'Box dimensions (L x W x H cm)',
  `cbm_in_container` decimal(10,2) DEFAULT NULL COMMENT 'Cubic Meters in Container',
  `declared_customs_value` decimal(12,2) DEFAULT NULL COMMENT 'Declared Customs Value ($)',
  `incoterm` varchar(20) DEFAULT NULL COMMENT 'Incoterm (FOB / EXW / CIF)',
  `units_ordered` int(11) DEFAULT NULL,
  `unit_cost` decimal(12,2) DEFAULT NULL,
  `total_product_cost` decimal(12,2) DEFAULT NULL,
  `freight_cost` decimal(12,2) DEFAULT NULL,
  `duty_tariff_cost` decimal(12,2) DEFAULT NULL,
  `other_fees` decimal(12,2) DEFAULT NULL,
  `total_landed_cost` decimal(12,2) DEFAULT NULL COMMENT 'Total Landed Cost ($)',
  `allocated_container_cost` decimal(12,2) DEFAULT 0.00 COMMENT 'Per-unit container overhead (auto-calculated)',
  `unit_landed_cost` decimal(12,2) DEFAULT 0.00 COMMENT 'Final landed cost per unit (auto-calculated)',
  `final_landed_cost_per_unit` decimal(12,2) DEFAULT 0.00 COMMENT 'Final landed cost per unit (product + container allocation)',
  `final_landed_cost_total` decimal(12,2) DEFAULT 0.00 COMMENT 'Total final landed cost (final per unit * units ordered)',
  `allocation_method` varchar(20) DEFAULT 'per_unit' COMMENT 'Allocation method: per_unit, per_weight, per_cbm',
  `last_allocation_date` datetime DEFAULT NULL COMMENT 'When allocation was last applied',
  `paid_to_vendor` varchar(20) DEFAULT NULL COMMENT 'Yes/No - Payment to vendor status',
  `paid_by_whom` varchar(100) DEFAULT NULL COMMENT 'Who made the payment',
  `owed_to` varchar(100) DEFAULT NULL COMMENT 'Owed to (person/entity)',
  `reimbursed` varchar(20) DEFAULT NULL COMMENT 'Yes/No - Reimbursement status',
  `reimbursement_date` date DEFAULT NULL,
  `invoice_number` varchar(100) DEFAULT NULL COMMENT 'Invoice number',
  `invoice_link` varchar(255) DEFAULT NULL COMMENT 'Link to invoice document',
  `final_payment_status` varchar(50) DEFAULT NULL COMMENT 'Status of final payment',
  `proforma_invoice_link` varchar(255) DEFAULT NULL COMMENT 'Link to proforma invoice',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `inserted_to_stock` tinyint(1) DEFAULT 0 COMMENT 'Whether product has been inserted to inventory',
  `stock_id` int(11) DEFAULT NULL COMMENT 'Reference to stock.id if inserted',
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `fob_cost_from_supplier` decimal(10,2) DEFAULT 0.00 COMMENT 'FOB cost from supplier',
  `entry_fee` decimal(10,2) DEFAULT 0.00 COMMENT 'Entry fee',
  `inspection_fee` decimal(10,2) DEFAULT 0.00 COMMENT 'Inspection fee',
  `isf_fee` decimal(10,2) DEFAULT 0.00 COMMENT 'ISF fee',
  `transportation_fee` decimal(10,2) DEFAULT 0.00 COMMENT 'Transportation fee',
  `fuel_fee` decimal(10,2) DEFAULT 0.00 COMMENT 'Fuel surcharge fee',
  `labor_fee` decimal(10,2) DEFAULT 0.00 COMMENT 'Labor fee',
  `container_fee` decimal(10,2) DEFAULT 0.00 COMMENT 'Container fee',
  `other_container_cost` decimal(10,2) DEFAULT 0.00 COMMENT 'Other container costs',
  `total_container_cost` decimal(10,2) DEFAULT 0.00 COMMENT 'Total container costs (auto-calculated)'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Products within a shipping freight container';

-- --------------------------------------------------------

--
-- Table structure for table `shipping_freight_product_notes`
--

CREATE TABLE `shipping_freight_product_notes` (
  `id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL COMMENT 'Reference to shipping_freight_products.id',
  `freight_id` int(11) NOT NULL COMMENT 'Reference to shipping_freight.id for easier queries',
  `note` text NOT NULL COMMENT 'Production note content',
  `created_by` int(11) DEFAULT NULL COMMENT 'User who created the note',
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Production notes for freight products with full history';

-- --------------------------------------------------------

--
-- Table structure for table `shipping_freight_product_spec_values`
--

CREATE TABLE `shipping_freight_product_spec_values` (
  `id` int(11) NOT NULL,
  `freight_product_id` int(11) NOT NULL,
  `category_custom_field_id` int(11) DEFAULT NULL,
  `field_name` varchar(255) NOT NULL,
  `field_label` varchar(255) NOT NULL,
  `field_value` longtext DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `shipping_freight_suppliers`
--

CREATE TABLE `shipping_freight_suppliers` (
  `id` int(11) NOT NULL,
  `freight_id` int(11) NOT NULL COMMENT 'Reference to shipping_freight table',
  `supplier_id` int(11) NOT NULL COMMENT 'Reference to suppliers table',
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Links multiple suppliers to a freight container';

-- --------------------------------------------------------

--
-- Table structure for table `stock`
--

CREATE TABLE `stock` (
  `id` int(11) NOT NULL,
  `product_name` varchar(255) NOT NULL COMMENT 'Name of the product',
  `sku` varchar(100) NOT NULL COMMENT 'Stock Keeping Unit / Container ID (can be duplicated)',
  `stone_name` varchar(255) DEFAULT NULL COMMENT 'Name of the stone',
  `origin` varchar(100) DEFAULT NULL COMMENT 'Country/region of origin',
  `container` varchar(100) DEFAULT NULL COMMENT 'Container type/ID',
  `finish` varchar(100) DEFAULT NULL COMMENT 'Surface finish (e.g., Polished, Honed, Brushed)',
  `thickness` varchar(50) DEFAULT NULL COMMENT 'Slab thickness (e.g., 2cm, 3cm)',
  `slab_area` varchar(255) DEFAULT NULL COMMENT 'Slab area in square feet',
  `category` varchar(100) DEFAULT NULL COMMENT 'Product category text (legacy field, use category_id for new records)',
  `category_id` int(11) DEFAULT NULL COMMENT 'Reference to categories table for hierarchical organization',
  `landed_cost` decimal(10,2) DEFAULT NULL COMMENT 'Landed cost per square foot',
  `approved_wholesale` decimal(10,2) DEFAULT NULL COMMENT 'Approved wholesale price per square foot',
  `builder_price` decimal(10,2) DEFAULT NULL COMMENT 'Builder pricing per square foot',
  `designer_price` decimal(10,2) DEFAULT NULL COMMENT 'Designer pricing per square foot',
  `homeowner_price` decimal(10,2) DEFAULT NULL COMMENT 'Homeowner pricing per square foot',
  `wholesale_gm_percent` decimal(5,2) DEFAULT NULL COMMENT 'Wholesale gross margin percentage',
  `subcategory_id` int(11) DEFAULT NULL COMMENT 'Reference to subcategories table for detailed categorization',
  `quantity` int(11) DEFAULT 0 COMMENT 'Current quantity in stock',
  `reorder_level` int(11) DEFAULT 10 COMMENT 'Threshold quantity for low stock alerts',
  `price` decimal(10,2) DEFAULT NULL COMMENT 'Unit price of the product',
  `supplier` varchar(255) DEFAULT NULL COMMENT 'Primary supplier name',
  `supplier_id` int(11) DEFAULT NULL COMMENT 'Reference to suppliers table',
  `location` varchar(100) DEFAULT NULL COMMENT 'Physical storage location in warehouse',
  `description` text DEFAULT NULL COMMENT 'Detailed product description',
  `performa_date` date DEFAULT NULL COMMENT 'Performa invoice date',
  `ship_date` date DEFAULT NULL COMMENT 'Date product was shipped',
  `eta` date DEFAULT NULL COMMENT 'Estimated Time of Arrival',
  `vendor` varchar(255) DEFAULT NULL COMMENT 'Shipping vendor/carrier',
  `units_ordered` int(11) DEFAULT 0 COMMENT 'Number of units ordered',
  `deposit` decimal(10,2) DEFAULT 0.00 COMMENT 'Deposit amount paid',
  `image_path` varchar(255) DEFAULT NULL COMMENT 'Path to product image file',
  `created_at` timestamp NULL DEFAULT current_timestamp() COMMENT 'Record creation timestamp',
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Last update timestamp',
  `is_sold` tinyint(1) DEFAULT 0,
  `sold_at` timestamp NULL DEFAULT NULL,
  `sold_amount` varchar(255) DEFAULT NULL COMMENT 'Amount sold for (e.g., $2400)',
  `project_name` varchar(255) DEFAULT NULL COMMENT 'Project name if used in project (e.g., Octillo)',
  `created_by` int(11) DEFAULT NULL COMMENT 'User ID who created the record',
  `custom_wholesale_margin_percent` decimal(5,2) DEFAULT NULL COMMENT 'Custom wholesale margin override for this item (0-999%)',
  `custom_builder_markup_percent` decimal(5,2) DEFAULT NULL COMMENT 'Custom builder markup override for this item (0-999%)',
  `custom_designer_markup_percent` decimal(5,2) DEFAULT NULL COMMENT 'Custom designer markup override for this item (0-999%)',
  `custom_homeowner_markup_percent` decimal(5,2) DEFAULT NULL COMMENT 'Custom homeowner markup override for this item (0-999%)',
  `margins_locked_for_item` tinyint(1) DEFAULT 0 COMMENT 'Whether margins are locked specifically for this item',
  `margins_locked_for_category` tinyint(1) DEFAULT 0 COMMENT 'Whether margins are locked for the entire category',
  `margin_lock_type` enum('none','item','category') DEFAULT 'none' COMMENT 'Type of margin lock applied: none, item-specific, or category-wide',
  `margin_lock_applied_at` timestamp NULL DEFAULT NULL COMMENT 'When margin lock was applied',
  `margin_lock_applied_by` int(11) DEFAULT NULL COMMENT 'User ID who applied the margin lock',
  `last_margin_change_at` timestamp NULL DEFAULT NULL COMMENT 'When margins were last modified',
  `primary_color` varchar(100) DEFAULT NULL COMMENT 'Primary color of the stone',
  `secondary_color` varchar(100) DEFAULT NULL COMMENT 'Secondary color of the stone',
  `allocated_container_cost` decimal(10,2) DEFAULT 0.00 COMMENT 'Per-slab container overhead (auto-calculated)',
  `stone_cost_per_slab` decimal(10,2) DEFAULT 0.00 COMMENT 'Product cost portion per slab (auto-calculated)',
  `total_slab_landed_cost` decimal(10,2) DEFAULT 0.00 COMMENT 'Total landed cost for this slab (auto-calculated)',
  `allocation_method` varchar(20) DEFAULT 'per_slab' COMMENT 'Allocation method used: per_slab, per_sqm, per_weight',
  `last_allocation_date` datetime DEFAULT NULL COMMENT 'When allocation was last calculated',
  `woocommerce_product_id` bigint(20) UNSIGNED DEFAULT NULL,
  `woo_sync_status` varchar(20) NOT NULL DEFAULT 'pending',
  `woo_stock_status` varchar(20) DEFAULT NULL,
  `woo_sync_error` text DEFAULT NULL,
  `woo_sync_revision` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `woo_last_synced_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Product inventory and stock information';

--
-- Triggers `stock`
--
DELIMITER $$
CREATE TRIGGER `dims_stock_sync_insert` AFTER INSERT ON `stock` FOR EACH ROW INSERT INTO product_sync_queue (stock_id, direction, status, available_at)
VALUES (NEW.id, 'dims_to_woo', 'pending', NOW())
ON DUPLICATE KEY UPDATE status='pending', attempts=0, available_at=NOW(), last_error=NULL
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `dims_stock_sync_update` AFTER UPDATE ON `stock` FOR EACH ROW INSERT INTO product_sync_queue (stock_id, direction, status, available_at)
SELECT NEW.id, 'dims_to_woo', 'pending', NOW()
WHERE COALESCE(@dims_woo_sync_suppress, 0)=0
  AND (NOT (NEW.product_name <=> OLD.product_name)
    OR NOT (NEW.stone_name <=> OLD.stone_name)
    OR NOT (NEW.description <=> OLD.description)
    OR NOT (NEW.landed_cost <=> OLD.landed_cost)
    OR NOT (NEW.quantity <=> OLD.quantity))
ON DUPLICATE KEY UPDATE status='pending', attempts=0, available_at=NOW(), last_error=NULL
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Stand-in structure for view `stock_availability`
-- (See below for the actual view)
--
CREATE TABLE `stock_availability` (
`stock_id` int(11)
,`sku` varchar(100)
,`stone_name` varchar(255)
,`total_quantity` int(11)
,`quantity_sold` decimal(32,0)
,`quantity_available` decimal(33,0)
,`is_fully_sold` int(2)
);

-- --------------------------------------------------------

--
-- Table structure for table `stock_history`
--

CREATE TABLE `stock_history` (
  `id` int(11) NOT NULL,
  `stock_id` int(11) NOT NULL COMMENT 'Reference to stock table',
  `action` varchar(50) DEFAULT NULL COMMENT 'Type of action: add, subtract, adjust, etc.',
  `old_quantity` int(11) DEFAULT NULL COMMENT 'Quantity before the change',
  `new_quantity` int(11) DEFAULT NULL COMMENT 'Quantity after the change',
  `reason` text DEFAULT NULL COMMENT 'Reason for the stock movement',
  `created_by` int(11) DEFAULT NULL COMMENT 'User ID who performed the action',
  `created_at` timestamp NULL DEFAULT current_timestamp() COMMENT 'When the action was performed'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Audit trail for stock movements and changes';

-- --------------------------------------------------------

--
-- Table structure for table `subcategories`
--

CREATE TABLE `subcategories` (
  `id` int(11) NOT NULL,
  `category_id` int(11) NOT NULL COMMENT 'Reference to parent category',
  `name` varchar(255) NOT NULL COMMENT 'Subcategory name (e.g., Laptops, Monitors)',
  `description` text DEFAULT NULL COMMENT 'Detailed subcategory description',
  `display_order` int(11) DEFAULT 0 COMMENT 'Display order within category',
  `is_active` tinyint(1) DEFAULT 1 COMMENT 'Whether subcategory is active',
  `created_at` timestamp NULL DEFAULT current_timestamp() COMMENT 'Record creation timestamp',
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Last update timestamp'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Subcategories within main categories';

-- --------------------------------------------------------

--
-- Table structure for table `suppliers`
--

CREATE TABLE `suppliers` (
  `id` int(11) NOT NULL,
  `supplier_name` varchar(255) NOT NULL COMMENT 'The company name',
  `best_point_of_contact` varchar(255) DEFAULT NULL COMMENT 'Person you talk to most at the company',
  `email` varchar(255) DEFAULT NULL COMMENT 'Main email address',
  `phone` varchar(20) DEFAULT NULL COMMENT 'Phone number for contact',
  `wechat` varchar(100) DEFAULT NULL COMMENT 'WeChat ID for contact',
  `country` varchar(100) DEFAULT NULL COMMENT 'Where the supplier is located',
  `products_materials_supplied` text DEFAULT NULL COMMENT 'What they offer us (e.g., faucets, handles, sinks, doors, counters)',
  `moq` varchar(100) DEFAULT NULL COMMENT 'Minimum Order Quantity',
  `lead_time` varchar(100) DEFAULT NULL COMMENT 'Lead time for orders',
  `pricing_terms` text DEFAULT NULL COMMENT 'Pricing terms and conditions',
  `quality_comments` text DEFAULT NULL COMMENT 'Quality comments and ratings',
  `last_contact_date` date DEFAULT NULL COMMENT 'When you last spoke or emailed them (YYYY-MM-DD format)',
  `notes` text DEFAULT NULL COMMENT 'Any extra details about supplier',
  `is_active` tinyint(1) DEFAULT 1 COMMENT 'Whether supplier is currently active',
  `rating` int(11) DEFAULT NULL COMMENT 'Supplier rating (1-5 stars)',
  `created_by` int(11) DEFAULT NULL COMMENT 'User ID who created the record',
  `created_at` timestamp NULL DEFAULT current_timestamp() COMMENT 'Record creation timestamp',
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Last update timestamp'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Central supplier management with contact and product information';

-- --------------------------------------------------------

--
-- Table structure for table `supplier_documents`
--

CREATE TABLE `supplier_documents` (
  `id` int(11) NOT NULL,
  `supplier_id` int(11) NOT NULL,
  `document_name` varchar(255) NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `file_size` int(11) DEFAULT NULL,
  `uploaded_at` timestamp NULL DEFAULT current_timestamp(),
  `uploaded_by` int(11) DEFAULT NULL,
  `description` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Store supplier PDF documents (max 100MB each)';

-- --------------------------------------------------------

--
-- Table structure for table `supplier_history`
--

CREATE TABLE `supplier_history` (
  `id` int(11) NOT NULL,
  `supplier_id` int(11) NOT NULL COMMENT 'Reference to suppliers table',
  `action` varchar(50) DEFAULT NULL COMMENT 'Type of action: add/edit/delete',
  `field_changed` varchar(100) DEFAULT NULL COMMENT 'Which field was changed',
  `old_value` text DEFAULT NULL COMMENT 'Previous value',
  `new_value` text DEFAULT NULL COMMENT 'New value',
  `reason` text DEFAULT NULL COMMENT 'Reason for change',
  `created_by` int(11) DEFAULT NULL COMMENT 'User ID who made the change',
  `created_at` timestamp NULL DEFAULT current_timestamp() COMMENT 'When change was made'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Audit trail for supplier changes';

-- --------------------------------------------------------

--
-- Table structure for table `two_factor_auth`
--

CREATE TABLE `two_factor_auth` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL COMMENT 'Reference to user (one 2FA per user)',
  `method` enum('email','sms') NOT NULL COMMENT 'OTP delivery method: email or SMS',
  `phone_number` varchar(20) DEFAULT NULL COMMENT 'Phone number for SMS (US format: 1XXXXXXXXXX)',
  `is_enabled` tinyint(1) DEFAULT 0 COMMENT 'Whether 2FA is currently enabled for this user',
  `is_enforced` tinyint(1) DEFAULT 0 COMMENT 'Whether admin has enforced 2FA for this user',
  `created_at` timestamp NULL DEFAULT current_timestamp() COMMENT 'When 2FA was set up',
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Last update timestamp'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Two-factor authentication settings per user';

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(255) NOT NULL COMMENT 'Unique username for login',
  `password` varchar(255) NOT NULL COMMENT 'Hashed password using PASSWORD_DEFAULT',
  `email` varchar(255) DEFAULT NULL COMMENT 'User email address',
  `phone_number` varchar(20) DEFAULT NULL,
  `role` enum('admin','manager','staff') DEFAULT 'staff' COMMENT 'User role: admin (full access), manager (manage inventory), staff (view only)',
  `created_at` timestamp NULL DEFAULT current_timestamp() COMMENT 'Account creation timestamp',
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Last update timestamp',
  `last_login` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='User accounts and authentication';

-- --------------------------------------------------------

--
-- Table structure for table `woo_category_taxonomy_map`
--

CREATE TABLE `woo_category_taxonomy_map` (
  `woocommerce_category_id` bigint(20) UNSIGNED NOT NULL,
  `category_id` int(11) NOT NULL,
  `is_woo_managed` tinyint(1) NOT NULL DEFAULT 0,
  `last_woo_name` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `woo_product_taxonomy_map`
--

CREATE TABLE `woo_product_taxonomy_map` (
  `woocommerce_product_id` bigint(20) UNSIGNED NOT NULL,
  `subcategory_id` int(11) NOT NULL,
  `is_woo_managed` tinyint(1) NOT NULL DEFAULT 0,
  `last_woo_name` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `woo_specification_taxonomy_map`
--

CREATE TABLE `woo_specification_taxonomy_map` (
  `woocommerce_product_id` bigint(20) UNSIGNED NOT NULL,
  `source_key` varchar(191) NOT NULL,
  `category_custom_field_id` int(11) NOT NULL,
  `is_woo_managed` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `woo_webhook_deliveries`
--

CREATE TABLE `woo_webhook_deliveries` (
  `delivery_id` varchar(100) NOT NULL,
  `topic` varchar(100) DEFAULT NULL,
  `processed_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user_id` (`user_id`),
  ADD KEY `idx_action_type` (`action_type`),
  ADD KEY `idx_entity_type` (`entity_type`),
  ADD KEY `idx_entity_id` (`entity_id`),
  ADD KEY `idx_sku_code` (`sku_code`),
  ADD KEY `idx_created_at` (`created_at`),
  ADD KEY `idx_user_action_date` (`user_id`,`action_type`,`created_at`);

--
-- Indexes for table `api_tokens`
--
ALTER TABLE `api_tokens`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `token` (`token`),
  ADD KEY `idx_token_hash` (`token_hash`),
  ADD KEY `idx_user_id` (`user_id`),
  ADD KEY `idx_is_active` (`is_active`);

--
-- Indexes for table `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`),
  ADD KEY `idx_name` (`name`),
  ADD KEY `idx_display_order` (`display_order`),
  ADD KEY `idx_is_active` (`is_active`);

--
-- Indexes for table `category_custom_fields`
--
ALTER TABLE `category_custom_fields`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_scoped_specification` (`category_id`,`spec_scope_subcategory_id`,`field_name`),
  ADD KEY `idx_category_id` (`category_id`),
  ADD KEY `idx_field_order` (`field_order`),
  ADD KEY `idx_is_active` (`is_active`),
  ADD KEY `idx_specification_subcategory` (`subcategory_id`);

--
-- Indexes for table `customers`
--
ALTER TABLE `customers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_customer_name` (`customer_name`),
  ADD KEY `idx_phone` (`phone`),
  ADD KEY `idx_email` (`email`),
  ADD KEY `idx_is_active` (`is_active`),
  ADD KEY `fk_customers_created_by` (`created_by`);

--
-- Indexes for table `edit_locks`
--
ALTER TABLE `edit_locks`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `lock_token` (`lock_token`),
  ADD UNIQUE KEY `entity_lock` (`entity_type`,`entity_id`),
  ADD KEY `idx_user_id` (`user_id`),
  ADD KEY `idx_expires_at` (`expires_at`),
  ADD KEY `idx_expired_locks` (`expires_at`);

--
-- Indexes for table `freight_tracking_updates`
--
ALTER TABLE `freight_tracking_updates`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_freight_id` (`freight_id`),
  ADD KEY `idx_container_number` (`container_number`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_update_date` (`update_date`),
  ADD KEY `idx_origin_country` (`origin_country`),
  ADD KEY `idx_created_at` (`created_at`),
  ADD KEY `created_by` (`created_by`);

--
-- Indexes for table `otp_codes`
--
ALTER TABLE `otp_codes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user_id` (`user_id`),
  ADD KEY `idx_expires_at` (`expires_at`),
  ADD KEY `idx_verified_at` (`verified_at`);

--
-- Indexes for table `pricing_margin_history`
--
ALTER TABLE `pricing_margin_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_stock_id` (`stock_id`),
  ADD KEY `idx_action` (`action`),
  ADD KEY `idx_created_at` (`created_at`);

--
-- Indexes for table `product_custom_field_values`
--
ALTER TABLE `product_custom_field_values`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_product_field` (`product_id`,`category_custom_field_id`),
  ADD KEY `idx_product_id` (`product_id`),
  ADD KEY `idx_category_custom_field_id` (`category_custom_field_id`);

--
-- Indexes for table `product_sync_log`
--
ALTER TABLE `product_sync_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_sync_stock` (`stock_id`,`created_at`);

--
-- Indexes for table `product_sync_queue`
--
ALTER TABLE `product_sync_queue`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_stock_direction` (`stock_id`,`direction`),
  ADD KEY `idx_sync_ready` (`status`,`available_at`);

--
-- Indexes for table `projects`
--
ALTER TABLE `projects`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `project_name` (`project_name`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_project_name` (`project_name`),
  ADD KEY `idx_customer_id` (`customer_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_is_active` (`is_active`);

--
-- Indexes for table `sales`
--
ALTER TABLE `sales`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_customer_id` (`customer_id`),
  ADD KEY `idx_sale_type` (`sale_type`),
  ADD KEY `idx_sale_date` (`sale_date`),
  ADD KEY `fk_sales_stock_id` (`stock_id`),
  ADD KEY `fk_sales_created_by` (`created_by`),
  ADD KEY `idx_project_id` (`project_id`);

--
-- Indexes for table `shipping_freight`
--
ALTER TABLE `shipping_freight`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `container_number` (`container_number`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_container_number` (`container_number`),
  ADD KEY `idx_vendor` (`vendor`),
  ADD KEY `idx_ship_date` (`ship_date`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_created_at` (`created_at`),
  ADD KEY `idx_bol_document` (`bol_document_path`),
  ADD KEY `idx_invoice_document` (`invoice_document_path`),
  ADD KEY `idx_supplier_id` (`supplier_id`);

--
-- Indexes for table `shipping_freight_documents`
--
ALTER TABLE `shipping_freight_documents`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_freight_id` (`freight_id`),
  ADD KEY `idx_document_type` (`document_type`),
  ADD KEY `idx_created_at` (`created_at`),
  ADD KEY `shipping_freight_documents_ibfk_2` (`uploaded_by`);

--
-- Indexes for table `shipping_freight_history`
--
ALTER TABLE `shipping_freight_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_freight_id` (`freight_id`),
  ADD KEY `idx_created_at` (`created_at`);

--
-- Indexes for table `shipping_freight_products`
--
ALTER TABLE `shipping_freight_products`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_freight_id` (`freight_id`),
  ADD KEY `idx_created_at` (`created_at`),
  ADD KEY `idx_inserted_to_stock` (`inserted_to_stock`),
  ADD KEY `idx_freight_product_stone_name` (`stone_name`),
  ADD KEY `idx_freight_product_category` (`category_id`),
  ADD KEY `idx_freight_product_subcategory` (`subcategory_id`);

--
-- Indexes for table `shipping_freight_product_notes`
--
ALTER TABLE `shipping_freight_product_notes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_product_id` (`product_id`),
  ADD KEY `idx_freight_id` (`freight_id`),
  ADD KEY `idx_created_at` (`created_at`),
  ADD KEY `created_by` (`created_by`);

--
-- Indexes for table `shipping_freight_product_spec_values`
--
ALTER TABLE `shipping_freight_product_spec_values`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_freight_product_spec` (`freight_product_id`,`field_name`),
  ADD KEY `idx_freight_spec_definition` (`category_custom_field_id`);

--
-- Indexes for table `shipping_freight_suppliers`
--
ALTER TABLE `shipping_freight_suppliers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_freight_supplier` (`freight_id`,`supplier_id`),
  ADD KEY `idx_freight_id` (`freight_id`),
  ADD KEY `idx_supplier_id` (`supplier_id`);

--
-- Indexes for table `stock`
--
ALTER TABLE `stock`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_woocommerce_product_id` (`woocommerce_product_id`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_sku` (`sku`),
  ADD KEY `idx_category` (`category`),
  ADD KEY `idx_category_id` (`category_id`),
  ADD KEY `idx_subcategory_id` (`subcategory_id`),
  ADD KEY `idx_quantity` (`quantity`),
  ADD KEY `idx_product_name` (`product_name`),
  ADD KEY `idx_stone_name` (`stone_name`),
  ADD KEY `idx_origin` (`origin`),
  ADD KEY `fk_stock_margin_lock_user` (`margin_lock_applied_by`),
  ADD KEY `idx_margins_locked_for_item` (`margins_locked_for_item`),
  ADD KEY `idx_margins_locked_for_category` (`margins_locked_for_category`),
  ADD KEY `idx_margin_lock_type` (`margin_lock_type`),
  ADD KEY `idx_primary_color` (`primary_color`),
  ADD KEY `idx_secondary_color` (`secondary_color`),
  ADD KEY `idx_supplier_id` (`supplier_id`),
  ADD KEY `idx_sku_allocation` (`sku`,`allocation_method`);

--
-- Indexes for table `stock_history`
--
ALTER TABLE `stock_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_stock_id` (`stock_id`),
  ADD KEY `idx_created_at` (`created_at`),
  ADD KEY `idx_action` (`action`);

--
-- Indexes for table `subcategories`
--
ALTER TABLE `subcategories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_category_subcategory` (`category_id`,`name`),
  ADD KEY `idx_category_id` (`category_id`),
  ADD KEY `idx_name` (`name`),
  ADD KEY `idx_display_order` (`display_order`),
  ADD KEY `idx_is_active` (`is_active`);

--
-- Indexes for table `suppliers`
--
ALTER TABLE `suppliers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `supplier_name` (`supplier_name`),
  ADD UNIQUE KEY `unique_supplier_name` (`supplier_name`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_supplier_name` (`supplier_name`),
  ADD KEY `idx_country` (`country`),
  ADD KEY `idx_is_active` (`is_active`),
  ADD KEY `idx_last_contact_date` (`last_contact_date`),
  ADD KEY `idx_created_at` (`created_at`);

--
-- Indexes for table `supplier_documents`
--
ALTER TABLE `supplier_documents`
  ADD PRIMARY KEY (`id`),
  ADD KEY `uploaded_by` (`uploaded_by`),
  ADD KEY `supplier_id` (`supplier_id`),
  ADD KEY `uploaded_at` (`uploaded_at`),
  ADD KEY `idx_supplier_documents` (`supplier_id`,`uploaded_at`);

--
-- Indexes for table `supplier_history`
--
ALTER TABLE `supplier_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_supplier_id` (`supplier_id`),
  ADD KEY `idx_created_at` (`created_at`),
  ADD KEY `idx_action` (`action`);

--
-- Indexes for table `two_factor_auth`
--
ALTER TABLE `two_factor_auth`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `user_id` (`user_id`),
  ADD KEY `idx_user_id` (`user_id`),
  ADD KEY `idx_is_enabled` (`is_enabled`),
  ADD KEY `idx_is_enforced` (`is_enforced`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD KEY `idx_username` (`username`),
  ADD KEY `idx_role` (`role`),
  ADD KEY `idx_last_login` (`last_login`);

--
-- Indexes for table `woo_category_taxonomy_map`
--
ALTER TABLE `woo_category_taxonomy_map`
  ADD PRIMARY KEY (`woocommerce_category_id`),
  ADD KEY `idx_mapped_category` (`category_id`);

--
-- Indexes for table `woo_product_taxonomy_map`
--
ALTER TABLE `woo_product_taxonomy_map`
  ADD PRIMARY KEY (`woocommerce_product_id`),
  ADD KEY `idx_mapped_subcategory` (`subcategory_id`);

--
-- Indexes for table `woo_specification_taxonomy_map`
--
ALTER TABLE `woo_specification_taxonomy_map`
  ADD PRIMARY KEY (`woocommerce_product_id`,`source_key`),
  ADD KEY `idx_mapped_specification` (`category_custom_field_id`);

--
-- Indexes for table `woo_webhook_deliveries`
--
ALTER TABLE `woo_webhook_deliveries`
  ADD PRIMARY KEY (`delivery_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `activity_logs`
--
ALTER TABLE `activity_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `api_tokens`
--
ALTER TABLE `api_tokens`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `categories`
--
ALTER TABLE `categories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `category_custom_fields`
--
ALTER TABLE `category_custom_fields`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `customers`
--
ALTER TABLE `customers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `edit_locks`
--
ALTER TABLE `edit_locks`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `freight_tracking_updates`
--
ALTER TABLE `freight_tracking_updates`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `otp_codes`
--
ALTER TABLE `otp_codes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pricing_margin_history`
--
ALTER TABLE `pricing_margin_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `product_custom_field_values`
--
ALTER TABLE `product_custom_field_values`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `product_sync_log`
--
ALTER TABLE `product_sync_log`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `product_sync_queue`
--
ALTER TABLE `product_sync_queue`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `projects`
--
ALTER TABLE `projects`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `sales`
--
ALTER TABLE `sales`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `shipping_freight`
--
ALTER TABLE `shipping_freight`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `shipping_freight_documents`
--
ALTER TABLE `shipping_freight_documents`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `shipping_freight_history`
--
ALTER TABLE `shipping_freight_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `shipping_freight_products`
--
ALTER TABLE `shipping_freight_products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `shipping_freight_product_notes`
--
ALTER TABLE `shipping_freight_product_notes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `shipping_freight_product_spec_values`
--
ALTER TABLE `shipping_freight_product_spec_values`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `shipping_freight_suppliers`
--
ALTER TABLE `shipping_freight_suppliers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `stock`
--
ALTER TABLE `stock`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `stock_history`
--
ALTER TABLE `stock_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `subcategories`
--
ALTER TABLE `subcategories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `suppliers`
--
ALTER TABLE `suppliers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `supplier_documents`
--
ALTER TABLE `supplier_documents`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `supplier_history`
--
ALTER TABLE `supplier_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `two_factor_auth`
--
ALTER TABLE `two_factor_auth`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

-- --------------------------------------------------------

--
-- Structure for view `freight_tracking_latest`
--
DROP TABLE IF EXISTS `freight_tracking_latest`;

CREATE ALGORITHM=UNDEFINED DEFINER=`u248707046_dardini_design`@`127.0.0.1` SQL SECURITY DEFINER VIEW `freight_tracking_latest`  AS SELECT `sf`.`id` AS `freight_id`, `sf`.`container_number` AS `container_number`, `sf`.`vendor` AS `vendor`, `sf`.`ship_date` AS `ship_date`, `ftu`.`origin_port` AS `origin_port`, `ftu`.`origin_country` AS `origin_country`, `ftu`.`origin_date` AS `origin_date`, `ftu`.`origin_time` AS `origin_time`, `ftu`.`destination_port` AS `destination_port`, `ftu`.`destination_country` AS `destination_country`, `ftu`.`status` AS `status`, `ftu`.`update_date` AS `update_date`, `ftu`.`update_time` AS `update_time`, `ftu`.`city` AS `city`, `ftu`.`state` AS `state`, `ftu`.`location_country` AS `location_country`, `ftu`.`timezone` AS `timezone`, `ftu`.`eta_date` AS `eta_date`, `ftu`.`eta_time` AS `eta_time`, `ftu`.`on_time` AS `on_time`, `ftu`.`status_notes` AS `status_notes`, `ftu`.`carrier_status_notes` AS `carrier_status_notes`, `ftu`.`created_at` AS `created_at` FROM (`shipping_freight` `sf` left join (select `freight_tracking_updates`.`freight_id` AS `freight_id`,`freight_tracking_updates`.`origin_port` AS `origin_port`,`freight_tracking_updates`.`origin_country` AS `origin_country`,`freight_tracking_updates`.`origin_date` AS `origin_date`,`freight_tracking_updates`.`origin_time` AS `origin_time`,`freight_tracking_updates`.`destination_port` AS `destination_port`,`freight_tracking_updates`.`destination_country` AS `destination_country`,`freight_tracking_updates`.`status` AS `status`,`freight_tracking_updates`.`update_date` AS `update_date`,`freight_tracking_updates`.`update_time` AS `update_time`,`freight_tracking_updates`.`city` AS `city`,`freight_tracking_updates`.`state` AS `state`,`freight_tracking_updates`.`location_country` AS `location_country`,`freight_tracking_updates`.`timezone` AS `timezone`,`freight_tracking_updates`.`eta_date` AS `eta_date`,`freight_tracking_updates`.`eta_time` AS `eta_time`,`freight_tracking_updates`.`on_time` AS `on_time`,`freight_tracking_updates`.`status_notes` AS `status_notes`,`freight_tracking_updates`.`carrier_status_notes` AS `carrier_status_notes`,`freight_tracking_updates`.`created_at` AS `created_at`,row_number() over ( partition by `freight_tracking_updates`.`freight_id` order by `freight_tracking_updates`.`created_at` desc,`freight_tracking_updates`.`id` desc) AS `rn` from `freight_tracking_updates`) `ftu` on(`sf`.`id` = `ftu`.`freight_id` and `ftu`.`rn` = 1)) ORDER BY `ftu`.`created_at` DESC ;

-- --------------------------------------------------------

--
-- Structure for view `stock_availability`
--
DROP TABLE IF EXISTS `stock_availability`;

CREATE ALGORITHM=UNDEFINED DEFINER=`u248707046_dardini_design`@`127.0.0.1` SQL SECURITY DEFINER VIEW `stock_availability`  AS SELECT `s`.`id` AS `stock_id`, `s`.`sku` AS `sku`, `s`.`stone_name` AS `stone_name`, `s`.`quantity` AS `total_quantity`, coalesce(sum(`sa`.`quantity_sold`),0) AS `quantity_sold`, `s`.`quantity`- coalesce(sum(`sa`.`quantity_sold`),0) AS `quantity_available`, CASE WHEN `s`.`quantity` - coalesce(sum(`sa`.`quantity_sold`),0) = 0 THEN 1 ELSE 0 END AS `is_fully_sold` FROM (`stock` `s` left join `sales` `sa` on(`s`.`id` = `sa`.`stock_id`)) GROUP BY `s`.`id`, `s`.`sku`, `s`.`stone_name`, `s`.`quantity` ;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD CONSTRAINT `activity_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `api_tokens`
--
ALTER TABLE `api_tokens`
  ADD CONSTRAINT `api_tokens_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `category_custom_fields`
--
ALTER TABLE `category_custom_fields`
  ADD CONSTRAINT `category_custom_fields_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `customers`
--
ALTER TABLE `customers`
  ADD CONSTRAINT `fk_customers_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `edit_locks`
--
ALTER TABLE `edit_locks`
  ADD CONSTRAINT `edit_locks_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `freight_tracking_updates`
--
ALTER TABLE `freight_tracking_updates`
  ADD CONSTRAINT `freight_tracking_updates_ibfk_1` FOREIGN KEY (`freight_id`) REFERENCES `shipping_freight` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `freight_tracking_updates_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `otp_codes`
--
ALTER TABLE `otp_codes`
  ADD CONSTRAINT `otp_codes_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `pricing_margin_history`
--
ALTER TABLE `pricing_margin_history`
  ADD CONSTRAINT `pricing_margin_history_ibfk_1` FOREIGN KEY (`stock_id`) REFERENCES `stock` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `pricing_margin_history_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `product_custom_field_values`
--
ALTER TABLE `product_custom_field_values`
  ADD CONSTRAINT `product_custom_field_values_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `stock` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `product_custom_field_values_ibfk_2` FOREIGN KEY (`category_custom_field_id`) REFERENCES `category_custom_fields` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `projects`
--
ALTER TABLE `projects`
  ADD CONSTRAINT `projects_ibfk_1` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `projects_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `sales`
--
ALTER TABLE `sales`
  ADD CONSTRAINT `fk_sales_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_sales_customer_id` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_sales_stock_id` FOREIGN KEY (`stock_id`) REFERENCES `stock` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `sales_ibfk_1` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `shipping_freight`
--
ALTER TABLE `shipping_freight`
  ADD CONSTRAINT `shipping_freight_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `shipping_freight_ibfk_2` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `shipping_freight_documents`
--
ALTER TABLE `shipping_freight_documents`
  ADD CONSTRAINT `shipping_freight_documents_ibfk_1` FOREIGN KEY (`freight_id`) REFERENCES `shipping_freight` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `shipping_freight_documents_ibfk_2` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `shipping_freight_history`
--
ALTER TABLE `shipping_freight_history`
  ADD CONSTRAINT `shipping_freight_history_ibfk_1` FOREIGN KEY (`freight_id`) REFERENCES `shipping_freight` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `shipping_freight_history_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `shipping_freight_products`
--
ALTER TABLE `shipping_freight_products`
  ADD CONSTRAINT `shipping_freight_products_ibfk_1` FOREIGN KEY (`freight_id`) REFERENCES `shipping_freight` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `shipping_freight_product_notes`
--
ALTER TABLE `shipping_freight_product_notes`
  ADD CONSTRAINT `shipping_freight_product_notes_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `shipping_freight_products` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `shipping_freight_product_notes_ibfk_2` FOREIGN KEY (`freight_id`) REFERENCES `shipping_freight` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `shipping_freight_product_notes_ibfk_3` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `shipping_freight_product_spec_values`
--
ALTER TABLE `shipping_freight_product_spec_values`
  ADD CONSTRAINT `fk_freight_spec_definition` FOREIGN KEY (`category_custom_field_id`) REFERENCES `category_custom_fields` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_freight_spec_product` FOREIGN KEY (`freight_product_id`) REFERENCES `shipping_freight_products` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `shipping_freight_suppliers`
--
ALTER TABLE `shipping_freight_suppliers`
  ADD CONSTRAINT `shipping_freight_suppliers_ibfk_1` FOREIGN KEY (`freight_id`) REFERENCES `shipping_freight` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `shipping_freight_suppliers_ibfk_2` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`);

--
-- Constraints for table `stock`
--
ALTER TABLE `stock`
  ADD CONSTRAINT `fk_stock_margin_lock_user` FOREIGN KEY (`margin_lock_applied_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `stock_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `stock_ibfk_2` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `stock_ibfk_3` FOREIGN KEY (`subcategory_id`) REFERENCES `subcategories` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `stock_ibfk_4` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `stock_history`
--
ALTER TABLE `stock_history`
  ADD CONSTRAINT `stock_history_ibfk_1` FOREIGN KEY (`stock_id`) REFERENCES `stock` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `stock_history_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `subcategories`
--
ALTER TABLE `subcategories`
  ADD CONSTRAINT `subcategories_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `suppliers`
--
ALTER TABLE `suppliers`
  ADD CONSTRAINT `suppliers_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `supplier_documents`
--
ALTER TABLE `supplier_documents`
  ADD CONSTRAINT `supplier_documents_ibfk_1` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `supplier_documents_ibfk_2` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `supplier_history`
--
ALTER TABLE `supplier_history`
  ADD CONSTRAINT `supplier_history_ibfk_1` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `supplier_history_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `two_factor_auth`
--
ALTER TABLE `two_factor_auth`
  ADD CONSTRAINT `two_factor_auth_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `woo_category_taxonomy_map`
--
ALTER TABLE `woo_category_taxonomy_map`
  ADD CONSTRAINT `fk_woo_category_taxonomy_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `woo_product_taxonomy_map`
--
ALTER TABLE `woo_product_taxonomy_map`
  ADD CONSTRAINT `fk_woo_product_taxonomy_subcategory` FOREIGN KEY (`subcategory_id`) REFERENCES `subcategories` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `woo_specification_taxonomy_map`
--
ALTER TABLE `woo_specification_taxonomy_map`
  ADD CONSTRAINT `fk_woo_specification_taxonomy_field` FOREIGN KEY (`category_custom_field_id`) REFERENCES `category_custom_fields` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
