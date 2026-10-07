<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/database/connection.php';
require_once dirname(__DIR__) . '/admin/includes/admin_audit.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/** @var list<string> $failures */
$failures = [];
$checks = 0;

function checkAuditQa(bool $condition, string $message): void
{
    global $checks, $failures;
    $checks++;
    if (!$condition) {
        $failures[] = $message;
        fwrite(STDERR, "FAIL: {$message}\n");
    }
}

function scalarAuditQa(mysqli $conn, string $sql): int
{
    $result = $conn->query($sql);
    if ($result === false) {
        throw new RuntimeException('QA query failed.');
    }
    $row = $result->fetch_row();
    $result->free();
    return (int)($row[0] ?? 0);
}

function securitySnapshotAuditQa(mysqli $conn): array
{
    return [
        'students' => scalarAuditQa($conn, 'SELECT COUNT(*) FROM users'),
        'admins' => scalarAuditQa($conn, 'SELECT COUNT(*) FROM admin_accounts'),
        'student_auth_versions' => scalarAuditQa($conn, 'SELECT COALESCE(SUM(auth_version), 0) FROM users'),
        'account_control_versions' => scalarAuditQa($conn, 'SELECT COALESCE(SUM(account_control_version), 0) FROM users'),
        'remember_tokens' => scalarAuditQa($conn, 'SELECT COUNT(*) FROM remember_tokens'),
        'student_recovery' => scalarAuditQa($conn, 'SELECT COUNT(*) FROM password_recovery_requests'),
        'admin_recovery' => scalarAuditQa($conn, 'SELECT COUNT(*) FROM admin_password_recovery_requests'),
    ];
}

try {
    checkAuditQa(
        scalarAuditQa(
            $conn,
            "SELECT COUNT(*) FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_name = 'admin_audit_events'"
        ) === 1,
        'Audit table must exist.'
    );

    $columnResult = $conn->query(
        "SELECT column_name FROM information_schema.columns
         WHERE table_schema = DATABASE() AND table_name = 'admin_audit_events'
         ORDER BY ordinal_position"
    );
    $columns = [];
    while ($columnResult !== false && ($row = $columnResult->fetch_assoc()) !== null) {
        $columns[] = (string)$row['column_name'];
    }
    $columnResult?->free();
    checkAuditQa(
        $columns === ['audit_id', 'actor_admin_id', 'actor_role', 'target_user_id', 'action', 'created_at'],
        'Audit table must expose only the minimal approved columns.'
    );

    $indexes = scalarAuditQa(
        $conn,
        "SELECT COUNT(DISTINCT index_name) FROM information_schema.statistics
         WHERE table_schema = DATABASE() AND table_name = 'admin_audit_events'
           AND index_name IN (
             'idx_admin_audit_actor_created', 'idx_admin_audit_target_created',
             'idx_admin_audit_action_created', 'idx_admin_audit_created'
           )"
    );
    checkAuditQa($indexes === 4, 'Actor, target, action, and timestamp indexes must exist.');

    $restrictForeignKeys = scalarAuditQa(
        $conn,
        "SELECT COUNT(*) FROM information_schema.referential_constraints
         WHERE constraint_schema = DATABASE() AND table_name = 'admin_audit_events'
           AND delete_rule = 'RESTRICT' AND update_rule = 'RESTRICT'"
    );
    checkAuditQa($restrictForeignKeys === 2, 'Both audit foreign keys must use RESTRICT.');

    $actor = $conn->query(
        "SELECT admin_id FROM admin_accounts
         WHERE BINARY account_status = 'active'
           AND BINARY role IN ('admin', 'super_admin')
         ORDER BY admin_id LIMIT 1"
    )?->fetch_assoc();
    $target = $conn->query('SELECT user_id FROM users ORDER BY user_id LIMIT 1')?->fetch_assoc();
    if (!is_array($actor) || !is_array($target)) {
        throw new RuntimeException('QA requires one active Admin and one Student.');
    }
    $actorId = (int)$actor['admin_id'];
    $targetId = (int)$target['user_id'];
    $before = securitySnapshotAuditQa($conn);
    $auditCountBefore = scalarAuditQa($conn, 'SELECT COUNT(*) FROM admin_audit_events');

    checkAuditQa(
        recordAdminAuditEvent($conn, $actorId, $targetId, ADMIN_AUDIT_STUDENT_ACCOUNT_DISABLED)['code']
            === ADMIN_AUDIT_TRANSACTION_REQUIRED,
        'Writer must reject calls outside a caller-owned transaction.'
    );

    $conn->begin_transaction();
    $valid = recordAdminAuditEvent($conn, $actorId, $targetId, ADMIN_AUDIT_STUDENT_ACCOUNT_DISABLED);
    checkAuditQa($valid['success'] === true, 'Valid structured event must insert.');
    checkAuditQa(adminAuditTransactionIsActive($conn), 'Writer must leave the caller transaction active.');
    $auditId = (int)($valid['audit_id'] ?? 0);
    $eventStatement = $conn->prepare(
        'SELECT actor_admin_id, actor_role, target_user_id, action,
                created_at <= CURRENT_TIMESTAMP AS database_timestamp
         FROM admin_audit_events WHERE audit_id = ?'
    );
    $eventStatement->bind_param('i', $auditId);
    $eventStatement->execute();
    $event = $eventStatement->get_result()->fetch_assoc();
    $eventStatement->close();
    checkAuditQa(
        is_array($event)
        && (int)$event['actor_admin_id'] === $actorId
        && (int)$event['target_user_id'] === $targetId
        && in_array($event['actor_role'], ['admin', 'super_admin'], true)
        && $event['action'] === ADMIN_AUDIT_STUDENT_ACCOUNT_DISABLED
        && (int)$event['database_timestamp'] === 1,
        'Inserted event must contain canonical IDs, role snapshot, action, and database timestamp.'
    );
    $conn->rollback();
    checkAuditQa(
        scalarAuditQa($conn, 'SELECT COUNT(*) FROM admin_audit_events') === $auditCountBefore,
        'Caller rollback must remove the test audit event.'
    );

    $conn->begin_transaction();
    checkAuditQa(
        recordAdminAuditEvent($conn, $actorId, $targetId, 'student.arbitrary_action')['code']
            === ADMIN_AUDIT_UNSUPPORTED_ACTION,
        'Unsupported actions must fail deterministically.'
    );
    checkAuditQa(
        recordAdminAuditEvent($conn, 0, $targetId, ADMIN_AUDIT_STUDENT_ACCOUNT_DISABLED)['code']
            === ADMIN_AUDIT_INVALID_ACTOR,
        'Non-positive actor IDs must be rejected.'
    );
    checkAuditQa(
        recordAdminAuditEvent($conn, PHP_INT_MAX, $targetId, ADMIN_AUDIT_STUDENT_ACCOUNT_DISABLED)['code']
            === ADMIN_AUDIT_INVALID_ACTOR,
        'Unknown actor IDs must be rejected.'
    );
    checkAuditQa(
        recordAdminAuditEvent($conn, $actorId, 0, ADMIN_AUDIT_STUDENT_ACCOUNT_DISABLED)['code']
            === ADMIN_AUDIT_INVALID_TARGET,
        'Non-positive target IDs must be rejected.'
    );
    checkAuditQa(
        recordAdminAuditEvent($conn, $actorId, PHP_INT_MAX, ADMIN_AUDIT_STUDENT_ACCOUNT_DISABLED)['code']
            === ADMIN_AUDIT_INVALID_TARGET,
        'Unknown target IDs must be rejected.'
    );

    // Model a future caller: mutate account state, encounter required audit
    // failure, then roll the entire caller-owned transaction back.
    $statusStatement = $conn->prepare('SELECT account_status FROM users WHERE user_id = ? FOR UPDATE');
    $statusStatement->bind_param('i', $targetId);
    $statusStatement->execute();
    $originalStatus = (string)$statusStatement->get_result()->fetch_assoc()['account_status'];
    $statusStatement->close();
    $temporaryStatus = $originalStatus === 'active' ? 'disabled' : 'active';
    $mutation = $conn->prepare('UPDATE users SET account_status = ? WHERE user_id = ?');
    $mutation->bind_param('si', $temporaryStatus, $targetId);
    $mutation->execute();
    $mutation->close();
    $failedAudit = recordAdminAuditEvent($conn, $actorId, $targetId, 'student.invalid');
    checkAuditQa($failedAudit['success'] === false, 'Simulated required audit failure must be visible to caller.');
    $conn->rollback();
    $restored = $conn->prepare('SELECT account_status FROM users WHERE user_id = ?');
    $restored->bind_param('i', $targetId);
    $restored->execute();
    checkAuditQa(
        (string)$restored->get_result()->fetch_assoc()['account_status'] === $originalStatus,
        'Caller rollback after audit failure must restore the account mutation.'
    );
    $restored->close();

    $conn->begin_transaction();
    $invalidAction = $conn->prepare(
        "INSERT INTO admin_audit_events
         (actor_admin_id, actor_role, target_user_id, action)
         VALUES (?, 'admin', ?, 'student.not_allowed')"
    );
    $invalidAction->bind_param('ii', $actorId, $targetId);
    $dbRejectedAction = !$invalidAction->execute();
    $invalidAction->close();
    $conn->rollback();
    checkAuditQa($dbRejectedAction, 'Database constraint must reject an unsupported action.');

    checkAuditQa(securitySnapshotAuditQa($conn) === $before, 'Security-sensitive aggregate snapshot must remain unchanged.');
    checkAuditQa(
        scalarAuditQa($conn, 'SELECT COUNT(*) FROM admin_audit_events') === $auditCountBefore,
        'QA must leave no synthetic audit rows.'
    );

    $helperSource = file_get_contents(dirname(__DIR__) . '/admin/includes/admin_audit.php');
    $detailSource = file_get_contents(dirname(__DIR__) . '/admin/includes/admin_users.php');
    checkAuditQa(
        is_string($helperSource)
        && str_contains($helperSource, 'prepare(')
        && !preg_match('/SELECT\s+\*/i', $helperSource),
        'Writer must use prepared statements and avoid broad credential-bearing selects.'
    );
    checkAuditQa(
        is_string($detailSource)
        && !str_contains($detailSource, 'recordAdminAuditEvent')
        && !str_contains($detailSource, 'admin_audit_events'),
        'Read-only Student detail helper must not create audit events.'
    );

    if ($failures !== []) {
        exit(1);
    }
    echo "PASS: {$checks} focused Admin audit checks; no synthetic rows retained.\n";
} finally {
    if (adminAuditTransactionIsActive($conn)) {
        $conn->rollback();
    }
    $conn->close();
}
