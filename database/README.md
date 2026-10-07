# MindCheck database setup

MindCheck uses a sanitized, data-free baseline plus ordered incremental
migrations. Never commit a database dump containing accounts, password hashes,
security answers, journals, AI output, avatars, tokens, login attempts, API
keys, or production credentials.

## Fresh installation

The commands below are examples. Supply credentials securely through your
deployment platform or an interactive password prompt; do not place passwords
in shell history, scripts, or repository files.

1. Create an empty database using `utf8mb4` and `utf8mb4_general_ci`:

   ```sql
   CREATE DATABASE mindcheck
       CHARACTER SET utf8mb4
       COLLATE utf8mb4_general_ci;
   ```

2. Apply `database/baseline.sql` to that empty database.

3. Apply the following up migrations exactly once and in this order:

   1. `20260813_add_user_demographics.up.sql`
   2. `20260813_create_admin_accounts.up.sql`
   3. `20260813_create_announcements.up.sql`
   4. `20260813_create_journal_prompts.up.sql`
   5. `20260813_add_journal_ai_fields.up.sql`
   6. `20260814_add_creative_journals.up.sql`
   7. `20260820_create_password_recovery_requests.up.sql`
   8. `20260820_add_password_recovery_ip_throttling.up.sql`
   9. `20260820_create_student_login_attempts.up.sql`
   10. `20260823_add_admin_roles.up.sql`
   11. `20260823_add_student_onboarding_version.up.sql`
   12. `20260823_create_admin_login_attempts.up.sql`
   13. `20260826_add_admin_auth_version.up.sql`
   14. `20260828_create_admin_password_recovery_requests.up.sql`
   15. `20260831_add_student_auth_version.up.sql`
   16. `20261006_create_admin_test_journal_entries.up.sql`
   17. `20261006_create_student_feedback.up.sql`
   18. `20261006_add_student_feedback_publication.up.sql`
   19. `20261006_create_journal_safety_screenings.up.sql`
   20. `20261007_add_student_account_control_foundation.up.sql`
   21. `20261007_create_admin_audit_events.up.sql`
   22. `20261007_add_immutable_journal_safety_generations.up.sql`
   23. `20261007_create_journal_safety_human_reviews.up.sql`
   24. `20261007_create_supportive_quotes.up.sql`

   Example using the MySQL/MariaDB command-line client from the repository
   root, with an interactive password prompt:

   ```text
   mysql --default-character-set=utf8mb4 -h DB_HOST -u DB_USER -p DB_NAME < database/baseline.sql
   mysql --default-character-set=utf8mb4 -h DB_HOST -u DB_USER -p DB_NAME < database/migrations/20260813_add_user_demographics.up.sql
   ```

   Repeat the second form for each remaining migration in the listed order.
   Do not apply the baseline to an existing database, and do not re-run an
   already applied migration. These files deliberately fail rather than
   silently accepting duplicate or divergent schema objects.

4. The fresh production database intentionally contains zero administrator
   accounts. Generate a unique, high-entropy deployment secret and configure it
   as `MINDCHECK_ADMIN_BOOTSTRAP_TOKEN`. Do not commit the token, place it in a
   URL, or reuse an application password.

5. Visit **Initial Administrator Setup** from the Admin Login page and create
   the first account. The server always creates this account as an active
   `super_admin`; no default credentials are provided.

6. Confirm that Initial Administrator Setup is no longer available after the
   account is created. Remove `MINDCHECK_ADMIN_BOOTSTRAP_TOKEN` from the
   production environment immediately after initialization.

7. Create all future administrator accounts through the authenticated Admin
   Management interface. The bootstrap route must never be used as permanent
   administrator registration.

8. Configure the application environment variables described by the deployment
   plan. The runtime database account should have only the data privileges the
   application needs. Use a separate, temporary migration account for schema
   changes when practical.

   Admin email-password recovery additionally requires distinct, high-entropy
   `MINDCHECK_ADMIN_RECOVERY_EMAIL_PEPPER` and
   `MINDCHECK_ADMIN_RECOVERY_IP_PEPPER` values. Do not reuse Student-recovery
   or Admin-login peppers, and never commit their values. Apply the Admin
   password-recovery migration before deploying any recovery routes. The table
   stores only hashes/fingerprints and recovery lifecycle metadata; recovery
   request handling should run its bounded stale-row cleanup helper.

## Existing installations

Do not apply `baseline.sql` to an existing MindCheck database. Existing
installations continue from the last migration they have already applied. Take
and verify a backup before applying any later migration.

This repository does not currently maintain a schema-migrations ledger. The
operator must record applied migration filenames in deployment records and
confirm the target schema before applying additional migrations.

## What the baseline contains

The baseline represents the schema immediately before the first dated
incremental migrations:

- `users`: Student identity, authentication hashes, legacy security-question
  fields, creation timestamp, and nullable avatar reference.
- `journal_entries`: Student-owned text journal entries, local mood, theme, and
  creation timestamp.
- `remember_tokens`: hashed persistent-login tokens owned by a Student.

The baseline has no rows. Admin accounts, announcements, managed prompts,
creative journals, AI fields, Student and Admin recovery requests, throttling
tables, demographics, roles, and onboarding state are added only by the
ordered migrations above.
