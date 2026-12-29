-- Big Star profile album / cover slider (maximum four ordered photos).
-- Idempotent on MySQL 8.x.
SET @album_column_exists = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'users'
      AND COLUMN_NAME = 'album_photos'
);
SET @album_column_sql = IF(
    @album_column_exists = 0,
    'ALTER TABLE users ADD COLUMN album_photos JSON NULL AFTER profile_url',
    'SELECT 1'
);
PREPARE album_column_stmt FROM @album_column_sql;
EXECUTE album_column_stmt;
DEALLOCATE PREPARE album_column_stmt;
