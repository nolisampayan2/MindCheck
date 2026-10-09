-- MindCheck authoritative consolidated fresh-install baseline
--
-- This file directly creates the frozen schema through the 25 historical
-- migrations documented in database/README.md. Apply it once, and only to an
-- empty database. Do not replay database/baseline.sql or historical migrations
-- after importing this file. No accounts, credentials, or private data are seeded.

SET NAMES utf8mb4 COLLATE utf8mb4_general_ci;

CREATE TABLE schema_migrations (
    version VARCHAR(128) NOT NULL,
    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (version)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;

CREATE TABLE users (
    user_id INT NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(100) NOT NULL,
    student_id VARCHAR(30) NOT NULL,
    email VARCHAR(100) NOT NULL,
    password VARCHAR(255) NOT NULL,
    auth_version INT UNSIGNED NOT NULL DEFAULT 1,
    account_status VARCHAR(20) NOT NULL DEFAULT 'active',
    security_question VARCHAR(255) NOT NULL,
    security_answer VARCHAR(255) NOT NULL,
    security_recovery_status VARCHAR(20) NOT NULL DEFAULT 'configured',
    account_control_version INT UNSIGNED NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    profile_image VARCHAR(255) NULL DEFAULT NULL,
    gender VARCHAR(20) NULL DEFAULT NULL,
    birth_year SMALLINT UNSIGNED NULL DEFAULT NULL,
    student_onboarding_version SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (user_id),
    CONSTRAINT uq_users_student_id UNIQUE (student_id),
    CONSTRAINT uq_users_email UNIQUE (email),
    CONSTRAINT chk_users_gender CHECK (gender IS NULL OR BINARY gender IN ('Male', 'Female', 'Non-binary', 'Prefer not to say')),
    CONSTRAINT chk_users_birth_year CHECK (birth_year IS NULL OR birth_year BETWEEN 1900 AND 2100),
    CONSTRAINT chk_users_account_status CHECK (BINARY account_status IN ('active', 'disabled')),
    CONSTRAINT chk_users_security_recovery_status CHECK (BINARY security_recovery_status IN ('configured', 'reset_required')),
    CONSTRAINT chk_users_account_control_version CHECK (account_control_version >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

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
    CONSTRAINT uq_policy_acceptances_user_policy_version UNIQUE (user_id, policy_identifier, policy_version),
    KEY idx_policy_acceptances_user_accepted (user_id, accepted_at),
    KEY idx_policy_acceptances_policy_version (policy_identifier, policy_version, accepted_at),
    CONSTRAINT chk_policy_acceptances_identifier CHECK (BINARY policy_identifier IN ('terms_of_service', 'privacy_policy')),
    CONSTRAINT chk_policy_acceptances_action CHECK (BINARY acceptance_action IN ('accepted', 'acknowledged')),
    CONSTRAINT chk_policy_acceptances_identifier_action CHECK (
        (BINARY policy_identifier = 'terms_of_service' AND BINARY acceptance_action = 'accepted')
        OR
        (BINARY policy_identifier = 'privacy_policy' AND BINARY acceptance_action = 'acknowledged')
    ),
    CONSTRAINT chk_policy_acceptances_context CHECK (BINARY acceptance_context = 'registration'),
    CONSTRAINT fk_policy_acceptances_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON UPDATE RESTRICT ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE journal_prompts (
    prompt_id INT NOT NULL AUTO_INCREMENT,
    prompt_key VARCHAR(64) NOT NULL,
    title VARCHAR(100) NOT NULL,
    prompt_text VARCHAR(255) NOT NULL,
    icon VARCHAR(16) NOT NULL,
    display_order INT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    PRIMARY KEY (prompt_id),
    CONSTRAINT uq_journal_prompts_key UNIQUE (prompt_key),
    CONSTRAINT uq_journal_prompts_display_order UNIQUE (display_order),
    CONSTRAINT chk_journal_prompts_status CHECK (CAST(status AS CHAR CHARACTER SET binary) IN ('active', 'inactive')),
    CONSTRAINT chk_journal_prompts_icon_plain CHECK (icon NOT LIKE '%<%' AND icon NOT LIKE '%>%')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE journal_entries (
    id INT NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    prompt_id INT NULL DEFAULT NULL,
    entry_type VARCHAR(20) NOT NULL DEFAULT 'text',
    prompt TEXT NULL DEFAULT NULL,
    journal_text TEXT NULL DEFAULT NULL,
    mood VARCHAR(50) NULL DEFAULT NULL,
    ai_emotion VARCHAR(20) NULL,
    ai_summary VARCHAR(200) NULL,
    ai_reflection VARCHAR(400) NULL,
    ai_analysis_status VARCHAR(20) NOT NULL DEFAULT 'not_analyzed',
    ai_analyzed_at DATETIME NULL,
    ai_model VARCHAR(64) NULL,
    ai_prompt_version VARCHAR(32) NULL,
    theme VARCHAR(20) NULL DEFAULT 'calm',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_journal_entries_user_id (user_id),
    KEY idx_journal_entries_prompt_id (prompt_id),
    CONSTRAINT chk_journal_entries_entry_type CHECK (CAST(entry_type AS CHAR CHARACTER SET binary) IN ('text', 'drawing')),
    CONSTRAINT fk_journal_entries_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON UPDATE RESTRICT ON DELETE CASCADE,
    CONSTRAINT fk_journal_entries_prompt FOREIGN KEY (prompt_id) REFERENCES journal_prompts (prompt_id) ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE journal_drawings (
    journal_id INT NOT NULL,
    storage_name VARCHAR(80) NOT NULL,
    mime_type VARCHAR(32) NOT NULL,
    width SMALLINT UNSIGNED NOT NULL,
    height SMALLINT UNSIGNED NOT NULL,
    byte_size INT UNSIGNED NOT NULL,
    background_key VARCHAR(20) NOT NULL DEFAULT 'plain',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (journal_id),
    CONSTRAINT uq_journal_drawings_storage_name UNIQUE (storage_name),
    CONSTRAINT chk_journal_drawings_dimensions CHECK (width > 0 AND height > 0),
    CONSTRAINT chk_journal_drawings_byte_size CHECK (byte_size > 0),
    CONSTRAINT chk_journal_drawings_background_key CHECK (CAST(background_key AS CHAR CHARACTER SET binary) IN ('plain', 'calm', 'ocean', 'blossom', 'dark', 'sunny')),
    CONSTRAINT fk_journal_drawings_journal FOREIGN KEY (journal_id) REFERENCES journal_entries (id) ON UPDATE RESTRICT ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE remember_tokens (
    token_id INT NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    token_hash VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (token_id),
    KEY idx_remember_tokens_user_id (user_id),
    CONSTRAINT fk_remember_tokens_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON UPDATE RESTRICT ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE password_recovery_requests (
    recovery_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NULL,
    email_fingerprint CHAR(64) NOT NULL,
    ip_fingerprint CHAR(64) NULL,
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
    KEY idx_password_recovery_ip_created (ip_fingerprint, created_at),
    KEY idx_password_recovery_user_created (user_id, created_at),
    KEY idx_password_recovery_expires (expires_at),
    CONSTRAINT chk_password_recovery_email_fingerprint CHECK (email_fingerprint COLLATE utf8mb4_bin REGEXP '^[a-f0-9]{64}$'),
    CONSTRAINT chk_password_recovery_ip_fingerprint CHECK (ip_fingerprint IS NULL OR ip_fingerprint COLLATE utf8mb4_bin REGEXP '^[a-f0-9]{64}$'),
    CONSTRAINT chk_password_recovery_selector_hash CHECK (session_selector_hash COLLATE utf8mb4_bin REGEXP '^[a-f0-9]{64}$'),
    CONSTRAINT fk_password_recovery_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON UPDATE RESTRICT ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE student_login_attempts (
    attempt_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    email_fingerprint CHAR(64) NOT NULL,
    ip_fingerprint CHAR(64) NOT NULL,
    attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (attempt_id),
    KEY idx_student_login_email_attempted (email_fingerprint, attempted_at),
    KEY idx_student_login_ip_attempted (ip_fingerprint, attempted_at),
    KEY idx_student_login_email_ip_attempted (email_fingerprint, ip_fingerprint, attempted_at),
    KEY idx_student_login_attempted_at (attempted_at),
    CONSTRAINT chk_student_login_email_fingerprint CHECK (email_fingerprint COLLATE utf8mb4_bin REGEXP '^[a-f0-9]{64}$'),
    CONSTRAINT chk_student_login_ip_fingerprint CHECK (ip_fingerprint COLLATE utf8mb4_bin REGEXP '^[a-f0-9]{64}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE student_feedback (
    feedback_id INT NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    feedback_text VARCHAR(1000) NOT NULL,
    allow_public_display TINYINT(1) NOT NULL DEFAULT 0,
    moderation_status VARCHAR(20) NOT NULL DEFAULT 'private',
    moderated_at DATETIME NULL,
    moderated_by_admin_id INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (feedback_id),
    CONSTRAINT uq_student_feedback_user UNIQUE (user_id),
    KEY idx_student_feedback_publication (allow_public_display, moderation_status, rating, moderated_at),
    CONSTRAINT fk_student_feedback_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON UPDATE RESTRICT ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE admin_accounts (
    admin_id INT NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL,
    password VARCHAR(255) NOT NULL,
    auth_version INT UNSIGNED NOT NULL DEFAULT 1,
    role VARCHAR(20) NOT NULL DEFAULT 'admin',
    account_status VARCHAR(20) NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    last_login_at DATETIME NULL,
    PRIMARY KEY (admin_id),
    CONSTRAINT uq_admin_accounts_email UNIQUE (email),
    CONSTRAINT chk_admin_accounts_role CHECK (BINARY role IN ('super_admin', 'admin')),
    CONSTRAINT chk_admin_accounts_status CHECK (account_status IN ('active', 'disabled'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE student_feedback
    ADD CONSTRAINT fk_student_feedback_moderated_by_admin FOREIGN KEY (moderated_by_admin_id) REFERENCES admin_accounts (admin_id) ON UPDATE RESTRICT ON DELETE SET NULL;

CREATE TABLE admin_login_attempts (
    attempt_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    email_fingerprint CHAR(64) NOT NULL,
    ip_fingerprint CHAR(64) NOT NULL,
    attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (attempt_id),
    KEY idx_admin_login_email_attempted (email_fingerprint, attempted_at),
    KEY idx_admin_login_ip_attempted (ip_fingerprint, attempted_at),
    KEY idx_admin_login_email_ip_attempted (email_fingerprint, ip_fingerprint, attempted_at),
    KEY idx_admin_login_attempted_at (attempted_at),
    CONSTRAINT chk_admin_login_email_fingerprint CHECK (email_fingerprint COLLATE utf8mb4_bin REGEXP '^[a-f0-9]{64}$'),
    CONSTRAINT chk_admin_login_ip_fingerprint CHECK (ip_fingerprint COLLATE utf8mb4_bin REGEXP '^[a-f0-9]{64}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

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
    CONSTRAINT chk_admin_password_recovery_email_fingerprint CHECK (email_fingerprint COLLATE utf8mb4_bin REGEXP '^[a-f0-9]{64}$'),
    CONSTRAINT chk_admin_password_recovery_ip_fingerprint CHECK (ip_fingerprint COLLATE utf8mb4_bin REGEXP '^[a-f0-9]{64}$'),
    CONSTRAINT chk_admin_password_recovery_selector_hash CHECK (session_selector_hash COLLATE utf8mb4_bin REGEXP '^[a-f0-9]{64}$'),
    CONSTRAINT fk_admin_password_recovery_admin FOREIGN KEY (admin_id) REFERENCES admin_accounts (admin_id) ON UPDATE RESTRICT ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE admin_test_journal_entries (
    id INT NOT NULL AUTO_INCREMENT,
    admin_id INT NOT NULL,
    prompt_id INT NULL DEFAULT NULL,
    prompt_text VARCHAR(255) NOT NULL,
    journal_text TEXT NOT NULL,
    theme VARCHAR(20) NOT NULL DEFAULT 'calm',
    local_mood VARCHAR(20) NULL DEFAULT NULL,
    ai_emotion VARCHAR(20) NULL DEFAULT NULL,
    ai_summary VARCHAR(200) NULL DEFAULT NULL,
    ai_reflection VARCHAR(400) NULL DEFAULT NULL,
    ai_analysis_status VARCHAR(20) NOT NULL DEFAULT 'not_analyzed',
    ai_error_code VARCHAR(32) NULL DEFAULT NULL,
    ai_analyzed_at DATETIME NULL DEFAULT NULL,
    ai_model VARCHAR(64) NULL DEFAULT NULL,
    ai_prompt_version VARCHAR(32) NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL DEFAULT NULL,
    expires_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_admin_test_journals_admin_created (admin_id, created_at),
    KEY idx_admin_test_journals_prompt_id (prompt_id),
    KEY idx_admin_test_journals_expires_at (expires_at),
    CONSTRAINT chk_admin_test_journals_theme CHECK (CAST(theme AS CHAR CHARACTER SET binary) IN ('default', 'calm', 'ocean', 'blossom', 'dark', 'sunny')),
    CONSTRAINT chk_admin_test_journals_local_mood CHECK (local_mood IS NULL OR CAST(local_mood AS CHAR CHARACTER SET binary) IN ('Happy', 'Sad', 'Anxious', 'Angry', 'Calm', 'Neutral')),
    CONSTRAINT chk_admin_test_journals_ai_emotion CHECK (ai_emotion IS NULL OR CAST(ai_emotion AS CHAR CHARACTER SET binary) IN ('Happy', 'Sad', 'Anxious', 'Angry', 'Calm', 'Neutral')),
    CONSTRAINT chk_admin_test_journals_ai_status CHECK (CAST(ai_analysis_status AS CHAR CHARACTER SET binary) IN ('not_analyzed', 'pending', 'complete', 'failed', 'disabled')),
    CONSTRAINT chk_admin_test_journals_expiry CHECK (expires_at > created_at),
    CONSTRAINT fk_admin_test_journals_admin FOREIGN KEY (admin_id) REFERENCES admin_accounts (admin_id) ON UPDATE RESTRICT ON DELETE CASCADE,
    CONSTRAINT fk_admin_test_journals_prompt FOREIGN KEY (prompt_id) REFERENCES journal_prompts (prompt_id) ON UPDATE RESTRICT ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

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
    CONSTRAINT chk_admin_audit_actor_role CHECK (BINARY actor_role IN ('admin', 'super_admin')),
    CONSTRAINT chk_admin_audit_action CHECK (BINARY action IN ('student.account_disabled', 'student.account_reactivated', 'student.sessions_revoked', 'student.recovery_initiated', 'student.email_changed', 'student.security_recovery_reset')),
    CONSTRAINT fk_admin_audit_actor FOREIGN KEY (actor_admin_id) REFERENCES admin_accounts (admin_id) ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_admin_audit_target FOREIGN KEY (target_user_id) REFERENCES users (user_id) ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE announcements (
    announcement_id INT NOT NULL AUTO_INCREMENT,
    title VARCHAR(150) NOT NULL,
    content TEXT NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'draft',
    published_at DATETIME NULL,
    created_by_admin_id INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    PRIMARY KEY (announcement_id),
    KEY idx_announcements_status_published (status, published_at),
    KEY idx_announcements_created_by (created_by_admin_id),
    CONSTRAINT chk_announcements_status CHECK (CAST(status AS CHAR CHARACTER SET binary) IN ('draft', 'published', 'archived')),
    CONSTRAINT fk_announcements_created_by_admin FOREIGN KEY (created_by_admin_id) REFERENCES admin_accounts (admin_id) ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE journal_safety_screenings (
    screening_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    journal_id INT NOT NULL,
    screening_status VARCHAR(20) NOT NULL DEFAULT 'not_screened',
    classification VARCHAR(32) NULL DEFAULT NULL,
    text_hash CHAR(64) NULL DEFAULT NULL,
    error_code VARCHAR(32) NULL DEFAULT NULL,
    screened_at DATETIME NULL DEFAULT NULL,
    model VARCHAR(64) NULL DEFAULT NULL,
    prompt_version VARCHAR(32) NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (screening_id),
    UNIQUE KEY uq_journal_safety_journal_screening (journal_id, screening_id),
    KEY idx_journal_safety_status_classification (screening_status, classification),
    CONSTRAINT chk_journal_safety_status CHECK (CAST(screening_status AS CHAR CHARACTER SET binary) IN ('not_screened', 'pending', 'complete', 'failed', 'disabled')),
    CONSTRAINT chk_journal_safety_classification CHECK (classification IS NULL OR CAST(classification AS CHAR CHARACTER SET binary) IN ('no_concern', 'potential_distress', 'potential_self_harm')),
    CONSTRAINT chk_journal_safety_state_consistency CHECK ((CAST(screening_status AS CHAR CHARACTER SET binary) = 'complete' AND classification IS NOT NULL AND text_hash IS NOT NULL AND screened_at IS NOT NULL AND model IS NOT NULL AND prompt_version IS NOT NULL AND error_code IS NULL) OR (CAST(screening_status AS CHAR CHARACTER SET binary) <> 'complete' AND classification IS NULL)),
    CONSTRAINT fk_journal_safety_journal FOREIGN KEY (journal_id) REFERENCES journal_entries (id) ON UPDATE RESTRICT ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE journal_safety_current_generations (
    journal_id INT NOT NULL,
    screening_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (journal_id),
    UNIQUE KEY uq_journal_safety_current_screening (screening_id),
    CONSTRAINT fk_journal_safety_current_generation FOREIGN KEY (journal_id, screening_id) REFERENCES journal_safety_screenings (journal_id, screening_id) ON UPDATE RESTRICT ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE journal_safety_human_reviews (
    review_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    screening_id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL,
    created_by_admin_id INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_by_admin_id INT NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (review_id),
    UNIQUE KEY uq_journal_safety_review_screening (screening_id),
    UNIQUE KEY uq_journal_safety_review_identity (review_id, screening_id),
    KEY idx_journal_safety_review_status_updated (status, updated_at),
    KEY idx_journal_safety_review_created_by (created_by_admin_id),
    KEY idx_journal_safety_review_updated_by (updated_by_admin_id),
    CONSTRAINT chk_journal_safety_review_status CHECK (BINARY status IN ('ongoing', 'closed')),
    CONSTRAINT chk_journal_safety_review_version CHECK (version >= 1),
    CONSTRAINT fk_journal_safety_review_screening FOREIGN KEY (screening_id) REFERENCES journal_safety_screenings (screening_id) ON UPDATE RESTRICT ON DELETE CASCADE,
    CONSTRAINT fk_journal_safety_review_created_admin FOREIGN KEY (created_by_admin_id) REFERENCES admin_accounts (admin_id) ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_journal_safety_review_updated_admin FOREIGN KEY (updated_by_admin_id) REFERENCES admin_accounts (admin_id) ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE journal_safety_human_review_events (
    event_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    review_id BIGINT UNSIGNED NOT NULL,
    screening_id BIGINT UNSIGNED NOT NULL,
    actor_admin_id INT NOT NULL,
    actor_role VARCHAR(20) NOT NULL,
    from_status VARCHAR(20) NULL,
    to_status VARCHAR(20) NOT NULL,
    review_version INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (event_id),
    KEY idx_journal_safety_review_event_review_created (review_id, created_at),
    KEY idx_journal_safety_review_event_screening_created (screening_id, created_at),
    KEY idx_journal_safety_review_event_actor_created (actor_admin_id, created_at),
    CONSTRAINT chk_journal_safety_review_event_actor_role CHECK (BINARY actor_role = 'super_admin'),
    CONSTRAINT chk_journal_safety_review_event_from_status CHECK (from_status IS NULL OR BINARY from_status IN ('ongoing', 'closed')),
    CONSTRAINT chk_journal_safety_review_event_to_status CHECK (BINARY to_status IN ('ongoing', 'closed')),
    CONSTRAINT chk_journal_safety_review_event_version CHECK (review_version >= 1),
    CONSTRAINT fk_journal_safety_review_event_review FOREIGN KEY (review_id, screening_id) REFERENCES journal_safety_human_reviews (review_id, screening_id) ON UPDATE RESTRICT ON DELETE CASCADE,
    CONSTRAINT fk_journal_safety_review_event_actor FOREIGN KEY (actor_admin_id) REFERENCES admin_accounts (admin_id) ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE supportive_quotes (
    quote_id INT NOT NULL AUTO_INCREMENT,
    title VARCHAR(100) NOT NULL,
    quote_text VARCHAR(255) NOT NULL,
    display_order INT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    PRIMARY KEY (quote_id),
    CONSTRAINT uq_supportive_quotes_display_order UNIQUE (display_order),
    CONSTRAINT chk_supportive_quotes_status CHECK (CAST(status AS CHAR CHARACTER SET binary) IN ('active', 'inactive')),
    CONSTRAINT chk_supportive_quotes_title_plain CHECK (title NOT LIKE '%<%' AND title NOT LIKE '%>%'),
    CONSTRAINT chk_supportive_quotes_text_plain CHECK (quote_text NOT LIKE '%<%' AND quote_text NOT LIKE '%>%')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO journal_prompts (prompt_key, title, prompt_text, icon, display_order, status)
VALUES
    ('feeling_today', 'Daily Feelings', 'How are you feeling today?', '💭', 1, 'active'),
    ('mind_lately', 'On Your Mind', 'What has been on your mind lately?', '🌿', 2, 'active'),
    ('gratitude', 'Gratitude', 'What is one thing you are grateful for?', '✨', 3, 'active'),
    ('free_write', 'Free Writing', 'Write freely', '📝', 4, 'active');

INSERT INTO supportive_quotes (title, quote_text, display_order, status)
VALUES
    ('Every feeling is worth understanding.', 'Taking a moment to reflect is already a step forward.', 1, 'active'),
    ('Small progress is still progress.', 'Celebrate every step toward becoming healthier.', 2, 'active'),
    ('Healing takes time.', 'Be patient with yourself. Growth doesn''t happen overnight.', 3, 'active'),
    ('Your emotions matter.', 'Listening to yourself is an act of self-care.', 4, 'active'),
    ('You are stronger than you think.', 'Even difficult days help you grow.', 5, 'active'),
    ('Take one step at a time.', 'You don''t have to solve everything today.', 6, 'active'),
    ('Be kind to yourself.', 'Treat yourself with the same compassion you give others.', 7, 'active'),
    ('Every journal entry matters.', 'Your thoughts today can help your future self.', 8, 'active');

INSERT INTO schema_migrations (version)
VALUES ('consolidated_baseline_through_20261009_25');
