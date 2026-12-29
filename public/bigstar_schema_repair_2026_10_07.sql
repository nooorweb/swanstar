-- Big Star production schema repair.
-- Run against swanstar_api before restarting PHP and WebSocket services.
-- The first repair intentionally unblocks room create/bootstrap/voice.

USE `swanstar_api`;

DELIMITER //

DROP PROCEDURE IF EXISTS `swanstar_add_column`//
CREATE PROCEDURE `swanstar_add_column`(
    IN table_name_value VARCHAR(64),
    IN column_name_value VARCHAR(64),
    IN column_definition_value TEXT
)
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = table_name_value
          AND COLUMN_NAME = column_name_value
    ) THEN
        SET @ddl = CONCAT(
            'ALTER TABLE `', REPLACE(table_name_value, '`', '``'),
            '` ADD COLUMN `', REPLACE(column_name_value, '`', '``'),
            '` ', column_definition_value
        );
        PREPARE statement_value FROM @ddl;
        EXECUTE statement_value;
        DEALLOCATE PREPARE statement_value;
    END IF;
END//

DROP PROCEDURE IF EXISTS `swanstar_add_index`//
CREATE PROCEDURE `swanstar_add_index`(
    IN table_name_value VARCHAR(64),
    IN index_name_value VARCHAR(64),
    IN index_definition_value TEXT
)
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = table_name_value
          AND INDEX_NAME = index_name_value
    ) THEN
        SET @ddl = CONCAT(
            'ALTER TABLE `', REPLACE(table_name_value, '`', '``'),
            '` ADD ', index_definition_value
        );
        PREPARE statement_value FROM @ddl;
        EXECUTE statement_value;
        DEALLOCATE PREPARE statement_value;
    END IF;
END//

DELIMITER ;

-- 1. Rooms first: create_room.php and all voice/seat APIs depend on this.
CALL swanstar_add_column('rooms', 'max_mic_seats', 'INT NOT NULL DEFAULT 20 AFTER `max_participants`');
CALL swanstar_add_column('rooms', 'voice_engine', 'VARCHAR(16) NOT NULL DEFAULT \'zego\' AFTER `max_mic_seats`');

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

INSERT IGNORE INTO `room_mic_seat_options`
    (`mic_count`, `price_coins`, `label`, `sort_order`)
VALUES
    (10, 0, '10 Mics', 1),
    (15, 0, '15 Mics', 2),
    (20, 0, '20 Mics', 3),
    (30, 0, '30 Mics', 4);

CALL swanstar_add_column('room_seats', 'reserved_until', 'DATETIME NULL DEFAULT NULL AFTER `is_reserved`');
CALL swanstar_add_column('room_seats', 'locked_by_user_id', 'INT NULL DEFAULT NULL AFTER `is_reserved`');
CALL swanstar_add_column('room_seats', 'is_seat_muted', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_reserved`');

-- User columns used by CP, room bootstrap, merchant, and country access APIs.
CALL swanstar_add_column('users', 'cp_since', 'DATETIME NULL DEFAULT NULL AFTER `cp_maker`');
CALL swanstar_add_column('users', 'timezone', 'VARCHAR(64) NULL DEFAULT NULL AFTER `country`');
CALL swanstar_add_column('users', 'is_global_id', 'TINYINT(1) NOT NULL DEFAULT 0');
CALL swanstar_add_column('users', 'is_verified', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER `merchant`');
CALL swanstar_add_column('users', 'verified_at', 'DATETIME NULL DEFAULT NULL AFTER `is_verified`');
CALL swanstar_add_column('users', 'verified_by', 'INT UNSIGNED NULL DEFAULT NULL AFTER `verified_at`');
CALL swanstar_add_column('users', 'seller_type', 'VARCHAR(20) NOT NULL DEFAULT \'normal\' AFTER `merchant`');
CALL swanstar_add_column('users', 'seller_whatsapp', 'VARCHAR(64) NULL DEFAULT NULL AFTER `seller_type`');
CALL swanstar_add_column('users', 'seller_status', 'VARCHAR(20) NOT NULL DEFAULT \'active\' AFTER `seller_whatsapp`');
CALL swanstar_add_column('users', 'seller_parent_id', 'INT NULL DEFAULT NULL AFTER `seller_status`');
CALL swanstar_add_column('gift_transactions', 'quantity', 'INT NOT NULL DEFAULT 1 AFTER `gift_price`');

UPDATE `users`
SET `seller_type` = 'super', `seller_status` = 'active'
WHERE `merchant` = 1 AND (`seller_type` IS NULL OR `seller_type` = '' OR `seller_type` = 'normal');

-- Unique ID history is read by search and profile resolution.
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

-- Direct messages, delivery receipts, presence, and conversation metadata.
CALL swanstar_add_column('chat_messages', 'delivery_status', 'ENUM(\'sent\',\'delivered\',\'read\') NOT NULL DEFAULT \'sent\' AFTER `is_read`');
CALL swanstar_add_column('chat_messages', 'delivered_at', 'DATETIME NULL DEFAULT NULL AFTER `delivery_status`');
CALL swanstar_add_column('chat_messages', 'read_at', 'DATETIME NULL DEFAULT NULL AFTER `delivered_at`');
CALL swanstar_add_column('chat_messages', 'metadata', 'LONGTEXT NULL DEFAULT NULL AFTER `read_at`');
CALL swanstar_add_index('chat_messages', 'idx_delivery_status', 'INDEX `idx_delivery_status` (`delivery_status`)');
CALL swanstar_add_column('chat_conversations', 'user1_last_read_at', 'TIMESTAMP NULL DEFAULT NULL');
CALL swanstar_add_column('chat_conversations', 'user2_last_read_at', 'TIMESTAMP NULL DEFAULT NULL');

CREATE TABLE IF NOT EXISTS `chat_presence` (
    `user_id` INT NOT NULL,
    `is_online` TINYINT(1) NOT NULL DEFAULT 0,
    `status` VARCHAR(16) NOT NULL DEFAULT 'offline',
    `open_chatroom_id` INT DEFAULT NULL,
    `last_seen` DATETIME DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Assistant/admin inbox columns used by get_user_messages.php.
CALL swanstar_add_column('admin_messages', 'message_type', 'VARCHAR(50) NOT NULL DEFAULT \'system\' AFTER `admin_id`');
CALL swanstar_add_column('admin_messages', 'content', 'TEXT NULL DEFAULT NULL AFTER `title`');
CALL swanstar_add_column('admin_messages', 'image_path', 'TEXT NULL DEFAULT NULL AFTER `message`');
CALL swanstar_add_column('admin_messages', 'country', 'VARCHAR(100) NULL DEFAULT \'global\' AFTER `image_path`');
CALL swanstar_add_column('admin_messages', 'is_global', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER `country`');
CALL swanstar_add_column('admin_messages', 'target_user_id', 'INT NULL DEFAULT NULL AFTER `target_type`');
CALL swanstar_add_column('admin_messages', 'metadata', 'LONGTEXT NULL DEFAULT NULL AFTER `target_user_id`');
CALL swanstar_add_column('user_messages', 'message_id', 'INT NULL DEFAULT NULL AFTER `user_id`');

UPDATE `admin_messages`
SET `content` = `message`
WHERE (`content` IS NULL OR `content` = '') AND `message` IS NOT NULL;

ALTER TABLE `admin_messages` MODIFY COLUMN `message` TEXT NULL DEFAULT NULL;

UPDATE `admin_messages`
SET `message` = `content`
WHERE (`message` IS NULL OR `message` = '') AND `content` IS NOT NULL;

SET @copy_legacy_user_message_id = (
    SELECT IF(COUNT(*) = 1,
        'UPDATE `user_messages` SET `message_id` = `admin_message_id` WHERE `message_id` IS NULL AND `admin_message_id` IS NOT NULL',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'user_messages'
      AND COLUMN_NAME = 'admin_message_id'
);
PREPARE statement_value FROM @copy_legacy_user_message_id;
EXECUTE statement_value;
DEALLOCATE PREPARE statement_value;

-- Profile visitors: upgrade the old visited_at-only table in place.
CALL swanstar_add_column('profile_visitors', 'first_visited_at', 'TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP AFTER `visitor_user_id`');
CALL swanstar_add_column('profile_visitors', 'updated_at', 'TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `first_visited_at`');

SET @copy_legacy_visit_time = (
    SELECT IF(COUNT(*) = 1,
        'UPDATE `profile_visitors` SET `first_visited_at` = `visited_at`, `updated_at` = `visited_at` WHERE `visited_at` IS NOT NULL',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'profile_visitors'
      AND COLUMN_NAME = 'visited_at'
);
PREPARE statement_value FROM @copy_legacy_visit_time;
EXECUTE statement_value;
DEALLOCATE PREPARE statement_value;

DELETE older_row
FROM `profile_visitors` older_row
INNER JOIN `profile_visitors` keeper
    ON keeper.profile_user_id = older_row.profile_user_id
   AND keeper.visitor_user_id = older_row.visitor_user_id
   AND keeper.id < older_row.id;
CALL swanstar_add_index('profile_visitors', 'uniq_profile_visitor', 'UNIQUE INDEX `uniq_profile_visitor` (`profile_user_id`, `visitor_user_id`)');

-- Sticker compatibility endpoint expects upload metadata columns.
CALL swanstar_add_column('sticker_categories', 'category_name', 'VARCHAR(255) NOT NULL DEFAULT \'\' AFTER `id`');
CALL swanstar_add_column('sticker_categories', 'file_path', 'TEXT NULL AFTER `category_name`');
CALL swanstar_add_column('sticker_categories', 'original_filename', 'VARCHAR(255) NULL DEFAULT NULL AFTER `file_path`');
CALL swanstar_add_column('sticker_categories', 'mime_type', 'VARCHAR(191) NULL DEFAULT NULL AFTER `original_filename`');
CALL swanstar_add_column('sticker_categories', 'file_extension', 'VARCHAR(40) NULL DEFAULT NULL AFTER `mime_type`');
CALL swanstar_add_column('sticker_categories', 'file_size', 'BIGINT NOT NULL DEFAULT 0 AFTER `file_extension`');
CALL swanstar_add_column('sticker_categories', 'uploaded_by', 'INT NULL DEFAULT NULL AFTER `file_size`');
CALL swanstar_add_column('sticker_categories', 'updated_at', 'TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');

CALL swanstar_add_column('stickers', 'sticker_name', 'VARCHAR(255) NOT NULL DEFAULT \'\' AFTER `category_id`');
CALL swanstar_add_column('stickers', 'file_path', 'TEXT NULL AFTER `sticker_name`');
CALL swanstar_add_column('stickers', 'original_filename', 'VARCHAR(255) NULL DEFAULT NULL AFTER `file_path`');
CALL swanstar_add_column('stickers', 'mime_type', 'VARCHAR(191) NULL DEFAULT NULL AFTER `original_filename`');
CALL swanstar_add_column('stickers', 'file_extension', 'VARCHAR(40) NULL DEFAULT NULL AFTER `mime_type`');
CALL swanstar_add_column('stickers', 'file_size', 'BIGINT NOT NULL DEFAULT 0 AFTER `file_extension`');
CALL swanstar_add_column('stickers', 'uploaded_by', 'INT NULL DEFAULT NULL AFTER `file_size`');
CALL swanstar_add_column('stickers', 'updated_at', 'TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');

SET @copy_legacy_category_name = (
    SELECT IF(COUNT(*) = 1,
        'UPDATE `sticker_categories` SET `category_name` = `name` WHERE `category_name` = \'\' AND `name` IS NOT NULL',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sticker_categories' AND COLUMN_NAME = 'name'
);
PREPARE statement_value FROM @copy_legacy_category_name;
EXECUTE statement_value;
DEALLOCATE PREPARE statement_value;

SET @copy_legacy_sticker_fields = (
    SELECT IF(COUNT(*) = 2,
        'UPDATE `stickers` SET `sticker_name` = `name`, `file_path` = `image_url` WHERE (`sticker_name` = \'\' OR `file_path` IS NULL)',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'stickers'
      AND COLUMN_NAME IN ('name', 'image_url')
);
PREPARE statement_value FROM @copy_legacy_sticker_fields;
EXECUTE statement_value;
DEALLOCATE PREPARE statement_value;

-- Broadcast tables were originally created with unrelated legacy columns.
CALL swanstar_add_column('broadcast_message_settings', 'setting_key', 'VARCHAR(100) NULL DEFAULT NULL');
CALL swanstar_add_column('broadcast_message_settings', 'setting_value', 'TEXT NULL DEFAULT NULL');
CALL swanstar_add_column('broadcast_message_settings', 'updated_by', 'INT NULL DEFAULT NULL');
CALL swanstar_add_column('broadcast_message_settings', 'created_at', 'TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP');
CALL swanstar_add_index('broadcast_message_settings', 'uk_broadcast_setting_key', 'UNIQUE INDEX `uk_broadcast_setting_key` (`setting_key`)');

CALL swanstar_add_column('broadcast_messages', 'user_id', 'INT NULL DEFAULT NULL AFTER `id`');
CALL swanstar_add_column('broadcast_messages', 'coins_deducted', 'DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `message`');
CALL swanstar_add_column('broadcast_messages', 'sender_username', 'VARCHAR(255) NULL DEFAULT NULL');
CALL swanstar_add_column('broadcast_messages', 'sender_name', 'VARCHAR(255) NULL DEFAULT NULL');
CALL swanstar_add_column('broadcast_messages', 'sender_profile_url', 'TEXT NULL DEFAULT NULL');
CALL swanstar_add_column('broadcast_messages', 'country', 'VARCHAR(100) NULL DEFAULT NULL');
CALL swanstar_add_column('broadcast_messages', 'country_code', 'VARCHAR(10) NULL DEFAULT NULL');
CALL swanstar_add_column('broadcast_messages', 'room_id', 'INT NULL DEFAULT NULL');
CALL swanstar_add_column('broadcast_messages', 'status', 'VARCHAR(20) NOT NULL DEFAULT \'active\'');
CALL swanstar_add_column('broadcast_messages', 'updated_at', 'TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');

INSERT INTO `broadcast_message_settings` (`setting_key`, `setting_value`, `updated_by`)
SELECT 'broadcast_message_coin_deduction', '0', NULL
WHERE NOT EXISTS (
    SELECT 1 FROM `broadcast_message_settings`
    WHERE `setting_key` = 'broadcast_message_coin_deduction'
);

-- Agency manager fields used by country visibility and staff ownership queries.
CALL swanstar_add_column('agencies', 'created_by_admin_id', 'INT NULL DEFAULT NULL AFTER `user_id`');
CALL swanstar_add_column('agencies', 'created_by_role', 'VARCHAR(64) NULL DEFAULT NULL AFTER `created_by_admin_id`');
CALL swanstar_add_column('agencies', 'country', 'VARCHAR(100) NULL DEFAULT \'Global\' AFTER `agency_code`');
CALL swanstar_add_column('agencies', 'salary_host_zeroed', 'TINYINT(1) NOT NULL DEFAULT 0');
CALL swanstar_add_column('agencies', 'salary_agent_zeroed', 'TINYINT(1) NOT NULL DEFAULT 0');
CALL swanstar_add_column('agencies', 'salary_diamonds_zeroed', 'TINYINT(1) NOT NULL DEFAULT 0');
CALL swanstar_add_column('agencies', 'salary_zeroed_period', 'VARCHAR(16) NULL DEFAULT NULL');
CALL swanstar_add_index('agencies', 'idx_agencies_country', 'INDEX `idx_agencies_country` (`country`)');

-- Replace legacy Sukoon app-version defaults without overwriting real custom Big Star values.
UPDATE `app_settings`
SET `setting_value` = 'A new version of Big Star is available. Please update to continue.'
WHERE `setting_key` = 'app_version_message'
  AND LOWER(`setting_value`) LIKE '%sukoon%';

UPDATE `app_settings`
SET `setting_value` = 'https://swanstarvoice.online/apk/'
WHERE `setting_key` = 'app_version_store_url'
  AND (LOWER(`setting_value`) LIKE '%sukoon%' OR LOWER(`setting_value`) LIKE '%pakbyte%');

-- Agency salary payouts audit log
CREATE TABLE IF NOT EXISTS `agency_salary_payouts` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `agency_id` INT NOT NULL,
    `owner_user_id` INT NOT NULL,
    `period_ym` VARCHAR(16) NOT NULL,
    `agent_salary_usd` DECIMAL(18,2) NOT NULL DEFAULT 0,
    `diamonds_credited` DECIMAL(18,2) NOT NULL DEFAULT 0,
    `this_month_diamonds` BIGINT NOT NULL DEFAULT 0,
    `message_ok` TINYINT(1) NOT NULL DEFAULT 0,
    `agent_zeroed` TINYINT(1) NOT NULL DEFAULT 0,
    `dry_run` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_agency_period_live` (`agency_id`, `period_ym`, `dry_run`),
    KEY `idx_period` (`period_ym`),
    KEY `idx_owner` (`owner_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Room weekly level system tables
CREATE TABLE IF NOT EXISTS `room_weekly_level_config` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `level_number` INT NOT NULL UNIQUE,
    `name` VARCHAR(100) NOT NULL,
    `min_gift_coins` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `min_game_wins` INT NOT NULL DEFAULT 0,
    `reward_type` VARCHAR(50) NOT NULL DEFAULT 'gold',
    `reward_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `reward_description` TEXT,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `room_weekly_owner_reward_rules` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `level_number` INT NOT NULL,
    `reward_slot` VARCHAR(50) NOT NULL,
    `icon_url` VARCHAR(255) DEFAULT NULL,
    `duration_days` INT NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_owner_lvl_slot` (`level_number`, `reward_slot`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `room_weekly_contribution_reward_rules` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `level_number` INT NOT NULL,
    `reward_slot` VARCHAR(50) NOT NULL,
    `icon_url` VARCHAR(255) DEFAULT NULL,
    `duration_days` INT NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_contrib_lvl_slot` (`level_number`, `reward_slot`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `room_weekly_progress` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `room_id` INT NOT NULL,
    `week_start` DATE NOT NULL,
    `week_end` DATE NOT NULL,
    `gift_coins` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `game_wins` INT NOT NULL DEFAULT 0,
    `current_level` INT NOT NULL DEFAULT 1,
    `is_finalized` TINYINT(1) NOT NULL DEFAULT 0,
    `rewards_distributed` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_room_week` (`room_id`, `week_start`),
    INDEX `idx_week_level` (`week_start`, `current_level`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `room_weekly_reward_log` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `room_id` INT NOT NULL,
    `user_id` INT NOT NULL,
    `week_start` DATE NOT NULL,
    `level_reached` INT NOT NULL DEFAULT 1,
    `reward_type` VARCHAR(50) NOT NULL,
    `reward_amount` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_rwl_room_week_type` (`room_id`, `week_start`, `reward_type`),
    INDEX `idx_rwl_log` (`room_id`, `week_start`, `reward_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `room_weekly_reward_cancels` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `room_id` INT NOT NULL,
    `week_start` DATE NOT NULL,
    `reason` VARCHAR(255) DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_cancel_room_week` (`room_id`, `week_start`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `room_reward_ledger` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `room_id` INT NOT NULL,
    `gift_transaction_id` BIGINT NULL,
    `receiver_backup` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `owner_weekly_pool` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `week_start` DATE NOT NULL,
    `week_end` DATE NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_room_reward_gift` (`gift_transaction_id`),
    INDEX `idx_room_reward_week` (`room_id`, `week_start`, `week_end`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- HivePlay game idempotency and transaction archive tables
CREATE TABLE IF NOT EXISTS `hiveplay_order_claims` (
    `order_id` VARCHAR(191) NOT NULL,
    `user_id` INT NOT NULL,
    `currency_diff` BIGINT NOT NULL DEFAULT 0,
    `balance_after` BIGINT NOT NULL,
    `client_balance` INT NOT NULL,
    `game_id` VARCHAR(64) DEFAULT NULL,
    `room_id` VARCHAR(128) DEFAULT NULL,
    `game_round_id` VARCHAR(128) DEFAULT NULL,
    `diff_msg` VARCHAR(64) DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`order_id`),
    KEY `idx_hp_claims_user` (`user_id`),
    KEY `idx_hp_claims_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hiveplay_transactions_archive` LIKE `hiveplay_transactions`;

DROP PROCEDURE IF EXISTS `swanstar_add_index`;
DROP PROCEDURE IF EXISTS `swanstar_add_column`;
