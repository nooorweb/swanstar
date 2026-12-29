-- Lucky Bag feature – run once against the `swanstar_api` database (see config.php)
-- 80% of bag value is split among clickers; 20% is retained on the platform when there are clickers.
-- If no one clicks, the full amount is refunded to the sender (gold wallet).

CREATE TABLE IF NOT EXISTS `lucky_bags` (
  `id` int NOT NULL AUTO_INCREMENT,
  `public_bag_id` varchar(64) NOT NULL,
  `room_id` int NOT NULL,
  `owner_user_id` int NOT NULL,
  `amount` decimal(20,2) NOT NULL,
  `max_participants` int NOT NULL,
  `status` enum('active','completed') NOT NULL DEFAULT 'active',
  `started_at` datetime NOT NULL,
  `ended_at` datetime DEFAULT NULL,
  `click_count` int NOT NULL DEFAULT 0,
  `distributed_gold` decimal(20,2) DEFAULT NULL,
  `platform_retained` decimal(20,2) DEFAULT NULL,
  `refund_amount` decimal(20,2) DEFAULT NULL,
  `winner_user_id` int DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_bag_id` (`public_bag_id`),
  KEY `room_id` (`room_id`),
  KEY `owner_user_id` (`owner_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `lucky_bag_entries` (
  `id` int NOT NULL AUTO_INCREMENT,
  `lucky_bag_id` int NOT NULL,
  `user_id` int NOT NULL,
  `gold_awarded` decimal(20,2) NOT NULL DEFAULT 0.00,
  `is_announced_winner` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `lucky_bag_id` (`lucky_bag_id`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
