-- VIP System schema (fresh tables)
-- Run this file manually on staging/production if tables are missing:
--   mysql -u USER -p DATABASE < public/vip_system_schema.sql

CREATE TABLE IF NOT EXISTS vip_levels_config (
    vip_level TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    price DECIMAL(16,2) NOT NULL DEFAULT 0.00,
    daily_coins INT UNSIGNED NOT NULL DEFAULT 0,
    duration_days INT UNSIGNED NOT NULL DEFAULT 30,
    profile_frame VARCHAR(255) DEFAULT NULL,
    profile_card_style VARCHAR(255) DEFAULT NULL,
    vehicle_effect VARCHAR(255) DEFAULT NULL,
    chat_bubble VARCHAR(255) DEFAULT NULL,
    vip_badge VARCHAR(255) DEFAULT NULL,
    background VARCHAR(255) DEFAULT NULL,
    entry_effect VARCHAR(255) DEFAULT NULL,
    frames VARCHAR(255) DEFAULT NULL,
    medals VARCHAR(255) DEFAULT NULL,
    mic_outer_frame VARCHAR(255) DEFAULT NULL,
    profile_header VARCHAR(255) DEFAULT NULL,
    tags VARCHAR(255) DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS user_vips (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    vip_level TINYINT UNSIGNED NOT NULL,
    starts_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    granted_by_admin BIGINT UNSIGNED DEFAULT NULL,
    grant_note VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_user_active (user_id, is_active),
    INDEX idx_user_expires (user_id, expires_at),
    INDEX idx_vip_level (vip_level)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS vip_daily_rewards (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    vip_level TINYINT UNSIGNED NOT NULL,
    reward_date DATE NOT NULL,
    coins_granted INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_user_reward_date (user_id, reward_date),
    INDEX idx_reward_date (reward_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS vip_media_assets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    vip_level TINYINT UNSIGNED NOT NULL,
    media_type ENUM('svga', 'mp4') NOT NULL,
    media_url VARCHAR(512) NOT NULL,
    title VARCHAR(100) DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by_admin BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_vip_media (vip_level, media_type, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO vip_levels_config
    (vip_level, price, daily_coins, duration_days, profile_frame, profile_card_style, vehicle_effect, chat_bubble, vip_badge)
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
    vip_level = vip_level;
