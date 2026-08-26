-- MindCheck Admin Authentication Versioning
-- Apply this migration before deploying Admin code that requires auth_version.
-- Existing Admin accounts start at version 1; pre-deployment sessions will be
-- required to sign in again because they do not carry an auth-version claim.

ALTER TABLE admin_accounts
    ADD COLUMN auth_version INT UNSIGNED NOT NULL DEFAULT 1 AFTER password;
