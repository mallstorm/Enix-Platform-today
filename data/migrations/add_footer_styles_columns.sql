-- Migration: Add footer section styling columns
-- Created: 2026-05-26
-- Purpose: Add customizable style parameters to footer_sections table
-- Description: This migration adds support for font size, padding, line height, and color customization
-- in footer sections.

-- Add new style columns to footer_sections table if they don't exist
-- Note: Using IF NOT EXISTS would require checking for MariaDB/MySQL 5.7+ compatibility
-- So we use a conditional approach in the PHP migration runner

-- Font size for section text (e.g., 14px, 16px)
-- ALTER TABLE {footer_sections} ADD COLUMN font_size VARCHAR(10) DEFAULT '14px' AFTER is_active;

-- Vertical padding (top/bottom spacing inside section)
-- ALTER TABLE {footer_sections} ADD COLUMN padding_vertical VARCHAR(10) DEFAULT '8px' AFTER font_size;

-- Horizontal padding (left/right spacing inside section)
-- ALTER TABLE {footer_sections} ADD COLUMN padding_horizontal VARCHAR(10) DEFAULT '0px' AFTER padding_vertical;

-- Line height for better readability (1.0 to 2.5)
-- ALTER TABLE {footer_sections} ADD COLUMN line_height VARCHAR(5) DEFAULT '1.6' AFTER padding_horizontal;

-- Text color (hex format, e.g., #333333)
-- ALTER TABLE {footer_sections} ADD COLUMN text_color VARCHAR(20) DEFAULT '#333333' AFTER line_height;

-- Link color (hex format, e.g., #0066cc)
-- ALTER TABLE {footer_sections} ADD COLUMN link_color VARCHAR(20) DEFAULT '#0066cc' AFTER text_color;

-- Note: Column addition is handled in FooterController::createTableViaPDO()
-- which checks for column existence before attempting to add them.
-- This ensures backward compatibility with existing installations.
