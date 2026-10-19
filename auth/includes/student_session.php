<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/config.php';
require_once dirname(__DIR__, 2) . '/includes/session_runtime.php';

const STUDENT_LOGOUT_CSRF_SESSION_KEY = 'student_logout_csrf_token';
const STUDENT_SESSION_NAME = 'MINDCHECK_V2SESSID';

function mindCheckEnvironment(): string
{
    $environment = mindcheckConfigValue('MINDCHECK_APP_ENV');

    return is_string($environment) ? strtolower(trim($environment)) : '';
}

function studentRequestUsesDirectHttps(): bool
{
    $https = $_SERVER['HTTPS'] ?? null;

    return is_string($https) && $https !== '' && strtolower($https) !== 'off';
}

function studentCookieSecure(): bool
{
    $configured = mindcheckConfigValue('MINDCHECK_COOKIE_SECURE');

    if (is_string($configured) && trim($configured) !== '') {
        $normalized = strtolower(trim($configured));
        if (in_array($normalized, ['1', 'true', 'on', 'yes'], true)) {
            return true;
        }
        if (in_array($normalized, ['0', 'false', 'off', 'no'], true)) {
            return false;
        }

        error_log('MindCheck Student cookie configuration is invalid.');
        http_response_code(503);
        exit('MindCheck is temporarily unavailable.');
    }

    if (mindCheckEnvironment() === 'production') {
        return true;
    }

    return studentRequestUsesDirectHttps();
}

/** @return array{expires:int,path:string,secure:bool,httponly:bool,samesite:string} */
function studentPersistentCookieOptions(int $expires, bool $httpOnly = true): array
{
    return [
        'expires' => $expires,
        'path' => '/',
        'secure' => studentCookieSecure(),
        'httponly' => $httpOnly,
        'samesite' => 'Lax',
    ];
}

function startStudentSession(): void
{
    $cookieParams = [
        'lifetime' => 0,
        'path' => '/',
        'secure' => studentCookieSecure(),
        'httponly' => true,
        'samesite' => 'Lax',
    ];

    if (session_status() === PHP_SESSION_ACTIVE) {
        mindcheckVerifyEffectiveSessionRuntime(STUDENT_SESSION_NAME, $cookieParams);
        return;
    }

    if (headers_sent()) {
        error_log('MindCheck Student session could not start because headers were already sent.');
        http_response_code(503);
        exit('MindCheck is temporarily unavailable.');
    }

    configureMindcheckSessionRuntime(STUDENT_SESSION_NAME);
    configureMindcheckSessionSecurity($cookieParams);

    if (!@session_start()) {
        error_log('MindCheck Student session failed to start.');
        http_response_code(503);
        exit('MindCheck is temporarily unavailable.');
    }

    mindcheckVerifyEffectiveSessionRuntime(STUDENT_SESSION_NAME, $cookieParams);
}

function clearStudentSession(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE || session_name() !== STUDENT_SESSION_NAME) {
        mindcheckSessionRuntimeFailure();
    }

    $_SESSION = [];
    $params = session_get_cookie_params();
    $cookieCleared = setcookie(session_name(), '', [
        'expires' => time() - 3600,
        'path' => $params['path'],
        'domain' => $params['domain'],
        'secure' => (bool)$params['secure'],
        'httponly' => (bool)$params['httponly'],
        'samesite' => $params['samesite'] ?? 'Lax',
    ]);

    if (!$cookieCleared || !session_destroy()) {
        mindcheckSessionRuntimeFailure();
    }
}

function studentLogoutCsrfToken(): string
{
    $token = $_SESSION[STUDENT_LOGOUT_CSRF_SESSION_KEY] ?? null;
    if (!is_string($token) || preg_match('/\A[a-f0-9]{64}\z/D', $token) !== 1) {
        $token = bin2hex(random_bytes(32));
        $_SESSION[STUDENT_LOGOUT_CSRF_SESSION_KEY] = $token;
    }

    return $token;
}

function validateStudentLogoutCsrf(mixed $submittedToken): bool
{
    $sessionToken = $_SESSION[STUDENT_LOGOUT_CSRF_SESSION_KEY] ?? null;

    return is_string($submittedToken)
        && is_string($sessionToken)
        && preg_match('/\A[a-f0-9]{64}\z/D', $sessionToken) === 1
        && hash_equals($sessionToken, $submittedToken);
}
