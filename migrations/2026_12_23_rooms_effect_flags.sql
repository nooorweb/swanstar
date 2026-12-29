-- Additive, idempotent migration: add remaining 3 room effect flags (total 6).
-- Already present on Big Star:
--   gift_special_effects_enabled
--   room_entry_special_effects_enabled
--   game_win_banner_enabled
-- Adding:
--   frame_effects_enabled
--   gift_banner_notification_enabled
--   red_envelope_banner_enabled

SET @db := DATABASE();

SET @sql := IF(
  EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'rooms' AND COLUMN_NAME = 'frame_effects_enabled'),
  'SELECT 1',
  'ALTER TABLE rooms ADD COLUMN frame_effects_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER gift_special_effects_enabled'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'rooms' AND COLUMN_NAME = 'gift_banner_notification_enabled'),
  'SELECT 1',
  'ALTER TABLE rooms ADD COLUMN gift_banner_notification_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER room_entry_special_effects_enabled'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'rooms' AND COLUMN_NAME = 'red_envelope_banner_enabled'),
  'SELECT 1',
  'ALTER TABLE rooms ADD COLUMN red_envelope_banner_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER gift_banner_notification_enabled'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
