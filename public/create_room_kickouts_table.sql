-- Create room_kickouts table for time-based room kickouts
CREATE TABLE IF NOT EXISTS `room_kickouts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `room_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `kicked_by` int(11) NOT NULL COMMENT 'User ID of the room host who kicked the user',
  `duration` varchar(20) NOT NULL COMMENT 'Duration: 5min, 30min, 1hour, 24hours',
  `expires_at` datetime NOT NULL COMMENT 'When the kickout expires',
  `kicked_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'When the user was kicked',
  PRIMARY KEY (`id`),
  KEY `idx_room_user` (`room_id`, `user_id`),
  KEY `idx_expires_at` (`expires_at`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_room_id` (`room_id`),
  CONSTRAINT `fk_room_kickouts_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_room_kickouts_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_room_kickouts_kicked_by` FOREIGN KEY (`kicked_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create index for faster lookups of active kickouts
CREATE INDEX `idx_active_kickouts` ON `room_kickouts` (`room_id`, `user_id`, `expires_at`);
