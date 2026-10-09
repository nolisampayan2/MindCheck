-- MindCheck Legal Acceptance Schema Preparation
-- Review the active database and take an appropriate backup before applying.
-- This migration records versioned policy actions for future registrations.
-- It does not create or backfill acceptance records for existing users.

CREATE TABLE policy_acceptances (
    acceptance_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    policy_identifier VARCHAR(64) NOT NULL,
    policy_version VARCHAR(32) NOT NULL,
    policy_effective_date DATE NOT NULL,
    acceptance_action VARCHAR(20) NOT NULL,
    acceptance_context VARCHAR(32) NOT NULL,
    accepted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (acceptance_id),
    CONSTRAINT uq_policy_acceptances_user_policy_version
        UNIQUE (user_id, policy_identifier, policy_version),
    KEY idx_policy_acceptances_user_accepted (user_id, accepted_at),
    KEY idx_policy_acceptances_policy_version
        (policy_identifier, policy_version, accepted_at),
    CONSTRAINT chk_policy_acceptances_identifier
        CHECK (BINARY policy_identifier IN ('terms_of_service', 'privacy_policy')),
    CONSTRAINT chk_policy_acceptances_action
        CHECK (BINARY acceptance_action IN ('accepted', 'acknowledged')),
    CONSTRAINT chk_policy_acceptances_identifier_action
        CHECK (
            (BINARY policy_identifier = 'terms_of_service' AND BINARY acceptance_action = 'accepted')
            OR
            (BINARY policy_identifier = 'privacy_policy' AND BINARY acceptance_action = 'acknowledged')
        ),
    CONSTRAINT chk_policy_acceptances_context
        CHECK (BINARY acceptance_context = 'registration'),
    CONSTRAINT fk_policy_acceptances_user
        FOREIGN KEY (user_id)
        REFERENCES users (user_id)
        ON UPDATE RESTRICT
        ON DELETE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;
