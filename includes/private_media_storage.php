<?php
declare(strict_types=1);

function mindcheckPrivateMediaPathsEqual(string $left, string $right): bool
{
    $left = rtrim(str_replace('\\', '/', $left), '/');
    $right = rtrim(str_replace('\\', '/', $right), '/');

    if (DIRECTORY_SEPARATOR === '\\') {
        $left = strtolower($left);
        $right = strtolower($right);
    }

    return $left === $right;
}

function mindcheckPrivateMediaProtectionContentsAreApproved(string $directory): bool
{
    $protectionPath = $directory . DIRECTORY_SEPARATOR . '.htaccess';
    if (is_link($protectionPath) || !is_file($protectionPath) || !is_readable($protectionPath)) {
        return false;
    }

    $resolvedProtectionPath = realpath($protectionPath);
    if (
        $resolvedProtectionPath === false
        || !mindcheckPrivateMediaPathsEqual($resolvedProtectionPath, $protectionPath)
    ) {
        return false;
    }

    $contents = file_get_contents($resolvedProtectionPath);
    if (!is_string($contents)) {
        return false;
    }

    $normalizedContents = str_replace(["\r\n", "\r"], "\n", $contents);
    $approvedContents = "Options -Indexes\n\n"
        . "<IfModule mod_authz_core.c>\n"
        . "    Require all denied\n"
        . "</IfModule>\n\n"
        . "<IfModule !mod_authz_core.c>\n"
        . "    Order Allow,Deny\n"
        . "    Deny from all\n"
        . "</IfModule>\n";

    return hash_equals($approvedContents, $normalizedContents);
}

function mindcheckProtectedMediaStorageIsApproved(string $storageDirectory, string $mediaKind): bool
{
    if (!in_array($mediaKind, ['avatars', 'drawings'], true)) {
        return false;
    }

    try {
        $projectRoot = realpath(dirname(__DIR__));
        if ($projectRoot === false) {
            return false;
        }

        $protectedMediaPath = $projectRoot . DIRECTORY_SEPARATOR . 'private-media';
        $protectedMediaRoot = realpath($protectedMediaPath);
        if (
            $protectedMediaRoot === false
            || !mindcheckPrivateMediaPathsEqual($protectedMediaRoot, $protectedMediaPath)
        ) {
            return false;
        }

        $approvedDirectoryPath = $protectedMediaRoot . DIRECTORY_SEPARATOR . $mediaKind;
        $approvedDirectory = realpath($approvedDirectoryPath);
        $configuredDirectory = realpath($storageDirectory);
        if (
            $approvedDirectory === false
            || $configuredDirectory === false
            || !mindcheckPrivateMediaPathsEqual($approvedDirectory, $approvedDirectoryPath)
            || !mindcheckPrivateMediaPathsEqual($configuredDirectory, $approvedDirectory)
        ) {
            return false;
        }

        return mindcheckPrivateMediaProtectionContentsAreApproved($protectedMediaRoot)
            && mindcheckPrivateMediaProtectionContentsAreApproved($approvedDirectory);
    } catch (Throwable) {
        return false;
    }
}
