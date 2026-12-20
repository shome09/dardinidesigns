-- Add container fields to shipping_freight table
-- Migration: Add container_type, container_code, seal_code columns

ALTER TABLE shipping_freight
ADD COLUMN container_type VARCHAR(50) DEFAULT NULL AFTER container_number,
ADD COLUMN container_code VARCHAR(50) DEFAULT NULL AFTER container_type,
ADD COLUMN seal_code VARCHAR(50) DEFAULT NULL AFTER container_code;
