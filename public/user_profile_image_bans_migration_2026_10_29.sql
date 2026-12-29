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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
