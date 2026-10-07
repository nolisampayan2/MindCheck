<?php
declare(strict_types=1);

require_once __DIR__ . '/student_account_security.php';
require_once __DIR__ . '/admin_audit.php';

const STUDENT_ACCOUNT_CONTROL_DISABLE = 'disable';
const STUDENT_ACCOUNT_CONTROL_REACTIVATE = 'reactivate';
const STUDENT_ACCOUNT_CONTROL_REVOKE = 'revoke_sessions';

const STUDENT_ACCOUNT_CONTROL_OK = 'success';
const STUDENT_ACCOUNT_CONTROL_INVALID_REQUEST = 'invalid_request';
const STUDENT_ACCOUNT_CONTROL_FORBIDDEN = 'actor_forbidden';
const STUDENT_ACCOUNT_CONTROL_NOT_FOUND = 'student_not_found';
const STUDENT_ACCOUNT_CONTROL_STALE = 'stale';
const STUDENT_ACCOUNT_CONTROL_INVALID_TRANSITION = 'invalid_transition';
const STUDENT_ACCOUNT_CONTROL_FAILED = 'operation_failed';

/** @return list<string> */
function studentAccountControlActions(): array
{
    return [
        STUDENT_ACCOUNT_CONTROL_DISABLE,
        STUDENT_ACCOUNT_CONTROL_REACTIVATE,
        STUDENT_ACCOUNT_CONTROL_REVOKE,
    ];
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
        || !isStudentAccountControlAction($action)) {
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
