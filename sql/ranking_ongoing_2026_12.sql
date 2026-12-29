-- Allow events without a closing date; safe to run repeatedly.
ALTER TABLE agency_pk_events MODIFY COLUMN end_at_utc DATETIME NULL DEFAULT NULL;
ALTER TABLE official_ranking_events MODIFY COLUMN end_at_utc DATETIME NULL DEFAULT NULL;

-- Reopen the requested December events without deleting snapshots or reward history.
START TRANSACTION;
UPDATE agency_pk_events SET start_at_utc = '2026-11-30 19:00:00', end_at_utc = NULL,
    timezone = 'Asia/Karachi', is_active = 1, is_finalized = 0, finalized_at_utc = NULL
WHERE event_key = 'agency_pk_2026_12';
UPDATE official_ranking_events SET start_at_utc = '2026-11-30 19:00:00', end_at_utc = NULL,
    timezone = 'Asia/Karachi', is_active = 1, is_finalized = 0, finalized_at_utc = NULL
WHERE event_key = 'official_ranking_2026_12';
COMMIT;
