-- MindCheck Creative Journal Batch 1 rollback
-- WARNING: rollback is unsafe while drawing journals or drawing metadata exist.
-- External drawing-file cleanup is a separate operational responsibility and
-- is intentionally not attempted by this SQL migration.

DELIMITER $$

CREATE PROCEDURE assert_creative_journal_rollback_safe()
BEGIN
    IF (SELECT COUNT(*) FROM journal_drawings) <> 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Rollback refused: journal_drawings must be empty';
    END IF;

    IF (SELECT COUNT(*) FROM journal_entries WHERE entry_type = 'drawing') <> 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Rollback refused: drawing journal entries still exist';
    END IF;

    IF (
        SELECT COUNT(*)
        FROM journal_entries
        WHERE prompt IS NULL OR journal_text IS NULL OR theme IS NULL
    ) <> 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Rollback refused: text-only columns contain NULL values';
    END IF;
END$$

DELIMITER ;

CALL assert_creative_journal_rollback_safe();
DROP PROCEDURE assert_creative_journal_rollback_safe;

DROP TABLE journal_drawings;

ALTER TABLE journal_entries
    DROP CONSTRAINT chk_journal_entries_entry_type,
    DROP COLUMN entry_type,
    MODIFY COLUMN prompt TEXT NOT NULL,
    MODIFY COLUMN journal_text TEXT NOT NULL,
    MODIFY COLUMN theme VARCHAR(20) NOT NULL DEFAULT 'calm';
