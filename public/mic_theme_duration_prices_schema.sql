-- Duration price packages per mic theme (admin sets days + price separately)

CREATE TABLE IF NOT EXISTS `mic_theme_duration_prices` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `theme_id` INT UNSIGNED NOT NULL,
  `days` INT UNSIGNED NOT NULL COMMENT '1=1 day access, 2=2 days, etc.',
  `price_coins` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_theme_days` (`theme_id`, `days`),
  KEY `idx_duration_theme` (`theme_id`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
