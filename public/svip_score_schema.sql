-- SVIP Score System Schema
-- Adds independent score tracking on users and a full audit ledger.

DROP PROCEDURE IF EXISTS add_svip_score_column;
DELIMITER //
CREATE PROCEDURE add_svip_score_column()
BEGIN
    IF NOT EXISTS (
        SELECT * FROM information_schema.COLUMNS 
        WHERE TABLE_SCHEMA = DATABASE() 
        AND TABLE_NAME = 'users' 
        AND COLUMN_NAME = 'svip_score'
    ) THEN
        ALTER TABLE users ADD COLUMN svip_score BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER svip_level;
    END IF;
END //
DELIMITER ;
CALL add_svip_score_column();
DROP PROCEDURE add_svip_score_column;

CREATE TABLE IF NOT EXISTS svip_score_ledger (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    amount BIGINT NOT NULL,
    balance_after BIGINT UNSIGNED NOT NULL,
    source_type VARCHAR(50) NOT NULL,
    source_id VARCHAR(100) DEFAULT NULL,
    description VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_user_id (user_id),
    KEY idx_source_type (source_type),
    KEY idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
