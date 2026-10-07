<?php
declare(strict_types=1);

putenv('MINDCHECK_APP_ENV=development');
putenv('MINDCHECK_PASSWORD_RECOVERY_PEPPER=qa-email-pepper-value-0000000000000001');
putenv('MINDCHECK_PASSWORD_RECOVERY_IP_PEPPER=qa-ip-pepper-value-000000000000000001');
putenv('MINDCHECK_EMAIL_RECOVERY_ENABLED=1');
putenv('MINDCHECK_RESEND_API_KEY=re_qa_configuration_key_0000000001');
putenv('MINDCHECK_RESEND_FROM=MindCheck QA <qa@example.invalid>');
session_save_path(sys_get_temp_dir());

if (($argv[1] ?? '') === '--security-question-child') {
    require_once dirname(__DIR__) . '/auth/includes/student_session.php';
    startStudentSession();
    $_SESSION = [
        'user_id' => (int)$argv[2],
        'full_name' => 'Recovery Hardening QA',
        'email' => (string)$argv[3],
        'auth_version' => 1,
        'security_question_csrf_token' => str_repeat('a', 64),
    ];
    register_shutdown_function(static function (): void {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = [];
            session_destroy();
        }
    });
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['SCRIPT_NAME'] = '/MindCheck/auth/account_security/security_question.php';
    $_POST = [
        'csrf_token' => str_repeat('a', 64),
        'current_password' => (string)$argv[4],
        'current_answer' => (string)$argv[5],
        'new_question' => 'first_pet',
        'new_answer' => 'qa-new-answer',
        'confirm_answer' => 'qa-new-answer',
    ];
    require dirname(__DIR__) . '/auth/account_security/security_question.php';
    exit;
}

require_once dirname(__DIR__) . '/database/connection.php';
require_once dirname(__DIR__) . '/auth/includes/email_recovery_flow.php';

function hardeningQaAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function hardeningQaRunQuestionPost(
    int $userId,
    string $email,
    string $password,
    string $currentAnswer
): void {
    $command = [
        PHP_BINARY,
        __FILE__,
        '--security-question-child',
        (string)$userId,
        $email,
        $password,
        $currentAnswer,
    ];
    $process = proc_open($command, [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ], $pipes, dirname(__DIR__));
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start security-question QA request.');
    }
    fclose($pipes[0]);
    stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    hardeningQaAssert($exitCode === 0, 'Security-question QA request failed: ' . trim($error));
}

function hardeningQaUser(mysqli $conn, int $userId): array
{
    $statement = $conn->prepare(
        'SELECT email, password, security_question, security_answer,
                security_recovery_status, auth_version, account_status
         FROM users WHERE user_id = ?'
    );
    $statement->bind_param('i', $userId);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    $statement->close();
    return is_array($row) ? $row : [];
}

$createdUserIds = [];
$beforeUsers = (int)$conn->query('SELECT COUNT(*) AS total FROM users')->fetch_assoc()['total'];
$beforeRecovery = (int)$conn->query('SELECT COUNT(*) AS total FROM password_recovery_requests')->fetch_assoc()['total'];

try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    passwordRecoveryEnsureSession();
    $marker = 'batch-4kf1-' . bin2hex(random_bytes(5));
    $passwordHash = password_hash('qa-current-password', PASSWORD_DEFAULT);
    $oldAnswerHash = password_hash('qa-old-answer', PASSWORD_DEFAULT);
    $insert = $conn->prepare(
        "INSERT INTO users
         (full_name, student_id, email, password, security_question,
          security_answer, security_recovery_status)
         VALUES ('Recovery Hardening QA', ?, ?, ?, 'first_school', ?, ?)"
    );

    $resetStudentId = $marker . '-reset';
    $resetEmail = $resetStudentId . '@example.test';
    $resetStatus = 'reset_required';
    $insert->bind_param('sssss', $resetStudentId, $resetEmail, $passwordHash, $oldAnswerHash, $resetStatus);
    $insert->execute();
    $resetUserId = (int)$conn->insert_id;
    $createdUserIds[] = $resetUserId;

    $wrongPasswordBefore = hardeningQaUser($conn, $resetUserId);
    hardeningQaRunQuestionPost($resetUserId, $resetEmail, 'qa-wrong-password', '', '');
    hardeningQaAssert(hardeningQaUser($conn, $resetUserId) === $wrongPasswordBefore, 'Wrong current password changed reset-required recovery.');

    hardeningQaRunQuestionPost($resetUserId, $resetEmail, 'qa-current-password', '', '');
    $resetAfter = hardeningQaUser($conn, $resetUserId);
    hardeningQaAssert($resetAfter['security_recovery_status'] === 'configured', 'reset_required did not transition to configured.');
    hardeningQaAssert($resetAfter['security_question'] === 'first_pet', 'Replacement question was not saved.');
    hardeningQaAssert(password_verify('qa-new-answer', $resetAfter['security_answer']), 'Replacement answer was not securely hashed.');
    hardeningQaAssert(!password_verify('qa-old-answer', $resetAfter['security_answer']), 'Old answer still authorizes after replacement.');
    hardeningQaAssert($resetAfter['password'] === $wrongPasswordBefore['password'] && $resetAfter['email'] === $resetEmail && (int)$resetAfter['auth_version'] === 1 && $resetAfter['account_status'] === 'active', 'Replacement setup changed unrelated account security state.');

    $configuredStudentId = $marker . '-configured';
    $configuredEmail = $configuredStudentId . '@example.test';
    $configuredStatus = 'configured';
    $insert->bind_param('sssss', $configuredStudentId, $configuredEmail, $passwordHash, $oldAnswerHash, $configuredStatus);
    $insert->execute();
    $configuredUserId = (int)$conn->insert_id;
    $createdUserIds[] = $configuredUserId;
    $insert->close();

    $configuredBefore = hardeningQaUser($conn, $configuredUserId);
    hardeningQaRunQuestionPost($configuredUserId, $configuredEmail, 'qa-current-password', '', '');
    hardeningQaAssert(hardeningQaUser($conn, $configuredUserId) === $configuredBefore, 'Configured flow stopped requiring the old answer.');
    hardeningQaRunQuestionPost($configuredUserId, $configuredEmail, 'qa-current-password', 'qa-old-answer', '');
    $configuredAfter = hardeningQaUser($conn, $configuredUserId);
    hardeningQaAssert($configuredAfter['security_recovery_status'] === 'configured' && password_verify('qa-new-answer', $configuredAfter['security_answer']), 'Configured-state change behavior regressed.');

    clearPasswordRecoverySessionState();
    $attempt = createPasswordRecoveryAttempt(
        $conn,
        $resetEmail,
        ['REMOTE_ADDR' => '192.0.2.111'],
        false,
        true
    );
    $correctCode = $attempt['code'];
    $wrongCode = $correctCode === '99999999' ? '88888888' : '99999999';
    unset($attempt['code']);
    $csrfBefore = passwordRecoveryCsrfToken('verify');
    $matchingWrong = verifyPasswordRecoveryAttemptByEmail($conn, $resetEmail, $wrongCode);
    $matchingState = [
        'attempt' => isset($_SESSION[PASSWORD_RECOVERY_SESSION_ATTEMPT_KEY]),
        'authorization' => isset($_SESSION[PASSWORD_RECOVERY_SESSION_AUTH_KEY]),
        'csrf' => passwordRecoveryCsrfToken('verify'),
        'message_class' => $matchingWrong['verified'] ? 'success' : 'generic_failure',
    ];
    clearPasswordRecoverySessionState();
    $csrfUnknownBefore = passwordRecoveryCsrfToken('verify');
    $unknownWrong = verifyPasswordRecoveryAttemptByEmail(
        $conn,
        $marker . '-unknown@example.test',
        $wrongCode
    );
    $unknownState = [
        'attempt' => isset($_SESSION[PASSWORD_RECOVERY_SESSION_ATTEMPT_KEY]),
        'authorization' => isset($_SESSION[PASSWORD_RECOVERY_SESSION_AUTH_KEY]),
        'csrf' => passwordRecoveryCsrfToken('verify'),
        'message_class' => $unknownWrong['verified'] ? 'success' : 'generic_failure',
    ];
    hardeningQaAssert(
        $matchingState['attempt'] === false
            && $matchingState['authorization'] === false
            && $unknownState['attempt'] === false
            && $unknownState['authorization'] === false
            && $matchingState['csrf'] === $csrfBefore
            && $unknownState['csrf'] === $csrfUnknownBefore
            && $matchingState['message_class'] === $unknownState['message_class'],
        'Wrong matching/nonmatching codes remain behaviorally distinguishable.'
    );

    clearPasswordRecoverySessionState();
    $correct = verifyPasswordRecoveryAttemptByEmail($conn, $resetEmail, $correctCode);
    hardeningQaAssert($correct['verified'] && $correct['reset_authorized'] && getValidPasswordRecoveryAuthorization() !== null, 'Correct email and code no longer reach Student-controlled reset.');

    $pageSource = file_get_contents(dirname(__DIR__) . '/auth/account_security/security_question.php');
    hardeningQaAssert(is_string($pageSource) && !str_contains($pageSource, 'echo $user["security_answer"]') && !str_contains($pageSource, 'value="<?= $current_answer'), 'Security-question page exposes credential material.');

    echo "Recovery hardening QA passed.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'Recovery hardening QA failed: ' . $exception->getMessage() . PHP_EOL);
    $exitCode = 1;
} finally {
    clearPasswordRecoverySessionState();
    if ($createdUserIds !== []) {
        $ids = implode(',', array_map('intval', array_unique($createdUserIds)));
        $conn->query('DELETE FROM remember_tokens WHERE user_id IN (' . $ids . ')');
        $conn->query('DELETE FROM password_recovery_requests WHERE user_id IN (' . $ids . ')');
        $conn->query('DELETE FROM users WHERE user_id IN (' . $ids . ')');
    }
    if ((int)$conn->query('SELECT COUNT(*) AS total FROM users')->fetch_assoc()['total'] !== $beforeUsers
        || (int)$conn->query('SELECT COUNT(*) AS total FROM password_recovery_requests')->fetch_assoc()['total'] !== $beforeRecovery) {
        fwrite(STDERR, "Recovery hardening QA cleanup failed.\n");
        $exitCode = 1;
    }
    $conn->close();
}

if (isset($exitCode)) {
    exit($exitCode);
}
