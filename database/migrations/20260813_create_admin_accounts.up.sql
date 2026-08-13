-- MindCheck Admin Batch 1
-- Review the active database and take an appropriate backup before applying.
-- This migration creates the separate admin account foundation only.
-- It does not create or seed an administrator account.

CREATE TABLE admin_accounts (
    admin_id INT NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL,
    password VARCHAR(255) NOT NULL,
    account_status VARCHAR(20) NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    last_login_at DATETIME NULL,
    PRIMARY KEY (admin_id),
    CONSTRAINT uq_admin_accounts_email UNIQUE (email),
    CONSTRAINT chk_admin_accounts_status
        CHECK (account_status IN ('active', 'disabled'))
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;
