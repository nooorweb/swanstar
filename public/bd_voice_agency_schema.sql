-- BD Voice Chat – Agency System
-- Agencies opened only by BD Admin. Auto Agency ID, monthly targets, 1-year history.

-- Main agency table (BD Admin creates)
CREATE TABLE IF NOT EXISTS `bd_voice_agencies` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `agency_id` VARCHAR(32) NOT NULL COMMENT 'Auto e.g. BD2026001',
  `agency_name` VARCHAR(255) NOT NULL,
  `logo_url` VARCHAR(500) DEFAULT NULL,
  `owner_id` INT(11) NOT NULL COMMENT 'Host/Owner user id',
  `status` ENUM('active','suspended') NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_agency_id` (`agency_id`),
  KEY `idx_owner_id` (`owner_id`),
  KEY `idx_status` (`status`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Members in each agency (for total count)
CREATE TABLE IF NOT EXISTS `bd_voice_agency_members` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `agency_id` INT(11) NOT NULL COMMENT 'bd_voice_agencies.id',
  `user_id` INT(11) NOT NULL,
  `joined_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_agency_user` (`agency_id`,`user_id`),
  KEY `idx_agency_id` (`agency_id`),
  KEY `idx_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Monthly data: target, achieved, revenue (current month + 1 year history)
CREATE TABLE IF NOT EXISTS `bd_voice_agency_monthly` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `agency_id` INT(11) NOT NULL COMMENT 'bd_voice_agencies.id',
  `year_month` CHAR(7) NOT NULL COMMENT 'YYYY-MM' /* reserved word, use backticks in queries */,
  `monthly_target` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `achieved_target` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `revenue` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_agency_month` (`agency_id`,`year_month`),
  KEY `idx_year_month` (`year_month`),
  KEY `idx_agency_id` (`agency_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
