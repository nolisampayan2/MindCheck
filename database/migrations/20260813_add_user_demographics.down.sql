-- MindCheck Demographics Batch 1 rollback
-- WARNING: Applying this rollback permanently removes any stored gender and
-- birth-year values. Apply only when intentionally rolling back the matching
-- optional-demographics migration.
-- This rollback does not modify other student, journal, admin, or AI fields.

ALTER TABLE users
    DROP CONSTRAINT chk_users_gender,
    DROP CONSTRAINT chk_users_birth_year,
    DROP COLUMN birth_year,
    DROP COLUMN gender;
