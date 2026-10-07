<?php
declare(strict_types=1);

putenv('MINDCHECK_APP_ENV=development');
putenv('MINDCHECK_PASSWORD_RECOVERY_PEPPER=qa-email-pepper-value-0000000000000001');
putenv('MINDCHECK_PASSWORD_RECOVERY_IP_PEPPER=qa-ip-pepper-value-000000000000000001');
putenv('MINDCHECK_EMAIL_RECOVERY_ENABLED=1');
putenv('MINDCHECK_RESEND_API_KEY=re_qa_configuration_key_0000000001');
putenv('MINDCHECK_RESEND_FROM=MindCheck QA <qa@example.invalid>');
session_save_path(sys_get_temp_dir());

require_once dirname(__DIR__) . '/database/connection.php';
require_once dirname(__DIR__) . '/admin/includes/student_account_control.php';

function recoveryQaAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function recoveryQaStudent(mysqli $conn, int $userId): array
{
    $statement = $conn->prepare(
        'SELECT account_status, security_recovery_status, auth_version,
                account_control_version, password
         FROM users WHERE user_id = ?'
    );
    $statement->bind_param('i', $userId);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    $statement->close();
    if (!is_array($row)) {
        throw new RuntimeException('Synthetic Student is unavailable.');
    }
    return $row;
}

function recoveryQaCreateStudent(mysqli $conn, string $marker, string $status = 'active'): array
{
    $passwordHash = password_hash('qa-original-password', PASSWORD_DEFAULT);
    $studentId = $marker;
    $email = $marker . '@example.test';
    $statement = $conn->prepare(
        "INSERT INTO users
         (full_name, student_id, email, password, security_question,
          security_answer, account_status, security_recovery_status)
         VALUES ('Batch 4H QA', ?, ?, ?, 'qa', 'qa', ?, 'reset_required')"
    );
    $statement->bind_param('ssss', $studentId, $email, $passwordHash, $status);
    $statement->execute();
    $userId = (int)$conn->insert_id;
    $statement->close();
    return ['user_id' => $userId, 'email' => $email, 'password_hash' => $passwordHash];
}

$createdUserIds = [];
$beforeUsers = (int)$conn->query('SELECT COUNT(*) AS total FROM users')->fetch_assoc()['total'];
$beforeRecovery = (int)$conn->query('SELECT COUNT(*) AS total FROM password_recovery_requests')->fetch_assoc()['total'];
$beforeAudit = (int)$conn->query('SELECT COUNT(*) AS total FROM admin_audit_events')->fetch_assoc()['total'];

try {
    recoveryQaAssert(resendRecoveryEmailEnabled(), 'QA requires configured email recovery.');
    $superAdmin = $conn->query(
        "SELECT admin_id FROM admin_accounts WHERE role = 'super_admin'
         AND account_status = 'active' ORDER BY admin_id LIMIT 1"
    )->fetch_assoc();
    $normalAdmin = $conn->query(
        "SELECT admin_id FROM admin_accounts WHERE role = 'admin'
         AND account_status = 'active' ORDER BY admin_id LIMIT 1"
    )->fetch_assoc();
    recoveryQaAssert(is_array($superAdmin) && is_array($normalAdmin), 'QA Admin fixtures are unavailable.');
    $actorId = (int)$superAdmin['admin_id'];
    $server = ['REMOTE_ADDR' => '192.0.2.81'];
    $marker = 'batch-4h-' . bin2hex(random_bytes(6));

    $student = recoveryQaCreateStudent($conn, $marker . '-success');
    $createdUserIds[] = $student['user_id'];
    $initial = recoveryQaStudent($conn, $student['user_id']);
    $deliveryCalls = 0;
    $deliveredCode = '';
    $successTransport = static function (
        string $_url,
        array $_headers,
        string $payload,
        int $_connectTimeout,
        int $_totalTimeout
    ) use (&$deliveryCalls, &$deliveredCode): array {
        $deliveryCalls++;
        $decoded = json_decode($payload, true, 16, JSON_THROW_ON_ERROR);
        preg_match('/\b([0-9]{8})\b/', (string)$decoded['text'], $matches);
        $deliveredCode = $matches[1] ?? '';
        return ['status' => 200, 'body' => '{"id":"qa-delivery"}', 'error_no' => 0];
    };

    $normalDenied = initiateAdminStudentPasswordRecovery(
        $conn,
        (int)$normalAdmin['admin_id'],
        $student['user_id'],
        (int)$initial['account_control_version'],
        $server,
        $successTransport
    );
    recoveryQaAssert(!$normalDenied['success'] && $deliveryCalls === 0, 'Normal Admin initiated recovery.');

    $stale = initiateAdminStudentPasswordRecovery(
        $conn,
        $actorId,
        $student['user_id'],
        (int)$initial['account_control_version'] + 1,
        $server,
        $successTransport
    );
    recoveryQaAssert(!$stale['success'] && $stale['code'] === STUDENT_ACCOUNT_CONTROL_STALE && $deliveryCalls === 0, 'Stale request reached delivery.');

    $result = initiateAdminStudentPasswordRecovery(
        $conn,
        $actorId,
        $student['user_id'],
        (int)$initial['account_control_version'],
        $server,
        $successTransport
    );
    $initiated = recoveryQaStudent($conn, $student['user_id']);
    recoveryQaAssert($result === ['success' => true, 'code' => 'success', 'action' => 'initiate_recovery'], 'Successful result exposed recovery internals.');
    recoveryQaAssert($deliveryCalls === 1 && preg_match('/\A[0-9]{8}\z/D', $deliveredCode) === 1, 'Mock delivery did not receive a valid generated code.');
    recoveryQaAssert($initiated['account_status'] === 'active' && $initiated['security_recovery_status'] === 'reset_required', 'Eligibility state changed unexpectedly.');
    recoveryQaAssert((int)$initiated['account_control_version'] === (int)$initial['account_control_version'] + 1, 'Successful initiation did not increment stale version.');
    recoveryQaAssert(hash_equals($student['password_hash'], $initiated['password']), 'Initiation changed the password.');

    $request = $conn->query(
        'SELECT recovery_id, code_hash, expires_at > NOW() AS usable,
                attempt_count, verified_at, consumed_at
         FROM password_recovery_requests
         WHERE user_id = ' . $student['user_id'] . '
         ORDER BY recovery_id DESC LIMIT 1'
    )->fetch_assoc();
    recoveryQaAssert(is_array($request) && (int)$request['usable'] === 1, 'Delivered request was not activated.');
    recoveryQaAssert($request['code_hash'] !== $deliveredCode && password_verify($deliveredCode, $request['code_hash']), 'Plaintext code storage or hashing failed.');
    recoveryQaAssert((int)$request['attempt_count'] === 0 && $request['verified_at'] === null && $request['consumed_at'] === null, 'Recovery lifecycle did not start cleanly.');

    $audit = $conn->query(
        'SELECT actor_admin_id, target_user_id, action FROM admin_audit_events
         WHERE target_user_id = ' . $student['user_id'] . ' ORDER BY audit_id DESC LIMIT 1'
    )->fetch_assoc();
    recoveryQaAssert(
        is_array($audit)
            && (int)$audit['actor_admin_id'] === $actorId
            && (int)$audit['target_user_id'] === $student['user_id']
            && $audit['action'] === ADMIN_AUDIT_STUDENT_RECOVERY_INITIATED,
        'Recovery audit event is missing or incorrect.'
    );

    $rateLimited = initiateAdminStudentPasswordRecovery(
        $conn,
        $actorId,
        $student['user_id'],
        (int)$initiated['account_control_version'],
        $server,
        $successTransport
    );
    recoveryQaAssert(!$rateLimited['success'] && $rateLimited['code'] === STUDENT_ACCOUNT_CONTROL_RATE_LIMITED && $deliveryCalls === 1, 'Cooldown did not prevent repeated delivery.');

    clearPasswordRecoverySessionState();
    $verification = verifyPasswordRecoveryAttemptByEmail($conn, $student['email'], $deliveredCode);
    recoveryQaAssert($verification['verified'] && $verification['reset_authorized'], 'Student could not verify Admin-initiated code.');
    $authorization = getValidPasswordRecoveryAuthorization();
    recoveryQaAssert(is_array($authorization), 'Student reset authorization was not created.');
    $tokenHash = hash('sha256', $marker . '-remember');
    $token = $conn->prepare(
        'INSERT INTO remember_tokens (user_id, token_hash, expires_at)
         VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 DAY))'
    );
    $token->bind_param('is', $student['user_id'], $tokenHash);
    $token->execute();
    $token->close();
    recoveryQaAssert(
        resetPasswordWithRecoveryAuthorization($conn, 'qa-student-chosen-password', $authorization['csrf_token']),
        'Existing Student reset flow rejected the verified request.'
    );
    $afterReset = recoveryQaStudent($conn, $student['user_id']);
    recoveryQaAssert(password_verify('qa-student-chosen-password', $afterReset['password']), 'Student-selected password was not saved.');
    recoveryQaAssert(!password_verify('qa-original-password', $afterReset['password']), 'Old password remained valid.');
    recoveryQaAssert((int)$afterReset['auth_version'] === (int)$initiated['auth_version'] + 1, 'Reset did not revoke prior authentication.');
    recoveryQaAssert((int)$conn->query('SELECT COUNT(*) AS total FROM remember_tokens WHERE user_id = ' . $student['user_id'])->fetch_assoc()['total'] === 0, 'Reset retained Remember Me tokens.');

    $disabled = recoveryQaCreateStudent($conn, $marker . '-disabled', 'disabled');
    $createdUserIds[] = $disabled['user_id'];
    $disabledState = recoveryQaStudent($conn, $disabled['user_id']);
    $disabledResult = initiateAdminStudentPasswordRecovery(
        $conn,
        $actorId,
        $disabled['user_id'],
        (int)$disabledState['account_control_version'],
        ['REMOTE_ADDR' => '192.0.2.82'],
        $successTransport
    );
    recoveryQaAssert(!$disabledResult['success'] && $disabledResult['code'] === STUDENT_ACCOUNT_CONTROL_INVALID_TRANSITION, 'Disabled Student could initiate recovery.');

    $failureStudent = recoveryQaCreateStudent($conn, $marker . '-failure');
    $createdUserIds[] = $failureStudent['user_id'];
    $failureInitial = recoveryQaStudent($conn, $failureStudent['user_id']);
    $failureTransport = static fn (): array => [
        'status' => 503,
        'body' => '{"message":"provider detail must stay private"}',
        'error_no' => 0,
    ];
    $failed = initiateAdminStudentPasswordRecovery(
        $conn,
        $actorId,
        $failureStudent['user_id'],
        (int)$failureInitial['account_control_version'],
        ['REMOTE_ADDR' => '192.0.2.83'],
        $failureTransport
    );
    $failureAfter = recoveryQaStudent($conn, $failureStudent['user_id']);
    recoveryQaAssert(!$failed['success'] && $failed['code'] === STUDENT_ACCOUNT_CONTROL_DELIVERY_FAILED, 'Provider failure was misreported.');
    recoveryQaAssert($failureAfter === $failureInitial, 'Delivery failure advanced Student state.');
    recoveryQaAssert((int)$conn->query('SELECT COUNT(*) AS total FROM admin_audit_events WHERE target_user_id = ' . $failureStudent['user_id'])->fetch_assoc()['total'] === 0, 'Delivery failure wrote a success audit.');
    recoveryQaAssert((int)$conn->query('SELECT COUNT(*) AS total FROM password_recovery_requests WHERE user_id = ' . $failureStudent['user_id'] . ' AND expires_at > NOW()')->fetch_assoc()['total'] === 0, 'Delivery failure left a usable request.');

    $auditFailureStudent = recoveryQaCreateStudent($conn, $marker . '-audit-failure');
    $createdUserIds[] = $auditFailureStudent['user_id'];
    $auditFailureInitial = recoveryQaStudent($conn, $auditFailureStudent['user_id']);
    $auditFailed = initiateAdminStudentPasswordRecovery(
        $conn,
        $actorId,
        $auditFailureStudent['user_id'],
        (int)$auditFailureInitial['account_control_version'],
        ['REMOTE_ADDR' => '192.0.2.84'],
        $successTransport,
        static fn (
            mysqli $_conn,
            int $_actorId,
            int $_targetId,
            string $_action
        ): array => adminAuditFailure(ADMIN_AUDIT_DATABASE_FAILURE)
    );
    recoveryQaAssert(!$auditFailed['success'], 'Required audit failure was reported as success.');
    recoveryQaAssert(recoveryQaStudent($conn, $auditFailureStudent['user_id']) === $auditFailureInitial, 'Audit failure advanced Student state.');
    recoveryQaAssert((int)$conn->query('SELECT COUNT(*) AS total FROM admin_audit_events WHERE target_user_id = ' . $auditFailureStudent['user_id'])->fetch_assoc()['total'] === 0, 'Audit failure retained an audit row.');
    recoveryQaAssert((int)$conn->query('SELECT COUNT(*) AS total FROM password_recovery_requests WHERE user_id = ' . $auditFailureStudent['user_id'] . ' AND expires_at > NOW()')->fetch_assoc()['total'] === 0, 'Audit failure left the delivered code usable.');

    $endpoint = file_get_contents(dirname(__DIR__) . '/admin/student_account_action.php');
    $page = file_get_contents(dirname(__DIR__) . '/admin/user.php');
    recoveryQaAssert(is_string($endpoint) && str_contains($endpoint, 'requireSuperAdmin($admin);') && str_contains($endpoint, 'requireValidAdminCsrf'), 'Controller authorization or CSRF enforcement is missing.');
    recoveryQaAssert(is_string($page) && str_contains($page, "value=\"initiate_recovery\"") && str_contains($page, "\$student['account_status'] === 'active'"), 'Recovery UI eligibility is incorrect.');
    recoveryQaAssert(
        !str_contains($endpoint, "attempt['code']")
            && !str_contains($page, 'recovery_id')
            && !str_contains($page, 'session_selector'),
        'Admin controller/UI exposes recovery internals.'
    );

    echo "Admin-assisted Student recovery QA passed.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'Admin-assisted Student recovery QA failed: ' . $exception->getMessage() . PHP_EOL);
    $exitCode = 1;
} finally {
    clearPasswordRecoverySessionState();
    if ($createdUserIds !== []) {
        $ids = implode(',', array_map('intval', array_unique($createdUserIds)));
        $conn->query('DELETE FROM admin_audit_events WHERE target_user_id IN (' . $ids . ')');
        $conn->query('DELETE FROM remember_tokens WHERE user_id IN (' . $ids . ')');
        $conn->query('DELETE FROM password_recovery_requests WHERE user_id IN (' . $ids . ')');
        $conn->query('DELETE FROM users WHERE user_id IN (' . $ids . ')');
    }
    $afterUsers = (int)$conn->query('SELECT COUNT(*) AS total FROM users')->fetch_assoc()['total'];
    $afterRecovery = (int)$conn->query('SELECT COUNT(*) AS total FROM password_recovery_requests')->fetch_assoc()['total'];
    $afterAudit = (int)$conn->query('SELECT COUNT(*) AS total FROM admin_audit_events')->fetch_assoc()['total'];
    if ($afterUsers !== $beforeUsers || $afterRecovery !== $beforeRecovery || $afterAudit !== $beforeAudit) {
        fwrite(STDERR, "Admin-assisted Student recovery QA cleanup failed.\n");
        $exitCode = 1;
    }
    $conn->close();
}

if (isset($exitCode)) {
    exit($exitCode);
}
