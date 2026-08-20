<?php
declare(strict_types=1);

/**
 * Operational rollback switch only. Missing and malformed values fail closed.
 */
function legacySecurityRecoveryEnabled(): bool
{
    $configuredValue = getenv('MINDCHECK_LEGACY_SECURITY_RECOVERY_ENABLED');
    if (!is_string($configuredValue)) {
        return false;
    }

    return in_array(
        strtolower(trim($configuredValue)),
        ['1', 'true', 'on', 'yes'],
        true
    );
}
