# MindCheck database setup

MindCheck provides an authoritative consolidated baseline for new installations
and retains the original baseline plus ordered migrations for historical
upgrades. Never commit a database dump containing accounts, password hashes,
security answers, journals, AI output, avatars, tokens, login attempts, API
keys, or production credentials.

## Do not mix installation paths

**A new installation imports only `mindcheck_consolidated_baseline.sql`. An
existing installation must never import that file. Do not import the old
baseline or replay historical migrations after importing the consolidated
baseline.**

## New/fresh installation

The commands below are examples. Supply credentials securely through your
deployment platform or an interactive password prompt; do not place passwords
in shell history, scripts, or repository files.

1. Create an empty database using `utf8mb4` and `utf8mb4_general_ci`:

   ```sql
   CREATE DATABASE mindcheck
       CHARACTER SET utf8mb4
       COLLATE utf8mb4_general_ci;
   ```

2. Import `database/mindcheck_consolidated_baseline.sql` into the empty
   database. This creates the final frozen schema directly: 20 application
   tables plus the `schema_migrations` metadata table.

3. **Do not** import `database/baseline.sql` and **do not** replay any of the 25
   historical migrations. Their final effects are already incorporated. The
   `schema_migrations` marker records that fact for operators; the application
   does not depend on or modify this table.

4. Configure private production settings and secrets outside the repository,
   using the deployment platform's secret storage. The runtime database account
   should have only the data privileges the application needs.

5. Use **Secure First-Admin Bootstrap** from the Admin Login page to create the
   first `super_admin`. The fresh database intentionally contains no Admin and
   no default credentials. Generate a unique, high-entropy
   `MINDCHECK_ADMIN_BOOTSTRAP_TOKEN`, remove it immediately after initialization,
   and create future Admins through authenticated Admin Management.

   Admin email-password recovery also requires distinct, high-entropy
   `MINDCHECK_ADMIN_RECOVERY_EMAIL_PEPPER` and
   `MINDCHECK_ADMIN_RECOVERY_IP_PEPPER` values. Never commit or reuse them.

## Existing installations / historical upgrade path

Existing installations must not replace or reset their schema with either
baseline. Continue from the last migration already applied, using the historical
procedure below. Take and verify a backup, confirm the target schema, and apply
only the remaining up migrations exactly once and in this order:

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
25. `20261009_create_policy_acceptances.up.sql`

Example using the MySQL/MariaDB command-line client, with an interactive
password prompt:

```text
mysql --default-character-set=utf8mb4 -h DB_HOST -u DB_USER -p DB_NAME < database/migrations/20260813_add_user_demographics.up.sql
```

Repeat for each remaining migration in the listed order. Do not apply a
baseline to an existing database, and do not re-run an already applied
migration. These files deliberately fail rather than silently accepting
duplicate or divergent schema objects.

The historical upgrade path has no automatic schema-migrations ledger. The
operator must record applied migration filenames in deployment records and
confirm the target schema before applying additional migrations. The marker in
the consolidated baseline applies only to databases created from that file.

## What the historical baseline contains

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
