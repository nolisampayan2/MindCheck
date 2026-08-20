-- MindCheck Password Recovery Batch 2A.1 rollback
-- Removes only persistent IP-fingerprint throttling support.
-- No users, recovery attempts, credentials, or legacy recovery fields are deleted.

ALTER TABLE password_recovery_requests
    DROP CONSTRAINT chk_password_recovery_ip_fingerprint,
    DROP INDEX idx_password_recovery_ip_created,
    DROP COLUMN ip_fingerprint;
