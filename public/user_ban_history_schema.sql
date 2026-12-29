-- =============================================================
-- user_ban_history  — Big Star ban audit log table
-- Run on production: mysql swanstar_api < user_ban_history_schema.sql
-- Safe to run multiple times (CREATE TABLE IF NOT EXISTS).
-- =============================================================

CREATE TABLE IF NOT EXISTS `user_ban_history` (
    `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`        INT             NOT NULL,
    `banned_by`      INT             NULL DEFAULT NULL COMMENT 'admin panel id or app users.id of actor',
    `ban_type`       VARCHAR(32)     NOT NULL DEFAULT 'account_ban' COMMENT 'account_ban | global_ban | room_ban',
    `ban_duration`   VARCHAR(32)     NOT NULL DEFAULT 'permanent'   COMMENT '1hour | 1day | 3days | 7days | 1month | permanent',
    `ban_expires_at` DATETIME        NULL DEFAULT NULL,
    `ban_reason`     VARCHAR(500)    NULL DEFAULT NULL,
    `room_id`        INT             NULL DEFAULT NULL COMMENT 'set for room_ban type only',
    `is_active`      TINYINT(1)      NOT NULL DEFAULT 1,
    `unbanned_at`    DATETIME        NULL DEFAULT NULL,
    `unbanned_by`    INT             NULL DEFAULT NULL,
    `unban_reason`   VARCHAR(500)    NULL DEFAULT NULL,
    `created_at`     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (`id`),
    KEY `idx_ubh_user_id`     (`user_id`),
    KEY `idx_ubh_banned_by`   (`banned_by`),
    KEY `idx_ubh_active`      (`is_active`),
    KEY `idx_ubh_user_active` (`user_id`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Audit log of all account and room bans';
