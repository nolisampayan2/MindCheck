-- MindCheck Safety Screening Batch 5B rollback
-- Rollback is intentionally refused once any journal has multiple screening
-- generations. The guard below fails before data or the current pointer is
-- removed, because collapsing history to one mutable row would be destructive.

ALTER TABLE journal_safety_screenings
    ADD UNIQUE KEY uq_journal_safety_rollback_guard (journal_id);

DROP TABLE journal_safety_current_generations;

ALTER TABLE journal_safety_screenings
    MODIFY COLUMN screening_id BIGINT UNSIGNED NOT NULL;

ALTER TABLE journal_safety_screenings
    DROP INDEX uq_journal_safety_journal_screening,
    DROP PRIMARY KEY;

ALTER TABLE journal_safety_screenings
    DROP COLUMN screening_id;

ALTER TABLE journal_safety_screenings
    DROP INDEX uq_journal_safety_rollback_guard,
    ADD PRIMARY KEY (journal_id);
