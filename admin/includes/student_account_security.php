<?php
declare(strict_types=1);

const STUDENT_ACCOUNT_SECURITY_OK = 'success';
const STUDENT_ACCOUNT_SECURITY_NOT_FOUND = 'student_not_found';
const STUDENT_ACCOUNT_SECURITY_STALE = 'stale_account_control_version';
const STUDENT_ACCOUNT_SECURITY_INVALID_STATE = 'invalid_requested_state';
const STUDENT_ACCOUNT_SECURITY_INVALID_TRANSITION = 'invalid_state_transition';
const STUDENT_ACCOUNT_SECURITY_UNUSABLE_VERSION = 'unusable_auth_or_account_version';
const STUDENT_ACCOUNT_SECURITY_DATABASE_FAILURE = 'database_or_transaction_failure';

const STUDENT_ACCOUNT_STATUS_ACTIVE = 'active';
const STUDENT_ACCOUNT_STATUS_DISABLED = 'disabled';
const STUDENT_SECURITY_RECOVERY_CONFIGURED = 'configured';
const STUDENT_SECURITY_RECOVERY_RESET_REQUIRED = 'reset_required';
const STUDENT_ACCOUNT_SECURITY_UINT_MAX = 4294967295;

/** @return array{success:false,code:string} */
function studentAccountSecurityFailure(string $code): array
{
    return ['success' => false, 'code' => $code];
}

/** @param array<string,mixed> $data */
function studentAccountSecuritySuccess(array $data = []): array
{
    return ['success' => true, 'code' => STUDENT_ACCOUNT_SECURITY_OK] + $data;
}

function studentAccountSecurityHasActiveTransaction(mysqli $conn): bool
{
    try {
        $result = $conn->query('SELECT @@in_transaction AS active_transaction');
        if ($result === false) {
            return false;
        }

        $row = $result->fetch_assoc();
        $result->free();
        return is_array($row) && (int)($row['active_transaction'] ?? 0) === 1;
    } catch (Throwable) {
        return false;
    }
}

function studentAccountSecurityVersion(mixed $value): int|false
{
    return filter_var($value, FILTER_VALIDATE_INT, [
        'options' => [
            'min_range' => 1,
            'max_range' => STUDENT_ACCOUNT_SECURITY_UINT_MAX,
        ],
    ]);
}

function isStudentAccountStatus(string $status): bool
{
    return in_array($status, [
        STUDENT_ACCOUNT_STATUS_ACTIVE,
        STUDENT_ACCOUNT_STATUS_DISABLED,
    ], true);
}

function isStudentSecurityRecoveryStatus(string $status): bool
{
    return in_array($status, [
        STUDENT_SECURITY_RECOVERY_CONFIGURED,
        STUDENT_SECURITY_RECOVERY_RESET_REQUIRED,
    ], true);
}

/**
 * Caller-owned transaction primitive. The caller must begin a transaction
 * before calling and is solely responsible for commit or rollback.
 *
 * The returned record intentionally contains only account-control state.
 *
 * @return array{
 *   success:bool,
 *   code:string,
 *   student?:array{
 *     user_id:int,
 *     auth_version:int,
 *     account_control_version:int,
 *     account_status:string,
 *     security_recovery_status:string
 *   }
 * }
 */
function lockStudentAccountSecurityState(mysqli $conn, int $userId): array
{
    if ($userId < 1 || !studentAccountSecurityHasActiveTransaction($conn)) {
        return studentAccountSecurityFailure(STUDENT_ACCOUNT_SECURITY_DATABASE_FAILURE);
    }

    try {
        $statement = $conn->prepare(
            'SELECT user_id, auth_version, account_control_version,
                    account_status, security_recovery_status
             FROM users
             WHERE user_id = ?
             LIMIT 1
             FOR UPDATE'
        );
        $statement->bind_param('i', $userId);
        $statement->execute();
        $row = $statement->get_result()->fetch_assoc();
        $statement->close();

        if (!is_array($row)) {
            return studentAccountSecurityFailure(STUDENT_ACCOUNT_SECURITY_NOT_FOUND);
        }

        $authVersion = studentAccountSecurityVersion($row['auth_version'] ?? null);
        $accountControlVersion = studentAccountSecurityVersion(
            $row['account_control_version'] ?? null
        );
        $accountStatus = $row['account_status'] ?? null;
        $recoveryStatus = $row['security_recovery_status'] ?? null;

        if ($authVersion === false
            || $accountControlVersion === false
            || !is_string($accountStatus)
            || !isStudentAccountStatus($accountStatus)
            || !is_string($recoveryStatus)
            || !isStudentSecurityRecoveryStatus($recoveryStatus)) {
            return studentAccountSecurityFailure(STUDENT_ACCOUNT_SECURITY_UNUSABLE_VERSION);
        }

        return studentAccountSecuritySuccess([
            'student' => [
                'user_id' => (int)$row['user_id'],
                'auth_version' => $authVersion,
                'account_control_version' => $accountControlVersion,
                'account_status' => $accountStatus,
                'security_recovery_status' => $recoveryStatus,
            ],
        ]);
    } catch (Throwable) {
        error_log('MindCheck Student account-security state lock failed.');
        return studentAccountSecurityFailure(STUDENT_ACCOUNT_SECURITY_DATABASE_FAILURE);
    }
}

/** @param array<string,mixed> $student */
function validateStudentAccountControlVersion(array $student, int $expectedVersion): array
{
    $currentVersion = studentAccountSecurityVersion(
        $student['account_control_version'] ?? null
    );
    $expected = studentAccountSecurityVersion($expectedVersion);

    if ($currentVersion === false || $expected === false) {
        return studentAccountSecurityFailure(STUDENT_ACCOUNT_SECURITY_UNUSABLE_VERSION);
    }

    if ($currentVersion !== $expected) {
        return studentAccountSecurityFailure(STUDENT_ACCOUNT_SECURITY_STALE);
    }

    return studentAccountSecuritySuccess(['account_control_version' => $currentVersion]);
}

/**
 * Caller-owned transaction primitive. Call after locking the Student row.
 */
function incrementStudentAccountControlVersion(
    mysqli $conn,
    int $userId,
    int $currentVersion
): array {
    if ($userId < 1 || !studentAccountSecurityHasActiveTransaction($conn)) {
        return studentAccountSecurityFailure(STUDENT_ACCOUNT_SECURITY_DATABASE_FAILURE);
    }

    $validatedVersion = studentAccountSecurityVersion($currentVersion);
    if ($validatedVersion === false
        || $validatedVersion >= STUDENT_ACCOUNT_SECURITY_UINT_MAX) {
        return studentAccountSecurityFailure(STUDENT_ACCOUNT_SECURITY_UNUSABLE_VERSION);
    }

    try {
        $statement = $conn->prepare(
            'UPDATE users
             SET account_control_version = account_control_version + 1
             WHERE user_id = ?
               AND account_control_version = ?
               AND account_control_version < ?'
        );
        $maximumVersion = STUDENT_ACCOUNT_SECURITY_UINT_MAX;
        $statement->bind_param('iii', $userId, $validatedVersion, $maximumVersion);
        $statement->execute();
        $updated = $statement->affected_rows === 1;
        $statement->close();

        return $updated
            ? studentAccountSecuritySuccess([
                'account_control_version' => $validatedVersion + 1,
            ])
            : studentAccountSecurityFailure(STUDENT_ACCOUNT_SECURITY_STALE);
    } catch (Throwable) {
        error_log('MindCheck Student account-control version increment failed.');
        return studentAccountSecurityFailure(STUDENT_ACCOUNT_SECURITY_DATABASE_FAILURE);
    }
}

/**
 * Caller-owned transaction primitive. Call after locking the Student row.
 * Increments auth_version and revokes every persistent-login token.
 */
function revokeStudentAuthentication(
    mysqli $conn,
    int $userId,
    int $currentAuthVersion
): array {
    if ($userId < 1 || !studentAccountSecurityHasActiveTransaction($conn)) {
        return studentAccountSecurityFailure(STUDENT_ACCOUNT_SECURITY_DATABASE_FAILURE);
    }

    $validatedVersion = studentAccountSecurityVersion($currentAuthVersion);
    if ($validatedVersion === false
        || $validatedVersion >= STUDENT_ACCOUNT_SECURITY_UINT_MAX) {
        return studentAccountSecurityFailure(STUDENT_ACCOUNT_SECURITY_UNUSABLE_VERSION);
    }

    try {
        $update = $conn->prepare(
            'UPDATE users
             SET auth_version = auth_version + 1
             WHERE user_id = ?
               AND auth_version = ?
               AND auth_version < ?'
        );
        $maximumVersion = STUDENT_ACCOUNT_SECURITY_UINT_MAX;
        $update->bind_param('iii', $userId, $validatedVersion, $maximumVersion);
        $update->execute();
        $updated = $update->affected_rows === 1;
        $update->close();

        if (!$updated) {
            return studentAccountSecurityFailure(STUDENT_ACCOUNT_SECURITY_UNUSABLE_VERSION);
        }

        $revoke = $conn->prepare('DELETE FROM remember_tokens WHERE user_id = ?');
        $revoke->bind_param('i', $userId);
        $revoke->execute();
        $revokedCount = max(0, $revoke->affected_rows);
        $revoke->close();

        return studentAccountSecuritySuccess([
            'auth_version' => $validatedVersion + 1,
            'remember_tokens_revoked' => $revokedCount,
        ]);
    } catch (Throwable) {
        error_log('MindCheck Student authentication revocation failed.');
        return studentAccountSecurityFailure(STUDENT_ACCOUNT_SECURITY_DATABASE_FAILURE);
    }
}

/**
 * Caller-owned transaction primitive. Unverified requests are expired but kept
 * for throttling; verified requests are also consumed, matching the existing
 * password-recovery lifecycle.
 */
function invalidateStudentPasswordRecoveryRequests(mysqli $conn, int $userId): array
{
    if ($userId < 1 || !studentAccountSecurityHasActiveTransaction($conn)) {
        return studentAccountSecurityFailure(STUDENT_ACCOUNT_SECURITY_DATABASE_FAILURE);
    }

    try {
        $statement = $conn->prepare(
            'UPDATE password_recovery_requests
             SET expires_at = LEAST(expires_at, NOW()),
                 consumed_at = CASE
                     WHEN verified_at IS NOT NULL THEN NOW()
                     ELSE consumed_at
                 END
             WHERE user_id = ?
               AND consumed_at IS NULL'
        );
        $statement->bind_param('i', $userId);
        $statement->execute();
        $invalidatedCount = max(0, $statement->affected_rows);
        $statement->close();

        return studentAccountSecuritySuccess([
            'recovery_requests_invalidated' => $invalidatedCount,
        ]);
    } catch (Throwable) {
        error_log('MindCheck Student recovery-request invalidation failed.');
        return studentAccountSecurityFailure(STUDENT_ACCOUNT_SECURITY_DATABASE_FAILURE);
    }
}

/**
 * Caller-owned transaction primitive. The expected current state makes the
 * update conditional and stale-safe.
 */
function updateStudentAccountStatus(
    mysqli $conn,
    int $userId,
    string $expectedCurrentStatus,
    string $requestedStatus
): array {
    if (!isStudentAccountStatus($expectedCurrentStatus)
        || !isStudentAccountStatus($requestedStatus)) {
        return studentAccountSecurityFailure(STUDENT_ACCOUNT_SECURITY_INVALID_STATE);
    }
    if ($expectedCurrentStatus === $requestedStatus) {
        return studentAccountSecurityFailure(STUDENT_ACCOUNT_SECURITY_INVALID_TRANSITION);
    }

    return updateStudentAccountSecurityState(
        $conn,
        $userId,
        'account_status',
        $expectedCurrentStatus,
        $requestedStatus
    );
}

/**
 * Caller-owned transaction primitive. Does not read or modify either legacy
 * security-question field.
 */
function updateStudentSecurityRecoveryStatus(
    mysqli $conn,
    int $userId,
    string $expectedCurrentStatus,
    string $requestedStatus
): array {
    if (!isStudentSecurityRecoveryStatus($expectedCurrentStatus)
        || !isStudentSecurityRecoveryStatus($requestedStatus)) {
        return studentAccountSecurityFailure(STUDENT_ACCOUNT_SECURITY_INVALID_STATE);
    }
    if ($expectedCurrentStatus === $requestedStatus) {
        return studentAccountSecurityFailure(STUDENT_ACCOUNT_SECURITY_INVALID_TRANSITION);
    }

    return updateStudentAccountSecurityState(
        $conn,
        $userId,
        'security_recovery_status',
        $expectedCurrentStatus,
        $requestedStatus
    );
}

/** @internal Column names must never come from request data. */
function updateStudentAccountSecurityState(
    mysqli $conn,
    int $userId,
    string $column,
    string $expectedCurrentStatus,
    string $requestedStatus
): array {
    if ($userId < 1
        || !in_array($column, ['account_status', 'security_recovery_status'], true)
        || !studentAccountSecurityHasActiveTransaction($conn)) {
        return studentAccountSecurityFailure(STUDENT_ACCOUNT_SECURITY_DATABASE_FAILURE);
    }

    try {
        $statement = $conn->prepare(
            "UPDATE users
             SET {$column} = ?
             WHERE user_id = ?
               AND BINARY {$column} = ?"
        );
        $statement->bind_param('sis', $requestedStatus, $userId, $expectedCurrentStatus);
        $statement->execute();
        $updated = $statement->affected_rows === 1;
        $statement->close();

        return $updated
            ? studentAccountSecuritySuccess([$column => $requestedStatus])
            : studentAccountSecurityFailure(STUDENT_ACCOUNT_SECURITY_STALE);
    } catch (Throwable) {
        error_log('MindCheck Student account-security state update failed.');
        return studentAccountSecurityFailure(STUDENT_ACCOUNT_SECURITY_DATABASE_FAILURE);
    }
}
