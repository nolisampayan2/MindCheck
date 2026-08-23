-- MindCheck Student Onboarding V1 rollback
-- WARNING: This removes saved Student onboarding acknowledgement state. If V1 is
-- deployed again later, existing accounts must be backfilled before it is enabled.

ALTER TABLE users
    DROP COLUMN student_onboarding_version;
