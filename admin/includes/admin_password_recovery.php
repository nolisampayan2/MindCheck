<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/config.php';
require_once __DIR__ . '/admin_session.php';
require_once __DIR__ . '/admin_accounts.php';

const ADMIN_PASSWORD_RECOVERY_CODE_LIFETIME_SECONDS = 10 * 60;
const ADMIN_PASSWORD_RECOVERY_RESET_AUTH_LIFETIME_SECONDS = 10 * 60;
const ADMIN_PASSWORD_RECOVERY_MAX_CODE_FAILURES = 5;
const ADMIN_PASSWORD_RECOVERY_REQUEST_COOLDOWN_SECONDS = 60;
const ADMIN_PASSWORD_RECOVERY_MAX_REQUESTS_PER_HOUR = 3;
const ADMIN_PASSWORD_RECOVERY_MAX_REQUESTS_PER_IP_PER_HOUR = 10;
const ADMIN_PASSWORD_RECOVERY_RETENTION_SECONDS = 24 * 60 * 60;
const ADMIN_PASSWORD_RECOVERY_MAX_CLEANUP_ROWS = 500;

const ADMIN_PASSWORD_RECOVERY_SESSION_ATTEMPT_KEY = 'admin_password_recovery_attempt';
const ADMIN_PASSWORD_RECOVERY_SESSION_AUTH_KEY = 'admin_password_reset_authorization';
const ADMIN_PASSWORD_RECOVERY_SESSION_CSRF_KEY = 'admin_password_recovery_csrf';

class AdminPasswordRecoveryException extends RuntimeException
{
}

final class AdminPasswordRecoveryThrottledException extends AdminPasswordRecoveryException
{
    public function __construct(private int $retryAfterSeconds)
    {
        parent::__construct('Admin password recovery is temporarily unavailable.');
    }

    public function retryAfterSeconds(): int
    {
        return $this->retryAfterSeconds;
    }
}

function adminPasswordRecoveryEnsureSession(): void
{
    startAdminSession();
}

function normalizeAdminPasswordRecoveryEmail(mixed $input): string
{
    if (!is_string($input)) {
        throw new InvalidArgumentException('A valid email address is required.');
    }

    $email = strtolower(trim($input));
    if ($email === '' || strlen($email) > ADMIN_ACCOUNT_EMAIL_MAX_LENGTH
        || preg_match('/[\x00\r\n]/', $email) === 1
        || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        throw new InvalidArgumentException('A valid email address is required.');
    }

    return $email;
}

/** @return array{email_pepper:string,ip_pepper:string} */
function adminPasswordRecoverySecurityConfiguration(): array
{
    $emailPepper = mindcheckConfigValue('MINDCHECK_ADMIN_RECOVERY_EMAIL_PEPPER');
    $ipPepper = mindcheckConfigValue('MINDCHECK_ADMIN_RECOVERY_IP_PEPPER');

    if (!is_string($emailPepper) || strlen($emailPepper) < 32
        || !is_string($ipPepper) || strlen($ipPepper) < 32
        || hash_equals($emailPepper, $ipPepper)) {
        throw new AdminPasswordRecoveryException('Admin password recovery is not configured.');
    }

    return ['email_pepper' => $emailPepper, 'ip_pepper' => $ipPepper];
}

function adminPasswordRecoveryDirectClientIp(array $server): string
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

function adminPasswordRecoveryEmailFingerprint(string $normalizedEmail): string
{
    return hash_hmac('sha256', $normalizedEmail, adminPasswordRecoverySecurityConfiguration()['email_pepper']);
}

function adminPasswordRecoveryIpFingerprint(string $ipAddress): string
{
    $normalizedIp = adminPasswordRecoveryDirectClientIp(['REMOTE_ADDR' => $ipAddress]);
    return hash_hmac('sha256', 'ip:' . $normalizedIp, adminPasswordRecoverySecurityConfiguration()['ip_pepper']);
}

function generateAdminPasswordRecoveryCode(): string
{
    return sprintf('%08d', random_int(0, 99999999));
}

function hashAdminPasswordRecoveryCode(string $code): string
{
    if (preg_match('/\A[0-9]{8}\z/D', $code) !== 1) {
        throw new InvalidArgumentException('Invalid recovery code format.');
    }

    $hash = password_hash($code, PASSWORD_DEFAULT);
    if (!is_string($hash) || $hash === '') {
        throw new AdminPasswordRecoveryException('Unable to protect the recovery code.');
    }

    return $hash;
}

function verifyAdminPasswordRecoveryCodeHash(string $code, string $hash): bool
{
    return preg_match('/\A[0-9]{8}\z/D', $code) === 1
        && $hash !== ''
        && password_verify($code, $hash);
}

function generateAdminPasswordRecoverySelector(): string
{
    return bin2hex(random_bytes(32));
}

function hashAdminPasswordRecoverySelector(string $selector): string
{
    if (preg_match('/\A[a-f0-9]{64}\z/D', $selector) !== 1) {
        throw new InvalidArgumentException('Invalid recovery selector.');
    }

    return hash('sha256', $selector);
}

function adminPasswordRecoveryCsrfToken(string $scope): string
{
    adminPasswordRecoveryEnsureSession();
    if (!in_array($scope, ['request', 'verify'], true)) {
        throw new InvalidArgumentException('Invalid recovery CSRF scope.');
    }

    $tokens = $_SESSION[ADMIN_PASSWORD_RECOVERY_SESSION_CSRF_KEY] ?? [];
    if (!is_array($tokens)) {
        $tokens = [];
    }
    if (!isset($tokens[$scope]) || !is_string($tokens[$scope])) {
        $tokens[$scope] = bin2hex(random_bytes(32));
        $_SESSION[ADMIN_PASSWORD_RECOVERY_SESSION_CSRF_KEY] = $tokens;
    }

    return $tokens[$scope];
}

function validateAdminPasswordRecoveryCsrf(string $scope, mixed $submittedToken): bool
{
    adminPasswordRecoveryEnsureSession();
    $tokens = $_SESSION[ADMIN_PASSWORD_RECOVERY_SESSION_CSRF_KEY] ?? null;
    return in_array($scope, ['request', 'verify'], true)
        && is_string($submittedToken)
        && is_array($tokens)
        && isset($tokens[$scope])
        && is_string($tokens[$scope])
        && hash_equals($tokens[$scope], $submittedToken);
}

function rotateAdminPasswordRecoveryCsrf(string $scope): string
{
    adminPasswordRecoveryEnsureSession();
    if (!in_array($scope, ['request', 'verify'], true)) {
        throw new InvalidArgumentException('Invalid recovery CSRF scope.');
    }
    $tokens = $_SESSION[ADMIN_PASSWORD_RECOVERY_SESSION_CSRF_KEY] ?? [];
    $tokens = is_array($tokens) ? $tokens : [];
    $tokens[$scope] = bin2hex(random_bytes(32));
    $_SESSION[ADMIN_PASSWORD_RECOVERY_SESSION_CSRF_KEY] = $tokens;
    return $tokens[$scope];
}

function storeAdminPasswordRecoveryAttemptSelector(string $selector): void
{
    adminPasswordRecoveryEnsureSession();
    hashAdminPasswordRecoverySelector($selector);
    $_SESSION[ADMIN_PASSWORD_RECOVERY_SESSION_ATTEMPT_KEY] = [
        'selector' => $selector,
        'expires_at' => time() + ADMIN_PASSWORD_RECOVERY_CODE_LIFETIME_SECONDS,
    ];
    unset($_SESSION[ADMIN_PASSWORD_RECOVERY_SESSION_AUTH_KEY]);
    rotateAdminPasswordRecoveryCsrf('verify');
}

/** @return array{selector:string,expires_at:int}|null */
function getValidAdminPasswordRecoveryAttemptSelector(): ?array
{
    adminPasswordRecoveryEnsureSession();
    $attempt = $_SESSION[ADMIN_PASSWORD_RECOVERY_SESSION_ATTEMPT_KEY] ?? null;
    if (!is_array($attempt) || !is_string($attempt['selector'] ?? null)
        || !is_int($attempt['expires_at'] ?? null) || $attempt['expires_at'] <= time()) {
        unset($_SESSION[ADMIN_PASSWORD_RECOVERY_SESSION_ATTEMPT_KEY]);
        return null;
    }
    try {
        hashAdminPasswordRecoverySelector($attempt['selector']);
    } catch (InvalidArgumentException) {
        unset($_SESSION[ADMIN_PASSWORD_RECOVERY_SESSION_ATTEMPT_KEY]);
        return null;
    }
    return ['selector' => $attempt['selector'], 'expires_at' => $attempt['expires_at']];
}

function storeAdminPasswordRecoveryAuthorization(int $recoveryId): void
{
    if ($recoveryId < 1) {
        throw new InvalidArgumentException('Invalid recovery authorization.');
    }
    adminPasswordRecoveryEnsureSession();
    $_SESSION[ADMIN_PASSWORD_RECOVERY_SESSION_AUTH_KEY] = [
        'recovery_id' => $recoveryId,
        'expires_at' => time() + ADMIN_PASSWORD_RECOVERY_RESET_AUTH_LIFETIME_SECONDS,
        'csrf_token' => bin2hex(random_bytes(32)),
    ];
}

/** @return array{recovery_id:int,expires_at:int,csrf_token:string}|null */
function getValidAdminPasswordRecoveryAuthorization(): ?array
{
    adminPasswordRecoveryEnsureSession();
    $authorization = $_SESSION[ADMIN_PASSWORD_RECOVERY_SESSION_AUTH_KEY] ?? null;
    if (!is_array($authorization) || !is_int($authorization['recovery_id'] ?? null)
        || $authorization['recovery_id'] < 1 || !is_int($authorization['expires_at'] ?? null)
        || $authorization['expires_at'] <= time() || !is_string($authorization['csrf_token'] ?? null)
        || preg_match('/\A[a-f0-9]{64}\z/D', $authorization['csrf_token']) !== 1) {
        unset($_SESSION[ADMIN_PASSWORD_RECOVERY_SESSION_AUTH_KEY]);
        return null;
    }
    return $authorization;
}

function validateAdminPasswordRecoveryResetCsrf(mixed $submittedToken): bool
{
    $authorization = getValidAdminPasswordRecoveryAuthorization();
    return $authorization !== null && is_string($submittedToken)
        && hash_equals($authorization['csrf_token'], $submittedToken);
}

function clearAdminPasswordRecoverySessionState(): void
{
    adminPasswordRecoveryEnsureSession();
    unset(
        $_SESSION[ADMIN_PASSWORD_RECOVERY_SESSION_ATTEMPT_KEY],
        $_SESSION[ADMIN_PASSWORD_RECOVERY_SESSION_AUTH_KEY],
        $_SESSION[ADMIN_PASSWORD_RECOVERY_SESSION_CSRF_KEY]
    );
}

/** @return array{admin_id:int,email:string}|null */
function findActiveAdminAccountForPasswordRecovery(mysqli $conn, string $normalizedEmail): ?array
{
    $statement = $conn->prepare(
        "SELECT admin_id, email FROM admin_accounts WHERE email = ? AND account_status = 'active' LIMIT 1"
    );
    $statement->bind_param('s', $normalizedEmail);
    $statement->execute();
    $account = $statement->get_result()->fetch_assoc();
    $statement->close();
    return is_array($account)
        ? ['admin_id' => (int) $account['admin_id'], 'email' => (string) $account['email']]
        : null;
}

/**
 * Call only inside an active transaction before invalidating or creating an
 * attempt for a matched account. The account lock serializes concurrent
 * recovery requests for the same privileged account.
 *
 * @return array{admin_id:int,email:string}|null
 */
function lockActiveAdminAccountForPasswordRecovery(mysqli $conn, string $normalizedEmail): ?array
{
    $statement = $conn->prepare(
        "SELECT admin_id, email FROM admin_accounts WHERE email = ? AND account_status = 'active' LIMIT 1 FOR UPDATE"
    );
    $statement->bind_param('s', $normalizedEmail);
    $statement->execute();
    $account = $statement->get_result()->fetch_assoc();
    $statement->close();
    return is_array($account)
        ? ['admin_id' => (int) $account['admin_id'], 'email' => (string) $account['email']]
        : null;
}

/** @return array{requests_last_hour:int,seconds_since_latest:?int} */
function fetchAdminPasswordRecoveryEmailThrottle(mysqli $conn, string $emailFingerprint): array
{
    $statement = $conn->prepare(
        'SELECT COUNT(*) AS requests_last_hour, TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()) AS seconds_since_latest
         FROM admin_password_recovery_requests
         WHERE email_fingerprint = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
         FOR UPDATE'
    );
    $statement->bind_param('s', $emailFingerprint);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    $statement->close();
    return [
        'requests_last_hour' => (int) ($row['requests_last_hour'] ?? 0),
        'seconds_since_latest' => $row['seconds_since_latest'] === null ? null : max(0, (int) $row['seconds_since_latest']),
    ];
}

function fetchAdminPasswordRecoveryIpRequestCount(mysqli $conn, string $ipFingerprint): int
{
    $statement = $conn->prepare(
        'SELECT COUNT(*) AS requests_last_hour FROM admin_password_recovery_requests
         WHERE ip_fingerprint = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
         FOR UPDATE'
    );
    $statement->bind_param('s', $ipFingerprint);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    $statement->close();
    return (int) ($row['requests_last_hour'] ?? 0);
}

/** @return array{recovery_id:int,code:string,selector:string,recipient:?string,expires_at:string} */
function createAdminPasswordRecoveryAttempt(mysqli $conn, mixed $emailInput, array $server): array
{
    $email = normalizeAdminPasswordRecoveryEmail($emailInput);
    $emailFingerprint = adminPasswordRecoveryEmailFingerprint($email);
    $ipFingerprint = adminPasswordRecoveryIpFingerprint(adminPasswordRecoveryDirectClientIp($server));
    $selector = generateAdminPasswordRecoverySelector();
    $code = generateAdminPasswordRecoveryCode();
    $selectorHash = hashAdminPasswordRecoverySelector($selector);
    $codeHash = hashAdminPasswordRecoveryCode($code);
    $transactionActive = false;

    try {
        $conn->begin_transaction();
        $transactionActive = true;
        $emailThrottle = fetchAdminPasswordRecoveryEmailThrottle($conn, $emailFingerprint);
        $cooldown = $emailThrottle['seconds_since_latest'] === null ? 0 : max(
            0,
            ADMIN_PASSWORD_RECOVERY_REQUEST_COOLDOWN_SECONDS - $emailThrottle['seconds_since_latest']
        );
        if ($emailThrottle['requests_last_hour'] >= ADMIN_PASSWORD_RECOVERY_MAX_REQUESTS_PER_HOUR || $cooldown > 0) {
            $conn->rollback();
            $transactionActive = false;
            throw new AdminPasswordRecoveryThrottledException(
                $emailThrottle['requests_last_hour'] >= ADMIN_PASSWORD_RECOVERY_MAX_REQUESTS_PER_HOUR ? 3600 : $cooldown
            );
        }
        if (fetchAdminPasswordRecoveryIpRequestCount($conn, $ipFingerprint) >= ADMIN_PASSWORD_RECOVERY_MAX_REQUESTS_PER_IP_PER_HOUR) {
            $conn->rollback();
            $transactionActive = false;
            throw new AdminPasswordRecoveryThrottledException(3600);
        }

        $account = lockActiveAdminAccountForPasswordRecovery($conn, $email);
        $adminId = $account['admin_id'] ?? null;
        if ($adminId !== null) {
            expirePendingAdminPasswordRecoveryAttempts($conn, $adminId);
        }

        $insert = $conn->prepare(
            'INSERT INTO admin_password_recovery_requests
             (admin_id, email_fingerprint, ip_fingerprint, session_selector_hash, code_hash, expires_at)
             VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? SECOND))'
        );
        $lifetime = ADMIN_PASSWORD_RECOVERY_CODE_LIFETIME_SECONDS;
        $insert->bind_param('issssi', $adminId, $emailFingerprint, $ipFingerprint, $selectorHash, $codeHash, $lifetime);
        $insert->execute();
        if ($insert->affected_rows !== 1) {
            throw new AdminPasswordRecoveryException('Unable to create recovery attempt.');
        }
        $recoveryId = (int) $conn->insert_id;
        $insert->close();

        $expiry = $conn->prepare('SELECT expires_at FROM admin_password_recovery_requests WHERE recovery_id = ?');
        $expiry->bind_param('i', $recoveryId);
        $expiry->execute();
        $expiresAt = (string) ($expiry->get_result()->fetch_assoc()['expires_at'] ?? '');
        $expiry->close();
        $conn->commit();
        $transactionActive = false;

        return ['recovery_id' => $recoveryId, 'code' => $code, 'selector' => $selector,
            'recipient' => $account['email'] ?? null, 'expires_at' => $expiresAt];
    } catch (Throwable $exception) {
        if ($transactionActive) {
            $conn->rollback();
        }
        throw $exception;
    }
}

/** @return array<string,mixed>|null */
function lockAdminPasswordRecoveryAttemptBySelectorHash(mysqli $conn, string $selectorHash): ?array
{
    $statement = $conn->prepare(
        'SELECT recovery_id, admin_id, code_hash, expires_at > NOW() AS not_expired, attempt_count, last_attempt_at, verified_at, consumed_at
         FROM admin_password_recovery_requests WHERE session_selector_hash = ? LIMIT 1 FOR UPDATE'
    );
    $statement->bind_param('s', $selectorHash);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    $statement->close();
    return is_array($row) ? $row : null;
}

function expirePendingAdminPasswordRecoveryAttempts(mysqli $conn, int $adminId, ?int $exceptRecoveryId = null): void
{
    if ($adminId < 1) {
        throw new InvalidArgumentException('Invalid administrator.');
    }
    $sql = 'UPDATE admin_password_recovery_requests SET expires_at = LEAST(expires_at, NOW())
            WHERE admin_id = ? AND consumed_at IS NULL';
    if ($exceptRecoveryId !== null) {
        $sql .= ' AND recovery_id <> ?';
    }
    $statement = $conn->prepare($sql);
    if ($exceptRecoveryId === null) {
        $statement->bind_param('i', $adminId);
    } else {
        $statement->bind_param('ii', $adminId, $exceptRecoveryId);
    }
    $statement->execute();
    $statement->close();
}

function recordAdminPasswordRecoveryVerificationFailure(mysqli $conn, int $recoveryId, int $currentAttemptCount): int
{
    $newAttemptCount = min(255, $currentAttemptCount + 1);
    $statement = $conn->prepare(
        'UPDATE admin_password_recovery_requests SET attempt_count = ?, last_attempt_at = NOW(),
             expires_at = CASE WHEN ? >= ? THEN LEAST(expires_at, NOW()) ELSE expires_at END
         WHERE recovery_id = ? AND verified_at IS NULL AND consumed_at IS NULL'
    );
    $maximum = ADMIN_PASSWORD_RECOVERY_MAX_CODE_FAILURES;
    $statement->bind_param('iiii', $newAttemptCount, $newAttemptCount, $maximum, $recoveryId);
    $statement->execute();
    $statement->close();
    return $newAttemptCount;
}

/** @return array{verified:bool,reset_authorized:bool,attempts_remaining:int} */
function verifyAdminPasswordRecoveryAttempt(mysqli $conn, mixed $submittedCode): array
{
    $attempt = getValidAdminPasswordRecoveryAttemptSelector();
    if ($attempt === null || !is_string($submittedCode)
        || preg_match('/\A[0-9]{8}\z/D', $submittedCode) !== 1) {
        return ['verified' => false, 'reset_authorized' => false, 'attempts_remaining' => 0];
    }

    $transactionActive = false;
    try {
        $conn->begin_transaction();
        $transactionActive = true;
        $row = lockAdminPasswordRecoveryAttemptBySelectorHash(
            $conn,
            hashAdminPasswordRecoverySelector($attempt['selector'])
        );
        $usable = is_array($row) && $row['admin_id'] !== null
            && $row['verified_at'] === null && $row['consumed_at'] === null
            && (int) $row['not_expired'] === 1
            && (int) $row['attempt_count'] < ADMIN_PASSWORD_RECOVERY_MAX_CODE_FAILURES;
        if (!$usable) {
            $conn->rollback();
            return ['verified' => false, 'reset_authorized' => false, 'attempts_remaining' => 0];
        }

        $adminId = (int) $row['admin_id'];
        $account = $conn->prepare(
            "SELECT admin_id FROM admin_accounts WHERE admin_id = ? AND account_status = 'active' LIMIT 1 FOR UPDATE"
        );
        $account->bind_param('i', $adminId);
        $account->execute();
        $activeAccount = $account->get_result()->fetch_assoc();
        $account->close();
        if (!is_array($activeAccount)) {
            $conn->rollback();
            return ['verified' => false, 'reset_authorized' => false, 'attempts_remaining' => 0];
        }

        if (!verifyAdminPasswordRecoveryCodeHash($submittedCode, (string) $row['code_hash'])) {
            $newCount = recordAdminPasswordRecoveryVerificationFailure($conn, (int) $row['recovery_id'], (int) $row['attempt_count']);
            $conn->commit();
            $transactionActive = false;
            return ['verified' => false, 'reset_authorized' => false,
                'attempts_remaining' => max(0, ADMIN_PASSWORD_RECOVERY_MAX_CODE_FAILURES - $newCount)];
        }

        if (!markAdminPasswordRecoveryVerified($conn, (int) $row['recovery_id'])) {
            throw new AdminPasswordRecoveryException('Unable to verify recovery attempt.');
        }
        $conn->commit();
        $transactionActive = false;
        unset($_SESSION[ADMIN_PASSWORD_RECOVERY_SESSION_ATTEMPT_KEY]);
        regenerateMindcheckSessionId();
        storeAdminPasswordRecoveryAuthorization((int) $row['recovery_id']);
        return ['verified' => true, 'reset_authorized' => true,
            'attempts_remaining' => ADMIN_PASSWORD_RECOVERY_MAX_CODE_FAILURES];
    } catch (Throwable $exception) {
        if ($transactionActive) {
            $conn->rollback();
        }
        throw $exception;
    }
}

function markAdminPasswordRecoveryVerified(mysqli $conn, int $recoveryId): bool
{
    $statement = $conn->prepare(
        'UPDATE admin_password_recovery_requests SET verified_at = NOW(), last_attempt_at = NOW()
         WHERE recovery_id = ? AND verified_at IS NULL AND consumed_at IS NULL AND expires_at > NOW()'
    );
    $statement->bind_param('i', $recoveryId);
    $statement->execute();
    $verified = $statement->affected_rows === 1;
    $statement->close();
    return $verified;
}

function consumeAdminPasswordRecoveryAttempt(mysqli $conn, int $recoveryId): bool
{
    $statement = $conn->prepare(
        'UPDATE admin_password_recovery_requests SET consumed_at = NOW()
         WHERE recovery_id = ? AND consumed_at IS NULL'
    );
    $statement->bind_param('i', $recoveryId);
    $statement->execute();
    $consumed = $statement->affected_rows === 1;
    $statement->close();
    return $consumed;
}

function cleanupAdminPasswordRecoveryRequests(mysqli $conn, int $limit = 100): int
{
    // Batch 2 request handling should call this once per recovery request.
    // It intentionally retains recent expired rows for throttling evidence.
    $boundedLimit = max(1, min(ADMIN_PASSWORD_RECOVERY_MAX_CLEANUP_ROWS, $limit));
    $retention = ADMIN_PASSWORD_RECOVERY_RETENTION_SECONDS;
    $statement = $conn->prepare(
        'DELETE FROM admin_password_recovery_requests
         WHERE (consumed_at IS NOT NULL AND consumed_at < DATE_SUB(NOW(), INTERVAL ? SECOND))
            OR expires_at < DATE_SUB(NOW(), INTERVAL ? SECOND)
         ORDER BY recovery_id LIMIT ?'
    );
    $statement->bind_param('iii', $retention, $retention, $boundedLimit);
    $statement->execute();
    $deleted = $statement->affected_rows;
    $statement->close();
    return max(0, $deleted);
}

/** @return array{success:bool,code:string,auth_version:?int} */
function resetAdminPasswordWithRecoveryAuthorization(mysqli $conn, mixed $newPassword, mixed $submittedCsrfToken): array
{
    $authorization = getValidAdminPasswordRecoveryAuthorization();
    if ($authorization === null || !validateAdminPasswordRecoveryResetCsrf($submittedCsrfToken)
        || validateAdminNewPasswordInput($newPassword, $newPassword)['errors'] !== []) {
        return ['success' => false, 'code' => 'INVALID_AUTHORIZATION', 'auth_version' => null];
    }
    $password = $newPassword;
    $transactionActive = false;
    try {
        $conn->begin_transaction();
        $transactionActive = true;
        $recovery = $conn->prepare(
            'SELECT recovery_id, admin_id, verified_at, consumed_at, expires_at > NOW() AS not_expired,
                    verified_at > DATE_SUB(NOW(), INTERVAL ? SECOND) AS authorization_current
             FROM admin_password_recovery_requests WHERE recovery_id = ? LIMIT 1 FOR UPDATE'
        );
        $lifetime = ADMIN_PASSWORD_RECOVERY_RESET_AUTH_LIFETIME_SECONDS;
        $recoveryId = $authorization['recovery_id'];
        $recovery->bind_param('ii', $lifetime, $recoveryId);
        $recovery->execute();
        $row = $recovery->get_result()->fetch_assoc();
        $recovery->close();
        if (!is_array($row) || $row['admin_id'] === null || $row['consumed_at'] !== null
            || (int) $row['not_expired'] !== 1 || (int) $row['authorization_current'] !== 1) {
            $conn->rollback();
            return ['success' => false, 'code' => 'RECOVERY_UNAVAILABLE', 'auth_version' => null];
        }

        $adminId = (int) $row['admin_id'];
        $account = $conn->prepare(
            'SELECT password, account_status, auth_version FROM admin_accounts WHERE admin_id = ? LIMIT 1 FOR UPDATE'
        );
        $account->bind_param('i', $adminId);
        $account->execute();
        $admin = $account->get_result()->fetch_assoc();
        $account->close();
        if (!is_array($admin) || $admin['account_status'] !== 'active'
            || !is_string($admin['password'] ?? null) || password_verify($password, $admin['password'])) {
            $conn->rollback();
            return ['success' => false, 'code' => 'ACCOUNT_UNAVAILABLE', 'auth_version' => null];
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        if (!is_string($passwordHash) || $passwordHash === '') {
            throw new AdminPasswordRecoveryException('Unable to protect the new password.');
        }
        $update = $conn->prepare(
            "UPDATE admin_accounts SET password = ?, auth_version = auth_version + 1, updated_at = NOW()
             WHERE admin_id = ? AND account_status = 'active'"
        );
        $update->bind_param('si', $passwordHash, $adminId);
        $update->execute();
        $updated = $update->affected_rows === 1;
        $update->close();
        if (!$updated || !consumeAdminPasswordRecoveryAttempt($conn, $recoveryId)) {
            throw new AdminPasswordRecoveryException('Unable to complete password recovery.');
        }
        expirePendingAdminPasswordRecoveryAttempts($conn, $adminId, $recoveryId);

        $version = $conn->prepare('SELECT auth_version FROM admin_accounts WHERE admin_id = ? LIMIT 1');
        $version->bind_param('i', $adminId);
        $version->execute();
        $versionRow = $version->get_result()->fetch_assoc();
        $version->close();
        $authVersion = filter_var($versionRow['auth_version'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($authVersion === false) {
            throw new AdminPasswordRecoveryException('Unable to update authentication version.');
        }
        $conn->commit();
        $transactionActive = false;
        clearAdminPasswordRecoverySessionState();
        regenerateMindcheckSessionId();
        return ['success' => true, 'code' => 'RESET', 'auth_version' => (int) $authVersion];
    } catch (Throwable $exception) {
        if ($transactionActive) {
            $conn->rollback();
        }
        error_log('MindCheck Admin password recovery reset failed.');
        return ['success' => false, 'code' => 'DATABASE_FAILED', 'auth_version' => null];
    }
}
