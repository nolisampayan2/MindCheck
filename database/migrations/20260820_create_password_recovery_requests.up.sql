-- MindCheck Password Recovery Batch 1
-- Apply once after reviewing the active schema and taking an appropriate backup.
-- This table stores only hashed/fingerprinted recovery material and lifecycle metadata.

CREATE TABLE password_recovery_requests (
    recovery_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NULL,
    email_fingerprint CHAR(64) NOT NULL,
    session_selector_hash CHAR(64) NOT NULL,
    code_hash VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    attempt_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
    last_attempt_at DATETIME NULL,
    verified_at DATETIME NULL,
    consumed_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (recovery_id),
    CONSTRAINT uq_password_recovery_selector UNIQUE (session_selector_hash),
    KEY idx_password_recovery_email_created (email_fingerprint, created_at),
    KEY idx_password_recovery_user_created (user_id, created_at),
    KEY idx_password_recovery_expires (expires_at),
    CONSTRAINT chk_password_recovery_email_fingerprint
        CHECK (
            CAST(email_fingerprint AS CHAR CHARACTER SET binary)
            REGEXP '^[a-f0-9]{64}$'
        ),
    CONSTRAINT chk_password_recovery_selector_hash
        CHECK (
            CAST(session_selector_hash AS CHAR CHARACTER SET binary)
            REGEXP '^[a-f0-9]{64}$'
        ),
    CONSTRAINT fk_password_recovery_user
        FOREIGN KEY (user_id)
        REFERENCES users (user_id)
        ON UPDATE RESTRICT
        ON DELETE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;
