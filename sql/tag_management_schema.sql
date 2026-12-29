-- ======================================================================
-- StarChat Ecosystem: Tag Management System Database Migration
-- Supports: Love Star, Big Star, Fairy Star, Flex Star & Sister Projects
-- ======================================================================

-- 1. Ensure user_tags.tag_image column exists
SET @exist := (SELECT COUNT(*) FROM information_schema.COLUMNS 
    WHERE TABLE_SCHEMA = DATABASE() 
    AND TABLE_NAME = 'user_tags' 
    AND COLUMN_NAME = 'tag_image');
SET @query := IF(@exist = 0, 'ALTER TABLE `user_tags` ADD COLUMN `tag_image` VARCHAR(500) NULL DEFAULT NULL;', 'SELECT "user_tags.tag_image already exists";');
PREPARE stmt FROM @query;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2. Create master `tags` catalog table
CREATE TABLE IF NOT EXISTS `tags` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `tag_name` VARCHAR(100) NOT NULL,
    `tag_image` VARCHAR(500) DEFAULT NULL,
    `tag_color` VARCHAR(30) DEFAULT '#4EA5DE',
    `display_order` INT NOT NULL DEFAULT 0,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_tag_name` (`tag_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Seed official standard tags with badge images
INSERT INTO `tags` (`tag_name`, `tag_image`, `tag_color`, `display_order`) VALUES
('Admin', 'uploads/user_tags/tag_Admin_1794989260_0efd6c.png', '#4EA5DE', 1),
('Agency', 'uploads/user_tags/tag_Agency_1794989358_ef10b6.png', '#4EA5DE', 2),
('Assistant', 'uploads/user_tags/tag_Assistant_1794989385_4e5c51.png', '#4EA5DE', 3),
('Bd', 'uploads/user_tags/tag_Bd_1794989407_1cb241.png', '#4EA5DE', 4),
('Bd leader', 'uploads/user_tags/tag_Bd_leader_1794989502_9089a8.png', '#4EA5DE', 5),
('Coin seller', 'uploads/user_tags/tag_Coin_seller_1794989473_08d2a0.png', '#4EA5DE', 6),
('Cs', 'uploads/user_tags/tag_Cs_1794989445_b28a09.png', '#4EA5DE', 7),
('Global coin seller', 'uploads/user_tags/tag_Global_coin_seller_1794991053_448467.png', '#4EA5DE', 8),
('Host', 'uploads/user_tags/tag_Host_1794989426_5ce7a2.png', '#4EA5DE', 9),
('Love Star', 'uploads/user_tags/tag_Love_Star_1794990604_6d36c4.png', '#4EA5DE', 10),
('Swan Star', 'uploads/user_tags/tag_Love_Star_1794990604_6d36c4.png', '#4EA5DE', 11),
('Flex Star', 'uploads/user_tags/tag_Love_Star_1794990604_6d36c4.png', '#4EA5DE', 12),
('Fairy Star', 'uploads/user_tags/tag_Love_Star_1794990604_6d36c4.png', '#4EA5DE', 13),
('Manger', 'uploads/user_tags/tag_Manger_1794989731_2a0c6b.png', '#4EA5DE', 14),
('Manager', 'uploads/user_tags/tag_Manger_1794989731_2a0c6b.png', '#4EA5DE', 14),
('Official', 'uploads/user_tags/tag_Official_1794990575_a13d4e.png', '#4EA5DE', 15),
('South Asia manager', 'uploads/user_tags/tag_South_Asia_manager_1794990552_8a45ae.png', '#4EA5DE', 16),
('Super ADmin', 'uploads/user_tags/tag_Super_ADmin_1794989559_06d29e.png', '#4EA5DE', 17),
('Super seller', 'uploads/user_tags/tag_Super_seller_1794989586_34f8f0.png', '#4EA5DE', 18)
ON DUPLICATE KEY UPDATE `tag_image` = VALUES(`tag_image`), `tag_color` = VALUES(`tag_color`);

-- 4. Automatically populate missing tag_image in user_tags from tags catalog
UPDATE `user_tags` ut
JOIN `tags` t ON CONVERT(ut.tag_name USING utf8mb4) = CONVERT(t.tag_name USING utf8mb4)
SET ut.tag_image = t.tag_image
WHERE (ut.tag_image IS NULL OR ut.tag_image = '')
  AND t.tag_image IS NOT NULL AND t.tag_image != '';

-- 5. Backfill alias variants with badges
UPDATE `user_tags` SET `tag_image` = 'uploads/user_tags/tag_Super_ADmin_1794989559_06d29e.png' WHERE LOWER(REPLACE(tag_name, '_', ' ')) IN ('super admin') AND (tag_image IS NULL OR tag_image = '');
UPDATE `user_tags` SET `tag_image` = 'uploads/user_tags/tag_Admin_1794989260_0efd6c.png' WHERE LOWER(REPLACE(tag_name, '_', ' ')) IN ('admin') AND (tag_image IS NULL OR tag_image = '');
UPDATE `user_tags` SET `tag_image` = 'uploads/user_tags/tag_Host_1794989426_5ce7a2.png' WHERE LOWER(REPLACE(tag_name, '_', ' ')) IN ('host', 'senior host', 'official host', 'super host') AND (tag_image IS NULL OR tag_image = '');
UPDATE `user_tags` SET `tag_image` = 'uploads/user_tags/tag_Coin_seller_1794989473_08d2a0.png' WHERE LOWER(REPLACE(tag_name, '_', ' ')) IN ('coin seller', 'coins seller', 'official coin seller', 'official coins seller') AND (tag_image IS NULL OR tag_image = '');
UPDATE `user_tags` SET `tag_image` = 'uploads/user_tags/tag_Agency_1794989358_ef10b6.png' WHERE LOWER(REPLACE(tag_name, '_', ' ')) IN ('agency', 'agency owner', 'super agency') AND (tag_image IS NULL OR tag_image = '');
UPDATE `user_tags` SET `tag_image` = 'uploads/user_tags/tag_Bd_1794989407_1cb241.png' WHERE LOWER(REPLACE(tag_name, '_', ' ')) IN ('bd', 'bd admin') AND (tag_image IS NULL OR tag_image = '');
UPDATE `user_tags` SET `tag_image` = 'uploads/user_tags/tag_Bd_leader_1794989502_9089a8.png' WHERE LOWER(REPLACE(tag_name, '_', ' ')) IN ('bd leader') AND (tag_image IS NULL OR tag_image = '');
UPDATE `user_tags` SET `tag_image` = 'uploads/user_tags/tag_Manger_1794989731_2a0c6b.png' WHERE LOWER(REPLACE(tag_name, '_', ' ')) IN ('manager', 'manger', 'pakistan manager', 'india manager', 'gulf manager') AND (tag_image IS NULL OR tag_image = '');
UPDATE `user_tags` SET `tag_image` = 'uploads/user_tags/tag_Cs_1794989445_b28a09.png' WHERE LOWER(REPLACE(tag_name, '_', ' ')) IN ('cs', 'official cs') AND (tag_image IS NULL OR tag_image = '');
UPDATE `user_tags` SET `tag_image` = 'uploads/user_tags/tag_Official_1794990575_a13d4e.png' WHERE LOWER(REPLACE(tag_name, '_', ' ')) IN ('official', 'global official') AND (tag_image IS NULL OR tag_image = '');
UPDATE `user_tags` SET `tag_image` = 'uploads/user_tags/tag_Global_coin_seller_1794991053_448467.png' WHERE LOWER(REPLACE(tag_name, '_', ' ')) IN ('global coin seller') AND (tag_image IS NULL OR tag_image = '');
UPDATE `user_tags` SET `tag_image` = 'uploads/user_tags/tag_South_Asia_manager_1794990552_8a45ae.png' WHERE LOWER(REPLACE(tag_name, '_', ' ')) IN ('south asia manager') AND (tag_image IS NULL OR tag_image = '');
UPDATE `user_tags` SET `tag_image` = 'uploads/user_tags/tag_Super_seller_1794989586_34f8f0.png' WHERE LOWER(REPLACE(tag_name, '_', ' ')) IN ('super seller') AND (tag_image IS NULL OR tag_image = '');
UPDATE `user_tags` SET `tag_image` = 'uploads/user_tags/tag_Assistant_1794989385_4e5c51.png' WHERE LOWER(REPLACE(tag_name, '_', ' ')) IN ('assistant') AND (tag_image IS NULL OR tag_image = '');
