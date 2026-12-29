-- Big Star Customer Service channel schema (2026-10-13)
-- Safe to run once on the active `swanstar_api` database.

SET NAMES utf8mb4;

SET @cs_sql = IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'is_customer_support_agent'),
  'SELECT 1',
  'ALTER TABLE `users` ADD COLUMN `is_customer_support_agent` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_verified`'
);
PREPARE cs_stmt FROM @cs_sql; EXECUTE cs_stmt; DEALLOCATE PREPARE cs_stmt;

SET @cs_sql = IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'last_support_heartbeat_at'),
  'SELECT 1',
  'ALTER TABLE `users` ADD COLUMN `last_support_heartbeat_at` DATETIME NULL DEFAULT NULL AFTER `is_customer_support_agent`'
);
PREPARE cs_stmt FROM @cs_sql; EXECUTE cs_stmt; DEALLOCATE PREPARE cs_stmt;

SET @cs_sql = IF(
  EXISTS(SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND INDEX_NAME = 'idx_users_support_availability'),
  'SELECT 1',
  'CREATE INDEX `idx_users_support_availability` ON `users` (`is_customer_support_agent`, `last_support_heartbeat_at`)'
);
PREPARE cs_stmt FROM @cs_sql; EXECUTE cs_stmt; DEALLOCATE PREPARE cs_stmt;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `customer_service_query_reads` (
  `query_id` BIGINT UNSIGNED NOT NULL,
  `user_id` INT NOT NULL,
  `last_read_message_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `read_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`query_id`,`user_id`),
  KEY `idx_cs_reads_user` (`user_id`,`query_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
