-- Mic Theme Shop — admin adds themes; users buy day-based access

CREATE TABLE IF NOT EXISTS `mic_themes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `price_per_day` DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Gold coins per day',
  `theme_file` VARCHAR(500) NOT NULL COMMENT 'Relative path image/svga/mp4',
  `preview_file` VARCHAR(500) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by_admin` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_mic_themes_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mic_theme_purchases` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `theme_id` INT UNSIGNED NOT NULL,
  `days_purchased` INT UNSIGNED NOT NULL DEFAULT 1,
  `coins_paid` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `purchased_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` DATETIME NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `idx_mic_purchase_user` (`user_id`, `is_active`, `expires_at`),
  KEY `idx_mic_purchase_theme` (`theme_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mic_theme_user_active` (
  `user_id` INT UNSIGNED NOT NULL PRIMARY KEY,
  `purchase_id` BIGINT UNSIGNED NOT NULL,
  `theme_id` INT UNSIGNED NOT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
