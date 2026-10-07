-- MindCheck Safety Screening Batch 5B
-- Convert the current-state Safety row into immutable, identifiable generations.
-- Existing rows become the one known current generation for their journal. This
-- migration does not infer or backfill any earlier screening history.

ALTER TABLE journal_safety_screenings
    DROP PRIMARY KEY,
    ADD COLUMN screening_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT FIRST,
    ADD PRIMARY KEY (screening_id),
    ADD UNIQUE KEY uq_journal_safety_journal_screening (journal_id, screening_id);

CREATE TABLE journal_safety_current_generations (
    journal_id INT NOT NULL,
    screening_id BIGINT UNSIGNED NOT NULL,

    PRIMARY KEY (journal_id),
    UNIQUE KEY uq_journal_safety_current_screening (screening_id),
    CONSTRAINT fk_journal_safety_current_generation
        FOREIGN KEY (journal_id, screening_id)
        REFERENCES journal_safety_screenings (journal_id, screening_id)
        ON UPDATE RESTRICT
        ON DELETE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;

INSERT INTO journal_safety_current_generations (journal_id, screening_id)
SELECT journal_id, screening_id
FROM journal_safety_screenings;
