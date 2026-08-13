-- MindCheck Admin Batch 1 rollback
-- WARNING: Applying this rollback permanently removes all admin account records.
-- Apply only when intentionally rolling back the matching admin_accounts migration.
-- This rollback does not modify student users, journals, remember tokens, or AI data.

DROP TABLE admin_accounts;
