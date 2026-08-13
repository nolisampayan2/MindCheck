# MindCheck AI Phase 1 evaluation harness

## Purpose and status

This directory is the frozen Phase 1 development experiment for evaluating whether Groq can classify a synthetic journal entry, summarize it briefly, and provide a supportive non-clinical reflection. It is not a production integration and must not be connected to MindCheck journals, authentication, profiles, dashboards, history, or MySQL.

Phase 1 is complete. Its results provide sufficient engineering evidence to begin Phase 2 integration planning, but they do not prove perfect accuracy on real student writing. See [PHASE1_RESULTS.md](PHASE1_RESULTS.md) for the evaluation record and limitations.

## Architecture

- `index.php` renders the localhost tester and loads synthetic case metadata.
- `app.js` runs one case or a sequential 24-case batch and calculates aggregate statistics.
- `api.php` validates local requests, resolves recognized evaluation metadata, invokes the server-side client, classifies the outcome, and records it.
- `lib.php` enforces development isolation, defines the frozen model/prompt/schema, calls Groq, validates output, and appends JSONL evidence.
- `cases.php` contains the original 24 synthetic cases.
- `blind_cases.php` contains the separate 24-case blind validation set.
- `results/` contains ignored runtime JSONL files; only its `.gitignore` is versioned.

Only the synthetic journal text is placed in the Groq user message. Expected emotion, language, challenge tags, reviewer notes, case ID, and evaluation-set metadata are not sent to Groq.

## Frozen AI configuration

- Provider: Groq
- Model: `openai/gpt-oss-20b`
- Endpoint: Groq Chat Completions API
- Output mode: strict JSON Schema (`strict: true`)
- Allowed labels: `Happy`, `Sad`, `Anxious`, `Angry`, `Calm`, `Neutral`
- Temperature: `0`
- Reasoning effort: `low`
- Provider storage request: `false`

The response must contain exactly:

```json
{
  "emotion": "Happy",
  "summary": "Short summary.",
  "reflection": "Short supportive reflection."
}
```

All fields are required and additional properties are rejected. The server independently validates the object shape, exact label set, plain single-line text, a 200-character summary maximum, and a 400-character reflection maximum. The prompt asks for one short summary sentence and a restrained one- or two-sentence reflection, preferably around 150–250 characters.

The reflection must remain supportive, calm, grounded only in the supplied text, non-diagnostic, and non-clinical. It must not invent facts, assign severity or wellness scores, make authoritative claims, predict the future, or promise improvement.

## Evaluation design

The original set contains 24 cases: four per emotion, with 12 English, 6 Tagalog, and 6 Taglish entries. It covers direct and indirect emotion, negation, slang, transitions, mixed states, current versus past emotion, and neutral contextual emotion mentions.

After the prompt was frozen, the blind set was authored independently with no Groq calls. It contains 24 new cases: four per emotion and eight each in English, Tagalog, and Taglish. IDs begin with `blind-`, texts are unique, and there is no exact text overlap with the original set. It adds more difficult combinations of indirect cues, code-switching, contextual references, conflicting affect, transitions, and boundary-related anger.

## Outcomes and statistics

- `PASS`: valid response and exact expected-emotion match.
- `MISMATCH`: valid response with a different allowed emotion.
- `ERROR`: provider/request failure or locally invalid response.
- `N/A`: valid manual synthetic entry without an expected emotion.

Provider errors are excluded from the emotion-accuracy denominator. Batch statistics include total cases, valid completions, outcome counts, accuracy on valid comparable responses, invalid-response rate, average valid-response latency, and accuracy grouped by language and expected emotion.

## Error and rate-limit behavior

Batch requests remain sequential with a five-second gap. HTTP 429 is identified as `RATE_LIMIT`. The browser honors a numeric `Retry-After` value when supplied, bounded to 60 seconds; otherwise it waits 20 seconds. A rate-limited case is retried at most twice. Other safe categories are `SCHEMA_VALIDATION_ERROR` and `PROVIDER_ERROR`. Retries are bounded and technical errors are never converted into classification mismatches.

## Development and privacy safeguards

The harness runs only when `MINDCHECK_APP_ENV=development` and the client address is `127.0.0.1` or `::1`. It does not include `auth_bootstrap.php`, query MySQL, or read/write production journals, accounts, or profiles. Only synthetic test text is permitted.

The Groq key is read server-side with `getenv('MINDCHECK_GROQ_API_KEY')`. It is never rendered into HTML or JavaScript and must never be added to PHP, Git, or result files. JSONL records omit authorization headers, credentials, and raw provider metadata.

For local XAMPP, add the variables to the local Apache configuration (normally `C:\xampp\apache\conf\httpd.conf`) outside a `<Directory>` block, then restart Apache:

```apache
SetEnv MINDCHECK_APP_ENV development
SetEnv MINDCHECK_GROQ_API_KEY "replace-with-your-local-Groq-key"
```

Keep that configuration outside this repository and restrict access to the local Windows account where practical. Never paste the real key into source code or chat.

## Local use

Open `http://127.0.0.1/MindCheck/dev/ai-evaluation/`. The selector separates the original and blind cases. **Run original 24** and **Run blind validation 24** remain distinct actions. Manual mode accepts synthetic text and reports comparison as N/A.

Results append to `results/evaluation-YYYY-MM-DD.jsonl`. Generated `*.jsonl` files are ignored by Git. Records include timestamps, recognized case metadata, validated output, outcome, safe error category, retry count, and latency.

## Phase 2 boundary

No Phase 2 work is implemented here. Planning should cover server-side analysis during create/edit, strict validation before persistence, schema changes for saved analysis, stable fallback behavior, privacy review, safe rendering, migration from the keyword detector, no repeated calls on read-only views, and a reversible rollout.
