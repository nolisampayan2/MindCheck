-- MindCheck Admin Login Throttling rollback
-- Drops only failed Admin-login metadata. No Admin accounts are altered.

DROP TABLE admin_login_attempts;
