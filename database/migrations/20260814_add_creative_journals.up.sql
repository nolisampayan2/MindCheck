-- MindCheck Creative Journal Batch 1
-- Apply once after reviewing the active schema and taking an appropriate backup.
-- This migration adds only the type discriminator and drawing metadata foundation.
-- It does not create drawing files or alter existing journal content.

ALTER TABLE journal_entries
    ADD COLUMN entry_type VARCHAR(20) NOT NULL DEFAULT 'text' AFTER prompt_id,
    MODIFY COLUMN prompt TEXT NULL DEFAULT NULL,
    MODIFY COLUMN journal_text TEXT NULL DEFAULT NULL,
    MODIFY COLUMN theme VARCHAR(20) NULL DEFAULT 'calm',
    ADD CONSTRAINT chk_journal_entries_entry_type
        CHECK (
            CAST(entry_type AS CHAR CHARACTER SET binary)
            IN ('text', 'drawing')
        );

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
    CONSTRAINT chk_journal_drawings_dimensions
        CHECK (width > 0 AND height > 0),
    CONSTRAINT chk_journal_drawings_byte_size
        CHECK (byte_size > 0),
    CONSTRAINT chk_journal_drawings_background_key
        CHECK (
            CAST(background_key AS CHAR CHARACTER SET binary)
            IN ('plain', 'calm', 'ocean', 'blossom', 'dark', 'sunny')
        ),
    CONSTRAINT fk_journal_drawings_journal
        FOREIGN KEY (journal_id)
        REFERENCES journal_entries (id)
        ON UPDATE RESTRICT
        ON DELETE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;
