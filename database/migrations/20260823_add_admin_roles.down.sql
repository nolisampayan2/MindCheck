-- MindCheck Admin Roles Batch 1 rollback
-- WARNING: this removes all administrator role assignments. Do not roll back while
-- any deployed feature depends on Super Admin authorization.

ALTER TABLE admin_accounts
    DROP CONSTRAINT chk_admin_accounts_role,
    DROP COLUMN role;

