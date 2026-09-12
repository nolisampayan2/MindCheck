<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/config.php';

const GROQ_MODEL = 'openai/gpt-oss-20b';
const GROQ_ENDPOINT = 'https://api.groq.com/openai/v1/chat/completions';
const ALLOWED_EMOTIONS = ['Happy', 'Sad', 'Anxious', 'Angry', 'Calm', 'Neutral'];

final class EvaluationException extends RuntimeException
{
    public string $errorType;
    public ?int $providerStatus;
    public ?int $retryAfterSeconds;
    public ?int $latencyMs;

    public function __construct(string $errorType, string $safeMessage, ?int $providerStatus = null, ?int $retryAfterSeconds = null, ?int $latencyMs = null)
    {
        parent::__construct($safeMessage);
        $this->errorType = $errorType;
        $this->providerStatus = $providerStatus;
        $this->retryAfterSeconds = $retryAfterSeconds;
        $this->latencyMs = $latencyMs;
    }
}

function enforceDevelopmentIsolation(): void
{
    if (mindcheckConfigValue('MINDCHECK_APP_ENV') !== 'development') {
        http_response_code(404);
        exit('Not found.');
    }
    $remote = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!in_array($remote, ['127.0.0.1', '::1'], true)) {
        http_response_code(403);
        exit('This development tool is available only on localhost.');
    }
}

function validateAiOutput(mixed $value): array
{
    $errors = [];
    $isList = is_array($value) && ($value === [] || array_keys($value) === range(0, count($value) - 1));
    if (!is_array($value) || $isList) return ['valid'=>false, 'errors'=>['Response is not a JSON object.']];
    $expectedKeys = ['emotion','summary','reflection'];
    if (array_keys($value) !== $expectedKeys) $errors[] = 'Response keys or key order do not exactly match the contract.';
    foreach ($expectedKeys as $key) if (!isset($value[$key]) || !is_string($value[$key])) $errors[] = "$key must be a string.";
    if (isset($value['emotion']) && !in_array($value['emotion'], ALLOWED_EMOTIONS, true)) $errors[] = 'Unknown emotion label.';
    if (isset($value['summary']) && mb_strlen($value['summary']) > 200) $errors[] = 'Summary exceeds 200 characters.';
    if (isset($value['reflection']) && mb_strlen($value['reflection']) > 400) $errors[] = 'Reflection exceeds 400 characters.';
    foreach (['summary','reflection'] as $key) {
        if (isset($value[$key]) && (preg_match('/[<>]/u', $value[$key]) || preg_match('/[\r\n\t]/u', $value[$key]))) $errors[] = "$key must be single-line plain text.";
    }
    return ['valid'=>$errors === [], 'errors'=>$errors];
}

function callGroq(string $journal): array
{
    $key = mindcheckConfigValue('MINDCHECK_GROQ_API_KEY');
    if ($key === false || trim($key) === '') throw new RuntimeException('Groq is not configured. Set MINDCHECK_GROQ_API_KEY in the local Apache environment and restart Apache.');
    if (!function_exists('curl_init')) throw new RuntimeException('The PHP cURL extension is required for this development harness.');
    $schema = ['type'=>'object','properties'=>[
        'emotion'=>['type'=>'string','enum'=>ALLOWED_EMOTIONS],
        'summary'=>['type'=>'string','maxLength'=>200],
        'reflection'=>['type'=>'string','maxLength'=>400],
    ],'required'=>['emotion','summary','reflection'],'additionalProperties'=>false];
    $system = <<<'PROMPT'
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
    $payload = ['model'=>GROQ_MODEL,'messages'=>[['role'=>'system','content'=>$system],['role'=>'user','content'=>$journal]],'temperature'=>0,'max_completion_tokens'=>220,'reasoning_effort'=>'low','include_reasoning'=>false,'store'=>false,'response_format'=>['type'=>'json_schema','json_schema'=>['name'=>'mindcheck_evaluation','strict'=>true,'schema'=>$schema]]];
    $ch = curl_init(GROQ_ENDPOINT);
    $responseHeaders = [];
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>45,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$key,'Content-Type: application/json'],CURLOPT_POSTFIELDS=>json_encode($payload, JSON_UNESCAPED_UNICODE),CURLOPT_HEADERFUNCTION=>static function ($curl, string $header) use (&$responseHeaders): int { $length=strlen($header); $parts=explode(':',$header,2); if(count($parts)===2)$responseHeaders[strtolower(trim($parts[0]))]=trim($parts[1]); return $length; }]);
    $started = hrtime(true); $body = curl_exec($ch); $latency = round((hrtime(true)-$started)/1e6);
    $status = (int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE); $curlError = curl_error($ch); curl_close($ch);
    if ($body === false) throw new EvaluationException('PROVIDER_ERROR','Could not reach Groq.',null,null,$latency);
    $provider = json_decode($body,true);
    if ($status < 200 || $status >= 300) {
        $retryAfter = null;
        if ($status === 429 && isset($responseHeaders['retry-after']) && ctype_digit($responseHeaders['retry-after'])) $retryAfter = min(60,max(1,(int)$responseHeaders['retry-after']));
        $type = $status === 429 ? 'RATE_LIMIT' : ($status === 400 ? 'SCHEMA_VALIDATION_ERROR' : 'PROVIDER_ERROR');
        $safeMessage = $status === 429 ? 'Groq rate limit reached.' : ($status === 400 ? 'Groq rejected the structured response.' : "Groq request failed with HTTP $status.");
        throw new EvaluationException($type,$safeMessage,$status,$retryAfter,$latency);
    }
    $content = $provider['choices'][0]['message']['content'] ?? null;
    if (!is_string($content)) throw new EvaluationException('PROVIDER_ERROR','Groq returned no usable response.',null,null,$latency);
    $output = json_decode($content,true);
    $jsonError = json_last_error_msg();
    $validation = validateAiOutput($output);
    if (!is_array($output)) $validation = ['valid'=>false,'errors'=>["Invalid JSON: $jsonError"]];
    return ['output'=>$output,'validation'=>$validation,'latency_ms'=>$latency];
}

function classifyOutcome(?string $expected, array $result): string
{
    if (!$result['validation']['valid']) return 'ERROR';
    if ($expected === null) return 'N/A';
    return ($result['output']['emotion'] ?? null) === $expected ? 'PASS' : 'MISMATCH';
}

function recordResult(array $record): void
{
    $dir = __DIR__.DIRECTORY_SEPARATOR.'results';
    if (!is_dir($dir) && !mkdir($dir,0770,true) && !is_dir($dir)) throw new RuntimeException('Could not create the local results directory.');
    $file = $dir.DIRECTORY_SEPARATOR.'evaluation-'.date('Y-m-d').'.jsonl';
    $line = json_encode($record,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).PHP_EOL;
    if (file_put_contents($file,$line,FILE_APPEND|LOCK_EX) === false) throw new RuntimeException('Could not write the local result file.');
}
