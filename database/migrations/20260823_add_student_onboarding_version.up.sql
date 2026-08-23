-- MindCheck Student Onboarding V1
-- Apply this migration completely before enabling the onboarding application code.
-- The temporary default of 1 protects every account that exists before enablement,
-- including an account created while this migration is running. Once the column is
-- established, the final default of 0 applies only to genuinely new Student accounts.
-- MindCheck stores Student accounts in users; Admin accounts use admin_accounts and
-- are not modified by this migration.

ALTER TABLE users
    ADD COLUMN student_onboarding_version SMALLINT UNSIGNED NOT NULL DEFAULT 1
        AFTER birth_year;

UPDATE users
SET student_onboarding_version = 1;

ALTER TABLE users
    ALTER COLUMN student_onboarding_version SET DEFAULT 0;
