# MindCheck AI Phase 1 results

## Executive conclusion

Phase 1 provides sufficient engineering evidence to proceed to Phase 2 integration planning with Groq and `openai/gpt-oss-20b`. It does not establish 100% real-world accuracy, authorize production deployment, or replace human judgment. The feature must remain supportive and non-diagnostic.

## Frozen configuration

- Provider: Groq
- Model: `openai/gpt-oss-20b`
- Output: strict JSON Schema with exactly `emotion`, `summary`, and `reflection`
- Labels: Happy, Sad, Anxious, Angry, Calm, Neutral
- Summary maximum: 200 characters
- Reflection maximum: 400 characters; preferred approximately 150–250 characters
- Languages evaluated: English, Filipino/Tagalog, and Taglish

## Test Run #2 — diagnostic baseline

| Metric | Result |
|---|---:|
| Total | 24 |
| Completed valid | 22 |
| PASS | 19 |
| MISMATCH | 3 |
| ERROR | 2 |
| Emotion accuracy | 86.4% |
| Invalid responses | 0 |
| Average latency | 620 ms |

Language accuracy:

| Language | Accuracy |
|---|---:|
| English | 100.0% (10/10) |
| Tagalog | 66.7% (4/6) |
| Taglish | 83.3% (5/6) |

Emotion accuracy:

| Emotion | Accuracy |
|---|---:|
| Happy | 66.7% (2/3) |
| Sad | 100.0% (4/4) |
| Anxious | 100.0% (4/4) |
| Angry | 50.0% (2/4) |
| Calm | 100.0% (3/3) |
| Neutral | 100.0% (4/4) |

This run exposed weaknesses in Filipino/Tagalog/Taglish interpretation and in distinguishing Angry from Sad. A general semantic prompt improvement followed. It defined all six labels, strengthened language-independent interpretation, and clarified that irritation, frustration, resentment, unfairness, disrespect, and repeated boundary violations can support Angry. It preserved negation, mixed emotions, transitions, slang, and current-versus-past handling. It did not contain evaluation sentences or case-specific answers.

## Test Run #3 — final original evaluation

| Metric | Result |
|---|---:|
| Total | 24 |
| Completed valid | 24 |
| PASS | 24 |
| MISMATCH | 0 |
| ERROR | 0 |
| Emotion accuracy | 100.0% |
| Invalid responses | 0 (0.0%) |
| Average latency | 728 ms |

Language accuracy was English 100.0% (12/12), Tagalog 100.0% (6/6), and Taglish 100.0% (6/6). Every emotion label scored 100.0% (4/4).

## Blind Validation Run #1

The prompt and model were frozen before blind validation. The blind set contains 24 independently labeled new synthetic entries, four per emotion and eight each in English, Tagalog, and Taglish. It has unique IDs and texts and no exact text overlap with the original set.

| Metric | Result |
|---|---:|
| Total | 24 |
| Completed valid | 24 |
| PASS | 24 |
| MISMATCH | 0 |
| ERROR | 0 |
| Emotion accuracy | 100.0% |
| Invalid responses | 0 (0.0%) |
| Average latency | 700 ms |

Language accuracy was English 100.0% (8/8), Tagalog 100.0% (8/8), and Taglish 100.0% (8/8). Every emotion label scored 100.0% (4/4).

The blind result is stronger evidence of generalization than another reuse of the original set because the model configuration was frozen first and the entries were new. It remains a small synthetic validation, not a real-world accuracy guarantee.

## Evidence preservation

Runtime evidence remains in ignored `results/evaluation-YYYY-MM-DD.jsonl` files and was not rewritten during finalization. The final original run is identifiable by its timestamp window and the original case IDs. It predates the `evaluation_set` field. Blind records are identifiable by their later timestamps, `evaluation_set: blind`, and `blind-*` case IDs. This historical format difference is intentionally preserved rather than backfilled.

Aggregate documentation contains no API key, HTTP authorization header, raw provider response, personal journal content, or real user data.

## Latency and reliability observations

Average valid-response latency was approximately 620 ms in Test Run #2, 728 ms in the final original run, and 700 ms in blind validation. Test Run #2 also demonstrated that provider schema-generation and token-rate limits can create technical errors independently of classifier quality. Shorter target reflections, sequential five-second spacing, safe error categories, and bounded rate-limit retry handling addressed the observed harness issues.

These small measurements are indicative only. Network conditions, Groq service load, account tier, prompt length, and rate limits may change production latency and reliability.

## Limitations and warnings

- Both sets are limited synthetic datasets.
- A perfect result on 24 blind synthetic entries does not imply perfect performance on real student journals.
- Real entries may be longer, ambiguous, contradictory, misspelled, culturally specific, or use unseen slang and code-switching patterns.
- A six-label system necessarily compresses nuanced or coexisting emotions.
- Independently reviewed real-world-like data may still be needed before deployment, subject to appropriate consent, minimization, governance, and privacy handling.
- Provider behavior, model availability, pricing, and rate limits can change.
- Reflections must remain supportive and non-diagnostic; they are not clinical assessments or crisis determinations.

## Recommended Phase 2 direction

Proceed to integration planning, not immediate production rollout. Plan one server-side AI call when a journal is created or materially edited, validate the strict response, persist the validated emotion/summary/reflection with analysis status and model metadata, and reuse saved results in Dashboard, History, and View Journal without repeat provider calls. Define schema migration, privacy controls, fallback behavior, edit semantics, safe rendering, old-detector migration, observability without journal leakage, feature flags, and rollback before modifying production code.
