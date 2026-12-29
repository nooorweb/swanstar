-- Big Star: Review Rewards Schema
-- Creates review_reward_submissions table and adds required columns if missing.

CREATE TABLE IF NOT EXISTS `review_reward_submissions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `review_text` TEXT NOT NULL,
    `whatsapp_number` VARCHAR(32) NULL,
    `screenshot_path` VARCHAR(500) NOT NULL,
    `status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    `coins_awarded` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
    `admin_note` TEXT NULL,
    `reviewed_by` INT NULL,
    `reviewed_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_rr_user` (`user_id`),
    INDEX `idx_rr_status` (`status`),
    INDEX `idx_rr_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
