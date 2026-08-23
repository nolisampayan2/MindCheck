<?php
declare(strict_types=1);

/**
 * Emergency server-side opt-in only. Missing, malformed, and loosely truthy
 * values fail closed so legacy recovery cannot be enabled accidentally.
 */
function legacySecurityRecoveryEnabled(): bool
{
    $configuredValue = getenv('MINDCHECK_LEGACY_SECURITY_RECOVERY_ENABLED');

    return is_string($configuredValue) && trim($configuredValue) === '1';
}
