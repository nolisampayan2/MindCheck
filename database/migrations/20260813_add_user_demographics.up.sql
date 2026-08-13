-- MindCheck Demographics Batch 1
-- Review the active database and take an appropriate backup before applying.
-- This migration adds optional demographic fields to student accounts.
-- It does not backfill, infer, or require demographic values for existing users.

ALTER TABLE users
    ADD COLUMN gender VARCHAR(20) NULL DEFAULT NULL AFTER profile_image,
    ADD COLUMN birth_year SMALLINT UNSIGNED NULL DEFAULT NULL AFTER gender,
    ADD CONSTRAINT chk_users_gender
        CHECK (
            gender IS NULL
            OR BINARY gender IN ('Male', 'Female', 'Non-binary', 'Prefer not to say')
        ),
    ADD CONSTRAINT chk_users_birth_year
        CHECK (
            birth_year IS NULL
            OR birth_year BETWEEN 1900 AND 2100
        );
