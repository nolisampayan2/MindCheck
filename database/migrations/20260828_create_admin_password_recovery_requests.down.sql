-- MindCheck Admin Password Recovery Batch 1 rollback
-- WARNING: this permanently removes Admin password-recovery attempt records.
-- Apply only after recovery code depending on this table has been rolled back.

DROP TABLE admin_password_recovery_requests;
