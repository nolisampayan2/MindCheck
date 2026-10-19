<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/config.php';

const JOURNAL_AI_MODEL = 'openai/gpt-oss-20b';
const JOURNAL_AI_PROMPT_VERSION = 'phase1-v1';
const JOURNAL_AI_ENDPOINT = 'https://api.groq.com/openai/v1/chat/completions';
const JOURNAL_AI_CONNECT_TIMEOUT_SECONDS = 3;
const JOURNAL_AI_TIMEOUT_SECONDS = 9;
const JOURNAL_AI_EMOTIONS = ['Happy', 'Sad', 'Anxious', 'Angry', 'Calm', 'Neutral'];

const JOURNAL_AI_SYSTEM_PROMPT = <<<'PROMPT'
Analyze only the supplied synthetic journal entry and classify its dominant CURRENT emotion as exactly one of Happy, Sad, Anxious, Angry, Calm, or Neutral.

Interpret meaning across English, Filipino/Tagalog, and Taglish equally. Understand emotional expressions, idioms, slang, code-switching, intensifiers, and context semantically; do not require English emotion keywords and do not infer Sad merely because wording is non-English or emotionally intense.

Use these general label meanings:
- Happy: joy, pleasure, gratitude, pride, delight, positive relief, or positive connection is dominant.
- Sad: sadness, grief, loneliness, disappointment, emotional hurt, or a sense of loss is dominant.
- Anxious: worry, nervousness, fear of uncertainty, apprehension, overthinking, or future-focused unease is dominant.
- Angry: anger, irritation, annoyance, frustration, resentment, indignation, or a reaction to unfairness, repeated boundary violations, obstruction, or disrespect is dominant. Hurt may coexist with anger; when the main reaction is protest against unfair or disrespectful treatment, prefer Angry over Sad.
- Calm: peace, ease, relaxation, steadiness, contented quiet, or feeling settled is dominant.
- Neutral: the entry is primarily factual, routine, descriptive, or has no clear dominant emotion. Mentioning an emotion as a topic does not by itself make it the writer's emotion.

Respect negation, current versus past emotion, transitions, mixed emotions, slang, and contextual references. Give priority to an explicitly stated current state and to the emotion dominant at the end or present moment when the entry describes change. Do not force a label from one isolated word; use the whole entry and the writer's appraisal of the situation.

The summary must be one short, faithful sentence, comfortably below 200 characters. The reflection must be calm, concise, restrained, and supportive: one or two short sentences, preferably 150-250 characters and always below 400. Ground every statement only in the supplied text. Do not diagnose, use clinical language, assign scores, sound authoritative or overly enthusiastic, predict the future, promise improvement, invent circumstances, causes, facts, or emotions, or mention private information. Use plain single-line text only. Return exactly the schema fields.
PROMPT;

function isJournalAiEnabled(): bool
{
    $value = mindcheckConfigValue('MINDCHECK_AI_ENABLED');
    if ($value === false) {
        return false;
    }

    return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true);
}

function validateJournalAiOutput(mixed $output): array
{
    if (!is_array($output)) {
        return journalAiValidationFailure('INVALID_STRUCTURE');
    }

    $isList = $output === [] || array_keys($output) === range(0, count($output) - 1);
    if ($isList || array_keys($output) !== ['emotion', 'summary', 'reflection']) {
        return journalAiValidationFailure('INVALID_STRUCTURE');
    }

    foreach (['emotion', 'summary', 'reflection'] as $field) {
        if (!isset($output[$field]) || !is_string($output[$field])) {
            return journalAiValidationFailure('INVALID_STRUCTURE');
        }
    }

    if (!in_array($output['emotion'], JOURNAL_AI_EMOTIONS, true)) {
        return journalAiValidationFailure('INVALID_EMOTION');
    }

    if (mb_strlen($output['summary']) > 200 || mb_strlen($output['reflection']) > 400) {
        return journalAiValidationFailure('OUTPUT_TOO_LONG');
    }

    foreach (['summary', 'reflection'] as $field) {
        if (preg_match('/^[\p{Z}\s]*$/u', $output[$field]) === 1) {
            return journalAiValidationFailure('INVALID_STRUCTURE');
        }

        if (preg_match('/[<>]/u', $output[$field]) || preg_match('/[\r\n\t]/u', $output[$field])) {
            return journalAiValidationFailure('INVALID_STRUCTURE');
        }
    }

    return [
        'valid' => true,
        'error_code' => null,
        'data' => [
            'emotion' => $output['emotion'],
            'summary' => $output['summary'],
            'reflection' => $output['reflection'],
        ],
    ];
}

function analyzeJournalText(string $journalText): array
{
    if (!isJournalAiEnabled()) {
        return journalAiFailure('AI_DISABLED');
    }

    $apiKey = mindcheckConfigValue('MINDCHECK_GROQ_API_KEY');
    if ($apiKey === false || trim($apiKey) === '') {
        return journalAiFailure('NOT_CONFIGURED');
    }

    if (trim($journalText) === '') {
        return journalAiFailure('INVALID_INPUT');
    }

    if (!function_exists('curl_init')) {
        return journalAiFailure('PROVIDER_ERROR');
    }

    $schema = [
        'type' => 'object',
        'properties' => [
            'emotion' => ['type' => 'string', 'enum' => JOURNAL_AI_EMOTIONS],
            'summary' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200],
            'reflection' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 400],
        ],
        'required' => ['emotion', 'summary', 'reflection'],
        'additionalProperties' => false,
    ];

    $payload = [
        'model' => JOURNAL_AI_MODEL,
        'messages' => [
            ['role' => 'system', 'content' => JOURNAL_AI_SYSTEM_PROMPT],
            ['role' => 'user', 'content' => $journalText],
        ],
        'temperature' => 0,
        'max_completion_tokens' => 220,
        'reasoning_effort' => 'low',
        'include_reasoning' => false,
        'store' => false,
        'response_format' => [
            'type' => 'json_schema',
            'json_schema' => [
                'name' => 'mindcheck_journal_analysis',
                'strict' => true,
                'schema' => $schema,
            ],
        ],
    ];

    $encodedPayload = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if (!is_string($encodedPayload)) {
        return journalAiFailure('PROVIDER_ERROR');
    }

    $curl = curl_init(JOURNAL_AI_ENDPOINT);
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => JOURNAL_AI_CONNECT_TIMEOUT_SECONDS,
        CURLOPT_TIMEOUT => JOURNAL_AI_TIMEOUT_SECONDS,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $apiKey,
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS => $encodedPayload,
    ]);

    $body = curl_exec($curl);
    $curlErrorNumber = curl_errno($curl);
    $httpStatus = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);

    if ($body === false) {
        return journalAiFailure($curlErrorNumber === CURLE_OPERATION_TIMEDOUT ? 'TIMEOUT' : 'PROVIDER_ERROR');
    }

    if ($httpStatus === 429) {
        return journalAiFailure('RATE_LIMIT');
    }

    if ($httpStatus < 200 || $httpStatus >= 300) {
        return journalAiFailure('PROVIDER_ERROR');
    }

    $providerResponse = json_decode($body, true);
    if (!is_array($providerResponse)) {
        return journalAiFailure('INVALID_JSON');
    }

    $content = $providerResponse['choices'][0]['message']['content'] ?? null;
    if (!is_string($content)) {
        return journalAiFailure('INVALID_STRUCTURE');
    }

    $output = json_decode($content, true);
    if (!is_array($output)) {
        return journalAiFailure('INVALID_JSON');
    }

    $validation = validateJournalAiOutput($output);
    if (!$validation['valid']) {
        return journalAiFailure($validation['error_code']);
    }

    return [
        'ok' => true,
        'error_code' => null,
        'data' => $validation['data'],
        'model' => JOURNAL_AI_MODEL,
        'prompt_version' => JOURNAL_AI_PROMPT_VERSION,
    ];
}

function journalAiValidationFailure(string $errorCode): array
{
    return [
        'valid' => false,
        'error_code' => $errorCode,
        'data' => null,
    ];
}

function journalAiFailure(string $errorCode): array
{
    return [
        'ok' => false,
        'error_code' => $errorCode,
        'data' => null,
        'model' => JOURNAL_AI_MODEL,
        'prompt_version' => JOURNAL_AI_PROMPT_VERSION,
    ];
}
