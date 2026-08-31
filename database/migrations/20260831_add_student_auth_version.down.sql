-- MindCheck Student Authentication Versioning rollback
-- Revert version-aware Student code before applying this rollback.

ALTER TABLE users
    DROP COLUMN auth_version;
