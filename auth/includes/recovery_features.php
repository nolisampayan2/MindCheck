<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/config.php';

/**
 * Emergency server-side opt-in only. Missing, malformed, and loosely truthy
 * values fail closed so legacy recovery cannot be enabled accidentally.
 */
function legacySecurityRecoveryEnabled(): bool
{
    $configuredValue = mindcheckConfigValue('MINDCHECK_LEGACY_SECURITY_RECOVERY_ENABLED');

    return is_string($configuredValue) && trim($configuredValue) === '1';
}
