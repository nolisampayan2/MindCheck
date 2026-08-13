-- MindCheck Announcements Batch 1 rollback
-- WARNING: Applying this rollback permanently removes all announcement records.
-- Apply only when intentionally rolling back the matching announcements migration.
-- Because announcements references admin_accounts, apply this rollback before any
-- migration that removes the admin_accounts table.

DROP TABLE announcements;
