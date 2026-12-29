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
