-- Supersedes ranking_ongoing_2026_12.sql: December events end January 1, 2027 at 00:00 PKT.
-- Safe to repeat; finalized events and their snapshots/claims stay intact.
START TRANSACTION;
UPDATE agency_pk_events SET end_at_utc = '2026-12-31 19:00:00'
WHERE event_key = 'agency_pk_2026_12' AND start_at_utc = '2026-11-30 19:00:00' AND is_finalized = 0;
UPDATE official_ranking_events SET end_at_utc = '2026-12-31 19:00:00'
WHERE event_key = 'official_ranking_2026_12' AND start_at_utc = '2026-11-30 19:00:00' AND is_finalized = 0;
COMMIT;
