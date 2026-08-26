-- MindCheck Admin Authentication Versioning rollback
-- Revert version-aware Admin code before applying this rollback.

ALTER TABLE admin_accounts
    DROP COLUMN auth_version;
