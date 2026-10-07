<?php
declare(strict_types=1);

putenv('MINDCHECK_APP_ENV=development');

require_once dirname(__DIR__) . '/database/connection.php';
require_once dirname(__DIR__) . '/admin/includes/student_account_control.php';

function controlQaAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function controlQaStudent(mysqli $conn, int $userId): array
{
    $statement = $conn->prepare(
        'SELECT account_status, auth_version, account_control_version, password
         FROM users WHERE user_id = ?'
    );
    $statement->bind_param('i', $userId);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    $statement->close();
    if (!is_array($row)) {
        throw new RuntimeException('Synthetic Student disappeared.');
    }
    return $row;
}

function controlQaCount(mysqli $conn, string $table, string $column, int $id): int
{
    $allowed = [
        'remember_tokens' => 'user_id',
        'password_recovery_requests' => 'user_id',
        'admin_audit_events' => 'target_user_id',
    ];
    if (($allowed[$table] ?? null) !== $column) {
        throw new RuntimeException('Unsafe QA table request.');
    }
    $statement = $conn->prepare("SELECT COUNT(*) AS total FROM {$table} WHERE {$column} = ?");
    $statement->bind_param('i', $id);
    $statement->execute();
    $count = (int)$statement->get_result()->fetch_assoc()['total'];
    $statement->close();
    return $count;
}

$userId = 0;
$beforeUsers = (int)$conn->query('SELECT COUNT(*) AS total FROM users')->fetch_assoc()['total'];
$beforeAudits = (int)$conn->query('SELECT COUNT(*) AS total FROM admin_audit_events')->fetch_assoc()['total'];

try {
    $superAdmin = $conn->query(
        "SELECT admin_id FROM admin_accounts
         WHERE BINARY role = 'super_admin' AND BINARY account_status = 'active'
         ORDER BY admin_id LIMIT 1"
    )->fetch_assoc();
    $normalAdmin = $conn->query(
        "SELECT admin_id FROM admin_accounts
         WHERE BINARY role = 'admin' AND BINARY account_status = 'active'
         ORDER BY admin_id LIMIT 1"
    )->fetch_assoc();
    controlQaAssert(is_array($superAdmin), 'QA requires an active Super Admin.');
    controlQaAssert(is_array($normalAdmin), 'QA requires an active normal Admin.');
    $actorId = (int)$superAdmin['admin_id'];

    controlQaAssert(parseStudentAccountControlVersion('1') === 1, 'Valid version parsing failed.');
    foreach ([null, '', '0', '-1', '1.0', '01', 'student'] as $invalidVersion) {
        controlQaAssert(
            parseStudentAccountControlVersion($invalidVersion) === null,
            'Malformed stale-action version was accepted.'
        );
    }
    controlQaAssert(!isStudentAccountControlAction('reset_password'), 'Unsupported action was accepted.');

    $marker = 'batch-4g-' . bin2hex(random_bytes(6));
    $passwordHash = password_hash('qa-existing-password', PASSWORD_DEFAULT);
    $insert = $conn->prepare(
        "INSERT INTO users
         (full_name, student_id, email, password, security_question, security_answer)
         VALUES ('Batch 4G QA', ?, ?, ?, 'qa', 'qa')"
    );
    $studentId = $marker;
    $email = $marker . '@example.test';
    $insert->bind_param('sss', $studentId, $email, $passwordHash);
    $insert->execute();
    $userId = (int)$conn->insert_id;
    $insert->close();

    $token = $conn->prepare(
        'INSERT INTO remember_tokens (user_id, token_hash, expires_at)
         VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 DAY))'
    );
    $tokenHash = hash('sha256', $marker . '-disable-token');
    $token->bind_param('is', $userId, $tokenHash);
    $token->execute();
    $token->close();

    $recovery = $conn->prepare(
        "INSERT INTO password_recovery_requests
         (user_id, email_fingerprint, ip_fingerprint, session_selector_hash, code_hash, expires_at)
         VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE))"
    );
    $fingerprint = hash('sha256', $marker . '-email');
    $codeHash = password_hash('12345678', PASSWORD_DEFAULT);
    $ipHash = hash('sha256', $marker . '-ip');
    $selectorHash = hash('sha256', $marker . '-selector');
    $recovery->bind_param(
        'issss',
        $userId,
        $fingerprint,
        $ipHash,
        $selectorHash,
        $codeHash
    );
    $recovery->execute();
    $recoveryId = (int)$conn->insert_id;
    $recovery->close();

    $initial = controlQaStudent($conn, $userId);
    $normalAdminAttempt = performStudentAccountControl(
        $conn,
        (int)$normalAdmin['admin_id'],
        $userId,
        (int)$initial['account_control_version'],
        STUDENT_ACCOUNT_CONTROL_DISABLE
    );
    controlQaAssert(
        !$normalAdminAttempt['success']
            && $normalAdminAttempt['code'] === STUDENT_ACCOUNT_CONTROL_FORBIDDEN,
        'Normal Admin was not denied by the transaction service.'
    );
    controlQaAssert(
        controlQaStudent($conn, $userId) === $initial,
        'Normal Admin attempt changed Student state.'
    );

    $disabled = performStudentAccountControl(
        $conn,
        $actorId,
        $userId,
        (int)$initial['account_control_version'],
        STUDENT_ACCOUNT_CONTROL_DISABLE
    );
    $afterDisable = controlQaStudent($conn, $userId);
    controlQaAssert($disabled['success'], 'Active account could not be disabled.');
    controlQaAssert($afterDisable['account_status'] === 'disabled', 'Disable did not change status.');
    controlQaAssert((int)$afterDisable['auth_version'] === (int)$initial['auth_version'] + 1, 'Disable did not increment auth version.');
    controlQaAssert((int)$afterDisable['account_control_version'] === (int)$initial['account_control_version'] + 1, 'Disable did not increment control version.');
    controlQaAssert(controlQaCount($conn, 'remember_tokens', 'user_id', $userId) === 0, 'Disable retained Remember Me tokens.');
    $recoveryRow = $conn->query(
        'SELECT expires_at <= NOW() AS expired FROM password_recovery_requests WHERE recovery_id = ' . $recoveryId
    )->fetch_assoc();
    controlQaAssert((int)$recoveryRow['expired'] === 1, 'Disable retained usable recovery.');
    controlQaAssert(controlQaCount($conn, 'admin_audit_events', 'target_user_id', $userId) === 1, 'Disable audit is missing.');

    $repeatSnapshot = $afterDisable;
    $repeatDisable = performStudentAccountControl(
        $conn,
        $actorId,
        $userId,
        (int)$afterDisable['account_control_version'],
        STUDENT_ACCOUNT_CONTROL_DISABLE
    );
    controlQaAssert(!$repeatDisable['success'] && $repeatDisable['code'] === STUDENT_ACCOUNT_CONTROL_INVALID_TRANSITION, 'Already-disabled action did not fail safely.');
    controlQaAssert(controlQaStudent($conn, $userId) === $repeatSnapshot, 'Failed duplicate disable changed state.');

    $reactivated = performStudentAccountControl(
        $conn,
        $actorId,
        $userId,
        (int)$afterDisable['account_control_version'],
        STUDENT_ACCOUNT_CONTROL_REACTIVATE
    );
    $afterReactivate = controlQaStudent($conn, $userId);
    controlQaAssert($reactivated['success'], 'Disabled account could not be reactivated.');
    controlQaAssert($afterReactivate['account_status'] === 'active', 'Reactivate did not change status.');
    controlQaAssert((int)$afterReactivate['auth_version'] === (int)$afterDisable['auth_version'], 'Reactivate unnecessarily changed auth version.');
    controlQaAssert((int)$afterReactivate['account_control_version'] === (int)$afterDisable['account_control_version'] + 1, 'Reactivate did not increment control version.');
    controlQaAssert(hash_equals($passwordHash, $afterReactivate['password']), 'Reactivate changed the password.');
    controlQaAssert(password_verify('qa-existing-password', $afterReactivate['password']), 'Existing password stopped working after reactivation.');
    controlQaAssert(controlQaCount($conn, 'remember_tokens', 'user_id', $userId) === 0, 'Reactivate recreated an old token.');

    $token = $conn->prepare(
        'INSERT INTO remember_tokens (user_id, token_hash, expires_at)
         VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 DAY))'
    );
    $tokenHash = hash('sha256', $marker . '-revoke-token');
    $token->bind_param('is', $userId, $tokenHash);
    $token->execute();
    $token->close();
    $recoveryBeforeRevoke = controlQaCount($conn, 'password_recovery_requests', 'user_id', $userId);
    $revoked = performStudentAccountControl(
        $conn,
        $actorId,
        $userId,
        (int)$afterReactivate['account_control_version'],
        STUDENT_ACCOUNT_CONTROL_REVOKE
    );
    $afterRevoke = controlQaStudent($conn, $userId);
    controlQaAssert($revoked['success'], 'Session revocation failed.');
    controlQaAssert($afterRevoke['account_status'] === 'active', 'Revocation changed account status.');
    controlQaAssert((int)$afterRevoke['auth_version'] === (int)$afterReactivate['auth_version'] + 1, 'Revocation did not increment auth version.');
    controlQaAssert((int)$afterRevoke['account_control_version'] === (int)$afterReactivate['account_control_version'] + 1, 'Revocation did not increment control version.');
    controlQaAssert(hash_equals($passwordHash, $afterRevoke['password']), 'Revocation changed the password.');
    controlQaAssert(controlQaCount($conn, 'remember_tokens', 'user_id', $userId) === 0, 'Revocation retained Remember Me tokens.');
    controlQaAssert(controlQaCount($conn, 'password_recovery_requests', 'user_id', $userId) === $recoveryBeforeRevoke, 'Revocation changed recovery requests.');
    controlQaAssert(controlQaCount($conn, 'admin_audit_events', 'target_user_id', $userId) === 3, 'Structured action audit count is incorrect.');
    $auditActions = $conn->query(
        'SELECT action FROM admin_audit_events WHERE target_user_id = ' . $userId . ' ORDER BY audit_id'
    )->fetch_all(MYSQLI_ASSOC);
    controlQaAssert(
        array_column($auditActions, 'action') === [
            ADMIN_AUDIT_STUDENT_ACCOUNT_DISABLED,
            ADMIN_AUDIT_STUDENT_ACCOUNT_REACTIVATED,
            ADMIN_AUDIT_STUDENT_SESSIONS_REVOKED,
        ],
        'Audit rows contain an unexpected or unstructured action.'
    );

    $stale = performStudentAccountControl(
        $conn,
        $actorId,
        $userId,
        (int)$afterReactivate['account_control_version'],
        STUDENT_ACCOUNT_CONTROL_REVOKE
    );
    controlQaAssert(!$stale['success'] && $stale['code'] === STUDENT_ACCOUNT_CONTROL_STALE, 'Stale version was not rejected.');
    controlQaAssert(controlQaStudent($conn, $userId) === $afterRevoke, 'Stale request changed Student state.');

    $token = $conn->prepare(
        'INSERT INTO remember_tokens (user_id, token_hash, expires_at)
         VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 DAY))'
    );
    $tokenHash = hash('sha256', $marker . '-rollback-token');
    $token->bind_param('is', $userId, $tokenHash);
    $token->execute();
    $token->close();
    $beforeAuditFailure = controlQaStudent($conn, $userId);
    $auditFailure = performStudentAccountControl(
        $conn,
        $actorId,
        $userId,
        (int)$beforeAuditFailure['account_control_version'],
        STUDENT_ACCOUNT_CONTROL_REVOKE,
        static fn (
            mysqli $_conn,
            int $_actorId,
            int $_targetId,
            string $_action
        ): array => adminAuditFailure(ADMIN_AUDIT_DATABASE_FAILURE)
    );
    controlQaAssert(!$auditFailure['success'], 'Invalid actor did not make required audit fail.');
    controlQaAssert(controlQaStudent($conn, $userId) === $beforeAuditFailure, 'Audit failure did not roll back versions/state.');
    controlQaAssert(controlQaCount($conn, 'remember_tokens', 'user_id', $userId) === 1, 'Audit failure did not roll back token deletion.');

    $endpoint = file_get_contents(dirname(__DIR__) . '/admin/student_account_action.php');
    $page = file_get_contents(dirname(__DIR__) . '/admin/user.php');
    $service = file_get_contents(dirname(__DIR__) . '/admin/includes/student_account_control.php');
    controlQaAssert(is_string($endpoint) && str_contains($endpoint, 'requireSuperAdmin($admin);'), 'Endpoint lacks server-side Super Admin authorization.');
    controlQaAssert(str_contains($endpoint, "!== 'POST'") && str_contains($endpoint, 'requireValidAdminCsrf'), 'Endpoint lacks POST/CSRF enforcement.');
    controlQaAssert(!str_contains($endpoint, "\$_POST['actor") && str_contains($endpoint, "(int)\$admin['admin_id']"), 'Actor trust boundary is incorrect.');
    controlQaAssert(is_string($page) && str_contains($page, 'adminIsSuperAdmin($admin)') && str_contains($page, 'account_control_version'), 'UI authorization or stale token is missing.');
    controlQaAssert(is_string($service) && !preg_match('/SELECT\s+\*/i', $service), 'Control service uses an over-broad query.');

    echo "Student account-control QA passed.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'Student account-control QA failed: ' . $exception->getMessage() . PHP_EOL);
    $exitCode = 1;
} finally {
    if ($userId > 0) {
        $conn->query('DELETE FROM admin_audit_events WHERE target_user_id = ' . $userId);
        $conn->query('DELETE FROM remember_tokens WHERE user_id = ' . $userId);
        $conn->query('DELETE FROM password_recovery_requests WHERE user_id = ' . $userId);
        $conn->query('DELETE FROM users WHERE user_id = ' . $userId);
    }
    $afterUsers = (int)$conn->query('SELECT COUNT(*) AS total FROM users')->fetch_assoc()['total'];
    $afterAudits = (int)$conn->query('SELECT COUNT(*) AS total FROM admin_audit_events')->fetch_assoc()['total'];
    if ($afterUsers !== $beforeUsers || $afterAudits !== $beforeAudits) {
        fwrite(STDERR, "Student account-control QA cleanup failed.\n");
        $exitCode = 1;
    }
    $conn->close();
}

if (isset($exitCode)) {
    exit($exitCode);
}
