<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function mindcheckSessionRuntimeFailure(): never
{
    error_log('MindCheck session runtime configuration is invalid or unavailable.');
    http_response_code(503);
    echo 'MindCheck is temporarily unavailable.';
    exit(1);
}

function mindcheckSessionSettingIsEnabled(string $setting): bool
{
    $value = strtolower(trim((string)ini_get($setting)));

    return !in_array($value, ['', '0', 'off', 'false', 'no'], true);
}

function mindcheckResolvedSessionSavePath(): string
{
    $configuredPath = mindcheckConfigValue('MINDCHECK_SESSION_SAVE_PATH');
    if (!is_string($configuredPath) || trim($configuredPath) === '') {
        mindcheckSessionRuntimeFailure();
    }

    $configuredPath = trim($configuredPath);
    if (!mindcheckPathIsAbsolute($configuredPath) || is_link($configuredPath)) {
        mindcheckSessionRuntimeFailure();
    }

    $resolvedPath = realpath($configuredPath);
    if ($resolvedPath === false
        || !is_dir($resolvedPath)
        || !is_readable($resolvedPath)
        || !is_writable($resolvedPath)) {
        mindcheckSessionRuntimeFailure();
    }

    $protectedRoots = [realpath(dirname(__DIR__))];
    $documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? null;
    if (is_string($documentRoot) && trim($documentRoot) !== '') {
        $protectedRoots[] = realpath($documentRoot);
    }
    foreach (array_unique(array_filter($protectedRoots, 'is_string')) as $protectedRoot) {
        if (mindcheckPathIsWithin($resolvedPath, $protectedRoot)) {
            mindcheckSessionRuntimeFailure();
        }
    }

    return $resolvedPath;
}

/** @param array{lifetime:int,path:string,domain?:string,secure:bool,httponly:bool,samesite:string} $expected */
function mindcheckVerifyEffectiveSessionRuntime(string $sessionName, array $expected): void
{
    $resolvedPath = mindcheckResolvedSessionSavePath();
    $effectivePath = realpath(session_save_path());
    $params = session_get_cookie_params();

    if (session_module_name() !== 'files'
        || $effectivePath === false
        || $effectivePath !== $resolvedPath
        || session_name() !== $sessionName
        || !mindcheckSessionSettingIsEnabled('session.use_strict_mode')
        || !mindcheckSessionSettingIsEnabled('session.use_cookies')
        || !mindcheckSessionSettingIsEnabled('session.use_only_cookies')
        || mindcheckSessionSettingIsEnabled('session.use_trans_sid')
        || (int)$params['lifetime'] !== $expected['lifetime']
        || (string)$params['path'] !== $expected['path']
        || (string)$params['domain'] !== (string)($expected['domain'] ?? '')
        || (bool)$params['secure'] !== $expected['secure']
        || (bool)$params['httponly'] !== $expected['httponly']
        || (string)($params['samesite'] ?? '') !== $expected['samesite']) {
        mindcheckSessionRuntimeFailure();
    }
}

function configureMindcheckSessionRuntime(string $sessionName): void
{
    if (preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $sessionName) !== 1) {
        mindcheckSessionRuntimeFailure();
    }

    if (mindcheckSessionSettingIsEnabled('session.auto_start')
        || session_status() !== PHP_SESSION_NONE
        || session_module_name() !== 'files') {
        mindcheckSessionRuntimeFailure();
    }

    $resolvedPath = mindcheckResolvedSessionSavePath();

    if (ini_set('session.save_path', $resolvedPath) === false) {
        mindcheckSessionRuntimeFailure();
    }
    if (session_name($sessionName) === false) {
        mindcheckSessionRuntimeFailure();
    }

    $effectivePath = realpath(session_save_path());
    if ($effectivePath === false
        || $effectivePath !== $resolvedPath
        || session_name() !== $sessionName
        || session_module_name() !== 'files') {
        mindcheckSessionRuntimeFailure();
    }
}

/** @param array{lifetime:int,path:string,domain?:string,secure:bool,httponly:bool,samesite:string} $params */
function configureMindcheckSessionSecurity(array $params): void
{
    if (ini_set('session.use_strict_mode', '1') === false
        || ini_set('session.use_cookies', '1') === false
        || ini_set('session.use_only_cookies', '1') === false
        || ini_set('session.use_trans_sid', '0') === false
        || !session_set_cookie_params($params)) {
        mindcheckSessionRuntimeFailure();
    }
}

function regenerateMindcheckSessionId(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE || !session_regenerate_id(true)) {
        mindcheckSessionRuntimeFailure();
    }
}
