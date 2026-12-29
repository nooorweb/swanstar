-- ============================================================
-- Seed: Test banner for Rooms-Tab Launch Popup
-- Run this on the production server against swanstar_api:
--   mysql -u root -p swanstar_api < public/seed_rooms_launch_banner_test.sql
-- ============================================================

-- 1. Make sure the table exists (idempotent)
CREATE TABLE IF NOT EXISTS `rooms_launch_banners` (
    `id`           INT            AUTO_INCREMENT PRIMARY KEY,
    `title`        VARCHAR(255)   NULL,
    `image_path`   TEXT           NOT NULL,
    `redirect_url` TEXT           NULL,
    `country`      VARCHAR(100)   NULL DEFAULT 'Global',
    `sort_order`   INT            NOT NULL DEFAULT 0,
    `is_active`    TINYINT(1)     NOT NULL DEFAULT 1,
    `created_at`   DATETIME       DEFAULT CURRENT_TIMESTAMP,
    `updated_at`   DATETIME       DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_active_sort` (`is_active`, `sort_order`),
    INDEX `idx_country`     (`country`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Insert test banner (safe: only inserts if no active banners exist yet)
INSERT INTO `rooms_launch_banners` (`title`, `image_path`, `redirect_url`, `country`, `sort_order`, `is_active`)
SELECT
    'Welcome to Big Star',
    'https://swanstarvoice.online/admin/src/assets/banners/rooms_popup_test_banner.jpg',
    'https://swanstarvoice.online',
    'Global',
    1,
    1
WHERE NOT EXISTS (
    SELECT 1 FROM `rooms_launch_banners` WHERE `is_active` = 1
);

-- 3. Show result
SELECT id, title, LEFT(image_path, 60) AS image_path, country, is_active FROM `rooms_launch_banners`;
