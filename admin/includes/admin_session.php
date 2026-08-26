<?php
declare(strict_types=1);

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

function adminRequestUsesHttps(): bool
{
    return isset($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
}

function startAdminSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name(ADMIN_SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => adminBasePath() . '/',
        'secure' => adminRequestUsesHttps(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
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

    session_destroy();
}

function rotateAdminCsrfToken(): string
{
    $token = bin2hex(random_bytes(32));
    $_SESSION['admin_csrf_token'] = $token;

    return $token;
}
