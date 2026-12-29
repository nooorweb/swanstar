-- ==============================================================================
-- BIG STAR DATABASE REPAIR SCRIPT: RECONNECT ALTERED ACCOUNTS 999 & 1000
-- ==============================================================================
-- Incident Description:
-- Admins altered User 60059786 -> 999 and User 80015817 -> 1000 via the legacy
-- profile update form. The legacy code duplicated the user row and user_coins,
-- then deleted the original user row, leaving historical records orphaned in
-- unique_id_change_history, backpack, gift_transactions, rooms, and other tables.
--
-- Target Database: swanstar_api (MySQL 8.x)
-- Run Command: mysql -u <user> -p swanstar_api < public/repair_altered_user_ids_999_1000.sql
-- ==============================================================================

USE `swanstar_api`;

-- ------------------------------------------------------------------------------
-- STEP 1: PRE-REPAIR DIAGNOSTIC CHECK
-- ------------------------------------------------------------------------------
SELECT '=== PRE-REPAIR CHECK: ORPHANED RECORDS FOR 60059786 ===' AS diagnostic_step;

SELECT 'unique_id_change_history' AS tbl, COUNT(*) AS orphaned_count FROM unique_id_change_history WHERE user_id = 60059786
UNION ALL
SELECT 'backpack', COUNT(*) FROM backpack WHERE user_id = 60059786
UNION ALL
SELECT 'gift_transactions (sender)', COUNT(*) FROM gift_transactions WHERE sender_id = 60059786
UNION ALL
SELECT 'gift_transactions (receiver)', COUNT(*) FROM gift_transactions WHERE receiver_id = 60059786
UNION ALL
SELECT 'rooms (creator)', COUNT(*) FROM rooms WHERE creator_id = 60059786;

SELECT '=== PRE-REPAIR CHECK: ORPHANED RECORDS FOR 80015817 ===' AS diagnostic_step;

SELECT 'unique_id_change_history' AS tbl, COUNT(*) AS orphaned_count FROM unique_id_change_history WHERE user_id = 80015817
UNION ALL
SELECT 'backpack', COUNT(*) FROM backpack WHERE user_id = 80015817
UNION ALL
SELECT 'gift_transactions (sender)', COUNT(*) FROM gift_transactions WHERE sender_id = 80015817
UNION ALL
SELECT 'gift_transactions (receiver)', COUNT(*) FROM gift_transactions WHERE receiver_id = 80015817
UNION ALL
SELECT 'rooms (creator)', COUNT(*) FROM rooms WHERE creator_id = 80015817;


-- ------------------------------------------------------------------------------
-- STEP 2: PERFORM DATA REPAIR (SAFE TRANSACTION)
-- ------------------------------------------------------------------------------
START TRANSACTION;

-- A. Reconnect Orphaned Unique ID Change History
UPDATE unique_id_change_history SET user_id = 999 WHERE user_id = 60059786;
UPDATE unique_id_change_history SET user_id = 1000 WHERE user_id = 80015817;

-- B. Migrate Core Player Inventory & Assets (60059786 -> 999)
UPDATE backpack SET user_id = 999 WHERE user_id = 60059786;
UPDATE gift_transactions SET sender_id = 999 WHERE sender_id = 60059786;
UPDATE gift_transactions SET receiver_id = 999 WHERE receiver_id = 60059786;
UPDATE rooms SET creator_id = 999 WHERE creator_id = 60059786;

-- C. Migrate Core Player Inventory & Assets (80015817 -> 1000)
UPDATE backpack SET user_id = 1000 WHERE user_id = 80015817;
UPDATE gift_transactions SET sender_id = 1000 WHERE sender_id = 80015817;
UPDATE gift_transactions SET receiver_id = 1000 WHERE receiver_id = 80015817;
UPDATE rooms SET creator_id = 1000 WHERE creator_id = 80015817;

-- D. Extended Table Migrations (Run if tables exist in current schema)
-- Room Messages & Participants
UPDATE room_messages SET user_id = 999 WHERE user_id = 60059786;
UPDATE room_messages SET user_id = 1000 WHERE user_id = 80015817;

-- Clean duplicates in room_participants before updating to prevent unique key violation
DELETE FROM room_participants WHERE user_id = 60059786 AND room_id IN (SELECT r_id FROM (SELECT room_id AS r_id FROM room_participants WHERE user_id = 999) tmp);
UPDATE room_participants SET user_id = 999 WHERE user_id = 60059786;

DELETE FROM room_participants WHERE user_id = 80015817 AND room_id IN (SELECT r_id FROM (SELECT room_id AS r_id FROM room_participants WHERE user_id = 1000) tmp);
UPDATE room_participants SET user_id = 1000 WHERE user_id = 80015817;

-- Coin Transactions
UPDATE coin_transactions SET sender_id = 999 WHERE sender_id = 60059786;
UPDATE coin_transactions SET receiver_id = 999 WHERE receiver_id = 60059786;
UPDATE coin_transactions SET sender_id = 1000 WHERE sender_id = 80015817;
UPDATE coin_transactions SET receiver_id = 1000 WHERE receiver_id = 80015817;

-- CP Rankings
UPDATE cp_weekly_ranking SET sender_id = 999 WHERE sender_id = 60059786;
UPDATE cp_weekly_ranking SET receiver_id = 999 WHERE receiver_id = 60059786;
UPDATE cp_weekly_ranking SET sender_id = 1000 WHERE sender_id = 80015817;
UPDATE cp_weekly_ranking SET receiver_id = 1000 WHERE receiver_id = 80015817;

-- Chat & Direct Messages
UPDATE chat_messages SET sender_id = 999 WHERE sender_id = 60059786;
UPDATE chat_messages SET sender_id = 1000 WHERE sender_id = 80015817;
UPDATE chatrooms SET user1_id = 999 WHERE user1_id = 60059786;
UPDATE chatrooms SET user2_id = 999 WHERE user2_id = 60059786;
UPDATE chatrooms SET user1_id = 1000 WHERE user1_id = 80015817;
UPDATE chatrooms SET user2_id = 1000 WHERE user2_id = 80015817;

-- Moments / Social Feed
UPDATE moments SET user_id = 999 WHERE user_id = 60059786;
UPDATE moments SET user_id = 1000 WHERE user_id = 80015817;
UPDATE moment_comments SET user_id = 999 WHERE user_id = 60059786;
UPDATE moment_comments SET user_id = 1000 WHERE user_id = 80015817;
UPDATE moment_likes SET user_id = 999 WHERE user_id = 60059786;
UPDATE moment_likes SET user_id = 1000 WHERE user_id = 80015817;

-- Room Themes & Store Purchases
UPDATE room_theme_purchases SET user_id = 999 WHERE user_id = 60059786;
UPDATE room_theme_purchases SET user_id = 1000 WHERE user_id = 80015817;
UPDATE custom_room_themes SET user_id = 999 WHERE user_id = 60059786;
UPDATE custom_room_themes SET user_id = 1000 WHERE user_id = 80015817;

-- User Status, VIP & Badges
UPDATE user_admin_badges SET user_id = 999 WHERE user_id = 60059786;
UPDATE user_admin_badges SET user_id = 1000 WHERE user_id = 80015817;
UPDATE user_messages SET user_id = 999 WHERE user_id = 60059786;
UPDATE user_messages SET user_id = 1000 WHERE user_id = 80015817;

COMMIT;

-- ------------------------------------------------------------------------------
-- STEP 3: POST-REPAIR VERIFICATION
-- ------------------------------------------------------------------------------
SELECT '=== POST-REPAIR VERIFICATION: REMAINING RECORDS FOR 60059786 (SHOULD ALL BE 0) ===' AS verification_step;

SELECT 'unique_id_change_history' AS tbl, COUNT(*) AS remaining_orphans FROM unique_id_change_history WHERE user_id = 60059786
UNION ALL
SELECT 'backpack', COUNT(*) FROM backpack WHERE user_id = 60059786
UNION ALL
SELECT 'gift_transactions (sender)', COUNT(*) FROM gift_transactions WHERE sender_id = 60059786
UNION ALL
SELECT 'gift_transactions (receiver)', COUNT(*) FROM gift_transactions WHERE receiver_id = 60059786
UNION ALL
SELECT 'rooms (creator)', COUNT(*) FROM rooms WHERE creator_id = 60059786;

SELECT '=== POST-REPAIR VERIFICATION: REMAINING RECORDS FOR 80015817 (SHOULD ALL BE 0) ===' AS verification_step;

SELECT 'unique_id_change_history' AS tbl, COUNT(*) AS remaining_orphans FROM unique_id_change_history WHERE user_id = 80015817
UNION ALL
SELECT 'backpack', COUNT(*) FROM backpack WHERE user_id = 80015817
UNION ALL
SELECT 'gift_transactions (sender)', COUNT(*) FROM gift_transactions WHERE sender_id = 80015817
UNION ALL
SELECT 'gift_transactions (receiver)', COUNT(*) FROM gift_transactions WHERE receiver_id = 80015817
UNION ALL
SELECT 'rooms (creator)', COUNT(*) FROM rooms WHERE creator_id = 80015817;

SELECT '=== VERIFICATION: ACTIVE RECORD COUNTS FOR ACCOUNT 999 ===' AS account_check;
SELECT 'unique_id_change_history' AS tbl, COUNT(*) AS active_count FROM unique_id_change_history WHERE user_id = 999
UNION ALL
SELECT 'backpack', COUNT(*) FROM backpack WHERE user_id = 999
UNION ALL
SELECT 'gift_transactions (sender)', COUNT(*) FROM gift_transactions WHERE sender_id = 999
UNION ALL
SELECT 'gift_transactions (receiver)', COUNT(*) FROM gift_transactions WHERE receiver_id = 999
UNION ALL
SELECT 'rooms (creator)', COUNT(*) FROM rooms WHERE creator_id = 999;

SELECT '=== VERIFICATION: ACTIVE RECORD COUNTS FOR ACCOUNT 1000 ===' AS account_check;
SELECT 'unique_id_change_history' AS tbl, COUNT(*) AS active_count FROM unique_id_change_history WHERE user_id = 1000
UNION ALL
SELECT 'backpack', COUNT(*) FROM backpack WHERE user_id = 1000
UNION ALL
SELECT 'gift_transactions (sender)', COUNT(*) FROM gift_transactions WHERE sender_id = 1000
UNION ALL
SELECT 'gift_transactions (receiver)', COUNT(*) FROM gift_transactions WHERE receiver_id = 1000
UNION ALL
SELECT 'rooms (creator)', COUNT(*) FROM rooms WHERE creator_id = 1000;
