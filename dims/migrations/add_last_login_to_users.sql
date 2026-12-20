-- Add last_login column to users table
-- Migration: Track user last login timestamp

ALTER TABLE users
ADD COLUMN last_login TIMESTAMP NULL DEFAULT NULL AFTER updated_at;

-- Add index for performance when querying by last_login
CREATE INDEX idx_last_login ON users(last_login);
