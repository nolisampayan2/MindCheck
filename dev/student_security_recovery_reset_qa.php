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

function securityResetQaAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function securityResetQaStudent(mysqli $conn, int $userId): array
{
    $statement = $conn->prepare(
        'SELECT email, password, account_status, security_recovery_status,
                auth_version, account_control_version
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

function securityResetQaCreateStudent(mysqli $conn, string $marker, string $status): int
{
    $email = $marker . '@example.test';
    $password = password_hash('qa-existing-password', PASSWORD_DEFAULT);
    $answer = password_hash('qa-private-answer', PASSWORD_DEFAULT);
    $statement = $conn->prepare(
        "INSERT INTO users
         (full_name, student_id, email, password, security_question,
          security_answer, account_status, security_recovery_status)
         VALUES ('Batch 4J QA', ?, ?, ?, 'first_school', ?, ?, 'configured')"
    );
    $statement->bind_param('sssss', $marker, $email, $password, $answer, $status);
    $statement->execute();
    $userId = (int)$conn->insert_id;
    $statement->close();
    return $userId;
}

$createdUserIds = [];
$beforeUsers = (int)$conn->query('SELECT COUNT(*) AS total FROM users')->fetch_assoc()['total'];
$beforeRecovery = (int)$conn->query('SELECT COUNT(*) AS total FROM password_recovery_requests')->fetch_assoc()['total'];
$beforeAudit = (int)$conn->query('SELECT COUNT(*) AS total FROM admin_audit_events')->fetch_assoc()['total'];

try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    passwordRecoveryEnsureSession();
    $super = $conn->query(
        "SELECT admin_id FROM admin_accounts WHERE role = 'super_admin'
         AND account_status = 'active' ORDER BY admin_id LIMIT 1"
    )->fetch_assoc();
    $normal = $conn->query(
        "SELECT admin_id FROM admin_accounts WHERE role = 'admin'
         AND account_status = 'active' ORDER BY admin_id LIMIT 1"
    )->fetch_assoc();
    securityResetQaAssert(is_array($super) && is_array($normal), 'QA Admin fixtures are unavailable.');
    $actorId = (int)$super['admin_id'];
    $marker = 'batch-4j-' . bin2hex(random_bytes(6));
    $activeId = securityResetQaCreateStudent($conn, $marker . '-active', 'active');
    $createdUserIds[] = $activeId;
    $initial = securityResetQaStudent($conn, $activeId);

    $normalDenied = resetStudentSecurityRecovery(
        $conn,
        (int)$normal['admin_id'],
        $activeId,
        (int)$initial['account_control_version']
    );
    securityResetQaAssert(!$normalDenied['success'] && $normalDenied['code'] === STUDENT_ACCOUNT_CONTROL_FORBIDDEN, 'Normal Admin reset security recovery.');

    $stale = resetStudentSecurityRecovery(
        $conn,
        $actorId,
        $activeId,
        (int)$initial['account_control_version'] + 1
    );
    securityResetQaAssert(!$stale['success'] && $stale['code'] === STUDENT_ACCOUNT_CONTROL_STALE, 'Stale reset was accepted.');

    $attempt = createPasswordRecoveryAttempt(
        $conn,
        $initial['email'],
        ['REMOTE_ADDR' => '192.0.2.101']
    );
    $emailCode = $attempt['code'];
    unset($attempt['code']);
    $tokenHash = hash('sha256', $marker . '-remember');
    $token = $conn->prepare(
        'INSERT INTO remember_tokens (user_id, token_hash, expires_at)
         VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 DAY))'
    );
    $token->bind_param('is', $activeId, $tokenHash);
    $token->execute();
    $token->close();

    $reset = resetStudentSecurityRecovery(
        $conn,
        $actorId,
        $activeId,
        (int)$initial['account_control_version']
    );
    $after = securityResetQaStudent($conn, $activeId);
    securityResetQaAssert($reset['success'] && $reset['action'] === STUDENT_ACCOUNT_CONTROL_SECURITY_RECOVERY_RESET, 'Configured recovery reset failed.');
    securityResetQaAssert($after['security_recovery_status'] === 'reset_required', 'Recovery state was not reset.');
    securityResetQaAssert($after['account_status'] === $initial['account_status'], 'Reset changed account status.');
    securityResetQaAssert($after['email'] === $initial['email'], 'Reset changed registered email.');
    securityResetQaAssert(hash_equals($after['password'], $initial['password']), 'Reset changed password hash.');
    securityResetQaAssert((int)$after['auth_version'] === (int)$initial['auth_version'], 'Reset unnecessarily revoked authenticated sessions.');
    securityResetQaAssert((int)$after['account_control_version'] === (int)$initial['account_control_version'] + 1, 'Reset did not increment control version.');
    securityResetQaAssert((int)$conn->query('SELECT COUNT(*) AS total FROM remember_tokens WHERE user_id = ' . $activeId)->fetch_assoc()['total'] === 1, 'Reset unnecessarily removed Remember Me token.');
    securityResetQaAssert(studentSecurityRecoveryRecordIsConfigured($after) === false, 'Legacy recovery remained eligible.');
    $emailVerification = verifyPasswordRecoveryAttempt($conn, $emailCode);
    securityResetQaAssert($emailVerification['verified'] && $emailVerification['reset_authorized'], 'Secure email recovery was blocked by reset_required.');

    $audit = $conn->query(
        'SELECT actor_admin_id, target_user_id, action FROM admin_audit_events
         WHERE target_user_id = ' . $activeId . ' ORDER BY audit_id DESC LIMIT 1'
    )->fetch_assoc();
    securityResetQaAssert(is_array($audit) && (int)$audit['actor_admin_id'] === $actorId && (int)$audit['target_user_id'] === $activeId && $audit['action'] === ADMIN_AUDIT_STUDENT_SECURITY_RECOVERY_RESET, 'Security-reset audit is incorrect.');

    $alreadyReset = resetStudentSecurityRecovery(
        $conn,
        $actorId,
        $activeId,
        (int)$after['account_control_version']
    );
    securityResetQaAssert(!$alreadyReset['success'] && $alreadyReset['code'] === STUDENT_ACCOUNT_CONTROL_ALREADY_RESET, 'Already-reset state produced misleading success.');
    securityResetQaAssert(securityResetQaStudent($conn, $activeId) === $after, 'No-op changed Student state.');

    $disabledId = securityResetQaCreateStudent($conn, $marker . '-disabled', 'disabled');
    $createdUserIds[] = $disabledId;
    $disabledInitial = securityResetQaStudent($conn, $disabledId);
    $disabledResult = resetStudentSecurityRecovery(
        $conn,
        $actorId,
        $disabledId,
        (int)$disabledInitial['account_control_version']
    );
    $disabledAfter = securityResetQaStudent($conn, $disabledId);
    securityResetQaAssert($disabledResult['success'] && $disabledAfter['account_status'] === 'disabled' && $disabledAfter['security_recovery_status'] === 'reset_required', 'Disabled Student reset changed status or failed.');

    $rollbackId = securityResetQaCreateStudent($conn, $marker . '-rollback', 'active');
    $createdUserIds[] = $rollbackId;
    $rollbackInitial = securityResetQaStudent($conn, $rollbackId);
    $auditFailed = resetStudentSecurityRecovery(
        $conn,
        $actorId,
        $rollbackId,
        (int)$rollbackInitial['account_control_version'],
        static fn (
            mysqli $_conn,
            int $_actorId,
            int $_targetId,
            string $_action
        ): array => adminAuditFailure(ADMIN_AUDIT_DATABASE_FAILURE)
    );
    securityResetQaAssert(!$auditFailed['success'] && securityResetQaStudent($conn, $rollbackId) === $rollbackInitial, 'Audit failure did not roll back reset/version.');

    $legacySource = file_get_contents(dirname(__DIR__) . '/auth/forgot-password.php');
    $endpoint = file_get_contents(dirname(__DIR__) . '/admin/student_account_action.php');
    $page = file_get_contents(dirname(__DIR__) . '/admin/user.php');
    securityResetQaAssert(is_string($legacySource) && substr_count($legacySource, "security_recovery_status = 'configured'") >= 2 && str_contains($legacySource, 'studentSecurityRecoveryRecordIsConfigured'), 'Legacy recovery is not fail-closed.');
    securityResetQaAssert(is_string($endpoint) && str_contains($endpoint, 'requireSuperAdmin($admin);') && str_contains($endpoint, 'requireValidAdminCsrf'), 'Controller authorization/CSRF enforcement is missing.');
    securityResetQaAssert(is_string($page) && str_contains($page, 'value="reset_security_recovery"') && !str_contains($page, 'security_answer'), 'UI control is missing or exposes an answer field.');

    echo "Student security-recovery reset QA passed.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'Student security-recovery reset QA failed: ' . $exception->getMessage() . PHP_EOL);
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
        fwrite(STDERR, "Student security-recovery reset QA cleanup failed.\n");
        $exitCode = 1;
    }
    $conn->close();
}

if (isset($exitCode)) {
    exit($exitCode);
}
