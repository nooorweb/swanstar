-- Render the approved JSON expressions/counts locally, then run via scripts/db.ps1.
-- This is an operational SQL template, not an HTTP endpoint or automatic payout.
SET time_zone='+00:00';
SET @rr_batch='weekly_room_reconcile_20261207';
SET @rr_lock=GET_LOCK(@rr_batch,10);
CREATE TEMPORARY TABLE rr_guard (ok TINYINT NOT NULL CHECK(ok=1));
INSERT INTO rr_guard VALUES (COALESCE(@rr_lock,0));
CREATE TEMPORARY TABLE rr_users AS SELECT * FROM JSON_TABLE(__USERS_JSON__, '$[*]' COLUMNS(
    user_id INT PATH '$.id', display_id VARCHAR(32) PATH '$.display', country VARCHAR(100) PATH '$.country',
    timezone VARCHAR(100) PATH '$.timezone', room_id INT PATH '$.room',
    gross DECIMAL(20,2) PATH '$.gross', offsets DECIMAL(20,2) PATH '$.offsets', amount DECIMAL(20,2) PATH '$.amount')) p;
CREATE TEMPORARY TABLE rr_weeks AS SELECT * FROM JSON_TABLE(__WEEKS_JSON__, '$[*]' COLUMNS(
    settlement_id INT PATH '$.id', user_id INT PATH '$.user', room_id INT PATH '$.room', week_start DATE PATH '$.week',
    original DECIMAL(20,2) PATH '$.paid', expected DECIMAL(20,2) PATH '$.expected', delta DECIMAL(20,2) PATH '$.delta',
    normal DECIMAL(20,2) PATH '$.normal', lucky DECIMAL(20,2) PATH '$.lucky',
    start_utc DATETIME PATH '$.start', end_utc DATETIME PATH '$.end')) p;
INSERT INTO rr_guard SELECT COUNT(*)=__USER_COUNT__ AND COUNT(DISTINCT user_id)=__USER_COUNT__
    AND SUM(amount)=__TOTAL__ AND MIN(amount)>0 AND SUM(amount=gross-offsets)=__USER_COUNT__ FROM rr_users;
INSERT INTO rr_guard SELECT COUNT(*)=__WEEK_COUNT__ AND COUNT(DISTINCT settlement_id)=__WEEK_COUNT__
    AND SUM(delta)=__TOTAL__ AND SUM(delta=expected-original)=__WEEK_COUNT__ FROM rr_weeks;
INSERT INTO rr_guard SELECT COUNT(*)=__USER_COUNT__ FROM rr_users p
JOIN (SELECT user_id,SUM(delta) AS net FROM rr_weeks GROUP BY user_id) w ON w.user_id=p.user_id AND w.net=p.amount;

START TRANSACTION;
-- Lock the authoritative wallets and their compatibility mirrors before any mutation.
SELECT c.user_id FROM user_coins c JOIN rr_users p ON p.user_id=c.user_id ORDER BY c.user_id FOR UPDATE;
SELECT u.id FROM users u JOIN rr_users p ON p.user_id=u.id ORDER BY u.id FOR UPDATE;
SELECT l.id FROM room_weekly_reward_log l JOIN rr_weeks p ON p.settlement_id=l.id ORDER BY l.id FOR UPDATE;
INSERT INTO rr_guard SELECT COUNT(*)=__USER_COUNT__ FROM rr_users p JOIN users u ON u.id=p.user_id
JOIN user_coins c ON c.user_id=p.user_id
WHERE BINARY u.unique_user_id=BINARY p.display_id AND COALESCE(u.is_banned,0)=0
AND COALESCE(u.country,'')=p.country AND COALESCE(u.timezone,'')=p.timezone;
INSERT INTO rr_guard SELECT COUNT(*)=__WEEK_COUNT__ FROM rr_weeks p
JOIN rooms r ON r.id=p.room_id AND COALESCE(NULLIF(r.creator_id,0),NULLIF(r.host_user_id,0))=p.user_id
JOIN room_weekly_reward_log l ON l.id=p.settlement_id AND l.user_id=p.user_id AND l.room_id=p.room_id
AND l.week_start=p.week_start AND l.reward_type='owner_10pct' AND l.reward_amount=p.original;
INSERT INTO rr_guard SELECT NOT EXISTS(SELECT 1 FROM room_weekly_reward_log l JOIN rr_weeks p
    ON p.user_id=l.user_id AND p.room_id=l.room_id AND p.week_start=l.week_start
    WHERE l.reward_type NOT IN ('owner_10pct','owner_10pct_correction_20261207'));
INSERT INTO rr_guard SELECT NOT EXISTS(SELECT 1 FROM room_weekly_reward_cancels c JOIN rr_weeks p
    ON p.room_id=c.room_id AND p.week_start=c.week_start WHERE c.is_active=1);
INSERT INTO rr_guard SELECT NOT EXISTS(SELECT 1 FROM play_iap_orders i JOIN rr_users p ON p.user_id=i.user_id
    WHERE LOWER(COALESCE(i.status,'')) IN ('refunded','voided'));
INSERT INTO rr_guard SELECT NOT EXISTS(SELECT 1 FROM incident_reconciliation_adjustments i JOIN rr_users p ON p.user_id=i.target_user_id
    WHERE i.entry_type IN ('owner_policy_deduction','owner_policy_shortfall','earnings_exclusion','wallet_recovery'));
-- Re-read every approved normal/lucky week using exact, previously verified UTC bounds.
CREATE TEMPORARY TABLE rr_actual AS SELECT p.settlement_id,
    (SELECT COALESCE(SUM(g.gift_price*COALESCE(g.quantity,1)),0) FROM gift_transactions g
     WHERE g.room_id=p.room_id AND g.created_at>=p.start_utc AND g.created_at<p.end_utc) AS normal,
    (SELECT COALESCE(SUM(h.hit_value),0) FROM lucky_gift_share_ledger h
     WHERE h.room_id=p.room_id AND h.created_at>=p.start_utc AND h.created_at<p.end_utc) AS lucky
FROM rr_weeks p;
INSERT INTO rr_guard SELECT COUNT(*)=__WEEK_COUNT__ FROM rr_weeks p JOIN rr_actual a ON a.settlement_id=p.settlement_id
WHERE p.normal=a.normal AND p.lucky=a.lucky AND p.expected=FLOOR((a.normal+a.lucky)*0.10);

SET @rr_done=(SELECT COUNT(*) FROM room_weekly_reward_log WHERE reward_type='owner_10pct_correction_20261207');
INSERT INTO rr_guard SELECT @rr_done IN (0,__WEEK_COUNT__);
SET @rr_fresh=IF(@rr_done=0,1,0);
INSERT INTO rr_guard SELECT
    (@rr_fresh=1
     AND (SELECT COUNT(*) FROM coin_transactions WHERE transaction_type='room_weekly_reward_adjustment'
          AND description LIKE '[weekly_room_reconcile_20261207]%')=0
     AND (SELECT COUNT(*) FROM admin_messages WHERE JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(metadata),metadata,'{}'),'$.batch_key'))=@rr_batch)=0)
    OR (@rr_fresh=0
     AND (SELECT COUNT(*) FROM rr_weeks p JOIN room_weekly_reward_log l ON l.user_id=p.user_id
          AND l.room_id=p.room_id AND l.week_start=p.week_start AND l.reward_type='owner_10pct_correction_20261207'
          AND l.reward_amount=p.delta)=__WEEK_COUNT__);
CREATE TEMPORARY TABLE rr_before AS SELECT c.user_id,c.gold_coins,c.diamond_coins
FROM user_coins c JOIN rr_users p ON p.user_id=c.user_id;

INSERT INTO room_weekly_reward_log (room_id,user_id,week_start,level_reached,reward_type,reward_amount,created_at)
SELECT room_id,user_id,week_start,1,'owner_10pct_correction_20261207',delta,UTC_TIMESTAMP() FROM rr_weeks WHERE @rr_fresh=1;
INSERT INTO coin_transactions
    (sender_id,receiver_id,gold_coins_sent,diamond_coins_received,transaction_type,room_id,description,created_at)
SELECT 0,user_id,amount,0,'room_weekly_reward_adjustment',room_id,
    CONCAT('[weekly_room_reconcile_20261207] Weekly room rewards 2026-10-05 to 2026-12-06; gross=',gross,'; prior_overpayment=',offsets,'; net=',amount),UTC_TIMESTAMP()
FROM rr_users WHERE @rr_fresh=1;
UPDATE user_coins c JOIN rr_users p ON p.user_id=c.user_id
SET c.gold_coins=c.gold_coins+p.amount,c.updated_at=UTC_TIMESTAMP() WHERE @rr_fresh=1;
UPDATE users u JOIN user_coins c ON c.user_id=u.id JOIN rr_users p ON p.user_id=u.id SET u.gold_coins=c.gold_coins WHERE @rr_fresh=1;
INSERT INTO admin_messages
    (message_type,title,content,message,image_path,country,is_global,target_type,target_user_id,metadata,created_at)
SELECT 'room_weekly_reward','Big Star Assistant',
    CONCAT('Dear User,',CHAR(10),'Your pending Weekly Room Reward of ',FORMAT(amount,0),
           ' coins has been added to your wallet. All pending Weekly Room Rewards for 5 October to 6 December 2026 are now cleared. Please check your wallet balance.'),
    CONCAT('Dear User,',CHAR(10),'Your pending Weekly Room Reward of ',FORMAT(amount,0),
           ' coins has been added to your wallet. All pending Weekly Room Rewards for 5 October to 6 December 2026 are now cleared. Please check your wallet balance.'),
    '','',0,'user',user_id,JSON_OBJECT('batch_key',@rr_batch,'gold_coins',amount,'period_start','2026-10-05','period_end','2026-12-06'),UTC_TIMESTAMP()
FROM rr_users WHERE @rr_fresh=1;
INSERT INTO user_messages (user_id,message_id,is_read,created_at)
SELECT p.user_id,m.id,0,UTC_TIMESTAMP() FROM rr_users p JOIN admin_messages m ON m.target_user_id=p.user_id
WHERE JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(m.metadata),m.metadata,'{}'),'$.batch_key'))=@rr_batch AND @rr_fresh=1;

-- These assertions also validate a retry without minting coins or duplicating notices.
INSERT INTO rr_guard SELECT COUNT(*)=__USER_COUNT__ FROM rr_before b JOIN user_coins c ON c.user_id=b.user_id
JOIN users u ON u.id=b.user_id JOIN rr_users p ON p.user_id=b.user_id
WHERE c.gold_coins=b.gold_coins+IF(@rr_fresh=1,p.amount,0) AND c.diamond_coins=b.diamond_coins AND u.gold_coins=c.gold_coins;
INSERT INTO rr_guard SELECT COUNT(*)=__USER_COUNT__ AND SUM(t.gold_coins_sent)=__TOTAL__ FROM coin_transactions t
JOIN rr_users p ON p.user_id=t.receiver_id AND p.amount=t.gold_coins_sent
WHERE t.sender_id=0 AND t.diamond_coins_received=0 AND t.transaction_type='room_weekly_reward_adjustment'
AND t.description LIKE '[weekly_room_reconcile_20261207]%';
INSERT INTO rr_guard SELECT COUNT(*)=__USER_COUNT__ AND COUNT(DISTINCT m.target_user_id)=__USER_COUNT__
FROM admin_messages m JOIN rr_users p ON p.user_id=m.target_user_id
JOIN user_messages um ON um.message_id=m.id AND um.user_id=p.user_id
WHERE m.message_type='room_weekly_reward' AND m.is_global=0 AND m.target_type='user'
AND JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(m.metadata),m.metadata,'{}'),'$.batch_key'))=@rr_batch;
COMMIT;
SELECT JSON_OBJECT('kind','result','new_payments',IF(@rr_fresh=1,__USER_COUNT__,0),'new_gold',IF(@rr_fresh=1,__TOTAL__,0),'batch_key',@rr_batch);
SELECT JSON_OBJECT('kind','receipt','user_id',p.user_id,'display_id',p.display_id,'gold_added',IF(@rr_fresh=1,p.amount,0),
    'gold_before',CAST(b.gold_coins AS CHAR),'gold_after',CAST(c.gold_coins AS CHAR),'diamonds_unchanged',c.diamond_coins=b.diamond_coins,'message_id',m.id,'paid_at_utc',m.created_at)
FROM rr_users p JOIN rr_before b ON b.user_id=p.user_id JOIN user_coins c ON c.user_id=p.user_id
JOIN admin_messages m ON m.target_user_id=p.user_id
WHERE JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(m.metadata),m.metadata,'{}'),'$.batch_key'))=@rr_batch ORDER BY p.user_id;
SELECT RELEASE_LOCK(@rr_batch) AS batch_lock_released;
