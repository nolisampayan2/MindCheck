-- MindCheck Password Recovery Batch 2A.1
-- Adds only a privacy-preserving IP fingerprint for recovery throttling.
-- Existing recovery rows remain valid with a NULL fingerprint.

ALTER TABLE password_recovery_requests
    ADD COLUMN ip_fingerprint CHAR(64) NULL AFTER email_fingerprint,
    ADD KEY idx_password_recovery_ip_created (ip_fingerprint, created_at),
    ADD CONSTRAINT chk_password_recovery_ip_fingerprint
        CHECK (
            ip_fingerprint IS NULL
            OR CAST(ip_fingerprint AS CHAR CHARACTER SET binary)
               REGEXP '^[a-f0-9]{64}$'
        );
