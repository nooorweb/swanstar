-- Cover each room's weekly timestamp range without scanning its entire gift history.
-- Online and idempotent. No wallet or reward records are changed.
SET @rwl_index_sql=IF(
    (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE()
     AND TABLE_NAME='gift_transactions' AND INDEX_NAME='idx_rwl_room_created')=0,
    'ALTER TABLE gift_transactions ADD INDEX idx_rwl_room_created (room_id,created_at), ALGORITHM=INPLACE, LOCK=NONE',
    'SELECT 1 AS normal_week_index_already_exists');
PREPARE rwl_index_stmt FROM @rwl_index_sql;
EXECUTE rwl_index_stmt;
DEALLOCATE PREPARE rwl_index_stmt;
SET @rwl_index_sql=IF(
    (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE()
     AND TABLE_NAME='lucky_gift_share_ledger' AND INDEX_NAME='idx_rwl_room_created')=0,
    'ALTER TABLE lucky_gift_share_ledger ADD INDEX idx_rwl_room_created (room_id,created_at), ALGORITHM=INPLACE, LOCK=NONE',
    'SELECT 1 AS lucky_week_index_already_exists');
PREPARE rwl_index_stmt FROM @rwl_index_sql;
EXECUTE rwl_index_stmt;
DEALLOCATE PREPARE rwl_index_stmt;
