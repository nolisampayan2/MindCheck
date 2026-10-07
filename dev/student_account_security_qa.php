<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/database/connection.php';
require_once dirname(__DIR__) . '/admin/includes/student_account_security.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function qaAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$beforeUserCount = (int)$conn->query('SELECT COUNT(*) AS total FROM users')
    ->fetch_assoc()['total'];
$beforeStateDigest = (string)$conn->query(
    "SELECT SHA2(GROUP_CONCAT(
        CONCAT_WS(':', user_id, auth_version, account_control_version,
            account_status, security_recovery_status)
        ORDER BY user_id SEPARATOR '|'
     ), 256) AS state_digest
     FROM users"
)->fetch_assoc()['state_digest'];
$transactionActive = false;

try {
    $conn->begin_transaction();
    $transactionActive = true;

    $marker = bin2hex(random_bytes(12));
    $insert = $conn->prepare(
        'INSERT INTO users (
            full_name, student_id, email, password,
            security_question, security_answer
         ) VALUES (?, ?, ?, ?, ?, ?)'
    );
    $name = 'Account Security QA';
    $studentId = 'account-security-' . $marker;
    $email = 'account-security-' . $marker . '@example.invalid';
    $passwordHash = password_hash('qa-password-value', PASSWORD_DEFAULT);
    $question = 'first_school';
    $answerHash = password_hash('qa-answer-value', PASSWORD_DEFAULT);
    $insert->bind_param(
        'ssssss',
        $name,
        $studentId,
        $email,
        $passwordHash,
        $question,
        $answerHash
    );
    $insert->execute();
    $userId = (int)$conn->insert_id;
    $insert->close();

    $remember = $conn->prepare(
        'INSERT INTO remember_tokens (user_id, token_hash, expires_at)
         VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 DAY))'
    );
    $tokenHash = hash('sha256', 'remember-' . $marker);
    $remember->bind_param('is', $userId, $tokenHash);
    $remember->execute();
    $remember->close();

    $recovery = $conn->prepare(
        'INSERT INTO password_recovery_requests (
            user_id, email_fingerprint, ip_fingerprint,
            session_selector_hash, code_hash, expires_at, verified_at
         ) VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE), ?)'
    );
    $emailFingerprint = hash('sha256', 'email-' . $marker);
    $ipFingerprint = hash('sha256', 'ip-' . $marker);
    $codeHash = password_hash('12345678', PASSWORD_DEFAULT);
    $verifiedAt = null;
    $selectorHash = hash('sha256', 'selector-one-' . $marker);
    $recovery->bind_param(
        'isssss',
        $userId,
        $emailFingerprint,
        $ipFingerprint,
        $selectorHash,
        $codeHash,
        $verifiedAt
    );
    $recovery->execute();
    $verifiedAt = date('Y-m-d H:i:s');
    $selectorHash = hash('sha256', 'selector-two-' . $marker);
    $recovery->execute();
    $recovery->close();

    $locked = lockStudentAccountSecurityState($conn, $userId);
    qaAssert($locked['success'] === true, 'Valid Student could not be locked.');
    $student = $locked['student'];
    qaAssert(
        array_keys($student) === [
            'user_id',
            'auth_version',
            'account_control_version',
            'account_status',
            'security_recovery_status',
        ],
        'Locked record returned fields outside the account-control allowlist.'
    );

    $missing = lockStudentAccountSecurityState($conn, 2147483647);
    qaAssert(
        $missing === studentAccountSecurityFailure(STUDENT_ACCOUNT_SECURITY_NOT_FOUND),
        'Missing Student did not fail closed.'
    );

    qaAssert(
        validateStudentAccountControlVersion(
            $student,
            $student['account_control_version']
        )['success'] === true,
        'Current account-control version was rejected.'
    );
    qaAssert(
        validateStudentAccountControlVersion(
            $student,
            $student['account_control_version'] + 1
        )['code'] === STUDENT_ACCOUNT_SECURITY_STALE,
        'Stale account-control version was accepted.'
    );

    qaAssert(
        updateStudentAccountStatus(
            $conn,
            $userId,
            STUDENT_ACCOUNT_STATUS_ACTIVE,
            STUDENT_ACCOUNT_STATUS_DISABLED
        )['success'] === true,
        'Valid account-status transition failed.'
    );
    qaAssert(
        updateStudentAccountStatus($conn, $userId, 'ACTIVE', 'disabled')['code']
            === STUDENT_ACCOUNT_SECURITY_INVALID_STATE,
        'Invalid account status was accepted.'
    );
    qaAssert(
        updateStudentAccountStatus(
            $conn,
            $userId,
            STUDENT_ACCOUNT_STATUS_ACTIVE,
            STUDENT_ACCOUNT_STATUS_DISABLED
        )['code'] === STUDENT_ACCOUNT_SECURITY_STALE,
        'Stale account-status transition was accepted.'
    );

    qaAssert(
        updateStudentSecurityRecoveryStatus(
            $conn,
            $userId,
            STUDENT_SECURITY_RECOVERY_CONFIGURED,
            STUDENT_SECURITY_RECOVERY_RESET_REQUIRED
        )['success'] === true,
        'Valid recovery-status transition failed.'
    );
    qaAssert(
        updateStudentSecurityRecoveryStatus(
            $conn,
            $userId,
            'invalid',
            STUDENT_SECURITY_RECOVERY_RESET_REQUIRED
        )['code'] === STUDENT_ACCOUNT_SECURITY_INVALID_STATE,
        'Invalid recovery status was accepted.'
    );

    $revoked = revokeStudentAuthentication(
        $conn,
        $userId,
        $student['auth_version']
    );
    qaAssert(
        $revoked['success'] === true
            && $revoked['auth_version'] === $student['auth_version'] + 1
            && $revoked['remember_tokens_revoked'] === 1,
        'Authentication revocation did not complete atomically.'
    );
    qaAssert(
        revokeStudentAuthentication(
            $conn,
            $userId,
            STUDENT_ACCOUNT_SECURITY_UINT_MAX
        )['code'] === STUDENT_ACCOUNT_SECURITY_UNUSABLE_VERSION,
        'Maximum auth version was not rejected.'
    );

    $incremented = incrementStudentAccountControlVersion(
        $conn,
        $userId,
        $student['account_control_version']
    );
    qaAssert(
        $incremented['success'] === true
            && $incremented['account_control_version']
                === $student['account_control_version'] + 1,
        'Account-control version increment failed.'
    );
    qaAssert(
        incrementStudentAccountControlVersion(
            $conn,
            $userId,
            STUDENT_ACCOUNT_SECURITY_UINT_MAX
        )['code'] === STUDENT_ACCOUNT_SECURITY_UNUSABLE_VERSION,
        'Maximum account-control version was not rejected.'
    );
    qaAssert(
        incrementStudentAccountControlVersion(
            $conn,
            $userId,
            $student['account_control_version']
        )['code'] === STUDENT_ACCOUNT_SECURITY_STALE,
        'Stale account-control increment was accepted.'
    );

    $invalidated = invalidateStudentPasswordRecoveryRequests($conn, $userId);
    qaAssert(
        $invalidated['success'] === true
            && $invalidated['recovery_requests_invalidated'] === 2,
        'Pending recovery requests were not invalidated.'
    );

    $recoveryState = $conn->query(
        'SELECT
            SUM(expires_at <= NOW()) AS expired_count,
            SUM(verified_at IS NOT NULL AND consumed_at IS NOT NULL) AS consumed_verified
         FROM password_recovery_requests
         WHERE user_id = ' . $userId
    )->fetch_assoc();
    qaAssert(
        (int)$recoveryState['expired_count'] === 2
            && (int)$recoveryState['consumed_verified'] === 1,
        'Recovery lifecycle state is incorrect.'
    );

    $conn->rollback();
    $transactionActive = false;

    $afterUserCount = (int)$conn->query('SELECT COUNT(*) AS total FROM users')
        ->fetch_assoc()['total'];
    $afterStateDigest = (string)$conn->query(
        "SELECT SHA2(GROUP_CONCAT(
            CONCAT_WS(':', user_id, auth_version, account_control_version,
                account_status, security_recovery_status)
            ORDER BY user_id SEPARATOR '|'
         ), 256) AS state_digest
         FROM users"
    )->fetch_assoc()['state_digest'];
    $rolledBack = $conn->prepare('SELECT COUNT(*) AS total FROM users WHERE student_id = ?');
    $rolledBack->bind_param('s', $studentId);
    $rolledBack->execute();
    $remainingSyntheticRows = (int)$rolledBack->get_result()->fetch_assoc()['total'];
    $rolledBack->close();

    qaAssert($beforeUserCount === $afterUserCount, 'Rollback changed the Student count.');
    qaAssert($beforeStateDigest === $afterStateDigest, 'Rollback changed Student state.');
    qaAssert($remainingSyntheticRows === 0, 'Rollback left synthetic Student data.');
    qaAssert(
        lockStudentAccountSecurityState($conn, 1)['code']
            === STUDENT_ACCOUNT_SECURITY_DATABASE_FAILURE,
        'Service accepted a lock request outside a caller-owned transaction.'
    );

    echo "Student account-security QA passed.\n";
} catch (Throwable $exception) {
    if ($transactionActive) {
        $conn->rollback();
    }
    fwrite(STDERR, 'Student account-security QA failed: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
