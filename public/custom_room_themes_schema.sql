-- Custom Room Theme System Database Schema
-- This file creates all necessary tables for the custom room theme system

-- Table: custom_room_themes
-- Stores user-uploaded custom themes (pending approval) and admin-created official themes
CREATE TABLE IF NOT EXISTS `custom_room_themes` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `user_id` INT(11) DEFAULT NULL COMMENT 'NULL for admin themes, user_id for user-uploaded themes',
  `name` VARCHAR(255) NOT NULL,
  `description` TEXT,
  `theme_image` VARCHAR(500) NOT NULL COMMENT 'Path to background image/GIF',
  `theme_type` ENUM('user_upload', 'admin_official') NOT NULL DEFAULT 'user_upload',
  `status` ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `price_coins` DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Price in gold coins (0 for free)',
  `validity_days` INT(11) NOT NULL DEFAULT 7 COMMENT 'Theme validity duration in days',
  `admin_id` INT(11) DEFAULT NULL COMMENT 'Admin who approved/rejected or created',
  `rejection_reason` TEXT COMMENT 'Reason for rejection if rejected',
  `admin_message` TEXT COMMENT 'Custom message from admin on approval/rejection',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `approved_at` DATETIME DEFAULT NULL,
  `rejected_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_status` (`status`),
  KEY `idx_theme_type` (`theme_type`),
  KEY `idx_is_active` (`is_active`),
  KEY `idx_admin_id` (`admin_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add foreign key constraints separately if tables exist
-- Note: Foreign keys are optional and can be added later if needed
-- Uncomment the following lines if you want to enforce referential integrity:

-- ALTER TABLE `custom_room_themes` 
--   ADD CONSTRAINT `fk_custom_themes_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

-- ALTER TABLE `custom_room_themes` 
--   ADD CONSTRAINT `fk_custom_themes_admin` FOREIGN KEY (`admin_id`) REFERENCES `admins` (`id`) ON DELETE SET NULL;

-- Table: room_theme_purchases
-- Tracks theme purchases by users
CREATE TABLE IF NOT EXISTS `room_theme_purchases` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `user_id` INT(11) NOT NULL,
  `theme_id` INT(11) NOT NULL,
  `room_id` INT(11) NOT NULL,
  `purchase_type` ENUM('user_upload', 'admin_official') NOT NULL,
  `coins_paid` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `validity_days` INT(11) NOT NULL DEFAULT 7,
  `purchased_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` DATETIME NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `transaction_id` INT(11) DEFAULT NULL COMMENT 'Reference to coin_transactions.id',
  PRIMARY KEY (`id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_theme_id` (`theme_id`),
  KEY `idx_room_id` (`room_id`),
  KEY `idx_expires_at` (`expires_at`),
  KEY `idx_is_active` (`is_active`),
  KEY `idx_purchased_at` (`purchased_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add foreign key constraints separately if tables exist
-- Uncomment the following lines if you want to enforce referential integrity:

-- ALTER TABLE `room_theme_purchases` 
--   ADD CONSTRAINT `fk_theme_purchases_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

-- ALTER TABLE `room_theme_purchases` 
--   ADD CONSTRAINT `fk_theme_purchases_theme` FOREIGN KEY (`theme_id`) REFERENCES `custom_room_themes` (`id`) ON DELETE CASCADE;

-- ALTER TABLE `room_theme_purchases` 
--   ADD CONSTRAINT `fk_theme_purchases_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE CASCADE;

-- ALTER TABLE `room_theme_purchases` 
--   ADD CONSTRAINT `fk_theme_purchases_transaction` FOREIGN KEY (`transaction_id`) REFERENCES `coin_transactions` (`id`) ON DELETE SET NULL;

-- Table: room_active_themes
-- Tracks currently active themes for each room (one active theme per room)
CREATE TABLE IF NOT EXISTS `room_active_themes` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `room_id` INT(11) NOT NULL,
  `purchase_id` INT(11) NOT NULL,
  `theme_id` INT(11) NOT NULL,
  `applied_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` DATETIME NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `idx_room_id` (`room_id`),
  KEY `idx_room_active` (`room_id`, `is_active`),
  KEY `idx_theme_id` (`theme_id`),
  KEY `idx_purchase_id` (`purchase_id`),
  KEY `idx_expires_at` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add foreign key constraints separately if tables exist
-- Uncomment the following lines if you want to enforce referential integrity:

-- ALTER TABLE `room_active_themes` 
--   ADD CONSTRAINT `fk_active_themes_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE CASCADE;

-- ALTER TABLE `room_active_themes` 
--   ADD CONSTRAINT `fk_active_themes_purchase` FOREIGN KEY (`purchase_id`) REFERENCES `room_theme_purchases` (`id`) ON DELETE CASCADE;

-- ALTER TABLE `room_active_themes` 
--   ADD CONSTRAINT `fk_active_themes_theme` FOREIGN KEY (`theme_id`) REFERENCES `custom_room_themes` (`id`) ON DELETE CASCADE;

-- Note: MySQL doesn't support filtered unique indexes
-- The unique constraint on (room_id, is_active) will be enforced at application level
-- When setting a new active theme, deactivate previous ones first

-- Table: theme_purchase_history
-- Complete history of all theme purchases (for reporting)
CREATE TABLE IF NOT EXISTS `theme_purchase_history` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `user_id` INT(11) NOT NULL,
  `theme_id` INT(11) NOT NULL,
  `room_id` INT(11) NOT NULL,
  `purchase_type` ENUM('user_upload', 'admin_official') NOT NULL,
  `coins_paid` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `validity_days` INT(11) NOT NULL,
  `purchased_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expired_at` DATETIME DEFAULT NULL,
  `transaction_id` INT(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_theme_id` (`theme_id`),
  KEY `idx_room_id` (`room_id`),
  KEY `idx_purchased_at` (`purchased_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add foreign key constraints separately if tables exist
-- Uncomment the following lines if you want to enforce referential integrity:

-- ALTER TABLE `theme_purchase_history` 
--   ADD CONSTRAINT `fk_history_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

-- ALTER TABLE `theme_purchase_history` 
--   ADD CONSTRAINT `fk_history_theme` FOREIGN KEY (`theme_id`) REFERENCES `custom_room_themes` (`id`) ON DELETE CASCADE;

-- ALTER TABLE `theme_purchase_history` 
--   ADD CONSTRAINT `fk_history_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE CASCADE;
