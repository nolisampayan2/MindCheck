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

function emailQaAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function emailQaStudent(mysqli $conn, int $userId): array
{
    $statement = $conn->prepare(
        'SELECT email, password, account_status, auth_version, account_control_version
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

function emailQaCreateStudent(mysqli $conn, string $marker, string $status): array
{
    $email = $marker . '@example.test';
    $passwordHash = password_hash('qa-existing-password', PASSWORD_DEFAULT);
    $statement = $conn->prepare(
        "INSERT INTO users
         (full_name, student_id, email, password, security_question,
          security_answer, account_status)
         VALUES ('Batch 4I QA', ?, ?, ?, 'qa', 'qa', ?)"
    );
    $statement->bind_param('ssss', $marker, $email, $passwordHash, $status);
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
    emailQaAssert(is_array($super) && is_array($normal), 'QA Admin fixtures are unavailable.');
    $actorId = (int)$super['admin_id'];
    $marker = 'batch-4i-' . bin2hex(random_bytes(6));
    $student = emailQaCreateStudent($conn, $marker . '-active', 'active');
    $createdUserIds[] = $student['user_id'];
    $other = emailQaCreateStudent($conn, $marker . '-other', 'active');
    $createdUserIds[] = $other['user_id'];
    $initial = emailQaStudent($conn, $student['user_id']);

    foreach ([null, '', 'invalid', str_repeat('a', 95) . '@example.test'] as $invalidEmail) {
        $result = correctStudentRegisteredEmail(
            $conn,
            $actorId,
            $student['user_id'],
            (int)$initial['account_control_version'],
            $invalidEmail
        );
        emailQaAssert(!$result['success'] && $result['code'] === STUDENT_ACCOUNT_CONTROL_INVALID_EMAIL, 'Malformed or overlength email was accepted.');
    }
    emailQaAssert(emailQaStudent($conn, $student['user_id']) === $initial, 'Invalid input changed Student state.');

    $normalDenied = correctStudentRegisteredEmail(
        $conn,
        (int)$normal['admin_id'],
        $student['user_id'],
        (int)$initial['account_control_version'],
        'normal-denied@example.test'
    );
    emailQaAssert(!$normalDenied['success'] && $normalDenied['code'] === STUDENT_ACCOUNT_CONTROL_FORBIDDEN, 'Normal Admin corrected email.');

    $unchanged = correctStudentRegisteredEmail(
        $conn,
        $actorId,
        $student['user_id'],
        (int)$initial['account_control_version'],
        strtoupper($student['email'])
    );
    emailQaAssert(!$unchanged['success'] && $unchanged['code'] === STUDENT_ACCOUNT_CONTROL_UNCHANGED, 'Case-only unchanged email created a mutation.');

    $duplicate = correctStudentRegisteredEmail(
        $conn,
        $actorId,
        $student['user_id'],
        (int)$initial['account_control_version'],
        $other['email']
    );
    emailQaAssert(!$duplicate['success'] && $duplicate['code'] === STUDENT_ACCOUNT_CONTROL_DUPLICATE_EMAIL, 'Another Student email was accepted.');

    $attempt = createPasswordRecoveryAttempt(
        $conn,
        $student['email'],
        ['REMOTE_ADDR' => '192.0.2.91']
    );
    $oldCode = $attempt['code'];
    unset($attempt['code']);
    $tokenHash = hash('sha256', $marker . '-remember');
    $token = $conn->prepare(
        'INSERT INTO remember_tokens (user_id, token_hash, expires_at)
         VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 DAY))'
    );
    $token->bind_param('is', $student['user_id'], $tokenHash);
    $token->execute();
    $token->close();

    $replacement = '  Corrected.' . bin2hex(random_bytes(3)) . '@Example.Test  ';
    $expectedEmail = strtolower(trim($replacement));
    $changed = correctStudentRegisteredEmail(
        $conn,
        $actorId,
        $student['user_id'],
        (int)$initial['account_control_version'],
        $replacement
    );
    $after = emailQaStudent($conn, $student['user_id']);
    emailQaAssert($changed['success'] && $changed['action'] === STUDENT_ACCOUNT_CONTROL_EMAIL, 'Valid correction failed.');
    emailQaAssert($after['email'] === $expectedEmail, 'Canonical trim/lowercase normalization failed.');
    emailQaAssert($after['account_status'] === $initial['account_status'], 'Correction changed account status.');
    emailQaAssert(hash_equals($initial['password'], $after['password']), 'Correction changed password hash.');
    emailQaAssert((int)$after['auth_version'] === (int)$initial['auth_version'] + 1, 'Correction did not revoke authentication.');
    emailQaAssert((int)$after['account_control_version'] === (int)$initial['account_control_version'] + 1, 'Correction did not increment control version.');
    emailQaAssert((int)$conn->query('SELECT COUNT(*) AS total FROM remember_tokens WHERE user_id = ' . $student['user_id'])->fetch_assoc()['total'] === 0, 'Correction retained Remember Me tokens.');
    emailQaAssert((int)$conn->query('SELECT COUNT(*) AS total FROM password_recovery_requests WHERE user_id = ' . $student['user_id'] . ' AND expires_at > NOW()')->fetch_assoc()['total'] === 0, 'Correction retained usable old recovery.');
    emailQaAssert(!verifyPasswordRecoveryAttempt($conn, $oldCode)['verified'], 'Old-email recovery code remained usable.');
    emailQaAssert(password_verify('qa-existing-password', $after['password']), 'Existing password stopped matching.');
    $oldLogin = $conn->prepare('SELECT user_id FROM users WHERE email = ? AND account_status = \'active\' LIMIT 1');
    $oldLogin->bind_param('s', $student['email']);
    $oldLogin->execute();
    emailQaAssert($oldLogin->get_result()->fetch_assoc() === null, 'Old email still identifies the Student.');
    $oldLogin->close();
    $newLogin = $conn->prepare('SELECT password FROM users WHERE email = ? AND account_status = \'active\' LIMIT 1');
    $newLogin->bind_param('s', $expectedEmail);
    $newLogin->execute();
    $newLoginRow = $newLogin->get_result()->fetch_assoc();
    $newLogin->close();
    emailQaAssert(is_array($newLoginRow) && password_verify('qa-existing-password', $newLoginRow['password']), 'Corrected email and existing password cannot authenticate.');

    $audit = $conn->query(
        'SELECT actor_admin_id, target_user_id, action FROM admin_audit_events
         WHERE target_user_id = ' . $student['user_id'] . ' ORDER BY audit_id DESC LIMIT 1'
    )->fetch_assoc();
    emailQaAssert(is_array($audit) && (int)$audit['actor_admin_id'] === $actorId && (int)$audit['target_user_id'] === $student['user_id'] && $audit['action'] === ADMIN_AUDIT_STUDENT_EMAIL_CHANGED, 'Email-change audit is incorrect.');

    $stale = correctStudentRegisteredEmail(
        $conn,
        $actorId,
        $student['user_id'],
        (int)$initial['account_control_version'],
        'stale@example.test'
    );
    emailQaAssert(!$stale['success'] && $stale['code'] === STUDENT_ACCOUNT_CONTROL_STALE, 'Stale correction was accepted.');

    $disabled = emailQaCreateStudent($conn, $marker . '-disabled', 'disabled');
    $createdUserIds[] = $disabled['user_id'];
    $disabledInitial = emailQaStudent($conn, $disabled['user_id']);
    $disabledChanged = correctStudentRegisteredEmail(
        $conn,
        $actorId,
        $disabled['user_id'],
        (int)$disabledInitial['account_control_version'],
        'disabled-corrected-' . bin2hex(random_bytes(3)) . '@example.test'
    );
    $disabledAfter = emailQaStudent($conn, $disabled['user_id']);
    emailQaAssert($disabledChanged['success'] && $disabledAfter['account_status'] === 'disabled', 'Disabled-account correction changed eligibility/status.');

    $rollbackStudent = emailQaCreateStudent($conn, $marker . '-rollback', 'active');
    $createdUserIds[] = $rollbackStudent['user_id'];
    $rollbackInitial = emailQaStudent($conn, $rollbackStudent['user_id']);
    $auditFailed = correctStudentRegisteredEmail(
        $conn,
        $actorId,
        $rollbackStudent['user_id'],
        (int)$rollbackInitial['account_control_version'],
        'rollback-' . bin2hex(random_bytes(3)) . '@example.test',
        static fn (
            mysqli $_conn,
            int $_actorId,
            int $_targetId,
            string $_action
        ): array => adminAuditFailure(ADMIN_AUDIT_DATABASE_FAILURE)
    );
    emailQaAssert(!$auditFailed['success'] && emailQaStudent($conn, $rollbackStudent['user_id']) === $rollbackInitial, 'Audit failure did not roll back correction.');

    $deliveryRecipient = '';
    $transport = static function (
        string $_url,
        array $_headers,
        string $payload,
        int $_connectTimeout,
        int $_totalTimeout
    ) use (&$deliveryRecipient): array {
        $decoded = json_decode($payload, true, 16, JSON_THROW_ON_ERROR);
        $deliveryRecipient = (string)($decoded['to'][0] ?? '');
        return ['status' => 200, 'body' => '{"id":"qa-new-email"}', 'error_no' => 0];
    };
    $recoveryAfterChange = initiateAdminStudentPasswordRecovery(
        $conn,
        $actorId,
        $student['user_id'],
        (int)$after['account_control_version'],
        ['REMOTE_ADDR' => '192.0.2.92'],
        $transport
    );
    emailQaAssert($recoveryAfterChange['success'] && $deliveryRecipient === $expectedEmail, '4H recovery did not target corrected email.');

    $endpoint = file_get_contents(dirname(__DIR__) . '/admin/student_account_action.php');
    $page = file_get_contents(dirname(__DIR__) . '/admin/user.php');
    emailQaAssert(is_string($endpoint) && str_contains($endpoint, 'requireSuperAdmin($admin);') && str_contains($endpoint, 'requireValidAdminCsrf'), 'Controller authorization/CSRF enforcement is missing.');
    emailQaAssert(is_string($page) && str_contains($page, 'Institutional verification required.') && str_contains($page, 'value="correct_email"'), 'Identity boundary or correction UI is missing.');
    emailQaAssert(!str_contains($page, 'temporary password') && !str_contains($endpoint, 'new_password'), 'Admin password-setting path was introduced.');

    echo "Student email-correction QA passed.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'Student email-correction QA failed: ' . $exception->getMessage() . PHP_EOL);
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
        fwrite(STDERR, "Student email-correction QA cleanup failed.\n");
        $exitCode = 1;
    }
    $conn->close();
}

if (isset($exitCode)) {
    exit($exitCode);
}
