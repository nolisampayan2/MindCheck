-- MindCheck Admin Account Control Batch 4B rollback
-- Revert account-control application code before applying this rollback.

ALTER TABLE users
    DROP CONSTRAINT chk_users_account_control_version,
    DROP CONSTRAINT chk_users_security_recovery_status,
    DROP CONSTRAINT chk_users_account_status,
    DROP COLUMN account_control_version,
    DROP COLUMN security_recovery_status,
    DROP COLUMN account_status;
