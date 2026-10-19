<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/config.php';

const MINDCHECK_RESEND_EMAIL_ENDPOINT = 'https://api.resend.com/emails';
const MINDCHECK_RESEND_CONNECT_TIMEOUT_SECONDS = 5;
const MINDCHECK_RESEND_TOTAL_TIMEOUT_SECONDS = 15;
const MINDCHECK_RESEND_MAX_RESPONSE_BYTES = 65536;
const MINDCHECK_RECOVERY_CODE_EXPIRATION_MINUTES = 10;

/**
 * Resend transport result categories. These values are safe for internal
 * control flow; callers should still show one generic recovery message.
 */
const MINDCHECK_RESEND_RESULT_SUCCESS = 'success';
const MINDCHECK_RESEND_RESULT_CONFIGURATION_FAILURE = 'configuration_failure';
const MINDCHECK_RESEND_RESULT_INVALID_REQUEST = 'invalid_request';
const MINDCHECK_RESEND_RESULT_TIMEOUT = 'timeout';
const MINDCHECK_RESEND_RESULT_NETWORK_FAILURE = 'network_failure';
const MINDCHECK_RESEND_RESULT_RATE_LIMITED = 'rate_limited';
const MINDCHECK_RESEND_RESULT_CLIENT_REJECTION = 'client_rejection';
const MINDCHECK_RESEND_RESULT_PROVIDER_FAILURE = 'provider_failure';
const MINDCHECK_RESEND_RESULT_MALFORMED_RESPONSE = 'malformed_response';

final class ResendRecoveryMailerConfigurationException extends RuntimeException
{
}

/**
 * Missing and malformed values both fail closed. Only explicit true values
 * enable recovery delivery; this file never mutates server configuration.
 */
function resendRecoveryEmailEnabled(): bool
{
    $raw = mindcheckConfigValue('MINDCHECK_EMAIL_RECOVERY_ENABLED');
    if (!is_string($raw)) {
        return false;
    }

    return in_array(strtolower(trim($raw)), ['1', 'true', 'on', 'yes'], true);
}

function resendRecoveryValidateMailbox(string $mailbox, bool $allowDisplayName): bool
{
    if ($mailbox === '' || strlen($mailbox) > 320 || preg_match('/[\r\n]/', $mailbox) === 1) {
        return false;
    }

    if (filter_var($mailbox, FILTER_VALIDATE_EMAIL) !== false) {
        return true;
    }

    if (!$allowDisplayName || preg_match('/\A[^<>]{1,100}<([^<>]+)>\z/', $mailbox, $matches) !== 1) {
        return false;
    }

    return filter_var(trim($matches[1]), FILTER_VALIDATE_EMAIL) !== false;
}

/** @return array{api_key:string,from:string,reply_to:?string} */
function resendRecoveryConfiguration(): array
{
    if (!resendRecoveryEmailEnabled()) {
        throw new ResendRecoveryMailerConfigurationException('Recovery email delivery is unavailable.');
    }

    $apiKey = mindcheckConfigValue('MINDCHECK_RESEND_API_KEY');
    $from = mindcheckConfigValue('MINDCHECK_RESEND_FROM');
    $replyTo = mindcheckConfigValue('MINDCHECK_RESEND_REPLY_TO');

    if (
        !is_string($apiKey)
        || strlen($apiKey) < 20
        || strlen($apiKey) > 256
        || preg_match('/\Are_[A-Za-z0-9_-]+\z/D', $apiKey) !== 1
        || !is_string($from)
        || !resendRecoveryValidateMailbox(trim($from), true)
        || (is_string($replyTo) && trim($replyTo) !== ''
            && !resendRecoveryValidateMailbox(trim($replyTo), false))
    ) {
        throw new ResendRecoveryMailerConfigurationException('Recovery email delivery is unavailable.');
    }

    return [
        'api_key' => $apiKey,
        'from' => trim($from),
        'reply_to' => is_string($replyTo) && trim($replyTo) !== '' ? trim($replyTo) : null,
    ];
}

function generateResendRecoveryIdempotencyIdentifier(): string
{
    return bin2hex(random_bytes(32));
}

function resendRecoveryValidIdempotencyIdentifier(mixed $identifier): bool
{
    return is_string($identifier)
        && preg_match('/\A[a-f0-9]{64}\z/D', $identifier) === 1;
}

/**
 * @return array{from:string,to:list<string>,subject:string,text:string,html:string,reply_to?:string}
 */
function buildResendRecoveryPayload(
    string $recipient,
    string $code,
    int $expirationMinutes,
    string $from,
    ?string $replyTo = null
): array {
    return buildResendRecoveryPayloadForMessage(
        $recipient,
        $code,
        $expirationMinutes,
        $from,
        $replyTo,
        'MindCheck Password Reset',
        'MindCheck Password Reset',
        'Use this verification code to continue resetting your MindCheck password. If an administrator initiated recovery for you, open Forgot Password and choose "Already have a verification code?":'
    );
}

/**
 * @return array{from:string,to:list<string>,subject:string,text:string,html:string,reply_to?:string}
 */
function buildResendAdminRecoveryPayload(
    string $recipient,
    string $code,
    int $expirationMinutes,
    string $from,
    ?string $replyTo = null
): array {
    return buildResendRecoveryPayloadForMessage(
        $recipient,
        $code,
        $expirationMinutes,
        $from,
        $replyTo,
        'MindCheck Administration Password Reset',
        'MindCheck Administration Password Reset',
        'A password reset was requested for your MindCheck Administration account. Use this verification code to continue:'
    );
}

/**
 * @return array{from:string,to:list<string>,subject:string,text:string,html:string,reply_to?:string}
 */
function buildResendRecoveryPayloadForMessage(
    string $recipient,
    string $code,
    int $expirationMinutes,
    string $from,
    ?string $replyTo,
    string $subject,
    string $heading,
    string $instruction
): array {
    $recipient = trim($recipient);
    if (!resendRecoveryValidateMailbox($recipient, false)) {
        throw new InvalidArgumentException('Invalid recovery email recipient.');
    }
    if (preg_match('/\A[0-9]{8}\z/D', $code) !== 1) {
        throw new InvalidArgumentException('Invalid recovery verification code.');
    }
    if ($expirationMinutes !== MINDCHECK_RECOVERY_CODE_EXPIRATION_MINUTES) {
        throw new InvalidArgumentException('Invalid recovery expiration.');
    }
    if (!resendRecoveryValidateMailbox($from, true)) {
        throw new InvalidArgumentException('Invalid recovery sender.');
    }
    if ($replyTo !== null && !resendRecoveryValidateMailbox($replyTo, false)) {
        throw new InvalidArgumentException('Invalid recovery reply address.');
    }

    $text = $instruction . "\n\n"
        . $code
        . "\n\nThis code expires in {$expirationMinutes} minutes. "
        . 'If you did not request a password reset, you can ignore this email.';
    $safeCode = htmlspecialchars($code, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $html = '<div style="font-family:Arial,sans-serif;line-height:1.6;color:#24352d">'
        . '<h1 style="font-size:22px">' . htmlspecialchars($heading, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</h1>'
        . '<p>' . htmlspecialchars($instruction, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>'
        . '<p style="font-size:30px;font-weight:700;letter-spacing:0.18em">' . $safeCode . '</p>'
        . '<p>This code expires in ' . $expirationMinutes . ' minutes.</p>'
        . '<p>If you did not request a password reset, you can ignore this email.</p>'
        . '</div>';

    $payload = [
        'from' => $from,
        'to' => [$recipient],
        'subject' => $subject,
        'text' => $text,
        'html' => $html,
    ];
    if ($replyTo !== null) {
        $payload['reply_to'] = $replyTo;
    }

    return $payload;
}

/** @return array{category:string,delivered:bool,retryable:bool,provider_id:?string} */
function resendRecoveryResult(string $category, bool $retryable = false, ?string $providerId = null): array
{
    return [
        'category' => $category,
        'delivered' => $category === MINDCHECK_RESEND_RESULT_SUCCESS,
        'retryable' => $retryable,
        'provider_id' => $category === MINDCHECK_RESEND_RESULT_SUCCESS ? $providerId : null,
    ];
}

/**
 * @param callable(string,list<string>,string,int,int):array{status:int,body:string,error_no:int}|null $httpTransport
 * @return array{category:string,delivered:bool,retryable:bool,provider_id:?string}
 */
function sendPasswordRecoveryCodeWithResend(
    string $recipient,
    string $code,
    int $expirationMinutes,
    string $idempotencyIdentifier,
    ?callable $httpTransport = null
): array {
    return sendRecoveryCodeWithResend(
        $recipient,
        $code,
        $expirationMinutes,
        $idempotencyIdentifier,
        'buildResendRecoveryPayload',
        $httpTransport
    );
}

/**
 * @param callable(string,list<string>,string,int,int):array{status:int,body:string,error_no:int}|null $httpTransport
 * @return array{category:string,delivered:bool,retryable:bool,provider_id:?string}
 */
function sendAdminPasswordRecoveryCodeWithResend(
    string $recipient,
    string $code,
    int $expirationMinutes,
    string $idempotencyIdentifier,
    ?callable $httpTransport = null
): array {
    return sendRecoveryCodeWithResend(
        $recipient,
        $code,
        $expirationMinutes,
        $idempotencyIdentifier,
        'buildResendAdminRecoveryPayload',
        $httpTransport
    );
}

/**
 * @param callable(string,string,int,string,?string):array{from:string,to:list<string>,subject:string,text:string,html:string,reply_to?:string} $payloadBuilder
 * @param callable(string,list<string>,string,int,int):array{status:int,body:string,error_no:int}|null $httpTransport
 * @return array{category:string,delivered:bool,retryable:bool,provider_id:?string}
 */
function sendRecoveryCodeWithResend(
    string $recipient,
    string $code,
    int $expirationMinutes,
    string $idempotencyIdentifier,
    callable $payloadBuilder,
    ?callable $httpTransport = null
): array {
    if (!resendRecoveryValidIdempotencyIdentifier($idempotencyIdentifier)) {
        return resendRecoveryResult(MINDCHECK_RESEND_RESULT_INVALID_REQUEST);
    }

    try {
        $configuration = resendRecoveryConfiguration();
    } catch (ResendRecoveryMailerConfigurationException) {
        return resendRecoveryResult(MINDCHECK_RESEND_RESULT_CONFIGURATION_FAILURE);
    }

    try {
        $payload = $payloadBuilder(
            $recipient,
            $code,
            $expirationMinutes,
            $configuration['from'],
            $configuration['reply_to']
        );
        $encodedPayload = json_encode(
            $payload,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );
    } catch (Throwable) {
        return resendRecoveryResult(MINDCHECK_RESEND_RESULT_INVALID_REQUEST);
    }

    $headers = [
        'Authorization: Bearer ' . $configuration['api_key'],
        'Content-Type: application/json',
        'Accept: application/json',
        'User-Agent: MindCheck-Password-Recovery/1.0',
        'Idempotency-Key: password-recovery/' . $idempotencyIdentifier,
    ];

    $transport = $httpTransport ?? 'resendRecoveryCurlTransport';
    try {
        $response = $transport(
            MINDCHECK_RESEND_EMAIL_ENDPOINT,
            $headers,
            $encodedPayload,
            MINDCHECK_RESEND_CONNECT_TIMEOUT_SECONDS,
            MINDCHECK_RESEND_TOTAL_TIMEOUT_SECONDS
        );
    } catch (Throwable) {
        return resendRecoveryResult(MINDCHECK_RESEND_RESULT_NETWORK_FAILURE, true);
    }

    if (!is_array($response)) {
        return resendRecoveryResult(MINDCHECK_RESEND_RESULT_MALFORMED_RESPONSE);
    }
    $status = $response['status'] ?? null;
    $body = $response['body'] ?? null;
    $errorNumber = $response['error_no'] ?? null;
    if (!is_int($status) || !is_string($body) || !is_int($errorNumber)) {
        return resendRecoveryResult(MINDCHECK_RESEND_RESULT_MALFORMED_RESPONSE);
    }
    if ($errorNumber !== 0) {
        $timeoutErrors = array_filter([
            defined('CURLE_OPERATION_TIMEDOUT') ? CURLE_OPERATION_TIMEDOUT : null,
        ], 'is_int');
        return resendRecoveryResult(
            in_array($errorNumber, $timeoutErrors, true)
                ? MINDCHECK_RESEND_RESULT_TIMEOUT
                : MINDCHECK_RESEND_RESULT_NETWORK_FAILURE,
            true
        );
    }
    if ($status === 429) {
        return resendRecoveryResult(MINDCHECK_RESEND_RESULT_RATE_LIMITED, true);
    }
    if ($status >= 500 && $status <= 599) {
        return resendRecoveryResult(MINDCHECK_RESEND_RESULT_PROVIDER_FAILURE, true);
    }
    if ($status >= 400 && $status <= 499) {
        return resendRecoveryResult(MINDCHECK_RESEND_RESULT_CLIENT_REJECTION);
    }
    if ($status < 200 || $status > 299 || strlen($body) > MINDCHECK_RESEND_MAX_RESPONSE_BYTES) {
        return resendRecoveryResult(MINDCHECK_RESEND_RESULT_MALFORMED_RESPONSE);
    }

    try {
        $decoded = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
    } catch (Throwable) {
        return resendRecoveryResult(MINDCHECK_RESEND_RESULT_MALFORMED_RESPONSE);
    }
    $providerId = is_array($decoded) ? ($decoded['id'] ?? null) : null;
    if (!is_string($providerId) || $providerId === '' || strlen($providerId) > 255) {
        return resendRecoveryResult(MINDCHECK_RESEND_RESULT_MALFORMED_RESPONSE);
    }

    return resendRecoveryResult(MINDCHECK_RESEND_RESULT_SUCCESS, false, $providerId);
}

/**
 * @param list<string> $headers
 * @return array{status:int,body:string,error_no:int}
 */
function resendRecoveryCurlTransport(
    string $endpoint,
    array $headers,
    string $payload,
    int $connectTimeoutSeconds,
    int $totalTimeoutSeconds
): array {
    if (
        !function_exists('curl_init')
        || parse_url($endpoint, PHP_URL_SCHEME) !== 'https'
        || $endpoint !== MINDCHECK_RESEND_EMAIL_ENDPOINT
    ) {
        return ['status' => 0, 'body' => '', 'error_no' => -1];
    }

    $curl = curl_init($endpoint);
    if ($curl === false) {
        return ['status' => 0, 'body' => '', 'error_no' => -1];
    }

    $responseBody = '';
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => false,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => $connectTimeoutSeconds,
        CURLOPT_TIMEOUT => $totalTimeoutSeconds,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$responseBody): int {
            if (strlen($responseBody) + strlen($chunk) > MINDCHECK_RESEND_MAX_RESPONSE_BYTES) {
                return 0;
            }
            $responseBody .= $chunk;
            return strlen($chunk);
        },
    ]);
    if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
        curl_setopt($curl, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
    }

    curl_exec($curl);
    $errorNumber = curl_errno($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);

    return ['status' => $status, 'body' => $responseBody, 'error_no' => $errorNumber];
}
