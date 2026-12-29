-- Agency PK / Agency Activity Event Schema (Idempotent)
-- Database: swanstar_api (MySQL 8.x, utf8mb4)

CREATE TABLE IF NOT EXISTS `agency_pk_events` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `event_key` VARCHAR(64) NOT NULL,
  `title` VARCHAR(120) NOT NULL DEFAULT 'Agency Activity',
  `ranking_metric` ENUM('agency_earnings', 'coin_sales') NOT NULL DEFAULT 'agency_earnings',
  `start_at_utc` DATETIME NOT NULL,
  `end_at_utc` DATETIME NULL DEFAULT NULL,
  `timezone` VARCHAR(64) NOT NULL DEFAULT 'Asia/Karachi',
  `target_usd` DECIMAL(20,2) NOT NULL DEFAULT 25000.00,
  `coins_per_usd` DECIMAL(20,2) NOT NULL DEFAULT 1000000.00,
  `target_coins` DECIMAL(24,2) NOT NULL DEFAULT 25000000000.00,
  `reward_coins` DECIMAL(20,2) NOT NULL DEFAULT 60000000.00,
  `reward_item_name` VARCHAR(120) NOT NULL DEFAULT 'iPhone 17',
  `reward_mode` ENUM('top_qualifying_only', 'all_qualifying') NOT NULL DEFAULT 'top_qualifying_only',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `is_finalized` TINYINT(1) NOT NULL DEFAULT 0,
  `finalized_at_utc` DATETIME NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_agency_pk_event_key` (`event_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `agency_pk_rankings_snapshot` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_id` INT NOT NULL,
  `country_code` VARCHAR(16) NOT NULL,
  `agency_id` INT NOT NULL,
  `rank_position` INT NOT NULL,
  `owner_user_id` INT NOT NULL,
  `agency_name` VARCHAR(255) NOT NULL,
  `agency_logo_url` TEXT NULL,
  `eligible_coins` DECIMAL(24,2) NOT NULL DEFAULT 0.00,
  `eligible_usd` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
  `tx_count` INT NOT NULL DEFAULT 0,
  `last_valid_tx_at` DATETIME NULL DEFAULT NULL,
  `qualified` TINYINT(1) NOT NULL DEFAULT 0,
  `reward_eligible` TINYINT(1) NOT NULL DEFAULT 0,
  `frozen_at_utc` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_event_country_agency` (`event_id`, `country_code`, `agency_id`),
  KEY `idx_event_country_rank` (`event_id`, `country_code`, `rank_position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `agency_pk_reward_claims` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_id` INT NOT NULL,
  `country_code` VARCHAR(16) NOT NULL,
  `agency_id` INT NOT NULL,
  `owner_user_id` INT NOT NULL,
  `rank_position` INT NOT NULL,
  `eligible_coins` DECIMAL(24,2) NOT NULL DEFAULT 0.00,
  `eligible_usd` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('eligible', 'approved', 'fulfilled', 'rejected') NOT NULL DEFAULT 'eligible',
  `coins_awarded` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
  `coin_transaction_id` BIGINT NULL DEFAULT NULL,
  `physical_reward_status` ENUM('pending', 'dispatched', 'delivered', 'rejected') NOT NULL DEFAULT 'pending',
  `approved_by_admin_id` INT NULL DEFAULT NULL,
  `approved_at` DATETIME NULL DEFAULT NULL,
  `fulfilled_by_admin_id` INT NULL DEFAULT NULL,
  `fulfilled_at` DATETIME NULL DEFAULT NULL,
  `notes` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_event_agency_claim` (`event_id`, `agency_id`),
  KEY `idx_claim_event_status` (`event_id`, `status`),
  KEY `idx_claim_country` (`event_id`, `country_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Default event: Nov 26, 2026 00:00:00 -> Dec 1, 2026 00:00:00 Asia/Karachi (UTC+5)
INSERT IGNORE INTO `agency_pk_events` (
  `event_key`, `title`, `ranking_metric`, `start_at_utc`, `end_at_utc`, `timezone`,
  `target_usd`, `coins_per_usd`, `target_coins`, `reward_coins`, `reward_item_name`, `reward_mode`,
  `is_active`, `is_finalized`
) VALUES (
  'agency_pk_2026_12', 'Agency Activity', 'agency_earnings',
  '2026-11-30 19:00:00', '2026-12-31 19:00:00', 'Asia/Karachi',
  25000.00, 1000000.00, 25000000000.00, 60000000.00, 'iPhone 17', 'top_qualifying_only',
  1, 0
);
