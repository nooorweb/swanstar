-- ============================================================================
-- Big Star - Full empty database schema for `swanstar_api`
-- Reverse-engineered from PHP codebase + existing .sql helpers
-- NO foreign keys (app creates without them; safer for bootstrap)
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `swanstar_api`
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `swanstar_api`;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================================
-- CORE: users / admins
-- ============================================================================

CREATE TABLE IF NOT EXISTS `users` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `old_user_id` INT DEFAULT NULL,
  `google_id` VARCHAR(255) DEFAULT NULL,
  `username` VARCHAR(100) DEFAULT NULL,
  `password` VARCHAR(255) DEFAULT NULL,
  `admin_visible_password` VARCHAR(255) DEFAULT NULL,
  `name` VARCHAR(255) DEFAULT NULL,
  `email` VARCHAR(255) DEFAULT NULL,
  `phone` VARCHAR(50) DEFAULT NULL,
  `country` VARCHAR(100) DEFAULT NULL,
  `gender` VARCHAR(20) DEFAULT NULL,
  `dob` DATE DEFAULT NULL,
  `profile_url` TEXT DEFAULT NULL,
  `album_photos` JSON DEFAULT NULL,
  `host` TINYINT(1) NOT NULL DEFAULT 0,
  `merchant` TINYINT(1) NOT NULL DEFAULT 0,
  `is_verified` TINYINT(1) NOT NULL DEFAULT 0,
  `is_customer_support_agent` TINYINT(1) NOT NULL DEFAULT 0,
  `last_support_heartbeat_at` DATETIME DEFAULT NULL,
  `verified_at` DATETIME DEFAULT NULL,
  `verified_by` INT UNSIGNED DEFAULT NULL,
  `seller_type` VARCHAR(20) NOT NULL DEFAULT 'normal',
  `seller_whatsapp` VARCHAR(64) DEFAULT NULL,
  `seller_status` VARCHAR(20) NOT NULL DEFAULT 'active',
  `seller_parent_id` INT DEFAULT NULL,
  `merchant_coins` INT NOT NULL DEFAULT 0,
  `wealth_level` INT NOT NULL DEFAULT 1,
  `unique_user_id` VARCHAR(32) DEFAULT NULL,
  `my_referral_code` VARCHAR(32) DEFAULT NULL,
  `user_referral_code` VARCHAR(32) DEFAULT NULL,
  `api_token` VARCHAR(255) DEFAULT NULL,
  `fcm_token` VARCHAR(500) DEFAULT NULL,
  `auth_method` VARCHAR(50) DEFAULT NULL,
  `vip_level` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `svip_level` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `is_family` TINYINT(1) NOT NULL DEFAULT 0,
  `is_cp` TINYINT(1) NOT NULL DEFAULT 0,
  `cp_maker` INT DEFAULT NULL,
  `cp_since` DATETIME DEFAULT NULL,
  `is_global_id` TINYINT(1) NOT NULL DEFAULT 0,
  `is_banned` TINYINT(1) NOT NULL DEFAULT 0,
  `ban_reason` TEXT DEFAULT NULL,
  `banned_by` INT DEFAULT NULL,
  `banned_at` DATETIME DEFAULT NULL,
  `ban_expires_at` DATETIME DEFAULT NULL,
  `last_unban_at` DATETIME DEFAULT NULL,
  `unbanned_by` INT DEFAULT NULL,
  `total_bans` INT NOT NULL DEFAULT 0,
  `room_kick_ban_protected` TINYINT(1) NOT NULL DEFAULT 0,
  `room_kick_ban_protected_by` INT DEFAULT NULL,
  `room_kick_ban_protected_at` DATETIME DEFAULT NULL,
  `gold_coins` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `diamond_coins` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `available_coins` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `gold` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `last_activity` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_users_email` (`email`),
  UNIQUE KEY `uk_users_google_id` (`google_id`),
  UNIQUE KEY `uk_users_unique_user_id` (`unique_user_id`),
  UNIQUE KEY `uk_users_my_referral_code` (`my_referral_code`),
  KEY `idx_users_username` (`username`),
  KEY `idx_users_api_token` (`api_token`),
  KEY `idx_users_merchant` (`merchant`),
  KEY `idx_users_country` (`country`),
  KEY `idx_users_is_banned` (`is_banned`),
  KEY `idx_users_support_availability` (`is_customer_support_agent`,`last_support_heartbeat_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `customer_service_queries` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `channel_type` VARCHAR(32) NOT NULL DEFAULT 'customer_service',
  `user_id` INT NOT NULL,
  `status` ENUM('waiting','in_progress','closed') NOT NULL DEFAULT 'waiting',
  `assigned_agent_id` INT DEFAULT NULL,
  `reminder_due_at` DATETIME DEFAULT NULL,
  `reminder_sent_at` DATETIME DEFAULT NULL,
  `first_agent_reply_at` DATETIME DEFAULT NULL,
  `closed_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cs_queries_user_status` (`user_id`,`status`),
  KEY `idx_cs_queries_status_updated` (`status`,`updated_at`),
  KEY `idx_cs_queries_agent_status` (`assigned_agent_id`,`status`),
  KEY `idx_cs_queries_reminder` (`status`,`reminder_sent_at`,`reminder_due_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `customer_service_messages` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `channel_type` VARCHAR(32) NOT NULL DEFAULT 'customer_service',
  `query_id` BIGINT UNSIGNED NOT NULL,
  `sender_id` INT NOT NULL,
  `sender_role` ENUM('user','agent','system') NOT NULL,
  `message_type` ENUM('text','image','voice') NOT NULL DEFAULT 'text',
  `body` TEXT DEFAULT NULL,
  `attachment_url` VARCHAR(1024) NOT NULL DEFAULT '',
  `duration` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cs_messages_query_id` (`query_id`,`id`),
  KEY `idx_cs_messages_sender` (`sender_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `customer_service_query_reads` (
  `query_id` BIGINT UNSIGNED NOT NULL,
  `user_id` INT NOT NULL,
  `last_read_message_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `read_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`query_id`,`user_id`),
  KEY `idx_cs_reads_user` (`user_id`,`query_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `unique_id_change_history` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `old_unique_id` VARCHAR(50) DEFAULT NULL,
  `new_unique_id` VARCHAR(50) NOT NULL,
  `changed_by_admin_id` INT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `deleted_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_uidch_user` (`user_id`),
  KEY `idx_uidch_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `admins` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(100) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `country` VARCHAR(100) DEFAULT 'Global',
  `role` VARCHAR(50) NOT NULL DEFAULT 'admin',
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_admins_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `remember_tokens` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `admin_id` INT NOT NULL,
  `selector` VARCHAR(32) NOT NULL,
  `token_hash` VARCHAR(128) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_remember_selector` (`selector`),
  KEY `idx_remember_admin` (`admin_id`),
  KEY `idx_remember_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `admin_permissions` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `admin_id` INT NOT NULL,
  `permission_key` VARCHAR(100) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_admin_permission` (`admin_id`, `permission_key`),
  KEY `idx_admin_permissions_admin` (`admin_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `admin_logs` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `admin_id` INT DEFAULT NULL,
  `action` VARCHAR(100) NOT NULL,
  `target_user_id` INT DEFAULT NULL,
  `old_value` TEXT DEFAULT NULL,
  `new_value` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_admin_logs_admin` (`admin_id`),
  KEY `idx_admin_logs_target` (`target_user_id`),
  KEY `idx_admin_logs_action` (`action`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `room_profile_image_bans` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `image_sha256` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_room_id` INT DEFAULT NULL,
  `source_creator_id` INT DEFAULT NULL,
  `original_path` TEXT DEFAULT NULL,
  `reason` VARCHAR(500) NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `banned_by_admin_id` INT NOT NULL,
  `banned_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `unbanned_by_admin_id` INT DEFAULT NULL,
  `unbanned_at` DATETIME DEFAULT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_room_profile_ban_sha256` (`image_sha256`),
  KEY `idx_room_profile_bans_active` (`is_active`, `banned_at`),
  KEY `idx_room_profile_bans_room` (`source_room_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `user_profile_image_bans` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `image_sha256` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `fingerprint_type` VARCHAR(20) NOT NULL DEFAULT 'content_sha256',
  `source_user_id` INT DEFAULT NULL,
  `original_path` TEXT DEFAULT NULL,
  `reason` VARCHAR(500) NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `banned_by_admin_id` INT NOT NULL,
  `banned_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `unbanned_by_admin_id` INT DEFAULT NULL,
  `unbanned_at` DATETIME DEFAULT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_user_profile_ban_sha256` (`image_sha256`),
  KEY `idx_user_profile_bans_active` (`is_active`, `banned_at`),
  KEY `idx_user_profile_bans_user` (`source_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `bd_developers` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `is_bd` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_bd_developers_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- COINS / GIFTS
-- ============================================================================

CREATE TABLE IF NOT EXISTS `user_coins` (
  `user_id` INT NOT NULL,
  `gold_coins` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `diamond_coins` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `coin_transactions` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `sender_id` INT NOT NULL,
  `receiver_id` INT NOT NULL,
  `gold_coins_sent` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `diamond_coins_received` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `transaction_type` VARCHAR(50) NOT NULL,
  `room_id` INT DEFAULT NULL,
  `seat_number` INT DEFAULT NULL,
  `description` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_coin_tx_sender` (`sender_id`),
  KEY `idx_coin_tx_receiver` (`receiver_id`),
  KEY `idx_coin_tx_type` (`transaction_type`),
  KEY `idx_coin_tx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `coin_conversions` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `gold_amount` DECIMAL(15,2) NOT NULL,
  `diamond_received` DECIMAL(15,2) NOT NULL,
  `conversion_rate` DECIMAL(15,6) NOT NULL,
  `gold_balance_before` DECIMAL(15,2) NOT NULL,
  `gold_balance_after` DECIMAL(15,2) NOT NULL,
  `diamond_balance_before` DECIMAL(15,2) NOT NULL,
  `diamond_balance_after` DECIMAL(15,2) NOT NULL,
  `status` VARCHAR(30) NOT NULL DEFAULT 'completed',
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_coin_conversions_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `admin_coin_transactions` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `admin_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `operation` VARCHAR(50) DEFAULT NULL,
  `gold_coins` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `diamond_coins` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `reason` TEXT DEFAULT NULL,
  `coin_type` VARCHAR(20) NOT NULL DEFAULT 'gold',
  `amount` DECIMAL(15,2) DEFAULT NULL,
  `action` VARCHAR(50) DEFAULT NULL,
  `note` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_admin_coin_user` (`user_id`),
  KEY `idx_admin_coin_admin` (`admin_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `gifts` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `gift_name` VARCHAR(255) NOT NULL,
  `gift_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `coin_type` VARCHAR(20) NOT NULL DEFAULT 'gold',
  `category` VARCHAR(50) NOT NULL DEFAULT 'normal',
  `description` TEXT DEFAULT NULL,
  `gift_image` TEXT DEFAULT NULL,
  `gift_video` TEXT DEFAULT NULL,
  `gift_svg` TEXT DEFAULT NULL,
  `gift_file` TEXT DEFAULT NULL,
  `file_type` VARCHAR(50) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_gifts_name` (`gift_name`),
  KEY `idx_gifts_category` (`category`),
  KEY `idx_gifts_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `gift_transactions` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `sender_id` INT NOT NULL,
  `receiver_id` INT NOT NULL,
  `gift_id` INT NOT NULL,
  `gift_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `coin_type` VARCHAR(20) DEFAULT NULL,
  `room_id` INT DEFAULT NULL,
  `seat_number` INT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_gift_tx_sender` (`sender_id`),
  KEY `idx_gift_tx_receiver` (`receiver_id`),
  KEY `idx_gift_tx_gift` (`gift_id`),
  KEY `idx_gift_tx_room` (`room_id`),
  KEY `idx_gift_tx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `lucky_gift_spins` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `sender_id` INT NOT NULL,
  `receiver_id` INT NOT NULL,
  `gift_price` DECIMAL(10,2) NOT NULL,
  `multiplier` INT NOT NULL,
  `win_coins` DECIMAL(10,2) NOT NULL,
  `mode` ENUM('boost', 'normal') DEFAULT 'boost',
  `limit_capped` TINYINT(1) DEFAULT 0,
  `spin_date` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_sender_id` (`sender_id`),
  KEY `idx_receiver_id` (`receiver_id`),
  KEY `idx_spin_date` (`spin_date`),
  KEY `idx_sender_date` (`sender_id`, `spin_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `cp_weekly_ranking` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `week_start` DATE NOT NULL,
  `week_end` DATE NOT NULL,
  `receiver_id` INT NOT NULL,
  `sender_id` INT DEFAULT NULL,
  `total_diamond` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `rank_position` INT DEFAULT NULL,
  `is_finalized` TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_cp_week_receiver` (`week_start`, `week_end`, `receiver_id`),
  KEY `idx_cp_weekly_receiver` (`receiver_id`),
  KEY `idx_cp_weekly_week` (`week_start`, `week_end`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- ROOMS
-- ============================================================================

CREATE TABLE IF NOT EXISTS `rooms` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `room_code` VARCHAR(32) NOT NULL,
  `creator_id` INT NOT NULL,
  `host_user_id` INT DEFAULT NULL,
  `name` VARCHAR(100) NOT NULL,
  `room_name` VARCHAR(100) DEFAULT NULL,
  `topic` VARCHAR(500) DEFAULT NULL,
  `room_profile` TEXT DEFAULT NULL,
  `is_room_dp_banned` TINYINT(1) NOT NULL DEFAULT 0,
  `room_dp_ban_id` BIGINT UNSIGNED DEFAULT NULL,
  `room_dp_ban_reason` VARCHAR(500) DEFAULT NULL,
  `room_dp_banned_at` DATETIME DEFAULT NULL,
  `room_dp_banned_by` INT DEFAULT NULL,
  `room_dp_unbanned_at` DATETIME DEFAULT NULL,
  `room_dp_unbanned_by` INT DEFAULT NULL,
  `is_private` TINYINT(1) NOT NULL DEFAULT 0,
  `password` VARCHAR(255) DEFAULT NULL,
  `lock_pin_code` VARCHAR(50) DEFAULT NULL,
  `lock_password_hash` VARCHAR(255) DEFAULT NULL,
  `is_gold_locked` TINYINT(1) NOT NULL DEFAULT 0,
  `lock_expires_at` DATETIME DEFAULT NULL,
  `max_participants` INT NOT NULL DEFAULT 0,
  `max_mic_seats` INT NOT NULL DEFAULT 20,
  `voice_engine` VARCHAR(16) NOT NULL DEFAULT 'zego',
  `participant_count` INT NOT NULL DEFAULT 0,
  `status` VARCHAR(20) NOT NULL DEFAULT 'open',
  `room_status` VARCHAR(20) DEFAULT NULL,
  `is_pin` TINYINT(1) NOT NULL DEFAULT 0,
  `chat_muted` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_rooms_room_code` (`room_code`),
  KEY `idx_rooms_creator` (`creator_id`),
  KEY `idx_rooms_host` (`host_user_id`),
  KEY `idx_rooms_status` (`status`),
  KEY `idx_rooms_dp_banned` (`is_room_dp_banned`, `room_dp_ban_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `room_mic_seat_options` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `mic_count` INT NOT NULL,
  `price_coins` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `label` VARCHAR(100) NOT NULL DEFAULT '',
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_room_mic_count` (`mic_count`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `room_participants` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `room_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `is_host` TINYINT(1) NOT NULL DEFAULT 0,
  `is_admin` TINYINT(1) NOT NULL DEFAULT 0,
  `joined_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `banned_until` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_room_participants_room_user` (`room_id`, `user_id`),
  KEY `idx_room_participants_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `room_seats` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `room_id` INT NOT NULL,
  `seat_number` INT NOT NULL,
  `user_id` INT DEFAULT NULL,
  `is_occupied` TINYINT(1) NOT NULL DEFAULT 0,
  `is_reserved` TINYINT(1) NOT NULL DEFAULT 0,
  `reserved_until` DATETIME DEFAULT NULL,
  `locked_by_user_id` INT DEFAULT NULL,
  `is_seat_muted` TINYINT(1) NOT NULL DEFAULT 0,
  `occupied_at` DATETIME DEFAULT NULL,
  `receiving_value` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `sending_value` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_room_seats_room_seat` (`room_id`, `seat_number`),
  KEY `idx_room_seats_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `room_messages` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `room_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `message` TEXT NOT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_room_messages_room` (`room_id`),
  KEY `idx_room_messages_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `room_blocked_users` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `room_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `blocked_by` INT NOT NULL,
  `reason` TEXT DEFAULT NULL,
  `expires_at` DATETIME DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `blocked_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_room_blocked_users` (`room_id`, `user_id`),
  KEY `idx_room_blocked_users_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `room_kickouts` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `room_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `kicked_by` INT NOT NULL,
  `reason` TEXT DEFAULT NULL,
  `kicked_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `expires_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_room_kickouts_room` (`room_id`),
  KEY `idx_room_kickouts_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `user_bans` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `room_id` INT NOT NULL,
  `banned_by` INT NOT NULL,
  `ban_duration` VARCHAR(50) DEFAULT NULL,
  `banned_until` DATETIME DEFAULT NULL,
  `ban_reason` TEXT DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `unbanned_at` DATETIME DEFAULT NULL,
  `unbanned_by` INT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_user_bans_user_room` (`user_id`, `room_id`),
  KEY `idx_user_bans_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `daily_seat_activity` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `room_id` INT NOT NULL,
  `activity_date` DATE NOT NULL,
  `minutes_on_seat` INT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_daily_seat` (`user_id`, `room_id`, `activity_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `room_emoji_tabs` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `sort_order` INT DEFAULT 0,
  `is_active` TINYINT(1) DEFAULT 1,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `room_emojis` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `tab_id` INT DEFAULT NULL,
  `emoji_url` TEXT NOT NULL,
  `name` VARCHAR(100) DEFAULT NULL,
  `is_active` TINYINT(1) DEFAULT 1,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_room_emojis_tab` (`tab_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `room_songs` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `room_id` INT DEFAULT NULL,
  `title` VARCHAR(255) DEFAULT NULL,
  `file_url` TEXT NOT NULL,
  `uploaded_by` INT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_room_songs_room` (`room_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `room_themes` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(255) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `theme_image` VARCHAR(500) NOT NULL,
  `price_duration` VARCHAR(50) DEFAULT NULL,
  `price_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by` INT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `room_theme_requests` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `room_id` INT DEFAULT NULL,
  `theme_image` TEXT DEFAULT NULL,
  `status` VARCHAR(30) DEFAULT 'pending',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `room_theme_applications` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `room_id` INT NOT NULL,
  `theme_id` INT NOT NULL,
  `applied_by` INT DEFAULT NULL,
  `expires_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `user_theme_purchases` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `theme_id` INT NOT NULL,
  `expires_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_theme_purchases_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- AGENCIES
-- ============================================================================

CREATE TABLE IF NOT EXISTS `agencies` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `created_by_admin_id` INT DEFAULT NULL,
  `created_by_role` VARCHAR(64) DEFAULT NULL,
  `agency_name` VARCHAR(255) NOT NULL,
  `agency_code` VARCHAR(64) NOT NULL,
  `country` VARCHAR(100) DEFAULT 'Global',
  `logo_url` TEXT DEFAULT NULL,
  `salary_host_zeroed` TINYINT(1) NOT NULL DEFAULT 0,
  `salary_agent_zeroed` TINYINT(1) NOT NULL DEFAULT 0,
  `salary_diamonds_zeroed` TINYINT(1) NOT NULL DEFAULT 0,
  `salary_zeroed_period` VARCHAR(16) DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_agencies_code` (`agency_code`),
  KEY `idx_agencies_owner` (`user_id`),
  KEY `idx_agencies_country` (`country`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `agency_members` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `agency_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `role` VARCHAR(50) DEFAULT NULL,
  `joined_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_agency_members` (`agency_id`, `user_id`),
  KEY `idx_agency_members_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `agency_requests` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `agency_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `type` ENUM('join','quit') NOT NULL DEFAULT 'join',
  `status` ENUM('pending','accepted','rejected') NOT NULL DEFAULT 'pending',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_agency_requests_agency_status` (`agency_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `bd_agencies` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `bd_id` INT NOT NULL,
  `agency_id` INT NOT NULL,
  `assigned_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_bd_agency` (`bd_id`, `agency_id`),
  KEY `idx_agency_id` (`agency_id`),
  KEY `idx_bd_id` (`bd_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `bd_voice_agency_agencies` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `bd_voice_agency_id` INT NOT NULL,
  `agency_id` INT NOT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `bd_voice_agencies` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `agency_id` VARCHAR(32) NOT NULL,
  `agency_name` VARCHAR(255) NOT NULL,
  `logo_url` VARCHAR(500) DEFAULT NULL,
  `owner_id` INT(11) NOT NULL,
  `status` ENUM('active','suspended') NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_agency_id` (`agency_id`),
  KEY `idx_owner_id` (`owner_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bd_voice_agency_members` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `agency_id` INT(11) NOT NULL,
  `user_id` INT(11) NOT NULL,
  `joined_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_agency_user` (`agency_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bd_voice_agency_monthly` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `agency_id` INT(11) NOT NULL,
  `year_month` CHAR(7) NOT NULL,
  `monthly_target` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `achieved_target` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `revenue` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_agency_month` (`agency_id`,`year_month`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SOCIAL: follows / posts / moments
-- ============================================================================

CREATE TABLE IF NOT EXISTS `user_follows` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `follower_id` INT NOT NULL,
  `following_id` INT NOT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_user_follows` (`follower_id`, `following_id`),
  KEY `idx_user_follows_following` (`following_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `user_posts` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `caption` TEXT DEFAULT NULL,
  `media_url` TEXT DEFAULT NULL,
  `media_type` VARCHAR(30) DEFAULT NULL,
  `visibility` VARCHAR(30) DEFAULT 'public',
  `likes_count` INT NOT NULL DEFAULT 0,
  `comments_count` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_posts_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `post_likes` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `post_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_post_likes` (`post_id`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `post_comments` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `post_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `comment` TEXT NOT NULL,
  `parent_comment_id` INT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_post_comments_post` (`post_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `post_hashtags` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `post_id` INT NOT NULL,
  `hashtag` VARCHAR(100) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_post_hashtags_tag` (`hashtag`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `moments` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `username` VARCHAR(100) DEFAULT NULL,
  `caption` TEXT DEFAULT NULL,
  `image_path` TEXT DEFAULT NULL,
  `media_url` TEXT DEFAULT NULL,
  `media_type` VARCHAR(30) DEFAULT NULL,
  `post_type` VARCHAR(50) DEFAULT NULL,
  `game_result` TEXT DEFAULT NULL,
  `status` VARCHAR(30) DEFAULT 'pending',
  `visibility` VARCHAR(30) DEFAULT NULL,
  `country` VARCHAR(100) DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_moments_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `moment_likes` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `post_id` INT NOT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_moment_likes` (`user_id`, `post_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `moment_comments` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `post_id` INT NOT NULL,
  `comment` TEXT NOT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_moment_comments_post` (`post_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `profile_visitors` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `profile_user_id` INT NOT NULL,
  `visitor_user_id` INT NOT NULL,
  `first_visited_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_profile_visitor` (`profile_user_id`, `visitor_user_id`),
  KEY `idx_profile_visitors_profile` (`profile_user_id`),
  KEY `idx_profile_visitors_visitor` (`visitor_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `user_tags` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `tag_name` VARCHAR(100) NOT NULL,
  `tag_color` VARCHAR(30) DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_tags_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- CHAT
-- ============================================================================

CREATE TABLE IF NOT EXISTS `chatrooms` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user1_id` INT NOT NULL,
  `user2_id` INT NOT NULL,
  `last_activity` DATETIME DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_pair` (`user1_id`, `user2_id`),
  KEY `idx_chatrooms_user1` (`user1_id`),
  KEY `idx_chatrooms_user2` (`user2_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `chat_messages` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `sender_id` INT NOT NULL,
  `receiver_id` INT NOT NULL,
  `chatroom_id` INT DEFAULT NULL,
  `message_type` ENUM('text', 'image', 'voice') DEFAULT 'text',
  `message` TEXT,
  `media_url` TEXT,
  `media_duration` INT DEFAULT NULL,
  `file_size` INT DEFAULT NULL,
  `is_read` TINYINT(1) DEFAULT 0,
  `delivery_status` ENUM('sent','delivered','read') NOT NULL DEFAULT 'sent',
  `delivered_at` DATETIME DEFAULT NULL,
  `read_at` DATETIME DEFAULT NULL,
  `metadata` LONGTEXT DEFAULT NULL,
  `is_deleted` TINYINT(1) DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_sender_id` (`sender_id`),
  INDEX `idx_receiver_id` (`receiver_id`),
  INDEX `idx_chatroom_id` (`chatroom_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `chat_presence` (
  `user_id` INT NOT NULL,
  `is_online` TINYINT(1) NOT NULL DEFAULT 0,
  `status` VARCHAR(16) NOT NULL DEFAULT 'offline',
  `open_chatroom_id` INT DEFAULT NULL,
  `last_seen` DATETIME DEFAULT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `chat_conversations` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user1_id` INT NOT NULL,
  `user2_id` INT NOT NULL,
  `last_message_id` INT DEFAULT NULL,
  `last_message_at` TIMESTAMP NULL,
  `user1_unread_count` INT DEFAULT 0,
  `user2_unread_count` INT DEFAULT 0,
  `user1_last_read_at` TIMESTAMP NULL DEFAULT NULL,
  `user2_last_read_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `unique_conversation` (`user1_id`, `user2_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `chat_message_status` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `message_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `status` ENUM('sent', 'delivered', 'read') DEFAULT 'sent',
  `status_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_message_id` (`message_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `chat_blocked_users` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `blocked_user_id` INT NOT NULL,
  `blocked_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `unique_block` (`user_id`, `blocked_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `admin_messages` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `admin_id` INT DEFAULT NULL,
  `message_type` VARCHAR(50) NOT NULL DEFAULT 'system',
  `title` VARCHAR(255) DEFAULT NULL,
  `message` TEXT DEFAULT NULL,
  `content` TEXT DEFAULT NULL,
  `image_path` TEXT DEFAULT NULL,
  `country` VARCHAR(100) DEFAULT 'global',
  `is_global` TINYINT(1) NOT NULL DEFAULT 1,
  `target_type` VARCHAR(50) DEFAULT 'all',
  `target_user_id` INT DEFAULT NULL,
  `metadata` LONGTEXT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `user_messages` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `admin_message_id` INT DEFAULT NULL,
  `message_id` INT DEFAULT NULL,
  `is_read` TINYINT(1) DEFAULT 0,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_messages_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- CHANNELS
-- ============================================================================

CREATE TABLE IF NOT EXISTS `channels` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(150) NOT NULL,
  `slug` VARCHAR(180) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `cover_image` TEXT DEFAULT NULL,
  `visibility` ENUM('public') NOT NULL DEFAULT 'public',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by_admin_id` INT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uniq_channel_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `channel_members` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `channel_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `role` ENUM('member', 'admin') NOT NULL DEFAULT 'member',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `joined_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `last_seen_at` DATETIME DEFAULT NULL,
  UNIQUE KEY `uniq_channel_user` (`channel_id`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `channel_messages` (
  `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
  `channel_id` INT NOT NULL,
  `sender_id` INT NOT NULL,
  `message` LONGTEXT DEFAULT NULL,
  `message_type` ENUM('text', 'image', 'voice', 'file') NOT NULL DEFAULT 'text',
  `file_path` TEXT DEFAULT NULL,
  `media_duration` INT DEFAULT NULL,
  `metadata_json` LONGTEXT DEFAULT NULL,
  `is_deleted` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `deleted_at` DATETIME DEFAULT NULL,
  INDEX `idx_channel_messages_channel` (`channel_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `channel_activity_logs` (
  `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
  `channel_id` INT NOT NULL,
  `actor_user_id` INT DEFAULT NULL,
  `actor_admin_id` INT DEFAULT NULL,
  `target_user_id` INT DEFAULT NULL,
  `action_type` VARCHAR(50) NOT NULL,
  `details_json` LONGTEXT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- FAMILIES
-- ============================================================================

CREATE TABLE IF NOT EXISTS `families` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `family_id` VARCHAR(5) UNIQUE NOT NULL,
  `leader_id` INT NOT NULL,
  `name` VARCHAR(255) NOT NULL,
  `logo` TEXT,
  `level` INT DEFAULT 0,
  `description` TEXT,
  `approval_status` VARCHAR(20) NOT NULL DEFAULT 'pending',
  `approved_at` DATETIME DEFAULT NULL,
  `approved_by` INT DEFAULT NULL,
  `rejected_at` DATETIME DEFAULT NULL,
  `rejected_by` INT DEFAULT NULL,
  `rejection_reason` TEXT DEFAULT NULL,
  `deducted_coins` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `deduction_refunded_at` DATETIME DEFAULT NULL,
  `deduction_refunded_by` INT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_leader_id` (`leader_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `family_members` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `family_id` VARCHAR(5) NOT NULL,
  `user_id` INT NOT NULL,
  `role` ENUM('leader', 'member') DEFAULT 'member',
  `joined_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `unique_user_family` (`user_id`, `family_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `family_requests` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `family_id` VARCHAR(5) NOT NULL,
  `user_id` INT NOT NULL,
  `status` ENUM('pending', 'accepted', 'rejected') DEFAULT 'pending',
  `requested_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `responded_at` TIMESTAMP NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `family_sending_stats` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `family_id` VARCHAR(5) UNIQUE NOT NULL,
  `total_sending` DECIMAL(15,2) DEFAULT 0.00,
  `monthly_sending` DECIMAL(15,2) DEFAULT 0.00,
  `current_month` VARCHAR(7) NOT NULL,
  `last_updated` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `family_levels` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `level_number` INT NOT NULL UNIQUE,
  `name` VARCHAR(255) NOT NULL,
  `min_coins` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `max_coins` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by` INT DEFAULT NULL,
  `updated_by` INT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `family_gift_transactions` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `family_id` VARCHAR(5) NOT NULL,
  `sender_id` INT NOT NULL,
  `receiver_id` INT NOT NULL,
  `gift_id` INT NOT NULL,
  `gift_transaction_id` INT NOT NULL,
  `room_id` INT DEFAULT NULL,
  `coins_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `unique_family_gift_tx` (`gift_transaction_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `family_settings` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `setting_key` VARCHAR(100) NOT NULL UNIQUE,
  `setting_value` TEXT NOT NULL,
  `updated_by` INT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `family_coin_transactions` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `family_id` VARCHAR(5) NOT NULL,
  `sender_id` INT NOT NULL,
  `receiver_id` INT NOT NULL,
  `amount` DECIMAL(15,2) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_family_coin_family` (`family_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `family_vip_rewards` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `family_id` VARCHAR(5) NOT NULL,
  `user_id` INT NOT NULL,
  `reward_type` VARCHAR(50) DEFAULT NULL,
  `reward_value` DECIMAL(15,2) DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- VIP / SVIP
-- ============================================================================

CREATE TABLE IF NOT EXISTS `vip_levels_config` (
  `vip_level` TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  `price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `daily_coins` INT UNSIGNED NOT NULL DEFAULT 0,
  `duration_days` INT UNSIGNED NOT NULL DEFAULT 30,
  `profile_frame` VARCHAR(255) DEFAULT NULL,
  `profile_card_style` VARCHAR(255) DEFAULT NULL,
  `vehicle_effect` VARCHAR(255) DEFAULT NULL,
  `chat_bubble` VARCHAR(255) DEFAULT NULL,
  `vip_badge` VARCHAR(255) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `user_vips` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `vip_level` TINYINT UNSIGNED NOT NULL,
  `starts_at` DATETIME NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `granted_by_admin` BIGINT UNSIGNED DEFAULT NULL,
  `grant_note` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_user_active` (`user_id`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `vip_daily_rewards` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `vip_level` TINYINT UNSIGNED NOT NULL,
  `reward_date` DATE NOT NULL,
  `coins_granted` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uniq_user_reward_date` (`user_id`, `reward_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `vip_media_assets` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `vip_level` TINYINT UNSIGNED NOT NULL,
  `media_type` ENUM('svga', 'mp4') NOT NULL,
  `media_url` VARCHAR(512) NOT NULL,
  `title` VARCHAR(100) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by_admin` BIGINT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `svip_levels_config` (
  `svip_level` TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  `price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `daily_coins` INT UNSIGNED NOT NULL DEFAULT 0,
  `duration_days` INT UNSIGNED NOT NULL DEFAULT 30,
  `min_exp` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `max_exp` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `profile_frame` VARCHAR(255) DEFAULT NULL,
  `profile_card_style` VARCHAR(255) DEFAULT NULL,
  `vehicle_effect` VARCHAR(255) DEFAULT NULL,
  `chat_bubble` VARCHAR(255) DEFAULT NULL,
  `svip_badge` VARCHAR(255) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `user_svips` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `svip_level` TINYINT UNSIGNED NOT NULL,
  `starts_at` DATETIME NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `granted_by_admin` BIGINT UNSIGNED DEFAULT NULL,
  `grant_note` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_user_active` (`user_id`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `user_svip_equipment` (
  `user_id` BIGINT UNSIGNED NOT NULL,
  `slot` VARCHAR(32) NOT NULL,
  `equipped` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`, `slot`),
  KEY `idx_svip_equipment_slot` (`slot`, `equipped`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `svip_daily_rewards` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `svip_level` TINYINT UNSIGNED NOT NULL,
  `reward_date` DATE NOT NULL,
  `coins_granted` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uniq_user_reward_date` (`user_id`, `reward_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `svip_media_assets` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `svip_level` TINYINT UNSIGNED NOT NULL,
  `media_type` ENUM('svga', 'mp4') NOT NULL,
  `media_url` VARCHAR(512) NOT NULL,
  `title` VARCHAR(100) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by_admin` BIGINT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `vip_items` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `item_name` VARCHAR(255) DEFAULT NULL,
  `name` VARCHAR(255) DEFAULT NULL,
  `category` VARCHAR(50) DEFAULT NULL,
  `price` DECIMAL(12,2) DEFAULT 0.00,
  `duration_days` INT DEFAULT NULL,
  `vip_identity` VARCHAR(255) DEFAULT NULL,
  `exclusive_headwear` TEXT DEFAULT NULL,
  `exclusive_ride` TEXT DEFAULT NULL,
  `mic_sound` TEXT DEFAULT NULL,
  `bubble_effect` TEXT DEFAULT NULL,
  `image_url` TEXT DEFAULT NULL,
  `svga_url` TEXT DEFAULT NULL,
  `description` TEXT DEFAULT NULL,
  `status` VARCHAR(20) DEFAULT 'active',
  `created_by` INT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `user_vip_items` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `vip_item_id` INT NOT NULL,
  `assigned_by` INT DEFAULT NULL,
  `expires_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_vip_items_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- MALL / BACKPACK / BADGES / ROLES
-- ============================================================================

CREATE TABLE IF NOT EXISTS `mall_items` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `item_name` VARCHAR(255) DEFAULT NULL,
  `name` VARCHAR(255) DEFAULT NULL,
  `category` VARCHAR(50) NOT NULL,
  `price` DECIMAL(12,2) DEFAULT NULL,
  `price_7_days` DECIMAL(12,2) DEFAULT NULL,
  `price_30_days` DECIMAL(12,2) DEFAULT NULL,
  `validity_days` INT DEFAULT NULL,
  `image_url` TEXT DEFAULT NULL,
  `svga_url` TEXT DEFAULT NULL,
  `description` TEXT DEFAULT NULL,
  `status` VARCHAR(20) DEFAULT 'active',
  `created_by` INT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `backpack` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `item_id` INT NOT NULL,
  `item_category` VARCHAR(50) DEFAULT NULL,
  `purchased_days` INT DEFAULT NULL,
  `expires_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_backpack_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `backpack_profile_pictures` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `image_url` TEXT NOT NULL,
  `is_selected` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_bpp_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `badges` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(255) NOT NULL,
  `image_url` TEXT DEFAULT NULL,
  `description` TEXT DEFAULT NULL,
  `is_active` TINYINT(1) DEFAULT 1,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `admin_badges` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(255) NOT NULL,
  `badge_url` TEXT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `user_admin_badges` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `badge_id` INT NOT NULL,
  `assigned_by` INT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_admin_badges_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `roles` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `role_assets` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `role_id` INT NOT NULL,
  `asset_type` VARCHAR(30) NOT NULL,
  `asset_url` TEXT NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_role_assets_role` (`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `user_roles` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `role_id` INT NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_user_roles` (`user_id`, `role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `sticker_categories` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(100) NOT NULL,
  `category_name` VARCHAR(255) NOT NULL DEFAULT '',
  `file_path` TEXT DEFAULT NULL,
  `original_filename` VARCHAR(255) DEFAULT NULL,
  `mime_type` VARCHAR(191) DEFAULT NULL,
  `file_extension` VARCHAR(40) DEFAULT NULL,
  `file_size` BIGINT NOT NULL DEFAULT 0,
  `uploaded_by` INT DEFAULT NULL,
  `sort_order` INT DEFAULT 0,
  `is_active` TINYINT(1) DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `stickers` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `category_id` INT DEFAULT NULL,
  `name` VARCHAR(100) DEFAULT NULL,
  `image_url` TEXT NOT NULL,
  `sticker_name` VARCHAR(255) NOT NULL DEFAULT '',
  `file_path` TEXT DEFAULT NULL,
  `original_filename` VARCHAR(255) DEFAULT NULL,
  `mime_type` VARCHAR(191) DEFAULT NULL,
  `file_extension` VARCHAR(40) DEFAULT NULL,
  `file_size` BIGINT NOT NULL DEFAULT 0,
  `uploaded_by` INT DEFAULT NULL,
  `is_active` TINYINT(1) DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_stickers_category` (`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- CUSTOM ROOM THEMES
-- ============================================================================

CREATE TABLE IF NOT EXISTS `custom_room_themes` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `user_id` INT(11) DEFAULT NULL,
  `name` VARCHAR(255) NOT NULL,
  `description` TEXT,
  `theme_image` VARCHAR(500) NOT NULL,
  `theme_type` ENUM('user_upload', 'admin_official') NOT NULL DEFAULT 'user_upload',
  `status` ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `price_coins` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `validity_days` INT(11) NOT NULL DEFAULT 7,
  `admin_id` INT(11) DEFAULT NULL,
  `rejection_reason` TEXT,
  `admin_message` TEXT,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `approved_at` DATETIME DEFAULT NULL,
  `rejected_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
  `transaction_id` INT(11) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `room_active_themes` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `room_id` INT(11) NOT NULL,
  `purchase_id` INT(11) NOT NULL,
  `theme_id` INT(11) NOT NULL,
  `applied_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` DATETIME NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- LUCKY BAG
-- ============================================================================

CREATE TABLE IF NOT EXISTS `lucky_bags` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `public_bag_id` VARCHAR(64) NOT NULL,
  `room_id` INT NOT NULL,
  `owner_user_id` INT NOT NULL,
  `amount` DECIMAL(20,2) NOT NULL,
  `max_participants` INT NOT NULL,
  `status` ENUM('active','completed') NOT NULL DEFAULT 'active',
  `started_at` DATETIME NOT NULL,
  `ended_at` DATETIME DEFAULT NULL,
  `click_count` INT NOT NULL DEFAULT 0,
  `distributed_gold` DECIMAL(20,2) DEFAULT NULL,
  `platform_retained` DECIMAL(20,2) DEFAULT NULL,
  `refund_amount` DECIMAL(20,2) DEFAULT NULL,
  `winner_user_id` INT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_bag_id` (`public_bag_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `lucky_bag_entries` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `lucky_bag_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `gold_awarded` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
  `is_announced_winner` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- GAMES
-- ============================================================================

CREATE TABLE IF NOT EXISTS `game_tokens` (
  `user_id` INT NOT NULL PRIMARY KEY,
  `token` TEXT NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `game_reports` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `report_type` VARCHAR(64) NOT NULL,
  `mg_id` VARCHAR(64) NOT NULL,
  `room_id` VARCHAR(128) NOT NULL,
  `game_round_id` VARCHAR(128) NOT NULL,
  `report_data` JSON NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `game_transactions` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `order_id` VARCHAR(128) NOT NULL UNIQUE,
  `user_id` INT NOT NULL,
  `game_id` VARCHAR(64) NOT NULL,
  `round_id` VARCHAR(128) NOT NULL,
  `coins_change` BIGINT NOT NULL,
  `type` VARCHAR(32) NOT NULL,
  `new_balance` BIGINT NOT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `game_scores` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `game_id` VARCHAR(64) NOT NULL,
  `score` BIGINT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uniq_user_game` (`user_id`, `game_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `game_notifications` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `event_type` VARCHAR(128) NULL,
  `mg_id` VARCHAR(64) NULL,
  `uid` VARCHAR(128) NULL,
  `payload` JSON NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `game_codes` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `code` VARCHAR(64) NOT NULL,
  `expires_at` DATETIME DEFAULT NULL,
  `used_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_game_codes_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- PAYMENTS / WITHDRAWALS
-- ============================================================================

CREATE TABLE IF NOT EXISTS `payment_methods` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `account_number` VARCHAR(100) DEFAULT NULL,
  `phone_number` VARCHAR(50) DEFAULT NULL,
  `description` TEXT DEFAULT NULL,
  `type` VARCHAR(50) DEFAULT NULL,
  `image_path` TEXT DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `banks` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `logo` TEXT DEFAULT NULL,
  `country` VARCHAR(100) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `withdrawal_requests` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `amount` DECIMAL(15,2) DEFAULT NULL,
  `diamond_amount` DECIMAL(15,2) DEFAULT NULL,
  `payment_method_id` INT DEFAULT NULL,
  `bank_id` INT DEFAULT NULL,
  `bank_name` VARCHAR(100) DEFAULT NULL,
  `account_number` VARCHAR(100) DEFAULT NULL,
  `user_account` VARCHAR(255) DEFAULT NULL,
  `account_holder_name` VARCHAR(255) DEFAULT NULL,
  `payment_month` VARCHAR(50) DEFAULT NULL,
  `payment_method` VARCHAR(100) DEFAULT NULL,
  `payment_proof_path` TEXT DEFAULT NULL,
  `admin_notes` TEXT DEFAULT NULL,
  `merchant_id` INT DEFAULT NULL,
  `merchant_notes` TEXT DEFAULT NULL,
  `merchant_txn_id` VARCHAR(100) DEFAULT NULL,
  `merchant_processed_at` DATETIME DEFAULT NULL,
  `status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `rejection_reason` TEXT DEFAULT NULL,
  `processed_by` INT DEFAULT NULL,
  `processed_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_withdrawal_requests_user` (`user_id`),
  KEY `idx_withdrawal_requests_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `withdrawal_records` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `amount` DECIMAL(15,2) NOT NULL,
  `bank_name` VARCHAR(100) DEFAULT NULL,
  `account_number` VARCHAR(100) DEFAULT NULL,
  `processed_by` INT DEFAULT NULL,
  `status` VARCHAR(30) DEFAULT 'completed',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `banners` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `country` VARCHAR(100) DEFAULT NULL,
  `image_path` TEXT DEFAULT NULL,
  `redirect_url` TEXT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `listings` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `type` VARCHAR(50) DEFAULT NULL,
  `title` VARCHAR(255) DEFAULT NULL,
  `description` TEXT DEFAULT NULL,
  `image_url` TEXT DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- AUTH / SECURITY / SETTINGS / MISC
-- ============================================================================

CREATE TABLE IF NOT EXISTS `email_otp` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `email` VARCHAR(255) NOT NULL,
  `otp` VARCHAR(10) NOT NULL,
  `purpose` VARCHAR(50) DEFAULT 'password_reset',
  `expires_at` DATETIME NOT NULL,
  `is_used` TINYINT(1) DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_email_otp_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `user_login_ips` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `mac_address` VARCHAR(64) DEFAULT NULL,
  `device_name` VARCHAR(200) DEFAULT NULL,
  `user_agent` TEXT DEFAULT NULL,
  `logged_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_user_login_ips_user` (`user_id`),
  INDEX `idx_user_login_ips_ip` (`ip_address`),
  INDEX `idx_logged` (`logged_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `ip_mac_bans` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `ban_type` ENUM('ip','mac','device') NOT NULL,
  `ban_value` VARCHAR(128) NOT NULL,
  `ban_reason` VARCHAR(500) DEFAULT NULL,
  `banned_by` INT DEFAULT NULL,
  `banned_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ban_expires_at` DATETIME DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  INDEX `idx_active` (`is_active`),
  INDEX `idx_value` (`ban_value`),
  INDEX `idx_type_value_active` (`ban_type`, `ban_value`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `ban_appeals` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `appeal_text` TEXT NOT NULL,
  `status` ENUM('pending','approved','rejected') DEFAULT 'pending',
  `admin_note` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `processed_at` DATETIME DEFAULT NULL,
  INDEX `idx_ban_appeals_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `daily_signin_state` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `current_streak` INT DEFAULT 0,
  `last_claim_date` DATE DEFAULT NULL,
  `total_claims` INT DEFAULT 0,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_daily_signin_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `daily_signin_history` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `claim_date` DATE NOT NULL,
  `day_number` INT DEFAULT 1,
  `reward_coins` DECIMAL(15,2) DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_daily_signin_hist` (`user_id`, `claim_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `app_settings` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `setting_key` VARCHAR(100) NOT NULL UNIQUE,
  `setting_value` LONGTEXT,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `feedback` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT DEFAULT NULL,
  `subject` VARCHAR(255) DEFAULT NULL,
  `message` TEXT NOT NULL,
  `status` VARCHAR(30) DEFAULT 'pending',
  `admin_reply` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `apk_uploads` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `file_name` VARCHAR(255) NOT NULL,
  `file_path` TEXT NOT NULL,
  `file_size` BIGINT NOT NULL,
  `uploaded_by` INT NOT NULL,
  `version` VARCHAR(50) DEFAULT NULL,
  `description` TEXT DEFAULT NULL,
  `is_active` TINYINT(1) DEFAULT 1,
  `download_count` INT DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `account_deletion_requests` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `user_name` VARCHAR(255),
  `user_email` VARCHAR(255),
  `deletion_reason` TEXT,
  `status` ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
  `requested_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `processed_at` TIMESTAMP NULL,
  `processed_by` INT NULL,
  `ip_address` VARCHAR(45)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `account_deletions` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `user_name` VARCHAR(255),
  `user_email` VARCHAR(255),
  `deletion_reason` TEXT,
  `deleted_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `deleted_by` INT NULL,
  `ip_address` VARCHAR(45)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `broadcast_message_settings` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `is_enabled` TINYINT(1) DEFAULT 1,
  `default_message` TEXT,
  `setting_key` VARCHAR(100) DEFAULT NULL,
  `setting_value` TEXT DEFAULT NULL,
  `updated_by` INT DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_broadcast_setting_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `broadcast_messages` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `admin_id` INT DEFAULT NULL,
  `user_id` INT DEFAULT NULL,
  `message` TEXT NOT NULL,
  `coins_deducted` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `sender_username` VARCHAR(255) DEFAULT NULL,
  `sender_name` VARCHAR(255) DEFAULT NULL,
  `sender_profile_url` TEXT DEFAULT NULL,
  `country` VARCHAR(100) DEFAULT NULL,
  `country_code` VARCHAR(10) DEFAULT NULL,
  `room_id` INT DEFAULT NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'active',
  `target_type` VARCHAR(50) DEFAULT 'all',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `zegocloud_tokens` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` VARCHAR(255) NOT NULL,
  `token` TEXT NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `agora_token_logs` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `room_id` INT DEFAULT NULL,
  `user_id` INT DEFAULT NULL,
  `channel_name` VARCHAR(128) DEFAULT NULL,
  `uid` VARCHAR(64) DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- SEED: VIP/SVIP levels + default admin (password: see deploy/credentials.local.txt)
-- ============================================================================

INSERT INTO `vip_levels_config`
  (`vip_level`, `price`, `daily_coins`, `duration_days`, `profile_frame`, `profile_card_style`, `vehicle_effect`, `chat_bubble`, `vip_badge`)
VALUES
  (1, 300.00, 3000, 30, 'vip1_frame', 'vip1_card', 'vip1_entry', 'vip1_bubble', 'vip1_badge'),
  (2, 600.00, 5000, 30, 'vip2_frame', 'vip2_card', 'vip2_entry', 'vip2_bubble', 'vip2_badge'),
  (3, 1200.00, 8000, 30, 'vip3_frame', 'vip3_card', 'vip3_entry', 'vip3_bubble', 'vip3_badge'),
  (4, 2400.00, 12000, 30, 'vip4_frame', 'vip4_card', 'vip4_entry', 'vip4_bubble', 'vip4_badge'),
  (5, 4800.00, 17000, 30, 'vip5_frame', 'vip5_card', 'vip5_entry', 'vip5_bubble', 'vip5_badge'),
  (6, 9600.00, 23000, 30, 'vip6_frame', 'vip6_card', 'vip6_entry', 'vip6_bubble', 'vip6_badge'),
  (7, 19200.00, 30000, 30, 'vip7_frame', 'vip7_card', 'vip7_entry', 'vip7_bubble', 'vip7_badge'),
  (8, 38400.00, 40000, 30, 'vip8_frame', 'vip8_card', 'vip8_entry', 'vip8_bubble', 'vip8_badge')
ON DUPLICATE KEY UPDATE
  `price` = VALUES(`price`),
  `daily_coins` = VALUES(`daily_coins`);

INSERT INTO `svip_levels_config`
  (`svip_level`, `price`, `daily_coins`, `duration_days`, `min_exp`, `max_exp`, `profile_frame`, `profile_card_style`, `vehicle_effect`, `chat_bubble`, `svip_badge`, `is_active`)
VALUES
  (1, 600.00, 6000, 30, 0, 599999, 'svip1_frame', 'svip1_card', 'svip1_entry', 'svip1_bubble', 'svip1_badge', 1),
  (2, 1200.00, 10000, 30, 600000, 1199999, 'svip2_frame', 'svip2_card', 'svip2_entry', 'svip2_bubble', 'svip2_badge', 1),
  (3, 2400.00, 16000, 30, 1200000, 2399999, 'svip3_frame', 'svip3_card', 'svip3_entry', 'svip3_bubble', 'svip3_badge', 1),
  (4, 4800.00, 24000, 30, 2400000, 4799999, 'svip4_frame', 'svip4_card', 'svip4_entry', 'svip4_bubble', 'svip4_badge', 1),
  (5, 9600.00, 34000, 30, 4800000, 9599999, 'svip5_frame', 'svip5_card', 'svip5_entry', 'svip5_bubble', 'svip5_badge', 1),
  (6, 19200.00, 46000, 30, 9600000, 19199999, 'svip6_frame', 'svip6_card', 'svip6_entry', 'svip6_bubble', 'svip6_badge', 1),
  (7, 38400.00, 60000, 30, 19200000, 38399999, 'svip7_frame', 'svip7_card', 'svip7_entry', 'svip7_bubble', 'svip7_badge', 1),
  (8, 76800.00, 80000, 30, 38400000, 999999999999, 'svip8_frame', 'svip8_card', 'svip8_entry', 'svip8_bubble', 'svip8_badge', 1)
ON DUPLICATE KEY UPDATE
  `price` = VALUES(`price`),
  `daily_coins` = VALUES(`daily_coins`);

-- Default admin: username=admin password=admin123 (bcrypt)
INSERT INTO `admins` (`username`, `password`, `country`, `role`)
VALUES (
  'admin',
  '$2y$12$v33fH7R5l30ZH91i7ODw0uQcvtPyptT0.7PTOrmnKnGtJN7Kv2aL2',
  'Global',
  'admin'
)
ON DUPLICATE KEY UPDATE `username` = `username`;

SET FOREIGN_KEY_CHECKS = 1;
