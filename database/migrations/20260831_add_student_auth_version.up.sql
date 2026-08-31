-- MindCheck Student Authentication Versioning
-- Apply this migration before deploying Student code that requires auth_version.
-- Existing Student accounts start at version 1; pre-deployment sessions will be
-- required to sign in again because they do not carry an auth-version claim.

ALTER TABLE users
    ADD COLUMN auth_version INT UNSIGNED NOT NULL DEFAULT 1 AFTER password;
