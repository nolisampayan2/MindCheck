-- MindCheck Admin Account Control Batch 4F
-- Durable, append-oriented accountability records for future privileged
-- Student account-control actions. This migration writes no audit events.

CREATE TABLE admin_audit_events (
    audit_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    actor_admin_id INT NOT NULL,
    actor_role VARCHAR(20) NOT NULL,
    target_user_id INT NOT NULL,
    action VARCHAR(64) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (audit_id),
    KEY idx_admin_audit_actor_created (actor_admin_id, created_at),
    KEY idx_admin_audit_target_created (target_user_id, created_at),
    KEY idx_admin_audit_action_created (action, created_at),
    KEY idx_admin_audit_created (created_at),

    CONSTRAINT chk_admin_audit_actor_role
        CHECK (BINARY actor_role IN ('admin', 'super_admin')),
    CONSTRAINT chk_admin_audit_action
        CHECK (
            BINARY action IN (
                'student.account_disabled',
                'student.account_reactivated',
                'student.sessions_revoked',
                'student.recovery_initiated',
                'student.email_changed',
                'student.security_recovery_reset'
            )
        ),
    CONSTRAINT fk_admin_audit_actor
        FOREIGN KEY (actor_admin_id)
        REFERENCES admin_accounts (admin_id)
        ON UPDATE RESTRICT
        ON DELETE RESTRICT,
    CONSTRAINT fk_admin_audit_target
        FOREIGN KEY (target_user_id)
        REFERENCES users (user_id)
        ON UPDATE RESTRICT
        ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;
