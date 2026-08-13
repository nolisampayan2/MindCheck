-- MindCheck Phase 2B Batch 1
-- Apply once after taking a database backup and reviewing the target schema.

ALTER TABLE journal_entries
    ADD COLUMN ai_emotion VARCHAR(20) NULL AFTER mood,
    ADD COLUMN ai_summary VARCHAR(200) NULL AFTER ai_emotion,
    ADD COLUMN ai_reflection VARCHAR(400) NULL AFTER ai_summary,
    ADD COLUMN ai_analysis_status VARCHAR(20) NOT NULL DEFAULT 'not_analyzed' AFTER ai_reflection,
    ADD COLUMN ai_analyzed_at DATETIME NULL AFTER ai_analysis_status,
    ADD COLUMN ai_model VARCHAR(64) NULL AFTER ai_analyzed_at,
    ADD COLUMN ai_prompt_version VARCHAR(32) NULL AFTER ai_model,
    ADD COLUMN updated_at DATETIME NULL AFTER created_at;
