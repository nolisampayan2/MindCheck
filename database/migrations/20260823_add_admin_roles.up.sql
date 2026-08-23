-- MindCheck Admin Roles Batch 1
-- Apply this schema migration before deploying code that selects admin_accounts.role.
-- Existing accounts intentionally remain ordinary admins until an operator verifies
-- the exact original administrator in the target environment and promotes it with
-- a separately reviewed, prepared/controlled UPDATE by its known admin_id or email.
-- Do not expose Admin Management until that verification and promotion are complete.

ALTER TABLE admin_accounts
    ADD COLUMN role VARCHAR(20) NOT NULL DEFAULT 'admin' AFTER password,
    ADD CONSTRAINT chk_admin_accounts_role
        CHECK (BINARY role IN ('super_admin', 'admin'));

