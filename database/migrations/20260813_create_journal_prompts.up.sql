-- MindCheck Content Batch 1A
-- Review the active database and take an appropriate backup before applying.
-- This migration creates the global journal prompt catalog, seeds exactly the
-- four current production prompts, and adds an optional catalog identity to
-- journal_entries. It does not change existing prompt snapshots or application behavior.

CREATE TABLE journal_prompts (
    prompt_id INT NOT NULL AUTO_INCREMENT,
    prompt_key VARCHAR(64) NOT NULL,
    title VARCHAR(100) NOT NULL,
    prompt_text VARCHAR(255) NOT NULL,
    icon VARCHAR(16) NOT NULL,
    display_order INT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    PRIMARY KEY (prompt_id),
    CONSTRAINT uq_journal_prompts_key UNIQUE (prompt_key),
    CONSTRAINT uq_journal_prompts_display_order UNIQUE (display_order),
    CONSTRAINT chk_journal_prompts_status
        CHECK (
            CAST(status AS CHAR CHARACTER SET binary)
            IN ('active', 'inactive')
        ),
    CONSTRAINT chk_journal_prompts_icon_plain
        CHECK (icon NOT LIKE '%<%' AND icon NOT LIKE '%>%')
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;

INSERT INTO journal_prompts
    (prompt_key, title, prompt_text, icon, display_order, status)
VALUES
    ('feeling_today', 'Daily Feelings', 'How are you feeling today?', '💭', 1, 'active'),
    ('mind_lately', 'On Your Mind', 'What has been on your mind lately?', '🌿', 2, 'active'),
    ('gratitude', 'Gratitude', 'What is one thing you are grateful for?', '✨', 3, 'active'),
    ('free_write', 'Free Writing', 'Write freely', '📝', 4, 'active');

ALTER TABLE journal_entries
    ADD COLUMN prompt_id INT NULL DEFAULT NULL AFTER user_id,
    ADD KEY idx_journal_entries_prompt_id (prompt_id),
    ADD CONSTRAINT fk_journal_entries_prompt
        FOREIGN KEY (prompt_id)
        REFERENCES journal_prompts (prompt_id)
        ON UPDATE RESTRICT
        ON DELETE RESTRICT;
