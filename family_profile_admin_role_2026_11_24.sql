-- Additive, idempotent migration. Existing ENUM ordinals and assignments stay intact.
-- Fail quickly instead of waiting on a production metadata lock.
SET SESSION lock_wait_timeout = 5;
SET @family_role_type = (
    SELECT COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'family_members' AND COLUMN_NAME = 'role'
);
SET @family_role_migration = IF(
    @family_role_type = 'enum(''leader'',''member'')',
    'ALTER TABLE family_members MODIFY COLUMN role ENUM(''leader'',''member'',''admin'') NULL DEFAULT ''member'', ALGORITHM=INPLACE, LOCK=NONE',
    'SELECT ''Family role schema already compatible or requires manual review'' AS migration_status'
);
PREPARE family_role_statement FROM @family_role_migration;
EXECUTE family_role_statement;
DEALLOCATE PREPARE family_role_statement;
