<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/config.php';

const STUDENT_LOGOUT_CSRF_SESSION_KEY = 'student_logout_csrf_token';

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
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    if (headers_sent()) {
        error_log('MindCheck Student session could not start because headers were already sent.');
        http_response_code(503);
        exit('MindCheck is temporarily unavailable.');
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => studentCookieSecure(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    if (!@session_start()) {
        error_log('MindCheck Student session failed to start.');
        http_response_code(503);
        exit('MindCheck is temporarily unavailable.');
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
