-- Seat receiving counter: coins received by user on seat (resets on seat leave or room leave)
-- Run these once. If a column already exists you will get "Duplicate column" error (safe to ignore).

ALTER TABLE room_seats
ADD COLUMN receiving_value DECIMAL(15,2) NOT NULL DEFAULT 0.00
COMMENT 'Coins received by user on this seat; reset to 0 on leave';

ALTER TABLE room_seats
ADD COLUMN occupied_at DATETIME NULL DEFAULT NULL
COMMENT 'When user sat on seat; used to sum received since then (session-based counter)';
