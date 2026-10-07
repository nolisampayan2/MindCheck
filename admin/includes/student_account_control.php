<?php
declare(strict_types=1);

require_once __DIR__ . '/student_account_security.php';
require_once __DIR__ . '/admin_audit.php';
require_once dirname(__DIR__, 2) . '/auth/includes/email_recovery_flow.php';

const STUDENT_ACCOUNT_CONTROL_DISABLE = 'disable';
const STUDENT_ACCOUNT_CONTROL_REACTIVATE = 'reactivate';
const STUDENT_ACCOUNT_CONTROL_REVOKE = 'revoke_sessions';
const STUDENT_ACCOUNT_CONTROL_RECOVERY = 'initiate_recovery';
const STUDENT_ACCOUNT_CONTROL_EMAIL = 'correct_email';
const STUDENT_ACCOUNT_CONTROL_SECURITY_RECOVERY_RESET = 'reset_security_recovery';

const STUDENT_ACCOUNT_CONTROL_OK = 'success';
const STUDENT_ACCOUNT_CONTROL_INVALID_REQUEST = 'invalid_request';
const STUDENT_ACCOUNT_CONTROL_FORBIDDEN = 'actor_forbidden';
const STUDENT_ACCOUNT_CONTROL_NOT_FOUND = 'student_not_found';
const STUDENT_ACCOUNT_CONTROL_STALE = 'stale';
const STUDENT_ACCOUNT_CONTROL_INVALID_TRANSITION = 'invalid_transition';
const STUDENT_ACCOUNT_CONTROL_FAILED = 'operation_failed';
const STUDENT_ACCOUNT_CONTROL_RATE_LIMITED = 'rate_limited';
const STUDENT_ACCOUNT_CONTROL_DELIVERY_FAILED = 'delivery_failed';
const STUDENT_ACCOUNT_CONTROL_INVALID_EMAIL = 'invalid_email';
const STUDENT_ACCOUNT_CONTROL_DUPLICATE_EMAIL = 'duplicate_email';
const STUDENT_ACCOUNT_CONTROL_UNCHANGED = 'unchanged_email';
const STUDENT_ACCOUNT_CONTROL_ALREADY_RESET = 'security_recovery_already_reset';

/** @return list<string> */
function studentAccountControlActions(): array
{
    return [
        STUDENT_ACCOUNT_CONTROL_DISABLE,
        STUDENT_ACCOUNT_CONTROL_REACTIVATE,
        STUDENT_ACCOUNT_CONTROL_REVOKE,
        STUDENT_ACCOUNT_CONTROL_RECOVERY,
        STUDENT_ACCOUNT_CONTROL_EMAIL,
        STUDENT_ACCOUNT_CONTROL_SECURITY_RECOVERY_RESET,
    ];
}

/**
 * Marks legacy security-question recovery as requiring Student reconfiguration.
 * This intentionally does not read or modify the question/answer fields and
 * does not revoke authentication: existing sessions are unrelated to removing
 * a fallback recovery factor. Email recovery remains independently available.
 *
 * @return array{success:bool,code:string,action?:string}
 */
function resetStudentSecurityRecovery(
    mysqli $conn,
    int $actorAdminId,
    int $targetUserId,
    int $expectedControlVersion,
    ?callable $auditWriter = null
): array {
    if ($actorAdminId < 1
        || $targetUserId < 1
        || studentAccountSecurityVersion($expectedControlVersion) === false) {
        return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_INVALID_REQUEST);
    }

    try {
        $conn->begin_transaction();
        if (!lockStudentAccountControlSuperAdmin($conn, $actorAdminId)) {
            $conn->rollback();
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FORBIDDEN);
        }

        $locked = lockStudentAccountSecurityState($conn, $targetUserId);
        if (!$locked['success']) {
            $conn->rollback();
            return studentAccountControlFailure(
                $locked['code'] === STUDENT_ACCOUNT_SECURITY_NOT_FOUND
                    ? STUDENT_ACCOUNT_CONTROL_NOT_FOUND
                    : STUDENT_ACCOUNT_CONTROL_FAILED
            );
        }
        $student = $locked['student'];
        $versionCheck = validateStudentAccountControlVersion($student, $expectedControlVersion);
        if (!$versionCheck['success']) {
            $conn->rollback();
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_STALE);
        }
        if (!isStudentAccountStatus((string)$student['account_status'])) {
            $conn->rollback();
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_INVALID_TRANSITION);
        }
        if ($student['security_recovery_status'] === STUDENT_SECURITY_RECOVERY_RESET_REQUIRED) {
            $conn->rollback();
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_ALREADY_RESET);
        }
        if ($student['security_recovery_status'] !== STUDENT_SECURITY_RECOVERY_CONFIGURED) {
            $conn->rollback();
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_INVALID_TRANSITION);
        }

        $reset = updateStudentSecurityRecoveryStatus(
            $conn,
            $targetUserId,
            STUDENT_SECURITY_RECOVERY_CONFIGURED,
            STUDENT_SECURITY_RECOVERY_RESET_REQUIRED
        );
        if (!$reset['success']) {
            $conn->rollback();
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FAILED);
        }
        $controlVersion = incrementStudentAccountControlVersion(
            $conn,
            $targetUserId,
            (int)$student['account_control_version']
        );
        if (!$controlVersion['success']) {
            $conn->rollback();
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FAILED);
        }

        $writeAudit = $auditWriter ?? 'recordAdminAuditEvent';
        $audit = $writeAudit(
            $conn,
            $actorAdminId,
            $targetUserId,
            ADMIN_AUDIT_STUDENT_SECURITY_RECOVERY_RESET
        );
        if (!$audit['success']) {
            $conn->rollback();
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FAILED);
        }
        if (!$conn->commit()) {
            $conn->rollback();
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FAILED);
        }

        return studentAccountControlSuccess(STUDENT_ACCOUNT_CONTROL_SECURITY_RECOVERY_RESET);
    } catch (Throwable) {
        if (studentAccountSecurityHasActiveTransaction($conn)) {
            $conn->rollback();
        }
        error_log('MindCheck Student security-recovery reset failed.');
        return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FAILED);
    }
}

/**
 * Corrects a registered Student email after institutional identity
 * verification has occurred outside MindCheck. This function performs no
 * identity verification and stores no evidence or details about that process.
 *
 * @return array{success:bool,code:string,action?:string}
 */
function correctStudentRegisteredEmail(
    mysqli $conn,
    int $actorAdminId,
    int $targetUserId,
    int $expectedControlVersion,
    mixed $replacementEmail,
    ?callable $auditWriter = null
): array {
    if ($actorAdminId < 1
        || $targetUserId < 1
        || studentAccountSecurityVersion($expectedControlVersion) === false) {
        return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_INVALID_REQUEST);
    }

    try {
        $normalizedEmail = normalizePasswordRecoveryEmail($replacementEmail);
    } catch (Throwable) {
        return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_INVALID_EMAIL);
    }

    try {
        $conn->begin_transaction();
        if (!lockStudentAccountControlSuperAdmin($conn, $actorAdminId)) {
            $conn->rollback();
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FORBIDDEN);
        }

        $locked = lockStudentAccountSecurityState($conn, $targetUserId);
        if (!$locked['success']) {
            $conn->rollback();
            return studentAccountControlFailure(
                $locked['code'] === STUDENT_ACCOUNT_SECURITY_NOT_FOUND
                    ? STUDENT_ACCOUNT_CONTROL_NOT_FOUND
                    : STUDENT_ACCOUNT_CONTROL_FAILED
            );
        }
        $student = $locked['student'];
        $versionCheck = validateStudentAccountControlVersion($student, $expectedControlVersion);
        if (!$versionCheck['success']) {
            $conn->rollback();
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_STALE);
        }
        if (!isStudentAccountStatus((string)$student['account_status'])) {
            $conn->rollback();
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_INVALID_TRANSITION);
        }

        $emailStatement = $conn->prepare('SELECT email FROM users WHERE user_id = ? LIMIT 1');
        $emailStatement->bind_param('i', $targetUserId);
        $emailStatement->execute();
        $emailRow = $emailStatement->get_result()->fetch_assoc();
        $emailStatement->close();
        $currentEmail = normalizePasswordRecoveryEmail($emailRow['email'] ?? null);
        if (hash_equals($currentEmail, $normalizedEmail)) {
            $conn->rollback();
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_UNCHANGED);
        }

        $duplicate = $conn->prepare(
            'SELECT user_id FROM users WHERE email = ? AND user_id <> ? LIMIT 1'
        );
        $duplicate->bind_param('si', $normalizedEmail, $targetUserId);
        $duplicate->execute();
        $emailInUse = is_array($duplicate->get_result()->fetch_assoc());
        $duplicate->close();
        if ($emailInUse) {
            $conn->rollback();
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_DUPLICATE_EMAIL);
        }

        // The users.email unique index remains authoritative for races.
        $update = $conn->prepare('UPDATE users SET email = ? WHERE user_id = ?');
        $update->bind_param('si', $normalizedEmail, $targetUserId);
        $updated = $update->execute() && $update->affected_rows === 1;
        $updateError = $update->errno;
        $update->close();
        if (!$updated) {
            $conn->rollback();
            return studentAccountControlFailure(
                $updateError === 1062
                    ? STUDENT_ACCOUNT_CONTROL_DUPLICATE_EMAIL
                    : STUDENT_ACCOUNT_CONTROL_FAILED
            );
        }

        // Preserve users -> recovery requests -> remember tokens -> audit.
        $recovery = invalidateStudentPasswordRecoveryRequests($conn, $targetUserId);
        if (!$recovery['success']) {
            $conn->rollback();
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FAILED);
        }
        $authentication = revokeStudentAuthentication(
            $conn,
            $targetUserId,
            (int)$student['auth_version']
        );
        if (!$authentication['success']) {
            $conn->rollback();
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FAILED);
        }
        $controlVersion = incrementStudentAccountControlVersion(
            $conn,
            $targetUserId,
            (int)$student['account_control_version']
        );
        if (!$controlVersion['success']) {
            $conn->rollback();
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FAILED);
        }

        $writeAudit = $auditWriter ?? 'recordAdminAuditEvent';
        $audit = $writeAudit(
            $conn,
            $actorAdminId,
            $targetUserId,
            ADMIN_AUDIT_STUDENT_EMAIL_CHANGED
        );
        if (!$audit['success']) {
            $conn->rollback();
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FAILED);
        }

        if (!$conn->commit()) {
            $conn->rollback();
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FAILED);
        }
        return studentAccountControlSuccess(STUDENT_ACCOUNT_CONTROL_EMAIL);
    } catch (Throwable) {
        if (studentAccountSecurityHasActiveTransaction($conn)) {
            $conn->rollback();
        }
        error_log('MindCheck Student registered-email correction failed.');
        return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FAILED);
    }
}

function isStudentAccountStateAction(mixed $action): bool
{
    return is_string($action) && in_array($action, [
        STUDENT_ACCOUNT_CONTROL_DISABLE,
        STUDENT_ACCOUNT_CONTROL_REACTIVATE,
        STUDENT_ACCOUNT_CONTROL_REVOKE,
    ], true);
}

function isStudentAccountControlAction(mixed $action): bool
{
    return is_string($action)
        && in_array($action, studentAccountControlActions(), true);
}

function parseStudentAccountControlVersion(mixed $value): ?int
{
    if (!is_string($value) || preg_match('/\A[1-9][0-9]*\z/D', $value) !== 1) {
        return null;
    }

    $version = studentAccountSecurityVersion($value);
    return $version === false ? null : $version;
}

/** @return array{success:false,code:string} */
function studentAccountControlFailure(string $code): array
{
    return ['success' => false, 'code' => $code];
}

/** @return array{success:true,code:string,action:string} */
function studentAccountControlSuccess(string $action): array
{
    return ['success' => true, 'code' => STUDENT_ACCOUNT_CONTROL_OK, 'action' => $action];
}

function lockStudentAccountControlSuperAdmin(mysqli $conn, int $actorAdminId): bool
{
    try {
        $statement = $conn->prepare(
            "SELECT admin_id FROM admin_accounts
             WHERE admin_id = ?
               AND BINARY role = 'super_admin'
               AND BINARY account_status = 'active'
             LIMIT 1
             LOCK IN SHARE MODE"
        );
        $statement->bind_param('i', $actorAdminId);
        $statement->execute();
        $authorized = is_array($statement->get_result()->fetch_assoc());
        $statement->close();
        return $authorized;
    } catch (Throwable) {
        return false;
    }
}

/**
 * Applies one Super Admin-authorized account action atomically. The controller
 * authorizes first, and this service revalidates/locks the active Super Admin
 * as defense in depth. The actor ID must come from the freshly authenticated
 * Admin bootstrap. The optional writer seam exists for deterministic rollback
 * QA; production controllers use the default centralized audit writer.
 *
 * Lock order is users, password_recovery_requests (disable only), then
 * remember_tokens. The required audit insert occurs before commit. Any failed
 * primitive or audit write rolls back the complete operation.
 *
 * @return array{success:bool,code:string,action?:string}
 */
function performStudentAccountControl(
    mysqli $conn,
    int $actorAdminId,
    int $targetUserId,
    int $expectedControlVersion,
    string $action,
    ?callable $auditWriter = null
): array {
    if ($actorAdminId < 1
        || $targetUserId < 1
        || studentAccountSecurityVersion($expectedControlVersion) === false
        || !isStudentAccountStateAction($action)) {
        return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_INVALID_REQUEST);
    }

    try {
        if (!$conn->begin_transaction()) {
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FAILED);
        }

        // Recheck and lock the freshly bootstrapped actor so authorization
        // cannot change between the controller check and transaction commit.
        if (!lockStudentAccountControlSuperAdmin($conn, $actorAdminId)) {
            $conn->rollback();
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FORBIDDEN);
        }

        $locked = lockStudentAccountSecurityState($conn, $targetUserId);
        if (!$locked['success']) {
            $conn->rollback();
            return studentAccountControlFailure(
                $locked['code'] === STUDENT_ACCOUNT_SECURITY_NOT_FOUND
                    ? STUDENT_ACCOUNT_CONTROL_NOT_FOUND
                    : STUDENT_ACCOUNT_CONTROL_FAILED
            );
        }

        $student = $locked['student'];
        $versionCheck = validateStudentAccountControlVersion(
            $student,
            $expectedControlVersion
        );
        if (!$versionCheck['success']) {
            $conn->rollback();
            return studentAccountControlFailure(
                $versionCheck['code'] === STUDENT_ACCOUNT_SECURITY_STALE
                    ? STUDENT_ACCOUNT_CONTROL_STALE
                    : STUDENT_ACCOUNT_CONTROL_FAILED
            );
        }

        $currentStatus = (string)$student['account_status'];
        if (($action === STUDENT_ACCOUNT_CONTROL_DISABLE && $currentStatus !== STUDENT_ACCOUNT_STATUS_ACTIVE)
            || ($action === STUDENT_ACCOUNT_CONTROL_REACTIVATE && $currentStatus !== STUDENT_ACCOUNT_STATUS_DISABLED)
            || ($action === STUDENT_ACCOUNT_CONTROL_REVOKE && $currentStatus !== STUDENT_ACCOUNT_STATUS_ACTIVE)) {
            $conn->rollback();
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_INVALID_TRANSITION);
        }

        $auditAction = '';
        if ($action === STUDENT_ACCOUNT_CONTROL_DISABLE) {
            $status = updateStudentAccountStatus(
                $conn,
                $targetUserId,
                STUDENT_ACCOUNT_STATUS_ACTIVE,
                STUDENT_ACCOUNT_STATUS_DISABLED
            );
            if (!$status['success']) {
                $conn->rollback();
                return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FAILED);
            }

            // Preserve the established users -> recovery -> remember-token order.
            $recovery = invalidateStudentPasswordRecoveryRequests($conn, $targetUserId);
            if (!$recovery['success']) {
                $conn->rollback();
                return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FAILED);
            }

            $authentication = revokeStudentAuthentication(
                $conn,
                $targetUserId,
                (int)$student['auth_version']
            );
            if (!$authentication['success']) {
                $conn->rollback();
                return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FAILED);
            }
            $auditAction = ADMIN_AUDIT_STUDENT_ACCOUNT_DISABLED;
        } elseif ($action === STUDENT_ACCOUNT_CONTROL_REACTIVATE) {
            $status = updateStudentAccountStatus(
                $conn,
                $targetUserId,
                STUDENT_ACCOUNT_STATUS_DISABLED,
                STUDENT_ACCOUNT_STATUS_ACTIVE
            );
            if (!$status['success']) {
                $conn->rollback();
                return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FAILED);
            }
            // Disable already revoked prior authentication; reactivation does
            // not restore it and therefore does not need another auth bump.
            $auditAction = ADMIN_AUDIT_STUDENT_ACCOUNT_REACTIVATED;
        } else {
            // Standalone revocation intentionally leaves legitimate recovery
            // requests intact; it invalidates sessions and persistent login only.
            $authentication = revokeStudentAuthentication(
                $conn,
                $targetUserId,
                (int)$student['auth_version']
            );
            if (!$authentication['success']) {
                $conn->rollback();
                return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FAILED);
            }
            $auditAction = ADMIN_AUDIT_STUDENT_SESSIONS_REVOKED;
        }

        $controlVersion = incrementStudentAccountControlVersion(
            $conn,
            $targetUserId,
            (int)$student['account_control_version']
        );
        if (!$controlVersion['success']) {
            $conn->rollback();
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FAILED);
        }

        $writeAudit = $auditWriter ?? 'recordAdminAuditEvent';
        $audit = $writeAudit(
            $conn,
            $actorAdminId,
            $targetUserId,
            $auditAction
        );
        if (!$audit['success']) {
            $conn->rollback();
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FAILED);
        }

        if (!$conn->commit()) {
            $conn->rollback();
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FAILED);
        }

        return studentAccountControlSuccess($action);
    } catch (Throwable) {
        if (studentAccountSecurityHasActiveTransaction($conn)) {
            $conn->rollback();
        }
        error_log('MindCheck Student account-control operation failed.');
        return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FAILED);
    }
}

/**
 * Creates a pending existing-format recovery request, sends its code, then
 * atomically activates it with the stale-version increment and audit event.
 * The external delivery occurs without database locks. Until finalization the
 * request is expired and cannot authorize a reset. A failed finalization leaves
 * the delivered code unusable and records no success audit.
 *
 * @param callable(string,list<string>,string,int,int):array{status:int,body:string,error_no:int}|null $httpTransport
 * @return array{success:bool,code:string,action?:string}
 */
function initiateAdminStudentPasswordRecovery(
    mysqli $conn,
    int $actorAdminId,
    int $targetUserId,
    int $expectedControlVersion,
    array $server,
    ?callable $httpTransport = null,
    ?callable $auditWriter = null
): array {
    if ($actorAdminId < 1
        || $targetUserId < 1
        || studentAccountSecurityVersion($expectedControlVersion) === false
        || !resendRecoveryEmailEnabled()) {
        return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_INVALID_REQUEST);
    }

    $recoveryId = 0;
    try {
        // Fast eligibility/stale preflight. Do not retain locks for delivery.
        $conn->begin_transaction();
        if (!lockStudentAccountControlSuperAdmin($conn, $actorAdminId)) {
            $conn->rollback();
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FORBIDDEN);
        }
        $locked = lockStudentAccountSecurityState($conn, $targetUserId);
        if (!$locked['success']) {
            $conn->rollback();
            return studentAccountControlFailure(
                $locked['code'] === STUDENT_ACCOUNT_SECURITY_NOT_FOUND
                    ? STUDENT_ACCOUNT_CONTROL_NOT_FOUND
                    : STUDENT_ACCOUNT_CONTROL_FAILED
            );
        }
        $student = $locked['student'];
        $versionCheck = validateStudentAccountControlVersion($student, $expectedControlVersion);
        if (!$versionCheck['success']) {
            $conn->rollback();
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_STALE);
        }
        if ($student['account_status'] !== STUDENT_ACCOUNT_STATUS_ACTIVE) {
            $conn->rollback();
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_INVALID_TRANSITION);
        }
        $emailStatement = $conn->prepare('SELECT email FROM users WHERE user_id = ? LIMIT 1');
        $emailStatement->bind_param('i', $targetUserId);
        $emailStatement->execute();
        $emailRow = $emailStatement->get_result()->fetch_assoc();
        $emailStatement->close();
        $email = normalizePasswordRecoveryEmail($emailRow['email'] ?? null);
        $conn->rollback();

        try {
            $attempt = createPasswordRecoveryAttempt(
                $conn,
                $email,
                $server,
                false,
                false
            );
        } catch (PasswordRecoveryThrottledException) {
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_RATE_LIMITED);
        }

        $recoveryId = (int)$attempt['recovery_id'];
        $recipient = $attempt['recipient'];
        if (!is_string($recipient) || !hash_equals($email, $recipient)) {
            unset($attempt['code']);
            expirePasswordRecoveryAttemptAfterDeliveryFailure($conn, $recoveryId);
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FAILED);
        }

        $code = $attempt['code'];
        $delivery = sendPasswordRecoveryCodeWithResend(
            $recipient,
            $code,
            MINDCHECK_RECOVERY_CODE_EXPIRATION_MINUTES,
            generateResendRecoveryIdempotencyIdentifier(),
            $httpTransport
        );
        if (function_exists('sodium_memzero')) {
            sodium_memzero($code);
        }
        unset($attempt['code'], $code, $recipient);

        if (!$delivery['delivered']) {
            expirePasswordRecoveryAttemptAfterDeliveryFailure($conn, $recoveryId);
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_DELIVERY_FAILED);
        }
        unset($delivery);

        $conn->begin_transaction();
        if (!lockStudentAccountControlSuperAdmin($conn, $actorAdminId)) {
            $conn->rollback();
            expirePasswordRecoveryAttemptAfterDeliveryFailure($conn, $recoveryId);
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FORBIDDEN);
        }
        $locked = lockStudentAccountSecurityState($conn, $targetUserId);
        $student = $locked['student'] ?? null;
        $versionCheck = is_array($student)
            ? validateStudentAccountControlVersion($student, $expectedControlVersion)
            : studentAccountSecurityFailure(STUDENT_ACCOUNT_SECURITY_STALE);
        if (!$locked['success']
            || !$versionCheck['success']
            || $student['account_status'] !== STUDENT_ACCOUNT_STATUS_ACTIVE) {
            $conn->rollback();
            expirePasswordRecoveryAttemptAfterDeliveryFailure($conn, $recoveryId);
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_STALE);
        }

        $activate = $conn->prepare(
            'UPDATE password_recovery_requests
             SET expires_at = DATE_ADD(NOW(), INTERVAL ? SECOND)
             WHERE recovery_id = ?
               AND user_id = ?
               AND verified_at IS NULL
               AND consumed_at IS NULL
               AND expires_at <= NOW()'
        );
        $lifetime = PASSWORD_RECOVERY_CODE_LIFETIME_SECONDS;
        $activate->bind_param('iii', $lifetime, $recoveryId, $targetUserId);
        $activate->execute();
        $activated = $activate->affected_rows === 1;
        $activate->close();
        if (!$activated) {
            $conn->rollback();
            expirePasswordRecoveryAttemptAfterDeliveryFailure($conn, $recoveryId);
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FAILED);
        }

        $controlVersion = incrementStudentAccountControlVersion(
            $conn,
            $targetUserId,
            (int)$student['account_control_version']
        );
        $writeAudit = $auditWriter ?? 'recordAdminAuditEvent';
        $audit = $controlVersion['success']
            ? $writeAudit(
                $conn,
                $actorAdminId,
                $targetUserId,
                ADMIN_AUDIT_STUDENT_RECOVERY_INITIATED
            )
            : adminAuditFailure(ADMIN_AUDIT_DATABASE_FAILURE);
        if (!$controlVersion['success'] || !$audit['success']) {
            $conn->rollback();
            expirePasswordRecoveryAttemptAfterDeliveryFailure($conn, $recoveryId);
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FAILED);
        }

        if (!$conn->commit()) {
            $conn->rollback();
            expirePasswordRecoveryAttemptAfterDeliveryFailure($conn, $recoveryId);
            return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FAILED);
        }

        return studentAccountControlSuccess(STUDENT_ACCOUNT_CONTROL_RECOVERY);
    } catch (Throwable) {
        if (studentAccountSecurityHasActiveTransaction($conn)) {
            $conn->rollback();
        }
        if ($recoveryId > 0) {
            try {
                expirePasswordRecoveryAttemptAfterDeliveryFailure($conn, $recoveryId);
            } catch (Throwable) {
                // The operation remains failed; never log secret/provider details.
            }
        }
        error_log('MindCheck Admin-assisted Student recovery failed.');
        return studentAccountControlFailure(STUDENT_ACCOUNT_CONTROL_FAILED);
    }
}
