-- MindCheck Public Student Reviews Batch 2B
-- Adds explicit student consent and future moderation state to feedback.
-- Existing feedback remains private and is not approved for public display.

ALTER TABLE student_feedback
    ADD COLUMN allow_public_display TINYINT(1) NOT NULL DEFAULT 0
        AFTER feedback_text,
    ADD COLUMN moderation_status VARCHAR(20) NOT NULL DEFAULT 'private'
        AFTER allow_public_display,
    ADD COLUMN moderated_at DATETIME NULL
        AFTER moderation_status,
    ADD COLUMN moderated_by_admin_id INT NULL
        AFTER moderated_at,
    ADD KEY idx_student_feedback_publication
        (allow_public_display, moderation_status, rating, moderated_at),
    ADD CONSTRAINT fk_student_feedback_moderated_by_admin
        FOREIGN KEY (moderated_by_admin_id)
        REFERENCES admin_accounts (admin_id)
        ON UPDATE RESTRICT
        ON DELETE SET NULL;
