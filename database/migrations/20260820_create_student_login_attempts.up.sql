-- MindCheck Auth Hardening Batch 1A
-- Stores only privacy-preserving fingerprints for bounded failed-login throttling.

CREATE TABLE student_login_attempts (
    attempt_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    email_fingerprint CHAR(64) NOT NULL,
    ip_fingerprint CHAR(64) NOT NULL,
    attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (attempt_id),
    KEY idx_student_login_email_attempted
        (email_fingerprint, attempted_at),
    KEY idx_student_login_ip_attempted
        (ip_fingerprint, attempted_at),
    KEY idx_student_login_email_ip_attempted
        (email_fingerprint, ip_fingerprint, attempted_at),
    KEY idx_student_login_attempted_at
        (attempted_at),

    CONSTRAINT chk_student_login_email_fingerprint
        CHECK (
            CAST(email_fingerprint AS CHAR CHARACTER SET binary)
                REGEXP '^[a-f0-9]{64}$'
        ),
    CONSTRAINT chk_student_login_ip_fingerprint
        CHECK (
            CAST(ip_fingerprint AS CHAR CHARACTER SET binary)
                REGEXP '^[a-f0-9]{64}$'
        )
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;
