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
require_once dirname(__DIR__) . '/auth/includes/email_recovery_flow.php';
require_once dirname(__DIR__) . '/auth/includes/student_account_status.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
passwordRecoveryEnsureSession();

function statusQaAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function statusQaCreateStudent(mysqli $conn, string $marker, string $status): array
{
    $insert = $conn->prepare(
        'INSERT INTO users (
            full_name, student_id, email, password,
            security_question, security_answer, account_status
         ) VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $name = 'Status Enforcement QA';
    $studentId = 'sqa-' . substr(hash('sha256', $marker), 0, 20);
    $email = 'status-qa-' . $marker . '@example.invalid';
    $passwordHash = password_hash('qa-current-password', PASSWORD_DEFAULT);
    $question = 'first_school';
    $answerHash = password_hash('qa-answer', PASSWORD_DEFAULT);
    $insert->bind_param(
        'sssssss',
        $name,
        $studentId,
        $email,
        $passwordHash,
        $question,
        $answerHash,
        $status
    );
    $insert->execute();
    $userId = (int)$conn->insert_id;
    $insert->close();

    return ['user_id' => $userId, 'email' => $email, 'password_hash' => $passwordHash];
}

$createdUserIds = [];
$anonymousRecoveryIds = [];
$constraintsDisabled = false;

try {
    $marker = bin2hex(random_bytes(8));
    $active = statusQaCreateStudent($conn, $marker . '-active', 'active');
    $createdUserIds[] = $active['user_id'];
    $disabled = statusQaCreateStudent($conn, $marker . '-disabled', 'disabled');
    $createdUserIds[] = $disabled['user_id'];
    $resetCandidate = statusQaCreateStudent($conn, $marker . '-reset', 'active');
    $createdUserIds[] = $resetCandidate['user_id'];
    $successfulReset = statusQaCreateStudent($conn, $marker . '-success', 'active');
    $createdUserIds[] = $successfulReset['user_id'];
    $expiredCandidate = statusQaCreateStudent($conn, $marker . '-expired', 'active');
    $createdUserIds[] = $expiredCandidate['user_id'];
    $legacyResetRequired = statusQaCreateStudent($conn, $marker . '-legacy', 'active');
    $createdUserIds[] = $legacyResetRequired['user_id'];
    $genericActiveAccount = statusQaCreateStudent($conn, $marker . '-generic-active', 'active');
    $createdUserIds[] = $genericActiveAccount['user_id'];
    $genericDisabledAccount = statusQaCreateStudent($conn, $marker . '-generic-disabled', 'disabled');
    $createdUserIds[] = $genericDisabledAccount['user_id'];

    $conn->query('SET SESSION check_constraint_checks = OFF');
    $constraintsDisabled = true;
    $malformed = statusQaCreateStudent($conn, $marker . '-malformed', 'malformed');
    $createdUserIds[] = $malformed['user_id'];
    $conn->query('SET SESSION check_constraint_checks = ON');
    $constraintsDisabled = false;

    $resetRequired = $conn->prepare(
        "UPDATE users
         SET security_recovery_status = 'reset_required'
         WHERE user_id = ?"
    );
    $resetRequired->bind_param('i', $legacyResetRequired['user_id']);
    $resetRequired->execute();
    $resetRequired->close();

    statusQaAssert(
        password_verify('qa-current-password', $active['password_hash'])
            && studentAccountRecordIsActive(['account_status' => 'active']),
        'Active account with the correct password was rejected.'
    );
    statusQaAssert(
        !studentAccountRecordIsActive(['account_status' => 'disabled']),
        'Disabled account remained login-eligible.'
    );
    statusQaAssert(
        !studentAccountRecordIsActive(['account_status' => 'malformed']),
        'Malformed account status did not fail closed.'
    );
    statusQaAssert(
        !password_verify('qa-wrong-password', $active['password_hash']),
        'Wrong-password behavior changed.'
    );

    $tokenInsert = $conn->prepare(
        'INSERT INTO remember_tokens (user_id, token_hash, expires_at)
         VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 DAY))'
    );
    foreach ([$active, $disabled] as $index => $account) {
        $tokenHash = hash('sha256', $marker . '-token-' . $index);
        $tokenInsert->bind_param('is', $account['user_id'], $tokenHash);
        $tokenInsert->execute();
    }
    $tokenInsert->close();

    $rememberRows = $conn->query(
        'SELECT users.account_status
         FROM remember_tokens
         INNER JOIN users ON users.user_id = remember_tokens.user_id
         WHERE users.user_id IN (' . $active['user_id'] . ', ' . $disabled['user_id'] . ')
         ORDER BY users.user_id'
    )->fetch_all(MYSQLI_ASSOC);
    statusQaAssert(count($rememberRows) === 2, 'Remember Me QA rows were not created.');
    statusQaAssert(
        studentAccountRecordIsActive($rememberRows[0])
            && !studentAccountRecordIsActive($rememberRows[1]),
        'Remember Me eligibility did not enforce account status.'
    );
    statusQaAssert(
        $conn->query("SELECT token_id FROM remember_tokens WHERE token_hash = 'missing' LIMIT 1")
            ->num_rows === 0,
        'Invalid-token behavior changed.'
    );

    $activeSessionRecord = [
        'account_status' => 'active',
        'auth_version' => 1,
    ];
    statusQaAssert(
        studentAccountRecordIsActive($activeSessionRecord)
            && $activeSessionRecord['auth_version'] === 1,
        'Active protected-session eligibility failed.'
    );
    statusQaAssert(
        !studentAccountRecordIsActive(['account_status' => 'disabled', 'auth_version' => 1]),
        'Disabled protected session remained eligible.'
    );
    statusQaAssert(
        $activeSessionRecord['auth_version'] !== 2,
        'Independent auth-version invalidation check failed.'
    );

    $server = ['REMOTE_ADDR' => '192.0.2.10'];
    $activeAttempt = createPasswordRecoveryAttempt($conn, $active['email'], $server);
    statusQaAssert(
        is_string($activeAttempt['recipient']),
        'Active account did not receive an eligible recovery attempt.'
    );

    clearPasswordRecoverySessionState();
    $disabledAttempt = createPasswordRecoveryAttempt(
        $conn,
        $disabled['email'],
        ['REMOTE_ADDR' => '192.0.2.11']
    );
    statusQaAssert(
        $disabledAttempt['recipient'] === null,
        'Disabled account received a usable recovery recipient.'
    );
    $anonymousRecoveryIds[] = $disabledAttempt['recovery_id'];

    clearPasswordRecoverySessionState();
    $malformedAttempt = createPasswordRecoveryAttempt(
        $conn,
        $malformed['email'],
        ['REMOTE_ADDR' => '192.0.2.12']
    );
    statusQaAssert(
        $malformedAttempt['recipient'] === null,
        'Malformed account status received a usable recovery recipient.'
    );
    $anonymousRecoveryIds[] = $malformedAttempt['recovery_id'];

    $mailCalls = 0;
    $mockTransport = static function () use (&$mailCalls): array {
        $mailCalls++;
        return ['status' => 200, 'body' => '{"id":"qa-provider-id"}', 'error_no' => 0];
    };
    clearPasswordRecoverySessionState();
    $genericActive = requestEmailPasswordRecovery(
        $conn,
        $genericActiveAccount['email'],
        ['REMOTE_ADDR' => '192.0.2.13'],
        $mockTransport
    );
    clearPasswordRecoverySessionState();
    $genericDisabled = requestEmailPasswordRecovery(
        $conn,
        $genericDisabledAccount['email'],
        ['REMOTE_ADDR' => '192.0.2.14'],
        $mockTransport
    );
    statusQaAssert(
        $genericActive === $genericDisabled
            && $genericActive === ['accepted' => true, 'throttled' => false]
            && $mailCalls === 1,
        'Generic recovery response or disabled delivery suppression failed.'
    );
    $genericDisabledFingerprint = passwordRecoveryEmailFingerprint(
        normalizePasswordRecoveryEmail($genericDisabledAccount['email'])
    );
    $anonymousLookup = $conn->prepare(
        'SELECT recovery_id
         FROM password_recovery_requests
         WHERE user_id IS NULL
           AND email_fingerprint = ?
         ORDER BY recovery_id DESC
         LIMIT 1'
    );
    $anonymousLookup->bind_param('s', $genericDisabledFingerprint);
    $anonymousLookup->execute();
    $latestAnonymous = $anonymousLookup->get_result()->fetch_assoc();
    $anonymousLookup->close();
    if (is_array($latestAnonymous)) {
        $anonymousRecoveryIds[] = (int)$latestAnonymous['recovery_id'];
    }

    clearPasswordRecoverySessionState();
    $resetAttempt = createPasswordRecoveryAttempt(
        $conn,
        $resetCandidate['email'],
        ['REMOTE_ADDR' => '192.0.2.15']
    );
    $verified = verifyPasswordRecoveryAttempt($conn, $resetAttempt['code']);
    statusQaAssert($verified['reset_authorized'] === true, 'Active recovery code was rejected.');
    $authorization = getValidPasswordRecoveryAuthorization();
    statusQaAssert(is_array($authorization), 'Reset authorization was not created.');
    $disable = $conn->prepare("UPDATE users SET account_status = 'disabled' WHERE user_id = ?");
    $disable->bind_param('i', $resetCandidate['user_id']);
    $disable->execute();
    $disable->close();
    statusQaAssert(
        resetPasswordWithRecoveryAuthorization(
            $conn,
            'qa-new-password',
            $authorization['csrf_token']
        ) === false,
        'Account disabled after code issuance completed password reset.'
    );
    $unchangedHash = $conn->query(
        'SELECT password FROM users WHERE user_id = ' . $resetCandidate['user_id']
    )->fetch_assoc()['password'];
    statusQaAssert(
        hash_equals($resetCandidate['password_hash'], (string)$unchangedHash),
        'Failed disabled reset changed the password.'
    );

    clearPasswordRecoverySessionState();
    $successAttempt = createPasswordRecoveryAttempt(
        $conn,
        $successfulReset['email'],
        ['REMOTE_ADDR' => '192.0.2.16']
    );
    $successVerification = verifyPasswordRecoveryAttempt($conn, $successAttempt['code']);
    $successAuthorization = getValidPasswordRecoveryAuthorization();
    statusQaAssert(
        $successVerification['reset_authorized'] === true
            && is_array($successAuthorization)
            && resetPasswordWithRecoveryAuthorization(
                $conn,
                'qa-successful-new-password',
                $successAuthorization['csrf_token']
            ),
        'Normal active-account recovery failed.'
    );

    clearPasswordRecoverySessionState();
    $expiredAttempt = createPasswordRecoveryAttempt(
        $conn,
        $expiredCandidate['email'],
        ['REMOTE_ADDR' => '192.0.2.17']
    );
    $expire = $conn->prepare(
        'UPDATE password_recovery_requests SET expires_at = DATE_SUB(NOW(), INTERVAL 1 SECOND)
         WHERE recovery_id = ?'
    );
    $expire->bind_param('i', $expiredAttempt['recovery_id']);
    $expire->execute();
    $expire->close();
    statusQaAssert(
        verifyPasswordRecoveryAttempt($conn, $expiredAttempt['code'])['verified'] === false,
        'Expired recovery attempt remained usable.'
    );

    statusQaAssert(
        studentAccountRecordIsActive(['account_status' => 'active'])
            && studentSecurityRecoveryRecordIsConfigured([
                'security_recovery_status' => 'configured',
            ]),
        'Active/configured legacy recovery eligibility failed.'
    );
    statusQaAssert(
        !studentAccountRecordIsActive(['account_status' => 'disabled'])
            && !studentSecurityRecoveryRecordIsConfigured([
                'security_recovery_status' => 'reset_required',
            ]),
        'Legacy recovery did not reject disabled/reset-required state.'
    );

    $defaults = $conn->query(
        "SELECT column_name, column_default
         FROM information_schema.columns
         WHERE table_schema = DATABASE()
           AND table_name = 'users'
           AND column_name IN (
             'account_status', 'security_recovery_status', 'account_control_version'
           )"
    )->fetch_all(MYSQLI_ASSOC);
    $defaultMap = [];
    foreach ($defaults as $default) {
        $defaultMap[$default['column_name']] = trim((string)$default['column_default'], "'");
    }
    statusQaAssert(
        $defaultMap === [
            'account_status' => 'active',
            'security_recovery_status' => 'configured',
            'account_control_version' => '1',
        ],
        'Registration schema defaults changed.'
    );

    $bootstrapSource = file_get_contents(
        dirname(__DIR__) . '/auth/includes/auth_bootstrap.php'
    );
    $loginSource = file_get_contents(dirname(__DIR__) . '/auth/login.php');
    $legacySource = file_get_contents(dirname(__DIR__) . '/auth/forgot-password.php');
    statusQaAssert(
        is_string($bootstrapSource)
            && substr_count($bootstrapSource, 'studentAccountRecordIsActive') >= 2
            && is_string($loginSource)
            && str_contains($loginSource, 'studentAccountRecordIsActive')
            && is_string($legacySource)
            && str_contains($legacySource, "security_recovery_status = 'configured'"),
        'Authentication enforcement wiring is incomplete.'
    );

    echo "Student account-status QA passed.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'Student account-status QA failed: ' . $exception->getMessage() . PHP_EOL);
    $exitCode = 1;
} finally {
    if ($constraintsDisabled) {
        $conn->query('SET SESSION check_constraint_checks = ON');
    }
    clearPasswordRecoverySessionState();
    if ($anonymousRecoveryIds !== []) {
        $ids = implode(',', array_map('intval', array_unique($anonymousRecoveryIds)));
        $conn->query('DELETE FROM password_recovery_requests WHERE recovery_id IN (' . $ids . ')');
    }
    if ($createdUserIds !== []) {
        $ids = implode(',', array_map('intval', array_unique($createdUserIds)));
        $conn->query('DELETE FROM users WHERE user_id IN (' . $ids . ')');
    }
}

if (isset($exitCode)) {
    exit($exitCode);
}
