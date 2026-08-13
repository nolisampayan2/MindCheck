-- MindCheck Announcements Batch 1
-- Review the active database and take an appropriate backup before applying.
-- This migration creates the announcements content foundation only.
-- It does not create or seed any announcement records.

CREATE TABLE announcements (
    announcement_id INT NOT NULL AUTO_INCREMENT,
    title VARCHAR(150) NOT NULL,
    content TEXT NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'draft',
    published_at DATETIME NULL,
    created_by_admin_id INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    PRIMARY KEY (announcement_id),
    KEY idx_announcements_status_published (status, published_at),
    KEY idx_announcements_created_by (created_by_admin_id),
    CONSTRAINT chk_announcements_status
        CHECK (
            CAST(status AS CHAR CHARACTER SET binary)
            IN ('draft', 'published', 'archived')
        ),
    CONSTRAINT fk_announcements_created_by_admin
        FOREIGN KEY (created_by_admin_id)
        REFERENCES admin_accounts (admin_id)
        ON UPDATE RESTRICT
        ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;
