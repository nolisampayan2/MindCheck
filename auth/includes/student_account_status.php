<?php
declare(strict_types=1);

function studentAccountRecordIsActive(mixed $record): bool
{
    return is_array($record) && ($record['account_status'] ?? null) === 'active';
}

function studentSecurityRecoveryRecordIsConfigured(mixed $record): bool
{
    return is_array($record)
        && ($record['security_recovery_status'] ?? null) === 'configured';
}
