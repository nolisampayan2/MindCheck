# MindCheck production package

Build releases from an explicit allowlist; never upload the repository itself.

## Build

From the repository root, choose a new output directory outside the repository:

```powershell
powershell -ExecutionPolicy Bypass -File deployment/build-production-package.ps1 `
    -OutputDirectory C:\path\to\new\mindcheck-release
```

The output contains:

- `public_html`: the only content intended for the website document root.
- `operator`: private database/configuration material that must never be placed
  under `public_html`.
- `PACKAGE-MANIFEST.txt`: the exact generated file inventory.

The builder refuses an existing output path and any destination inside the
repository. It selects only tracked or non-ignored allowlisted runtime files,
so ignored private configuration and stored media cannot enter the package.

## Private configuration

1. In Hostinger File Manager, discover the actual account and `public_html`
   paths; do not assume an account-specific path.
2. Create a PHP-readable directory outside `public_html`.
3. Copy `operator/production-config.template.php` there as `config.php`.
4. Replace placeholders privately with new production values.
5. Configure the server-side environment value `MINDCHECK_PRIVATE_CONFIG_PATH`
   with the absolute path to that file.
6. Keep the file out of source control and verify it cannot be requested over
   HTTP.

An explicitly configured path must be absolute, outside the application and
document roots, and resolve to a readable, regular PHP file returning an array.
An invalid explicit path fails closed with a generic service-unavailable response. If no explicit path is supplied, the
legacy external location and denied in-project local-development fallback remain
available for compatibility; individual `MINDCHECK_*` environment values also
continue to take precedence.

## Database and launch

For a fresh deployment into a new empty database, import only
`operator/mindcheck_consolidated_baseline.sql`. Never replay
`database/baseline.sql` or historical migrations after that import. Confirm 20
application tables plus the `schema_migrations` metadata table (21 tables in
total), including `policy_acceptances`, four journal prompts, eight supportive
quotes, zero Students, and zero Admins.

For an existing database, never import the consolidated baseline over the
existing schema. Take and verify a backup, confirm the current schema, and apply
only the approved remaining forward migration documented in `database/README.md`.
For the policy-acceptance integration, that migration is
`operator/20261009_create_policy_acceptances.up.sql`. This SQL file is private
operator material: never upload the `operator` directory or any SQL file into
`public_html`. Confirm the correct production database, then create and verify a
production database backup before executing only this approved forward migration
when the existing database requires it. Verify that `policy_acceptances` exists
before enabling the updated registration code. Uploading or Git-deploying PHP
files does not automatically execute SQL migrations.

A migrated historical database has 20 application tables and may have no
`schema_migrations` metadata table; do not expect the fresh-install total of 21
tables on that path. Never import the consolidated baseline over an existing
production database.

Use Hostinger hPanel to force HTTPS. Configure a temporary high-entropy
`MINDCHECK_ADMIN_BOOTSTRAP_TOKEN`, create the first Super Admin through Initial
Administrator Setup, verify normal login, then remove the token immediately.

Keep AI, Safety, and email disabled until their server-side keys and outbound
HTTPS behavior are ready for controlled production smoke tests.

## Pre-upload checklist

- Run `dev/production_package_qa.ps1`.
- Upload only `public_html` contents.
- Keep `operator` and `PACKAGE-MANIFEST.txt` private.
- Set PHP 8.2, disable displayed errors, and enable protected error logging.
- Verify root and nested `.htaccess` rules return denial responses.
- Re-verify the Philippine support contacts against authoritative sources.
- Confirm no `.git`, `/dev`, SQL, log, private configuration, or stored media is
  present under the document root.
