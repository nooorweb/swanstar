-- Private Red Envelope Schema Migration
-- Table for tracking private red envelopes in 1:1 chat rooms

CREATE TABLE IF NOT EXISTS `private_red_envelopes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `message_id` INT DEFAULT NULL,
  `chatroom_id` INT DEFAULT NULL,
  `sender_id` INT NOT NULL,
  `receiver_id` INT NOT NULL,
  `amount` BIGINT NOT NULL,
  `receiver_amount` BIGINT NOT NULL,
  `fee_amount` BIGINT NOT NULL,
  `status` ENUM('pending', 'accepted', 'declined', 'expired') NOT NULL DEFAULT 'pending',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` DATETIME NOT NULL,
  `accepted_at` DATETIME DEFAULT NULL,
  `resolved_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_sender_id` (`sender_id`),
  KEY `idx_receiver_id` (`receiver_id`),
  KEY `idx_chatroom_id` (`chatroom_id`),
  KEY `idx_message_id` (`message_id`),
  KEY `idx_status_expires_at` (`status`, `expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Widen message_type in chat_messages if necessary to allow custom types ('red_envelope', 'red_envelope_notice')
ALTER TABLE `chat_messages` MODIFY COLUMN `message_type` VARCHAR(64) NOT NULL DEFAULT 'text';

