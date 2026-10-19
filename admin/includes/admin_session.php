<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/config.php';
require_once dirname(__DIR__, 2) . '/includes/session_runtime.php';

const ADMIN_SESSION_NAME = 'MINDCHECK_ADMIN_SESSION';
const ADMIN_IDLE_TIMEOUT_SECONDS = 30 * 60;
const ADMIN_ABSOLUTE_TIMEOUT_SECONDS = 8 * 60 * 60;

function adminBasePath(): string
{
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $adminPosition = strpos($scriptName, '/admin/');

    return $adminPosition === false
        ? '/admin'
        : substr($scriptName, 0, $adminPosition) . '/admin';
}

function adminUrl(string $path = ''): string
{
    return adminBasePath() . ($path === '' ? '' : '/' . ltrim($path, '/'));
}

function adminApplicationBasePath(): string
{
    return rtrim(dirname(adminUrl()), '/\\');
}

function adminRequestUsesHttps(): bool
{
    return isset($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
}

function adminCookieSecure(): bool
{
    $configured = mindcheckConfigValue('MINDCHECK_ADMIN_COOKIE_SECURE');

    if (is_string($configured) && trim($configured) !== '') {
        $normalized = strtolower(trim($configured));
        if (in_array($normalized, ['1', 'true', 'on', 'yes'], true)) {
            return true;
        }
        if (in_array($normalized, ['0', 'false', 'off', 'no'], true)) {
            return false;
        }

        error_log('MindCheck Admin cookie configuration is invalid.');
        http_response_code(503);
        exit('MindCheck is temporarily unavailable.');
    }

    $environment = mindcheckConfigValue('MINDCHECK_APP_ENV');
    if (is_string($environment) && strtolower(trim($environment)) === 'production') {
        return true;
    }

    return adminRequestUsesHttps();
}

function startAdminSession(): void
{
    $cookieParams = [
        'lifetime' => 0,
        'path' => adminBasePath() . '/',
        'secure' => adminCookieSecure(),
        'httponly' => true,
        'samesite' => 'Lax',
    ];

    if (session_status() === PHP_SESSION_ACTIVE) {
        mindcheckVerifyEffectiveSessionRuntime(ADMIN_SESSION_NAME, $cookieParams);
        return;
    }

    configureMindcheckSessionRuntime(ADMIN_SESSION_NAME);
    configureMindcheckSessionSecurity($cookieParams);
    if (!@session_start()) {
        mindcheckSessionRuntimeFailure();
    }
    mindcheckVerifyEffectiveSessionRuntime(ADMIN_SESSION_NAME, $cookieParams);
}

function clearAdminSession(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 3600,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => (bool)$params['secure'],
            'httponly' => (bool)$params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }

    if (!session_destroy()) {
        mindcheckSessionRuntimeFailure();
    }
}

function rotateAdminCsrfToken(): string
{
    $token = bin2hex(random_bytes(32));
    $_SESSION['admin_csrf_token'] = $token;

    return $token;
}
