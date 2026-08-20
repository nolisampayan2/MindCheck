-- MindCheck Password Recovery Batch 1 rollback
-- WARNING: this permanently removes all password-recovery attempt records.
-- Apply only when no deployed recovery flow depends on this table.
-- This rollback does not alter users, remember_tokens, or legacy recovery fields.

DROP TABLE password_recovery_requests;
