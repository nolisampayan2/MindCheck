<?php
declare(strict_types=1);

const ADMIN_AUDIT_SUCCESS = 'success';
const ADMIN_AUDIT_INVALID_ACTOR = 'invalid_actor';
const ADMIN_AUDIT_INVALID_TARGET = 'invalid_target';
const ADMIN_AUDIT_UNSUPPORTED_ACTION = 'unsupported_action';
const ADMIN_AUDIT_TRANSACTION_REQUIRED = 'transaction_required';
const ADMIN_AUDIT_DATABASE_FAILURE = 'database_failure';

const ADMIN_AUDIT_STUDENT_ACCOUNT_DISABLED = 'student.account_disabled';
const ADMIN_AUDIT_STUDENT_ACCOUNT_REACTIVATED = 'student.account_reactivated';
const ADMIN_AUDIT_STUDENT_SESSIONS_REVOKED = 'student.sessions_revoked';
const ADMIN_AUDIT_STUDENT_RECOVERY_INITIATED = 'student.recovery_initiated';
const ADMIN_AUDIT_STUDENT_EMAIL_CHANGED = 'student.email_changed';
const ADMIN_AUDIT_STUDENT_SECURITY_RECOVERY_RESET = 'student.security_recovery_reset';

/** @return list<string> */
function adminAuditAllowedActions(): array
{
    return [
        ADMIN_AUDIT_STUDENT_ACCOUNT_DISABLED,
        ADMIN_AUDIT_STUDENT_ACCOUNT_REACTIVATED,
        ADMIN_AUDIT_STUDENT_SESSIONS_REVOKED,
        ADMIN_AUDIT_STUDENT_RECOVERY_INITIATED,
        ADMIN_AUDIT_STUDENT_EMAIL_CHANGED,
        ADMIN_AUDIT_STUDENT_SECURITY_RECOVERY_RESET,
    ];
}

function isAdminAuditAction(string $action): bool
{
    return in_array($action, adminAuditAllowedActions(), true);
}

/** @return array{success:false,code:string} */
function adminAuditFailure(string $code): array
{
    return ['success' => false, 'code' => $code];
}

/** @return array{success:true,code:string,audit_id:int} */
function adminAuditSuccess(int $auditId): array
{
    return ['success' => true, 'code' => ADMIN_AUDIT_SUCCESS, 'audit_id' => $auditId];
}

function adminAuditTransactionIsActive(mysqli $conn): bool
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

/**
 * Records one required privileged Student account-control event inside a
 * caller-owned transaction. This function never begins, commits, or rolls
 * back the transaction. The caller must roll back its entire mutation when
 * this function returns a failure result.
 *
 * Trust boundary: actorAdminId must come from the freshly authenticated Admin
 * bootstrap, never from request data. targetUserId must be the server-validated
 * internal Student ID used by the privileged operation.
 *
 * Free-form metadata is intentionally unsupported. The schema and API accept
 * no credential, token, recovery secret, session identifier, email, journal,
 * AI, Safety, or Feedback content.
 *
 * @return array{success:bool,code:string,audit_id?:int}
 */
function recordAdminAuditEvent(
    mysqli $conn,
    int $actorAdminId,
    int $targetUserId,
    string $action
): array {
    if ($actorAdminId < 1) {
        return adminAuditFailure(ADMIN_AUDIT_INVALID_ACTOR);
    }
    if ($targetUserId < 1) {
        return adminAuditFailure(ADMIN_AUDIT_INVALID_TARGET);
    }
    if (!isAdminAuditAction($action)) {
        return adminAuditFailure(ADMIN_AUDIT_UNSUPPORTED_ACTION);
    }
    if (!adminAuditTransactionIsActive($conn)) {
        return adminAuditFailure(ADMIN_AUDIT_TRANSACTION_REQUIRED);
    }

    try {
        // Lock the actor snapshot so role/status cannot change before commit.
        // Future callers may already hold the target users row lock.
        $actorStatement = $conn->prepare(
            "SELECT role
             FROM admin_accounts
             WHERE admin_id = ?
               AND BINARY account_status = 'active'
               AND BINARY role IN ('admin', 'super_admin')
             LIMIT 1
             LOCK IN SHARE MODE"
        );
        $actorStatement->bind_param('i', $actorAdminId);
        $actorStatement->execute();
        $actor = $actorStatement->get_result()->fetch_assoc();
        $actorStatement->close();

        if (!is_array($actor)) {
            return adminAuditFailure(ADMIN_AUDIT_INVALID_ACTOR);
        }

        $targetStatement = $conn->prepare(
            'SELECT user_id
             FROM users
             WHERE user_id = ?
             LIMIT 1
             LOCK IN SHARE MODE'
        );
        $targetStatement->bind_param('i', $targetUserId);
        $targetStatement->execute();
        $target = $targetStatement->get_result()->fetch_assoc();
        $targetStatement->close();

        if (!is_array($target)) {
            return adminAuditFailure(ADMIN_AUDIT_INVALID_TARGET);
        }

        $actorRole = (string)$actor['role'];
        $insert = $conn->prepare(
            'INSERT INTO admin_audit_events (
                actor_admin_id, actor_role, target_user_id, action
             ) VALUES (?, ?, ?, ?)'
        );
        $insert->bind_param('isis', $actorAdminId, $actorRole, $targetUserId, $action);
        $insert->execute();
        $inserted = $insert->affected_rows === 1;
        $auditId = (int)$conn->insert_id;
        $insert->close();

        return $inserted && $auditId > 0
            ? adminAuditSuccess($auditId)
            : adminAuditFailure(ADMIN_AUDIT_DATABASE_FAILURE);
    } catch (Throwable) {
        error_log('MindCheck Admin audit event write failed.');
        return adminAuditFailure(ADMIN_AUDIT_DATABASE_FAILURE);
    }
}
