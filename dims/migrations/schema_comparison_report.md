# Database Schema Comparison Report
**Date:** 2026-07-29  
**Local Database:** stock_manage  
**Production Database:** u248707046_staging_dims  

---

## Executive Summary

The comparison identified **7 structural differences** between the local and production databases that require migration:

- **2 missing tables** in production
- **1 missing VIEW** in production  
- **4 missing columns** across 2 tables
- **1 table that needs conversion to VIEW**

All existing common tables (23 tables) have identical column structures except for the differences noted below.

---

## Detailed Differences

### 1. MISSING TABLES IN PRODUCTION

#### 1.1 Table: `edit_locks`
**Purpose:** Tracks concurrent edit locks on entities  
**Impact:** CRITICAL - Required for edit locking functionality  
**Columns:**
- `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY
- `entity_type` varchar(50) NOT NULL - Type of entity (freight, stock, customer)
- `entity_id` int(11) NOT NULL - ID of locked entity
- `user_id` int(11) NOT NULL - User holding the lock
- `locked_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
- `expires_at` timestamp NOT NULL - Lock expiration (30 min)
- `lock_token` varchar(64) NOT NULL UNIQUE

**Indexes:**
- PRIMARY KEY (`id`)
- UNIQUE KEY `lock_token`
- UNIQUE KEY `entity_lock` (`entity_type`, `entity_id`)
- KEY `idx_user_id`
- KEY `idx_expires_at`

**Foreign Keys:**
- `user_id` → `users(id)` ON DELETE CASCADE

---

#### 1.2 Table: `shipping_freight_product_notes`
**Purpose:** Production notes for freight products with full history  
**Impact:** HIGH - Required for product notes functionality  
**Columns:**
- `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY
- `product_id` int(11) NOT NULL - Reference to shipping_freight_products.id
- `freight_id` int(11) NOT NULL - Reference to shipping_freight.id
- `note` text NOT NULL - Note content
- `created_by` int(11) DEFAULT NULL - User who created note
- `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP

**Indexes:**
- PRIMARY KEY (`id`)
- KEY `idx_product_id`
- KEY `idx_freight_id`
- KEY `idx_created_at`
- KEY `created_by`

**Foreign Keys:**
- `product_id` → `shipping_freight_products(id)` ON DELETE CASCADE
- `freight_id` → `shipping_freight(id)` ON DELETE CASCADE
- `created_by` → `users(id)` ON DELETE SET NULL

---

### 2. MISSING COLUMNS IN EXISTING TABLES

#### 2.1 Table: `sales`
**Missing Columns:**

1. **`quantity_sold`**
   - Type: int(11) NOT NULL DEFAULT 1
   - Comment: 'Number of units sold in this transaction'
   - Position: AFTER `sale_amount`
   - Impact: CRITICAL - Tracks quantity per sale transaction

2. **`reference_number`**
   - Type: varchar(100) DEFAULT NULL
   - Position: AFTER `sale_date`
   - Impact: MEDIUM - External reference tracking

---

#### 2.2 Table: `shipping_freight_products`
**Missing Columns:**

1. **`inserted_to_stock`**
   - Type: tinyint(1) DEFAULT 0
   - Comment: 'Whether product has been inserted to inventory'
   - Position: AFTER `created_at`
   - Impact: HIGH - Tracks inventory insertion status
   - **Index:** `idx_inserted_to_stock`

2. **`stock_id`**
   - Type: int(11) DEFAULT NULL
   - Comment: 'Reference to stock.id if inserted'
   - Position: AFTER `inserted_to_stock`
   - Impact: HIGH - Links freight products to stock

---

### 3. TABLE TO VIEW CONVERSION

#### 3.1 `freight_tracking_latest`
**Current State in Production:** TABLE (incorrect)  
**Required State:** VIEW (correct)  

**Issue:** Production has this as a static table, but it should be a dynamic VIEW that shows the latest tracking update for each freight shipment.

**WARNING:** Converting from TABLE to VIEW will **delete any data** currently in the table. This appears to be intentional as the VIEW should always show real-time data from `freight_tracking_updates`.

**VIEW Definition:** Shows the most recent tracking update per freight shipment using ROW_NUMBER() window function.

---

### 4. MISSING VIEWS

#### 4.1 VIEW: `stock_availability`
**Purpose:** Calculates available stock quantities  
**Impact:** HIGH - Required for stock availability calculations  

**Columns:**
- `stock_id` - Stock item ID
- `sku` - Stock SKU
- `stone_name` - Product name
- `total_quantity` - Total quantity in stock
- `quantity_sold` - Total sold from this stock
- `quantity_available` - Remaining available (total - sold)
- `is_fully_sold` - Boolean flag (1 if fully sold)

**Source:** Aggregates from `stock` LEFT JOIN `sales`

---

## Migration Impact Analysis

### Risk Assessment

| Change Type | Risk Level | Reason |
|------------|-----------|---------|
| Add `edit_locks` table | LOW | New table, no existing data affected |
| Add `shipping_freight_product_notes` table | LOW | New table, no existing data affected |
| Add columns to `sales` | MEDIUM | Existing rows will have DEFAULT values |
| Add columns to `shipping_freight_products` | MEDIUM | Existing rows will have DEFAULT values |
| Convert `freight_tracking_latest` to VIEW | HIGH | **DELETES existing table data** |
| Add `stock_availability` VIEW | LOW | New view, no data affected |

### Data Migration Notes

1. **sales.quantity_sold**: Existing records will default to `1` (reasonable default for legacy data)
2. **sales.reference_number**: Existing records will be NULL (acceptable)
3. **shipping_freight_products.inserted_to_stock**: Defaults to `0` (not inserted)
4. **shipping_freight_products.stock_id**: Defaults to NULL
5. **freight_tracking_latest**: Any data in the production table will be LOST when converted to VIEW

---

## Recommended Migration Steps

1. **BACKUP production database** before executing migration
2. **Verify freight_tracking_latest** table is empty or can be safely dropped
3. Execute migration script sections in order:
   - Section 1: Add missing tables
   - Section 2: Add missing columns  
   - Section 3: Convert freight_tracking_latest (DESTRUCTIVE)
   - Section 4: Add missing views
4. **Test application** thoroughly after migration
5. **Verify data integrity** in all affected tables

---

## Files Generated

1. **`production_migration_script.sql`** - Complete SQL migration script
2. **`schema_comparison_report.md`** - This detailed report (current file)

---

## Tables Verified as IDENTICAL

The following 23 tables have been verified to have identical column structures in both databases:

✓ activity_logs  
✓ api_tokens  
✓ categories  
✓ category_custom_fields  
✓ customers  
✓ freight_tracking_updates  
✓ otp_codes  
✓ pricing_margin_history  
✓ product_custom_field_values  
✓ shipping_freight  
✓ shipping_freight_documents  
✓ shipping_freight_history  
✓ shipping_freight_suppliers  
✓ stock  
✓ stock_history  
✓ subcategories  
✓ supplier_documents  
✓ supplier_history  
✓ suppliers  
✓ two_factor_auth  
✓ users

(Note: `sales` and `shipping_freight_products` are listed above with column differences noted in Section 2)

---

## Conclusion

The production database is missing several critical features present in the local development database. The migration script provided will bring production into sync with local, enabling:

1. ✅ Edit locking functionality
2. ✅ Freight product notes tracking
3. ✅ Proper quantity tracking in sales
4. ✅ Stock insertion tracking for freight products  
5. ✅ Real-time freight tracking views
6. ✅ Stock availability calculations

**Action Required:** Review and execute the migration script on the production database.
