-- MindCheck Admin Student Testing Mode Batch 1
-- Apply once after taking a database backup and reviewing the target schema.
-- This migration creates isolated, Admin-owned test journal storage only.
-- It does not alter production Student accounts, journals, analytics, or reports.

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
    CONSTRAINT chk_admin_test_journals_theme
        CHECK (
            CAST(theme AS CHAR CHARACTER SET binary)
            IN ('default', 'calm', 'ocean', 'blossom', 'dark', 'sunny')
        ),
    CONSTRAINT chk_admin_test_journals_local_mood
        CHECK (
            local_mood IS NULL
            OR CAST(local_mood AS CHAR CHARACTER SET binary)
                IN ('Happy', 'Sad', 'Anxious', 'Angry', 'Calm', 'Neutral')
        ),
    CONSTRAINT chk_admin_test_journals_ai_emotion
        CHECK (
            ai_emotion IS NULL
            OR CAST(ai_emotion AS CHAR CHARACTER SET binary)
                IN ('Happy', 'Sad', 'Anxious', 'Angry', 'Calm', 'Neutral')
        ),
    CONSTRAINT chk_admin_test_journals_ai_status
        CHECK (
            CAST(ai_analysis_status AS CHAR CHARACTER SET binary)
            IN ('not_analyzed', 'pending', 'complete', 'failed', 'disabled')
        ),
    CONSTRAINT chk_admin_test_journals_expiry
        CHECK (expires_at > created_at),
    CONSTRAINT fk_admin_test_journals_admin
        FOREIGN KEY (admin_id)
        REFERENCES admin_accounts (admin_id)
        ON UPDATE RESTRICT
        ON DELETE CASCADE,
    CONSTRAINT fk_admin_test_journals_prompt
        FOREIGN KEY (prompt_id)
        REFERENCES journal_prompts (prompt_id)
        ON UPDATE RESTRICT
        ON DELETE SET NULL
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;
