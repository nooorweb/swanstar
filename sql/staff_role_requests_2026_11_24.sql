-- Pending consent is separate from user_roles. Safe to apply repeatedly.
SET SESSION lock_wait_timeout = 5;
CREATE TABLE IF NOT EXISTS staff_role_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    actor_user_id INT NOT NULL,
    target_user_id INT NOT NULL,
    actor_role VARCHAR(32) NOT NULL,
    role VARCHAR(32) NOT NULL,
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    pending_message_id INT NULL,
    sent_message_id INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    responded_at DATETIME NULL,
    pending_slot TINYINT GENERATED ALWAYS AS (IF(status = 'pending', 1, NULL)) STORED,
    UNIQUE KEY unique_pending (actor_user_id, target_user_id, role, pending_slot),
    INDEX idx_target_status (target_user_id, status),
    INDEX idx_actor_status (actor_user_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
