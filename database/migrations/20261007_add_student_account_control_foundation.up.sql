-- MindCheck Admin Account Control Batch 4B
-- Adds Student account-control state only. Authentication enforcement and
-- privileged Admin actions are intentionally deferred to later batches.

ALTER TABLE users
    ADD COLUMN account_status VARCHAR(20) NOT NULL DEFAULT 'active'
        AFTER auth_version,
    ADD COLUMN security_recovery_status VARCHAR(20) NOT NULL DEFAULT 'configured'
        AFTER security_answer,
    ADD COLUMN account_control_version INT UNSIGNED NOT NULL DEFAULT 1
        AFTER security_recovery_status,
    ADD CONSTRAINT chk_users_account_status
        CHECK (BINARY account_status IN ('active', 'disabled')),
    ADD CONSTRAINT chk_users_security_recovery_status
        CHECK (BINARY security_recovery_status IN ('configured', 'reset_required')),
    ADD CONSTRAINT chk_users_account_control_version
        CHECK (account_control_version >= 1);
