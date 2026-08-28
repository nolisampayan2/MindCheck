-- MindCheck Admin Password Recovery Batch 1
-- Apply after the Admin account and auth-version migrations, before deploying
-- any Admin password-recovery routes. This table is intentionally separate
-- from Student recovery data and contains no raw codes or selectors.

CREATE TABLE admin_password_recovery_requests (
    recovery_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    admin_id INT NULL,
    email_fingerprint CHAR(64) NOT NULL,
    ip_fingerprint CHAR(64) NOT NULL,
    session_selector_hash CHAR(64) NOT NULL,
    code_hash VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    attempt_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
    last_attempt_at DATETIME NULL,
    verified_at DATETIME NULL,
    consumed_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (recovery_id),
    CONSTRAINT uq_admin_password_recovery_selector UNIQUE (session_selector_hash),
    KEY idx_admin_password_recovery_email_created (email_fingerprint, created_at),
    KEY idx_admin_password_recovery_ip_created (ip_fingerprint, created_at),
    KEY idx_admin_password_recovery_admin_created (admin_id, created_at),
    KEY idx_admin_password_recovery_expires (expires_at),

    CONSTRAINT chk_admin_password_recovery_email_fingerprint
        CHECK (
            email_fingerprint COLLATE utf8mb4_bin
                REGEXP '^[a-f0-9]{64}$'
        ),
    CONSTRAINT chk_admin_password_recovery_ip_fingerprint
        CHECK (
            ip_fingerprint COLLATE utf8mb4_bin
                REGEXP '^[a-f0-9]{64}$'
        ),
    CONSTRAINT chk_admin_password_recovery_selector_hash
        CHECK (
            session_selector_hash COLLATE utf8mb4_bin
                REGEXP '^[a-f0-9]{64}$'
        ),
    CONSTRAINT fk_admin_password_recovery_admin
        FOREIGN KEY (admin_id)
        REFERENCES admin_accounts (admin_id)
        ON UPDATE RESTRICT
        ON DELETE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;
