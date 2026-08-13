-- MindCheck Phase 2B Batch 1 rollback
-- Apply only when intentionally rolling back the matching up migration.
-- This removes stored AI analysis fields and their data; take a backup first.

ALTER TABLE journal_entries
    DROP COLUMN updated_at,
    DROP COLUMN ai_prompt_version,
    DROP COLUMN ai_model,
    DROP COLUMN ai_analyzed_at,
    DROP COLUMN ai_analysis_status,
    DROP COLUMN ai_reflection,
    DROP COLUMN ai_summary,
    DROP COLUMN ai_emotion;
