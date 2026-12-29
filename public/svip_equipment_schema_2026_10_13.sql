-- Persistent SVIP backpack equipment flags.
-- Missing rows/slots are intentionally interpreted as equipped (ON).

CREATE TABLE IF NOT EXISTS user_svip_equipment (
    user_id BIGINT UNSIGNED NOT NULL,
    slot VARCHAR(32) NOT NULL,
    equipped TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, slot),
    INDEX idx_svip_equipment_slot (slot, equipped)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Existing active users need no backfill: missing rows mean ON. New/default rows
-- are inserted lazily the next time their active SVIP state is synchronized.
