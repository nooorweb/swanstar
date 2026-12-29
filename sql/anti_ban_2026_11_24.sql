-- Idempotent migration. Run with scripts/db.ps1; no runtime DDL.
SET @new_anti_ban = NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'anti_ban');
SET @ddl = IF(@new_anti_ban, 'ALTER TABLE users ADD COLUMN anti_ban TINYINT(1) NOT NULL DEFAULT 0', 'SELECT 1');
PREPARE anti_ban_migration FROM @ddl;
EXECUTE anti_ban_migration;
DEALLOCATE PREPARE anti_ban_migration;
SET @ddl = IF(NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'anti_ban_set_by'), 'ALTER TABLE users ADD COLUMN anti_ban_set_by INT NULL', 'SELECT 1');
PREPARE anti_ban_migration FROM @ddl;
EXECUTE anti_ban_migration;
DEALLOCATE PREPARE anti_ban_migration;
SET @ddl = IF(NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'anti_ban_set_at'), 'ALTER TABLE users ADD COLUMN anti_ban_set_at DATETIME NULL', 'SELECT 1');
PREPARE anti_ban_migration FROM @ddl;
EXECUTE anti_ban_migration;
DEALLOCATE PREPARE anti_ban_migration;
UPDATE users SET anti_ban = room_kick_ban_protected, anti_ban_set_by = room_kick_ban_protected_by, anti_ban_set_at = room_kick_ban_protected_at WHERE @new_anti_ban = 1 AND room_kick_ban_protected = 1;
DELETE k FROM room_kickouts k JOIN users u ON u.id = k.user_id WHERE u.anti_ban = 1;
UPDATE user_bans b JOIN users u ON u.id = b.user_id SET b.is_active = 0, b.banned_until = NOW(), b.unbanned_at = NOW(), b.unbanned_by = u.anti_ban_set_by WHERE u.anti_ban = 1 AND (b.is_active = 1 OR b.banned_until > NOW() OR b.banned_until IS NULL);
UPDATE room_blocked_users b JOIN users u ON u.id = b.user_id SET b.is_active = 0, b.expires_at = NOW() WHERE u.anti_ban = 1 AND (b.is_active = 1 OR b.expires_at > NOW() OR b.expires_at IS NULL);
