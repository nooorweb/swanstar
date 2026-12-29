-- SVIP System schema (Super VIP - parallel to VIP)
-- Run this file manually in your database: swanstar_api

CREATE TABLE IF NOT EXISTS svip_levels_config (
    svip_level TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    points_required BIGINT UNSIGNED NOT NULL DEFAULT 0,
    price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    daily_coins INT UNSIGNED NOT NULL DEFAULT 0,
    duration_days INT UNSIGNED NOT NULL DEFAULT 30,
    min_exp BIGINT UNSIGNED NOT NULL DEFAULT 0,
    max_exp BIGINT UNSIGNED NOT NULL DEFAULT 0,
    profile_frame VARCHAR(255) DEFAULT NULL,
    profile_card_style VARCHAR(255) DEFAULT NULL,
    vehicle_effect VARCHAR(255) DEFAULT NULL,
    chat_bubble VARCHAR(255) DEFAULT NULL,
    svip_badge VARCHAR(255) DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS user_svips (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    svip_level TINYINT UNSIGNED NOT NULL,
    starts_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    granted_by_admin BIGINT UNSIGNED DEFAULT NULL,
    grant_note VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_user_active (user_id, is_active),
    INDEX idx_user_expires (user_id, expires_at),
    INDEX idx_svip_level (svip_level)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS user_svip_equipment (
    user_id BIGINT UNSIGNED NOT NULL,
    slot VARCHAR(32) NOT NULL,
    equipped TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, slot),
    INDEX idx_svip_equipment_slot (slot, equipped)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS svip_daily_rewards (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    svip_level TINYINT UNSIGNED NOT NULL,
    reward_date DATE NOT NULL,
    coins_granted INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_user_reward_date (user_id, reward_date),
    INDEX idx_reward_date (reward_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS svip_media_assets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    svip_level TINYINT UNSIGNED NOT NULL,
    media_type ENUM('svga', 'mp4') NOT NULL,
    media_url VARCHAR(512) NOT NULL,
    title VARCHAR(100) DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by_admin BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_svip_media (svip_level, media_type, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO svip_levels_config
    (svip_level, points_required, price, daily_coins, duration_days, min_exp, max_exp, profile_frame, profile_card_style, vehicle_effect, chat_bubble, svip_badge, is_active)
VALUES
    (1, 600, 600.00, 6000, 30, 0, 599999, 'svip1_frame', 'svip1_card', 'svip1_entry', 'svip1_bubble', 'svip1_badge', 1),
    (2, 1200, 1200.00, 10000, 30, 600000, 1199999, 'svip2_frame', 'svip2_card', 'svip2_entry', 'svip2_bubble', 'svip2_badge', 1),
    (3, 2400, 2400.00, 16000, 30, 1200000, 2399999, 'svip3_frame', 'svip3_card', 'svip3_entry', 'svip3_bubble', 'svip3_badge', 1),
    (4, 4800, 4800.00, 24000, 30, 2400000, 4799999, 'svip4_frame', 'svip4_card', 'svip4_entry', 'svip4_bubble', 'svip4_badge', 1),
    (5, 9600, 9600.00, 34000, 30, 4800000, 9599999, 'svip5_frame', 'svip5_card', 'svip5_entry', 'svip5_bubble', 'svip5_badge', 1),
    (6, 19200, 19200.00, 46000, 30, 9600000, 19199999, 'svip6_frame', 'svip6_card', 'svip6_entry', 'svip6_bubble', 'svip6_badge', 1),
    (7, 38400, 38400.00, 60000, 30, 19200000, 38399999, 'svip7_frame', 'svip7_card', 'svip7_entry', 'svip7_bubble', 'svip7_badge', 1),
    (8, 76800, 76800.00, 80000, 30, 38400000, 999999999999, 'svip8_frame', 'svip8_card', 'svip8_entry', 'svip8_bubble', 'svip8_badge', 1)
ON DUPLICATE KEY UPDATE
    points_required = VALUES(points_required),
    price = VALUES(price),
    daily_coins = VALUES(daily_coins),
    duration_days = VALUES(duration_days),
    min_exp = VALUES(min_exp),
    max_exp = VALUES(max_exp),
    profile_frame = VALUES(profile_frame),
    profile_card_style = VALUES(profile_card_style),
    vehicle_effect = VALUES(vehicle_effect),
    chat_bubble = VALUES(chat_bubble),
    svip_badge = VALUES(svip_badge),
    is_active = VALUES(is_active);
