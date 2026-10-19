<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/config.php';

const LOGIN_CSRF_SESSION_KEY = 'student_login_csrf';
const LOGIN_THROTTLE_WINDOW_MINUTES = 15;
const LOGIN_PAIR_FAILURE_LIMIT = 5;
const LOGIN_IP_FAILURE_LIMIT = 20;
const LOGIN_EMAIL_DELAY_THRESHOLD = 10;
const LOGIN_ATTEMPT_RETENTION_HOURS = 24;
const LOGIN_ATTEMPT_CLEANUP_LIMIT = 500;
const LOGIN_EMAIL_DELAY_MIN_MICROSECONDS = 250000;
const LOGIN_EMAIL_DELAY_MAX_MICROSECONDS = 500000;

function studentLoginCsrfToken(): string
{
    $token = $_SESSION[LOGIN_CSRF_SESSION_KEY] ?? null;
    if (!is_string($token) || preg_match('/\A[a-f0-9]{64}\z/D', $token) !== 1) {
        $token = bin2hex(random_bytes(32));
        $_SESSION[LOGIN_CSRF_SESSION_KEY] = $token;
    }

    return $token;
}

function validateStudentLoginCsrf(mixed $submittedToken): bool
{
    $sessionToken = $_SESSION[LOGIN_CSRF_SESSION_KEY] ?? null;

    return is_string($sessionToken)
        && is_string($submittedToken)
        && preg_match('/\A[a-f0-9]{64}\z/D', $sessionToken) === 1
        && hash_equals($sessionToken, $submittedToken);
}

/** @return array{email_pepper:string,ip_pepper:string} */
function studentLoginSecurityConfiguration(): array
{
    $emailPepper = mindcheckConfigValue('MINDCHECK_LOGIN_EMAIL_PEPPER');
    $ipPepper = mindcheckConfigValue('MINDCHECK_LOGIN_IP_PEPPER');

    if (
        !is_string($emailPepper)
        || strlen($emailPepper) < 32
        || !is_string($ipPepper)
        || strlen($ipPepper) < 32
        || hash_equals($emailPepper, $ipPepper)
    ) {
        throw new RuntimeException('Student login security configuration is unavailable.');
    }

    return ['email_pepper' => $emailPepper, 'ip_pepper' => $ipPepper];
}

function normalizeStudentLoginEmailForFingerprint(string $email): string
{
    return strtolower(trim($email));
}

function studentLoginRemoteAddress(array $server): string
{
    $remoteAddress = $server['REMOTE_ADDR'] ?? null;
    if (!is_string($remoteAddress) || filter_var($remoteAddress, FILTER_VALIDATE_IP) === false) {
        throw new RuntimeException('Student login request source is unavailable.');
    }

    return $remoteAddress;
}

function studentLoginFingerprint(string $value, string $pepper): string
{
    return hash_hmac('sha256', $value, $pepper);
}

/** @return array{email:string,ip:string} */
function studentLoginRequestFingerprints(string $email, array $server): array
{
    $configuration = studentLoginSecurityConfiguration();

    return [
        'email' => studentLoginFingerprint(
            normalizeStudentLoginEmailForFingerprint($email),
            $configuration['email_pepper']
        ),
        'ip' => studentLoginFingerprint(
            studentLoginRemoteAddress($server),
            $configuration['ip_pepper']
        ),
    ];
}

/** @return array{pair_count:int,ip_count:int,email_count:int,pair_blocked:bool,ip_blocked:bool,email_delay:bool} */
function fetchStudentLoginThrottleState(mysqli $conn, string $emailFingerprint, string $ipFingerprint): array
{
    $sql =
        'SELECT
            SUM(email_fingerprint = ? AND ip_fingerprint = ?) AS pair_count,
            SUM(ip_fingerprint = ?) AS ip_count,
            SUM(email_fingerprint = ?) AS email_count
         FROM student_login_attempts
         WHERE attempted_at >= DATE_SUB(NOW(), INTERVAL ' . LOGIN_THROTTLE_WINDOW_MINUTES . ' MINUTE)
           AND (email_fingerprint = ? OR ip_fingerprint = ?)';

    $stmt = $conn->prepare($sql);
    $stmt->bind_param(
        'ssssss',
        $emailFingerprint,
        $ipFingerprint,
        $ipFingerprint,
        $emailFingerprint,
        $emailFingerprint,
        $ipFingerprint
    );
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $pairCount = (int)($row['pair_count'] ?? 0);
    $ipCount = (int)($row['ip_count'] ?? 0);
    $emailCount = (int)($row['email_count'] ?? 0);

    return [
        'pair_count' => $pairCount,
        'ip_count' => $ipCount,
        'email_count' => $emailCount,
        'pair_blocked' => $pairCount >= LOGIN_PAIR_FAILURE_LIMIT,
        'ip_blocked' => $ipCount >= LOGIN_IP_FAILURE_LIMIT,
        'email_delay' => $emailCount >= LOGIN_EMAIL_DELAY_THRESHOLD,
    ];
}

function applyStudentLoginEmailDelay(bool $required): void
{
    if ($required) {
        usleep(random_int(
            LOGIN_EMAIL_DELAY_MIN_MICROSECONDS,
            LOGIN_EMAIL_DELAY_MAX_MICROSECONDS
        ));
    }
}

function recordStudentLoginFailure(mysqli $conn, string $emailFingerprint, string $ipFingerprint): void
{
    $stmt = $conn->prepare(
        'INSERT INTO student_login_attempts (email_fingerprint, ip_fingerprint)
         VALUES (?, ?)'
    );
    $stmt->bind_param('ss', $emailFingerprint, $ipFingerprint);
    $stmt->execute();
    $stmt->close();
}

function clearStudentLoginPairFailures(mysqli $conn, string $emailFingerprint, string $ipFingerprint): void
{
    $stmt = $conn->prepare(
        'DELETE FROM student_login_attempts
         WHERE email_fingerprint = ? AND ip_fingerprint = ?'
    );
    $stmt->bind_param('ss', $emailFingerprint, $ipFingerprint);
    $stmt->execute();
    $stmt->close();
}

function cleanupStudentLoginAttempts(mysqli $conn): void
{
    $sql =
        'DELETE FROM student_login_attempts
         WHERE attempted_at < DATE_SUB(NOW(), INTERVAL ' . LOGIN_ATTEMPT_RETENTION_HOURS . ' HOUR)
         ORDER BY attempted_at
         LIMIT ' . LOGIN_ATTEMPT_CLEANUP_LIMIT;
    $stmt = $conn->prepare($sql);
    $stmt->execute();
    $stmt->close();
}

function performStudentLoginDummyPasswordCheck(string $password): void
{
    password_verify(
        $password,
        '$2y$10$qTHL3SGCpfEntjyyDRH6nerSTRM4Kvktu5jSndvw2MMhuAqX95VJ2'
    );
}
