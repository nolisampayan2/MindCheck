-- MindCheck Safety Screening Batch 2B
-- Apply once after taking a database backup and reviewing the target schema.
-- This migration creates current-state safety-screening storage only.
-- It does not backfill journals or add Safety AI or human-review behavior.

CREATE TABLE journal_safety_screenings (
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
    PRIMARY KEY (journal_id),
    KEY idx_journal_safety_status_classification (screening_status, classification),
    CONSTRAINT chk_journal_safety_status
        CHECK (
            CAST(screening_status AS CHAR CHARACTER SET binary)
            IN ('not_screened', 'pending', 'complete', 'failed', 'disabled')
        ),
    CONSTRAINT chk_journal_safety_classification
        CHECK (
            classification IS NULL
            OR CAST(classification AS CHAR CHARACTER SET binary)
                IN ('no_concern', 'potential_distress', 'potential_self_harm')
        ),
    CONSTRAINT chk_journal_safety_state_consistency
        CHECK (
            (
                CAST(screening_status AS CHAR CHARACTER SET binary) = 'complete'
                AND classification IS NOT NULL
                AND text_hash IS NOT NULL
                AND screened_at IS NOT NULL
                AND model IS NOT NULL
                AND prompt_version IS NOT NULL
                AND error_code IS NULL
            )
            OR
            (
                CAST(screening_status AS CHAR CHARACTER SET binary) <> 'complete'
                AND classification IS NULL
            )
        ),
    CONSTRAINT fk_journal_safety_journal
        FOREIGN KEY (journal_id)
        REFERENCES journal_entries (id)
        ON UPDATE RESTRICT
        ON DELETE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;
