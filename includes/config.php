<?php
declare(strict_types=1);

const MINDCHECK_PRIVATE_CONFIG_FILE = '/home/uploads/mindcheck-private/config.php';
const MINDCHECK_PRIVATE_CONFIG_PATH_ENV = 'MINDCHECK_PRIVATE_CONFIG_PATH';

function mindcheckPathIsAbsolute(string $path): bool
{
    return str_starts_with($path, '/')
        || str_starts_with($path, '\\\\')
        || preg_match('/\A[A-Za-z]:[\\\\\/]/D', $path) === 1;
}

function mindcheckPathIsWithin(string $path, string $directory): bool
{
    $path = rtrim(str_replace('\\', '/', $path), '/');
    $directory = rtrim(str_replace('\\', '/', $directory), '/');
    if (DIRECTORY_SEPARATOR === '\\') {
        $path = strtolower($path);
        $directory = strtolower($directory);
    }

    return $path === $directory || str_starts_with($path . '/', $directory . '/');
}

function mindcheckPrivateConfigFailure(): never
{
    error_log('MindCheck private configuration path is invalid or unavailable.');
    http_response_code(503);
    echo 'MindCheck is temporarily unavailable.';
    exit(1);
}

function mindcheckLoadPrivateConfiguration(): array
{
    $explicitPath = getenv(MINDCHECK_PRIVATE_CONFIG_PATH_ENV);
    if (is_string($explicitPath) && trim($explicitPath) !== '') {
        $configuredPath = trim($explicitPath);
        if (!mindcheckPathIsAbsolute($configuredPath)) {
            mindcheckPrivateConfigFailure();
        }

        $resolvedPath = realpath($configuredPath);
        if (
            $resolvedPath === false
            || !is_file($resolvedPath)
            || !is_readable($resolvedPath)
        ) {
            mindcheckPrivateConfigFailure();
        }

        $protectedRoots = [realpath(dirname(__DIR__))];
        $documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? null;
        if (is_string($documentRoot) && trim($documentRoot) !== '') {
            $protectedRoots[] = realpath($documentRoot);
        }
        foreach (array_unique(array_filter($protectedRoots, 'is_string')) as $protectedRoot) {
            if (mindcheckPathIsWithin($resolvedPath, $protectedRoot)) {
                mindcheckPrivateConfigFailure();
            }
        }

        try {
            $configuration = require $resolvedPath;
        } catch (Throwable) {
            mindcheckPrivateConfigFailure();
        }

        if (!is_array($configuration)) {
            mindcheckPrivateConfigFailure();
        }

        return $configuration;
    }

    $compatibilityPaths = [
        MINDCHECK_PRIVATE_CONFIG_FILE,
        dirname(__DIR__) . '/private-config/config.php',
    ];

    foreach ($compatibilityPaths as $compatibilityPath) {
        if (!file_exists($compatibilityPath)) {
            continue;
        }

        if (!is_file($compatibilityPath) || !is_readable($compatibilityPath)) {
            return [];
        }

        try {
            $configuration = require $compatibilityPath;
        } catch (Throwable) {
            return [];
        }

        return is_array($configuration) ? $configuration : [];
    }

    return [];
}

function mindcheckConfigValue(string $name): string|false
{
    if (preg_match('/\AMINDCHECK_[A-Z0-9_]+\z/D', $name) !== 1) {
        return false;
    }

    $environmentValue = getenv($name);
    if (is_string($environmentValue)) {
        return $environmentValue;
    }

    static $privateConfigurationLoaded = false;
    static $privateConfiguration = [];

    if (!$privateConfigurationLoaded) {
        $privateConfigurationLoaded = true;

        $privateConfiguration = mindcheckLoadPrivateConfiguration();
    }

    if (!array_key_exists($name, $privateConfiguration)) {
        return false;
    }

    $privateValue = $privateConfiguration[$name];

    return is_string($privateValue) ? $privateValue : false;
}
