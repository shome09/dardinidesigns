-- Add missing columns to sales table
-- Run this with: mysql -u root -p stock_manage < /opt/homebrew/var/www/dims/migrations/fix_sales_schema.sql

ALTER TABLE sales
  ADD COLUMN quantity_sold INT NOT NULL DEFAULT 1 COMMENT 'Number of units sold in this transaction' AFTER sale_amount;
