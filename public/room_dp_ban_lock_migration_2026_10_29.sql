-- Room DP Ban Lock Migration
-- Adds persistent per-room picture locks linked to room_profile_image_bans.
-- Safe to run repeatedly on MySQL 8.x.

DELIMITER $$

DROP PROCEDURE IF EXISTS migrate_room_dp_ban_lock$$
CREATE PROCEDURE migrate_room_dp_ban_lock()
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rooms' AND COLUMN_NAME = 'is_room_dp_banned') THEN
        ALTER TABLE rooms ADD COLUMN is_room_dp_banned TINYINT(1) NOT NULL DEFAULT 0 AFTER room_profile;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rooms' AND COLUMN_NAME = 'room_dp_ban_id') THEN
        ALTER TABLE rooms ADD COLUMN room_dp_ban_id BIGINT UNSIGNED DEFAULT NULL AFTER is_room_dp_banned;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rooms' AND COLUMN_NAME = 'room_dp_ban_reason') THEN
        ALTER TABLE rooms ADD COLUMN room_dp_ban_reason VARCHAR(500) DEFAULT NULL AFTER room_dp_ban_id;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rooms' AND COLUMN_NAME = 'room_dp_banned_at') THEN
        ALTER TABLE rooms ADD COLUMN room_dp_banned_at DATETIME DEFAULT NULL AFTER room_dp_ban_reason;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rooms' AND COLUMN_NAME = 'room_dp_banned_by') THEN
        ALTER TABLE rooms ADD COLUMN room_dp_banned_by INT DEFAULT NULL AFTER room_dp_banned_at;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rooms' AND COLUMN_NAME = 'room_dp_unbanned_at') THEN
        ALTER TABLE rooms ADD COLUMN room_dp_unbanned_at DATETIME DEFAULT NULL AFTER room_dp_banned_by;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rooms' AND COLUMN_NAME = 'room_dp_unbanned_by') THEN
        ALTER TABLE rooms ADD COLUMN room_dp_unbanned_by INT DEFAULT NULL AFTER room_dp_unbanned_at;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rooms' AND INDEX_NAME = 'idx_rooms_dp_banned') THEN
        ALTER TABLE rooms ADD INDEX idx_rooms_dp_banned (is_room_dp_banned, room_dp_ban_id);
    END IF;

    UPDATE rooms r
    INNER JOIN room_profile_image_bans b
        ON b.source_room_id = r.id AND b.is_active = 1
    SET r.room_profile = 'logo.png',
        r.is_room_dp_banned = 1,
        r.room_dp_ban_id = b.id,
        r.room_dp_ban_reason = b.reason,
        r.room_dp_banned_at = b.banned_at,
        r.room_dp_banned_by = b.banned_by_admin_id
    WHERE r.is_room_dp_banned = 0;
END$$

CALL migrate_room_dp_ban_lock()$$
DROP PROCEDURE migrate_room_dp_ban_lock$$

DELIMITER ;
