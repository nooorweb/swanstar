-- Internal evidence and idempotency ledger; application response shapes are unchanged.
CREATE TABLE IF NOT EXISTS incident_reconciliation_adjustments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    incident_key VARCHAR(64) NOT NULL,
    action_key VARCHAR(191) NOT NULL,
    entry_type VARCHAR(40) NOT NULL,
    target_user_id INT NULL,
    agency_id INT NULL,
    asset VARCHAR(32) NOT NULL DEFAULT 'none',
    amount DECIMAL(24,2) NOT NULL DEFAULT 0.00,
    source_table VARCHAR(64) NOT NULL,
    source_id VARCHAR(128) NOT NULL,
    source_at DATETIME NULL,
    evidence_hash CHAR(64) NOT NULL,
    before_values JSON NULL,
    after_values JSON NULL,
    details JSON NOT NULL,
    applied_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (id),
    UNIQUE KEY uq_incident_action (incident_key, action_key),
    KEY idx_reconciliation_target (target_user_id, entry_type),
    KEY idx_reconciliation_agency (agency_id, entry_type),
    KEY idx_reconciliation_source (source_table, source_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
