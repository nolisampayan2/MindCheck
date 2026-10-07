-- MindCheck Safety Human Review Batch 5C
-- Structured Admin follow-up for an exact immutable Safety generation.
-- No journal, Student identity, automated result, AI output, or notes are copied.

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
    CONSTRAINT chk_journal_safety_review_status
        CHECK (BINARY status IN ('ongoing', 'closed')),
    CONSTRAINT chk_journal_safety_review_version
        CHECK (version >= 1),
    CONSTRAINT fk_journal_safety_review_screening
        FOREIGN KEY (screening_id)
        REFERENCES journal_safety_screenings (screening_id)
        ON UPDATE RESTRICT
        ON DELETE CASCADE,
    CONSTRAINT fk_journal_safety_review_created_admin
        FOREIGN KEY (created_by_admin_id)
        REFERENCES admin_accounts (admin_id)
        ON UPDATE RESTRICT
        ON DELETE RESTRICT,
    CONSTRAINT fk_journal_safety_review_updated_admin
        FOREIGN KEY (updated_by_admin_id)
        REFERENCES admin_accounts (admin_id)
        ON UPDATE RESTRICT
        ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;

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
    CONSTRAINT chk_journal_safety_review_event_actor_role
        CHECK (BINARY actor_role = 'super_admin'),
    CONSTRAINT chk_journal_safety_review_event_from_status
        CHECK (from_status IS NULL OR BINARY from_status IN ('ongoing', 'closed')),
    CONSTRAINT chk_journal_safety_review_event_to_status
        CHECK (BINARY to_status IN ('ongoing', 'closed')),
    CONSTRAINT chk_journal_safety_review_event_version
        CHECK (review_version >= 1),
    CONSTRAINT fk_journal_safety_review_event_review
        FOREIGN KEY (review_id, screening_id)
        REFERENCES journal_safety_human_reviews (review_id, screening_id)
        ON UPDATE RESTRICT
        ON DELETE CASCADE,
    CONSTRAINT fk_journal_safety_review_event_actor
        FOREIGN KEY (actor_admin_id)
        REFERENCES admin_accounts (admin_id)
        ON UPDATE RESTRICT
        ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;
