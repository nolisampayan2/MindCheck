-- MindCheck Legal Acceptance Schema Preparation rollback
-- WARNING: Applying this rollback permanently removes all policy-acceptance
-- evidence recorded after the matching forward migration was applied.
-- Apply only when intentionally rolling back the matching migration.

DROP TABLE policy_acceptances;
