-- MindCheck Content Batch 1A rollback
-- WARNING: Applying this rollback permanently removes the journal prompt catalog.
-- It first removes only the optional catalog relationship from journal_entries.
-- Existing journal_entries.prompt snapshots and all other journal data remain intact.

ALTER TABLE journal_entries
    DROP FOREIGN KEY fk_journal_entries_prompt,
    DROP INDEX idx_journal_entries_prompt_id,
    DROP COLUMN prompt_id;

DROP TABLE journal_prompts;
