-- MindCheck Content Management: persistent supportive quote catalog.
-- Review the active database and take an appropriate backup before applying.

CREATE TABLE supportive_quotes (
    quote_id INT NOT NULL AUTO_INCREMENT,
    title VARCHAR(100) NOT NULL,
    quote_text VARCHAR(255) NOT NULL,
    display_order INT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    PRIMARY KEY (quote_id),
    CONSTRAINT uq_supportive_quotes_display_order UNIQUE (display_order),
    CONSTRAINT chk_supportive_quotes_status
        CHECK (CAST(status AS CHAR CHARACTER SET binary) IN ('active', 'inactive')),
    CONSTRAINT chk_supportive_quotes_title_plain
        CHECK (title NOT LIKE '%<%' AND title NOT LIKE '%>%'),
    CONSTRAINT chk_supportive_quotes_text_plain
        CHECK (quote_text NOT LIKE '%<%' AND quote_text NOT LIKE '%>%')
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;

INSERT INTO supportive_quotes (title, quote_text, display_order, status)
VALUES
    ('Every feeling is worth understanding.', 'Taking a moment to reflect is already a step forward.', 1, 'active'),
    ('Small progress is still progress.', 'Celebrate every step toward becoming healthier.', 2, 'active'),
    ('Healing takes time.', 'Be patient with yourself. Growth doesn''t happen overnight.', 3, 'active'),
    ('Your emotions matter.', 'Listening to yourself is an act of self-care.', 4, 'active'),
    ('You are stronger than you think.', 'Even difficult days help you grow.', 5, 'active'),
    ('Take one step at a time.', 'You don''t have to solve everything today.', 6, 'active'),
    ('Be kind to yourself.', 'Treat yourself with the same compassion you give others.', 7, 'active'),
    ('Every journal entry matters.', 'Your thoughts today can help your future self.', 8, 'active');
