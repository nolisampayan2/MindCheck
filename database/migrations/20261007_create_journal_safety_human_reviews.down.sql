-- MindCheck Safety Human Review Batch 5C rollback
-- This intentionally removes Human Follow-up state and its structured events.

DROP TABLE journal_safety_human_review_events;
DROP TABLE journal_safety_human_reviews;
