-- Rooms-Tab Launch Popup Banners schema
-- Run once against swanstar_api:
--   mysql -u root -p swanstar_api < public/rooms_launch_banners_schema.sql
--
-- This table is separate from:
--   `banners`       (Home small carousel — get_user_banners.php)
--   `home_banners`  (Home splash slider — get_home_banners.php)

CREATE TABLE IF NOT EXISTS `rooms_launch_banners` (
    `id`           INT            AUTO_INCREMENT PRIMARY KEY,
    `title`        VARCHAR(255)   NULL              COMMENT 'Display title for admin; not shown in app popup',
    `image_path`   TEXT           NOT NULL          COMMENT 'Absolute https URL or site-relative path (e.g. uploads/banners/foo.webp)',
    `redirect_url` TEXT           NULL              COMMENT 'Page opened in WebView on card tap. Aliases: link, web_url, h5_url',
    `country`      VARCHAR(100)   NULL DEFAULT 'Global'
                                                    COMMENT 'Global/all/empty = everyone; otherwise match user country',
    `sort_order`   INT            NOT NULL DEFAULT 0 COMMENT 'Left-to-right display order, lowest first',
    `is_active`    TINYINT(1)     NOT NULL DEFAULT 1 COMMENT '1 = visible, 0 = hidden',
    `created_at`   DATETIME       DEFAULT CURRENT_TIMESTAMP,
    `updated_at`   DATETIME       DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_active_sort` (`is_active`, `sort_order`),
    INDEX `idx_country`     (`country`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sample row (delete or update before going live):
-- INSERT INTO `rooms_launch_banners` (title, image_path, redirect_url, country, sort_order, is_active)
-- VALUES ('Invite Friends', 'https://swanstarvoice.online/uploads/banners/invite.webp',
--         'https://swanstarvoice.online/api-h5/invite', 'Global', 1, 1);
