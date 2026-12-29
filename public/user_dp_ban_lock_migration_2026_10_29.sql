-- User Profile DP Ban Lock Migration
-- Adds user-level columns to track DP upload/update ban state

ALTER TABLE users ADD COLUMN is_profile_dp_banned TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE users ADD COLUMN profile_dp_ban_reason VARCHAR(500) DEFAULT NULL;
ALTER TABLE users ADD COLUMN profile_dp_banned_at DATETIME DEFAULT NULL;
ALTER TABLE users ADD COLUMN profile_dp_banned_by INT DEFAULT NULL;
ALTER TABLE users ADD COLUMN profile_dp_unbanned_at DATETIME DEFAULT NULL;
ALTER TABLE users ADD COLUMN profile_dp_unbanned_by INT DEFAULT NULL;
ALTER TABLE users ADD INDEX idx_users_profile_dp_banned (is_profile_dp_banned);
