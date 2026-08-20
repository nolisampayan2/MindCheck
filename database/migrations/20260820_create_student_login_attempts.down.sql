-- MindCheck Auth Hardening Batch 1A rollback
-- Drops only failed-login throttling metadata. No users or authentication data are altered.

DROP TABLE student_login_attempts;
