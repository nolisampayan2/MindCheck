<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/config.php';
require_once __DIR__ . '/remember_me.php';
require_once __DIR__ . '/password_policy.php';
require_once __DIR__ . '/student_account_status.php';

const PASSWORD_RECOVERY_CODE_LIFETIME_SECONDS = 10 * 60;
const PASSWORD_RECOVERY_MAX_CODE_FAILURES = 5;
const PASSWORD_RECOVERY_REQUEST_COOLDOWN_SECONDS = 60;
const PASSWORD_RECOVERY_MAX_REQUESTS_PER_HOUR = 3;
const PASSWORD_RECOVERY_MAX_REQUESTS_PER_IP_PER_HOUR = 10;
const PASSWORD_RECOVERY_RESET_AUTH_LIFETIME_SECONDS = 10 * 60;
const PASSWORD_RECOVERY_RETENTION_SECONDS = 24 * 60 * 60;
const PASSWORD_RECOVERY_MAX_CLEANUP_ROWS = 500;
const PASSWORD_RECOVERY_SESSION_ATTEMPT_KEY = 'email_password_recovery_attempt';
const PASSWORD_RECOVERY_SESSION_AUTH_KEY = 'email_password_reset_authorization';
const PASSWORD_RECOVERY_SESSION_CSRF_KEY = 'email_password_recovery_csrf';

class PasswordRecoveryException extends RuntimeException
{
}

final class PasswordRecoveryThrottledException extends PasswordRecoveryException
{
    public function __construct(private int $retryAfterSeconds)
    {
        parent::__construct('Password recovery is temporarily unavailable.');
    }

    public function retryAfterSeconds(): int
    {
        return $this->retryAfterSeconds;
    }
}

function passwordRecoveryEnsureSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    try {
        startStudentSession();
    } catch (Throwable $exception) {
        throw new PasswordRecoveryException('Password recovery session is unavailable.');
    }
}

function normalizePasswordRecoveryEmail(mixed $input): string
{
    if (!is_string($input)) {
        throw new InvalidArgumentException('A valid email address is required.');
    }

    $email = strtolower(trim($input));
    if (
        $email === ''
        || strlen($email) > 100
        || filter_var($email, FILTER_VALIDATE_EMAIL) === false
    ) {
        throw new InvalidArgumentException('A valid email address is required.');
    }

    return $email;
}

function passwordRecoveryPepper(): string
{
    $pepper = mindcheckConfigValue('MINDCHECK_PASSWORD_RECOVERY_PEPPER');
    if (!is_string($pepper) || strlen($pepper) < 32) {
        throw new PasswordRecoveryException('Password recovery is not configured.');
    }

    return $pepper;
}

function passwordRecoveryEmailFingerprint(string $normalizedEmail): string
{
    return hash_hmac('sha256', $normalizedEmail, passwordRecoveryPepper());
}

function passwordRecoveryIpPepper(): string
{
    $pepper = mindcheckConfigValue('MINDCHECK_PASSWORD_RECOVERY_IP_PEPPER');
    if (!is_string($pepper) || strlen($pepper) < 32) {
        throw new PasswordRecoveryException('Password recovery is not configured.');
    }

    return $pepper;
}

function passwordRecoveryDirectClientIp(array $server): string
{
    $remoteAddress = $server['REMOTE_ADDR'] ?? null;
    if (!is_string($remoteAddress) || filter_var($remoteAddress, FILTER_VALIDATE_IP) === false) {
        throw new InvalidArgumentException('Invalid network address.');
    }

    $packedAddress = inet_pton($remoteAddress);
    $normalizedAddress = $packedAddress === false ? false : inet_ntop($packedAddress);
    if (!is_string($normalizedAddress)) {
        throw new InvalidArgumentException('Invalid network address.');
    }

    return strtolower($normalizedAddress);
}

function passwordRecoveryIpFingerprint(string $ipAddress): string
{
    $normalizedIp = passwordRecoveryDirectClientIp(['REMOTE_ADDR' => $ipAddress]);
    return hash_hmac('sha256', 'ip:' . $normalizedIp, passwordRecoveryIpPepper());
}

function generatePasswordRecoveryCode(): string
{
    return sprintf('%08d', random_int(0, 99999999));
}

function hashPasswordRecoveryCode(string $code): string
{
    if (preg_match('/\A[0-9]{8}\z/D', $code) !== 1) {
        throw new InvalidArgumentException('Invalid recovery code format.');
    }

    $hash = password_hash($code, PASSWORD_DEFAULT);
    if (!is_string($hash) || $hash === '') {
        throw new PasswordRecoveryException('Unable to protect the recovery code.');
    }

    return $hash;
}

function verifyPasswordRecoveryCodeHash(string $code, string $hash): bool
{
    return preg_match('/\A[0-9]{8}\z/D', $code) === 1
        && $hash !== ''
        && password_verify($code, $hash);
}

function generatePasswordRecoverySelector(): string
{
    return bin2hex(random_bytes(32));
}

function hashPasswordRecoverySelector(string $selector): string
{
    if (preg_match('/\A[a-f0-9]{64}\z/D', $selector) !== 1) {
        throw new InvalidArgumentException('Invalid recovery selector.');
    }

    return hash('sha256', $selector);
}

function passwordRecoveryCsrfToken(string $scope): string
{
    passwordRecoveryEnsureSession();
    $allowedScopes = ['request', 'verify'];
    if (!in_array($scope, $allowedScopes, true)) {
        throw new InvalidArgumentException('Invalid recovery CSRF scope.');
    }

    $tokens = $_SESSION[PASSWORD_RECOVERY_SESSION_CSRF_KEY] ?? [];
    if (!is_array($tokens)) {
        $tokens = [];
    }

    if (!isset($tokens[$scope]) || !is_string($tokens[$scope])) {
        $tokens[$scope] = bin2hex(random_bytes(32));
        $_SESSION[PASSWORD_RECOVERY_SESSION_CSRF_KEY] = $tokens;
    }

    return $tokens[$scope];
}

function validatePasswordRecoveryCsrf(string $scope, mixed $submittedToken): bool
{
    passwordRecoveryEnsureSession();
    $tokens = $_SESSION[PASSWORD_RECOVERY_SESSION_CSRF_KEY] ?? null;

    return is_string($submittedToken)
        && is_array($tokens)
        && isset($tokens[$scope])
        && is_string($tokens[$scope])
        && hash_equals($tokens[$scope], $submittedToken);
}

function rotatePasswordRecoveryCsrf(string $scope): string
{
    passwordRecoveryEnsureSession();
    $tokens = $_SESSION[PASSWORD_RECOVERY_SESSION_CSRF_KEY] ?? [];
    if (!is_array($tokens)) {
        $tokens = [];
    }

    $tokens[$scope] = bin2hex(random_bytes(32));
    $_SESSION[PASSWORD_RECOVERY_SESSION_CSRF_KEY] = $tokens;
    return $tokens[$scope];
}

/**
 * @return array{
 *   recovery_id:int,
 *   code:string,
 *   recipient:?string,
 *   expires_at:string
 * }
 */
function createPasswordRecoveryAttempt(
    mysqli $conn,
    mixed $emailInput,
    array $server,
    bool $establishBrowserSession = true,
    bool $usableImmediately = true
): array
{
    $normalizedEmail = normalizePasswordRecoveryEmail($emailInput);
    $fingerprint = passwordRecoveryEmailFingerprint($normalizedEmail);
    $clientIp = passwordRecoveryDirectClientIp($server);
    $ipFingerprint = passwordRecoveryIpFingerprint($clientIp);
    $selector = generatePasswordRecoverySelector();
    $selectorHash = hashPasswordRecoverySelector($selector);
    $code = generatePasswordRecoveryCode();
    $codeHash = hashPasswordRecoveryCode($code);
    $transactionStarted = false;

    try {
        $conn->begin_transaction();
        $transactionStarted = true;

        // Account-security lock order: users, then password recovery rows.
        // A disabled or malformed account is treated like an unknown account.
        $account = $conn->prepare(
            'SELECT user_id, email, account_status
             FROM users
             WHERE email = ?
             LIMIT 2
             FOR UPDATE'
        );
        $account->bind_param('s', $normalizedEmail);
        $account->execute();
        $accountResult = $account->get_result();
        $candidate = $accountResult->num_rows === 1
            ? $accountResult->fetch_assoc()
            : null;
        $account->close();

        $user = studentAccountRecordIsActive($candidate)
            ? $candidate
            : null;
        $userId = is_array($user) ? (int) $user['user_id'] : null;
        $recipient = is_array($user) ? (string) $user['email'] : null;

        $throttle = $conn->prepare(
            "SELECT
                COUNT(*) AS requests_last_hour,
                TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()) AS seconds_since_latest
             FROM password_recovery_requests
             WHERE email_fingerprint = ?
               AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
             FOR UPDATE"
        );
        $throttle->bind_param('s', $fingerprint);
        $throttle->execute();
        $throttleRow = $throttle->get_result()->fetch_assoc();
        $throttle->close();

        $requestCount = (int) ($throttleRow['requests_last_hour'] ?? 0);
        $secondsSinceLatest = $throttleRow['seconds_since_latest'] === null
            ? null
            : max(0, (int) $throttleRow['seconds_since_latest']);
        $cooldownRemaining = $secondsSinceLatest === null
            ? 0
            : max(0, PASSWORD_RECOVERY_REQUEST_COOLDOWN_SECONDS - $secondsSinceLatest);

        if (
            $requestCount >= PASSWORD_RECOVERY_MAX_REQUESTS_PER_HOUR
            || $cooldownRemaining > 0
        ) {
            $conn->rollback();
            $transactionStarted = false;
            throw new PasswordRecoveryThrottledException(
                $requestCount >= PASSWORD_RECOVERY_MAX_REQUESTS_PER_HOUR
                    ? 3600
                    : $cooldownRemaining
            );
        }

        $ipThrottle = $conn->prepare(
            'SELECT COUNT(*) AS requests_last_hour
             FROM password_recovery_requests
             WHERE ip_fingerprint = ?
               AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
             FOR UPDATE'
        );
        $ipThrottle->bind_param('s', $ipFingerprint);
        $ipThrottle->execute();
        $ipThrottleRow = $ipThrottle->get_result()->fetch_assoc();
        $ipThrottle->close();

        if ((int) ($ipThrottleRow['requests_last_hour'] ?? 0)
            >= PASSWORD_RECOVERY_MAX_REQUESTS_PER_IP_PER_HOUR) {
            $conn->rollback();
            $transactionStarted = false;
            throw new PasswordRecoveryThrottledException(3600);
        }

        if ($userId !== null) {
            $invalidate = $conn->prepare(
                'UPDATE password_recovery_requests
                 SET expires_at = LEAST(expires_at, NOW()),
                     consumed_at = CASE
                         WHEN verified_at IS NOT NULL THEN NOW()
                         ELSE consumed_at
                     END
                 WHERE user_id = ?
                   AND consumed_at IS NULL'
            );
            $invalidate->bind_param('i', $userId);
            $invalidate->execute();
            $invalidate->close();
        }

        $insert = $conn->prepare(
            'INSERT INTO password_recovery_requests (
                user_id,
                email_fingerprint,
                ip_fingerprint,
                session_selector_hash,
                code_hash,
                expires_at
             ) VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? SECOND))'
        );
        // Admin-assisted delivery creates an expired/pending row first. It is
        // activated only after provider acceptance and the required audit write.
        $codeLifetime = $usableImmediately ? PASSWORD_RECOVERY_CODE_LIFETIME_SECONDS : 0;
        $insert->bind_param(
            'issssi',
            $userId,
            $fingerprint,
            $ipFingerprint,
            $selectorHash,
            $codeHash,
            $codeLifetime
        );
        $insert->execute();
        if ($insert->affected_rows !== 1) {
            throw new PasswordRecoveryException('Unable to create a recovery attempt.');
        }

        $recoveryId = (int) $conn->insert_id;
        $insert->close();

        $expiry = $conn->prepare(
            'SELECT expires_at FROM password_recovery_requests WHERE recovery_id = ?'
        );
        $expiry->bind_param('i', $recoveryId);
        $expiry->execute();
        $expiresAt = (string) $expiry->get_result()->fetch_assoc()['expires_at'];
        $expiry->close();
        $conn->commit();
        $transactionStarted = false;

        if ($establishBrowserSession) {
            passwordRecoveryEnsureSession();
            $_SESSION[PASSWORD_RECOVERY_SESSION_ATTEMPT_KEY] = [
                'selector' => $selector,
                'expires_at' => time() + PASSWORD_RECOVERY_CODE_LIFETIME_SECONDS,
            ];
            unset($_SESSION[PASSWORD_RECOVERY_SESSION_AUTH_KEY]);
            rotatePasswordRecoveryCsrf('verify');
        }

        return [
            'recovery_id' => $recoveryId,
            'code' => $code,
            'recipient' => $recipient,
            'expires_at' => $expiresAt,
        ];
    } catch (Throwable $exception) {
        if ($transactionStarted) {
            $conn->rollback();
        }

        throw $exception;
    }
}

/** @return array{verified:bool,reset_authorized:bool,attempts_remaining:int} */
function verifyPasswordRecoveryAttempt(mysqli $conn, mixed $submittedCode): array
{
    passwordRecoveryEnsureSession();
    $attemptState = $_SESSION[PASSWORD_RECOVERY_SESSION_ATTEMPT_KEY] ?? null;
    $selector = is_array($attemptState) ? ($attemptState['selector'] ?? null) : null;
    $storedSelectorHash = is_array($attemptState)
        ? ($attemptState['selector_hash'] ?? null)
        : null;
    $sessionExpiresAt = is_array($attemptState) ? ($attemptState['expires_at'] ?? null) : null;

    if (
        (!is_string($selector) && !is_string($storedSelectorHash))
        || !is_string($submittedCode)
        || !is_int($sessionExpiresAt)
        || $sessionExpiresAt <= time()
    ) {
        unset($_SESSION[PASSWORD_RECOVERY_SESSION_ATTEMPT_KEY]);
        return ['verified' => false, 'reset_authorized' => false, 'attempts_remaining' => 0];
    }

    try {
        $selectorHash = is_string($selector)
            ? hashPasswordRecoverySelector($selector)
            : (string)$storedSelectorHash;
        if (preg_match('/\A[a-f0-9]{64}\z/D', $selectorHash) !== 1) {
            throw new InvalidArgumentException('Invalid recovery selector hash.');
        }
    } catch (InvalidArgumentException) {
        clearPasswordRecoverySessionState();
        return ['verified' => false, 'reset_authorized' => false, 'attempts_remaining' => 0];
    }

    $reference = $conn->prepare(
        'SELECT recovery_id, user_id
         FROM password_recovery_requests
         WHERE session_selector_hash = ?
         LIMIT 1'
    );
    $reference->bind_param('s', $selectorHash);
    $reference->execute();
    $recoveryReference = $reference->get_result()->fetch_assoc();
    $reference->close();

    if (!is_array($recoveryReference)) {
        unset($_SESSION[PASSWORD_RECOVERY_SESSION_ATTEMPT_KEY]);
        return ['verified' => false, 'reset_authorized' => false, 'attempts_remaining' => 0];
    }
    $referencedRecoveryId = (int)$recoveryReference['recovery_id'];

    $transactionStarted = false;
    try {
        $conn->begin_transaction();
        $transactionStarted = true;

        // Account-security lock order: users, then password recovery rows.
        $userId = filter_var($recoveryReference['user_id'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        $accountIsActive = false;
        if ($userId !== false) {
            $account = $conn->prepare(
                'SELECT account_status
                 FROM users
                 WHERE user_id = ?
                 LIMIT 1
                 FOR UPDATE'
            );
            $account->bind_param('i', $userId);
            $account->execute();
            $accountRow = $account->get_result()->fetch_assoc();
            $account->close();
            $accountIsActive = studentAccountRecordIsActive($accountRow);
        }

        $select = $conn->prepare(
            'SELECT recovery_id, user_id, code_hash,
                    expires_at > NOW() AS not_expired,
                    attempt_count, verified_at, consumed_at
             FROM password_recovery_requests
             WHERE recovery_id = ?
               AND session_selector_hash = ?
             LIMIT 1
             FOR UPDATE'
        );
        $select->bind_param('is', $referencedRecoveryId, $selectorHash);
        $select->execute();
        $row = $select->get_result()->fetch_assoc();
        $select->close();

        $isUsable = is_array($row)
            && $accountIsActive
            && $row['consumed_at'] === null
            && $row['verified_at'] === null
            && (int) $row['attempt_count'] < PASSWORD_RECOVERY_MAX_CODE_FAILURES
            && (int) $row['not_expired'] === 1;

        if (!$isUsable) {
            if (is_array($row) && $row['consumed_at'] === null && !$accountIsActive) {
                $expire = $conn->prepare(
                    'UPDATE password_recovery_requests
                     SET expires_at = LEAST(expires_at, NOW()),
                         consumed_at = CASE
                             WHEN verified_at IS NOT NULL THEN NOW()
                             ELSE consumed_at
                         END
                     WHERE recovery_id = ?
                       AND consumed_at IS NULL'
                );
                $expire->bind_param('i', $referencedRecoveryId);
                $expire->execute();
                $expire->close();
                $conn->commit();
            } else {
                $conn->rollback();
            }
            $transactionStarted = false;
            unset($_SESSION[PASSWORD_RECOVERY_SESSION_ATTEMPT_KEY]);
            return ['verified' => false, 'reset_authorized' => false, 'attempts_remaining' => 0];
        }

        $recoveryId = (int) $row['recovery_id'];
        $isCorrect = verifyPasswordRecoveryCodeHash($submittedCode, (string) $row['code_hash']);

        if (!$isCorrect) {
            $newAttemptCount = min(255, ((int) $row['attempt_count']) + 1);
            $failed = $conn->prepare(
                'UPDATE password_recovery_requests
                 SET attempt_count = ?,
                     last_attempt_at = NOW(),
                     expires_at = CASE
                         WHEN ? >= ? THEN LEAST(expires_at, NOW())
                         ELSE expires_at
                     END
                 WHERE recovery_id = ?
                   AND verified_at IS NULL
                   AND consumed_at IS NULL'
            );
            $maximumFailures = PASSWORD_RECOVERY_MAX_CODE_FAILURES;
            $failed->bind_param(
                'iiii',
                $newAttemptCount,
                $newAttemptCount,
                $maximumFailures,
                $recoveryId
            );
            $failed->execute();
            $failed->close();
            $conn->commit();
            $transactionStarted = false;

            return [
                'verified' => false,
                'reset_authorized' => false,
                'attempts_remaining' => max(0, PASSWORD_RECOVERY_MAX_CODE_FAILURES - $newAttemptCount),
            ];
        }

        $verified = $conn->prepare(
            'UPDATE password_recovery_requests
             SET verified_at = NOW(), last_attempt_at = NOW()
             WHERE recovery_id = ?
               AND verified_at IS NULL
               AND consumed_at IS NULL'
        );
        $verified->bind_param('i', $recoveryId);
        $verified->execute();
        $verificationSaved = $verified->affected_rows === 1;
        $verified->close();

        if (!$verificationSaved) {
            throw new PasswordRecoveryException('Unable to verify the recovery attempt.');
        }

        $conn->commit();
        $transactionStarted = false;
        unset($_SESSION[PASSWORD_RECOVERY_SESSION_ATTEMPT_KEY]);
        rotatePasswordRecoveryCsrf('verify');

        $resetAuthorized = $row['user_id'] !== null;
        if ($resetAuthorized) {
            regenerateMindcheckSessionId();
            $_SESSION[PASSWORD_RECOVERY_SESSION_AUTH_KEY] = [
                'recovery_id' => $recoveryId,
                'expires_at' => time() + PASSWORD_RECOVERY_RESET_AUTH_LIFETIME_SECONDS,
                'csrf_token' => bin2hex(random_bytes(32)),
            ];
        }

        return [
            'verified' => true,
            'reset_authorized' => $resetAuthorized,
            'attempts_remaining' => PASSWORD_RECOVERY_MAX_CODE_FAILURES,
        ];
    } catch (Throwable $exception) {
        if ($transactionStarted) {
            $conn->rollback();
        }
        throw $exception;
    }
}

/**
 * Attaches an emailed Admin-assisted code to the existing Student verification
 * flow. The lookup remains server-side; neither selector nor database ID is
 * returned to the browser.
 *
 * @return array{verified:bool,reset_authorized:bool,attempts_remaining:int}
 */
function verifyPasswordRecoveryAttemptByEmail(
    mysqli $conn,
    mixed $emailInput,
    mixed $submittedCode
): array {
    try {
        $email = normalizePasswordRecoveryEmail($emailInput);
        $fingerprint = passwordRecoveryEmailFingerprint($email);
    } catch (Throwable) {
        return ['verified' => false, 'reset_authorized' => false, 'attempts_remaining' => 0];
    }

    $statement = $conn->prepare(
        'SELECT session_selector_hash
         FROM password_recovery_requests
         WHERE email_fingerprint = ?
           AND user_id IS NOT NULL
           AND verified_at IS NULL
           AND consumed_at IS NULL
         ORDER BY recovery_id DESC
         LIMIT 1'
    );
    $statement->bind_param('s', $fingerprint);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    $statement->close();

    if (!is_array($row) || !is_string($row['session_selector_hash'] ?? null)) {
        // Match the expensive code-check behavior of a real pending request so
        // response timing does not reveal whether the email matched a Student.
        verifyPasswordRecoveryCodeHash(
            is_string($submittedCode) ? $submittedCode : '',
            '$2y$10$jEcPgMAoNPLmBr0KKBtCS.lEWIfVczPJoFBioFhTDsSlLXnapznSm'
        );
        return ['verified' => false, 'reset_authorized' => false, 'attempts_remaining' => 0];
    }

    passwordRecoveryEnsureSession();
    // This selector reference is temporary. A failed code must not leave any
    // session state that changes the next unauthenticated page render.
    $_SESSION[PASSWORD_RECOVERY_SESSION_ATTEMPT_KEY] = [
        'selector_hash' => $row['session_selector_hash'],
        'expires_at' => time() + PASSWORD_RECOVERY_CODE_LIFETIME_SECONDS,
    ];
    unset($_SESSION[PASSWORD_RECOVERY_SESSION_AUTH_KEY]);

    try {
        $result = verifyPasswordRecoveryAttempt($conn, $submittedCode);
    } catch (Throwable $exception) {
        unset(
            $_SESSION[PASSWORD_RECOVERY_SESSION_ATTEMPT_KEY],
            $_SESSION[PASSWORD_RECOVERY_SESSION_AUTH_KEY]
        );
        throw $exception;
    }

    if (!$result['verified']) {
        unset(
            $_SESSION[PASSWORD_RECOVERY_SESSION_ATTEMPT_KEY],
            $_SESSION[PASSWORD_RECOVERY_SESSION_AUTH_KEY]
        );
    }

    return $result;
}

/** @return array{recovery_id:int,expires_at:int,csrf_token:string}|null */
function getValidPasswordRecoveryAuthorization(): ?array
{
    passwordRecoveryEnsureSession();
    $authorization = $_SESSION[PASSWORD_RECOVERY_SESSION_AUTH_KEY] ?? null;
    if (
        !is_array($authorization)
        || !isset($authorization['recovery_id'], $authorization['expires_at'], $authorization['csrf_token'])
        || !is_int($authorization['recovery_id'])
        || $authorization['recovery_id'] < 1
        || !is_int($authorization['expires_at'])
        || $authorization['expires_at'] <= time()
        || !is_string($authorization['csrf_token'])
        || preg_match('/\A[a-f0-9]{64}\z/D', $authorization['csrf_token']) !== 1
    ) {
        unset($_SESSION[PASSWORD_RECOVERY_SESSION_AUTH_KEY]);
        return null;
    }

    return $authorization;
}

function validatePasswordRecoveryResetCsrf(mixed $submittedToken): bool
{
    $authorization = getValidPasswordRecoveryAuthorization();
    return $authorization !== null
        && is_string($submittedToken)
        && hash_equals($authorization['csrf_token'], $submittedToken);
}

function clearPasswordRecoverySessionState(): void
{
    passwordRecoveryEnsureSession();
    unset(
        $_SESSION[PASSWORD_RECOVERY_SESSION_ATTEMPT_KEY],
        $_SESSION[PASSWORD_RECOVERY_SESSION_AUTH_KEY],
        $_SESSION[PASSWORD_RECOVERY_SESSION_CSRF_KEY]
    );
}

function resetPasswordWithRecoveryAuthorization(
    mysqli $conn,
    mixed $newPassword,
    mixed $submittedCsrfToken
): bool {
    $authorization = getValidPasswordRecoveryAuthorization();
    if (
        $authorization === null
        || !validatePasswordRecoveryResetCsrf($submittedCsrfToken)
        || !is_string($newPassword)
        || strlen($newPassword) < 8
        || passwordExceedsMaximumBytes($newPassword)
    ) {
        return false;
    }

    $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
    if (!is_string($passwordHash) || $passwordHash === '') {
        throw new PasswordRecoveryException('Unable to protect the new password.');
    }

    $recoveryId = $authorization['recovery_id'];
    $reference = $conn->prepare(
        'SELECT user_id
         FROM password_recovery_requests
         WHERE recovery_id = ?
         LIMIT 1'
    );
    $reference->bind_param('i', $recoveryId);
    $reference->execute();
    $recoveryReference = $reference->get_result()->fetch_assoc();
    $reference->close();

    $referencedUserId = is_array($recoveryReference)
        ? filter_var($recoveryReference['user_id'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ])
        : false;
    if ($referencedUserId === false) {
        clearPasswordRecoverySessionState();
        return false;
    }

    $transactionStarted = false;
    try {
        $conn->begin_transaction();
        $transactionStarted = true;

        // Account-security lock order: users, password recovery rows, then
        // remember tokens. This matches future privileged account controls.
        $account = $conn->prepare(
            'SELECT account_status, auth_version
             FROM users
             WHERE user_id = ?
             LIMIT 1
             FOR UPDATE'
        );
        $account->bind_param('i', $referencedUserId);
        $account->execute();
        $accountRow = $account->get_result()->fetch_assoc();
        $account->close();
        $accountIsActive = studentAccountRecordIsActive($accountRow);

        $select = $conn->prepare(
            'SELECT user_id, verified_at, consumed_at,
                    verified_at > DATE_SUB(NOW(), INTERVAL ? SECOND) AS authorization_current
             FROM password_recovery_requests
             WHERE recovery_id = ?
             LIMIT 1
             FOR UPDATE'
        );
        $authorizationLifetime = PASSWORD_RECOVERY_RESET_AUTH_LIFETIME_SECONDS;
        $select->bind_param('ii', $authorizationLifetime, $recoveryId);
        $select->execute();
        $row = $select->get_result()->fetch_assoc();
        $select->close();

        $isUsable = is_array($row)
            && (int)$row['user_id'] === (int)$referencedUserId
            && $accountIsActive
            && $row['consumed_at'] === null
            && (int) $row['authorization_current'] === 1;

        if (!$isUsable) {
            if (is_array($row) && $row['consumed_at'] === null && !$accountIsActive) {
                $expire = $conn->prepare(
                    'UPDATE password_recovery_requests
                     SET expires_at = LEAST(expires_at, NOW()),
                         consumed_at = CASE
                             WHEN verified_at IS NOT NULL THEN NOW()
                             ELSE consumed_at
                         END
                     WHERE recovery_id = ?
                       AND consumed_at IS NULL'
                );
                $expire->bind_param('i', $recoveryId);
                $expire->execute();
                $expire->close();
                $conn->commit();
            } else {
                $conn->rollback();
            }
            $transactionStarted = false;
            clearPasswordRecoverySessionState();
            return false;
        }

        $userId = (int)$referencedUserId;
        $updatePassword = $conn->prepare(
            'UPDATE users
             SET password = ?, auth_version = auth_version + 1
             WHERE user_id = ?
               AND BINARY account_status = \'active\'
               AND auth_version < 4294967295'
        );
        $updatePassword->bind_param('si', $passwordHash, $userId);
        $updatePassword->execute();
        $passwordUpdated = $updatePassword->affected_rows === 1;
        $updatePassword->close();

        if (!$passwordUpdated) {
            throw new PasswordRecoveryException('Unable to update the password.');
        }

        $revoke = $conn->prepare('DELETE FROM remember_tokens WHERE user_id = ?');
        $revoke->bind_param('i', $userId);
        $revoke->execute();
        $revoke->close();

        $consume = $conn->prepare(
            'UPDATE password_recovery_requests
             SET consumed_at = NOW()
             WHERE recovery_id = ?
               AND consumed_at IS NULL'
        );
        $consume->bind_param('i', $recoveryId);
        $consume->execute();
        $consumed = $consume->affected_rows === 1;
        $consume->close();

        if (!$consumed) {
            throw new PasswordRecoveryException('Unable to consume the recovery attempt.');
        }

        $invalidateOthers = $conn->prepare(
            'UPDATE password_recovery_requests
             SET expires_at = LEAST(expires_at, NOW())
             WHERE user_id = ?
               AND recovery_id <> ?
               AND consumed_at IS NULL'
        );
        $invalidateOthers->bind_param('ii', $userId, $recoveryId);
        $invalidateOthers->execute();
        $invalidateOthers->close();

        $conn->commit();
        $transactionStarted = false;
        clearPasswordRecoverySessionState();
        clearRememberTokenCookie();
        regenerateMindcheckSessionId();
        return true;
    } catch (Throwable $exception) {
        if ($transactionStarted) {
            $conn->rollback();
        }
        throw $exception;
    }
}

function cleanupPasswordRecoveryRequests(mysqli $conn, int $limit = 100): int
{
    $boundedLimit = max(1, min(PASSWORD_RECOVERY_MAX_CLEANUP_ROWS, $limit));
    $retentionSeconds = PASSWORD_RECOVERY_RETENTION_SECONDS;
    $cleanup = $conn->prepare(
        'DELETE FROM password_recovery_requests
         WHERE (
            consumed_at IS NOT NULL
            AND consumed_at < DATE_SUB(NOW(), INTERVAL ? SECOND)
         ) OR expires_at < DATE_SUB(NOW(), INTERVAL ? SECOND)
         ORDER BY recovery_id
         LIMIT ?'
    );
    $cleanup->bind_param('iii', $retentionSeconds, $retentionSeconds, $boundedLimit);
    $cleanup->execute();
    $deleted = $cleanup->affected_rows;
    $cleanup->close();

    return max(0, $deleted);
}

/**
 * Keep the row for recovery-only throttling while ensuring that a code which
 * could not be delivered can never authorize a reset.
 */
function expirePasswordRecoveryAttemptAfterDeliveryFailure(
    mysqli $conn,
    int $recoveryId
): void {
    if ($recoveryId < 1) {
        throw new InvalidArgumentException('Invalid recovery attempt.');
    }

    $expire = $conn->prepare(
        'UPDATE password_recovery_requests
         SET expires_at = LEAST(expires_at, NOW())
         WHERE recovery_id = ?
           AND verified_at IS NULL
           AND consumed_at IS NULL'
    );
    $expire->bind_param('i', $recoveryId);
    $expire->execute();
    $expire->close();
}
