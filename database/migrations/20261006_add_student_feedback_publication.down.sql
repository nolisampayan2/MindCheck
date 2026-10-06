-- MindCheck Public Student Reviews Batch 2B rollback
-- Removes only the publication-consent and moderation-state extension.

ALTER TABLE student_feedback
    DROP FOREIGN KEY fk_student_feedback_moderated_by_admin,
    DROP INDEX idx_student_feedback_publication,
    DROP COLUMN moderated_by_admin_id,
    DROP COLUMN moderated_at,
    DROP COLUMN moderation_status,
    DROP COLUMN allow_public_display;
