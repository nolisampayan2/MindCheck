<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/config.php';

const ADMIN_LOGIN_THROTTLE_WINDOW_MINUTES = 15;
const ADMIN_LOGIN_PAIR_FAILURE_LIMIT = 5;
const ADMIN_LOGIN_EMAIL_FAILURE_LIMIT = 10;
const ADMIN_LOGIN_IP_FAILURE_LIMIT = 50;
const ADMIN_LOGIN_ATTEMPT_RETENTION_HOURS = 24;
const ADMIN_LOGIN_ATTEMPT_CLEANUP_LIMIT = 500;

/** @return array{email_pepper:string,ip_pepper:string} */
function adminLoginSecurityConfiguration(): array
{
    $emailPepper = mindcheckConfigValue('MINDCHECK_ADMIN_LOGIN_EMAIL_PEPPER');
    $ipPepper = mindcheckConfigValue('MINDCHECK_ADMIN_LOGIN_IP_PEPPER');

    if (
        !is_string($emailPepper)
        || strlen($emailPepper) < 32
        || !is_string($ipPepper)
        || strlen($ipPepper) < 32
        || hash_equals($emailPepper, $ipPepper)
    ) {
        throw new RuntimeException('Admin login security configuration is unavailable.');
    }

    return ['email_pepper' => $emailPepper, 'ip_pepper' => $ipPepper];
}

function normalizeAdminLoginEmailForFingerprint(string $email): string
{
    return strtolower(trim($email));
}

function adminLoginDirectRemoteAddress(array $server): string
{
    $remoteAddress = $server['REMOTE_ADDR'] ?? null;
    if (!is_string($remoteAddress) || filter_var($remoteAddress, FILTER_VALIDATE_IP) === false) {
        throw new RuntimeException('Admin login request source is unavailable.');
    }

    return $remoteAddress;
}

function adminLoginFingerprint(string $value, string $pepper): string
{
    return hash_hmac('sha256', $value, $pepper);
}

/** @return array{email:string,ip:string} */
function adminLoginRequestFingerprints(string $email, array $server): array
{
    $configuration = adminLoginSecurityConfiguration();

    return [
        'email' => adminLoginFingerprint(
            normalizeAdminLoginEmailForFingerprint($email),
            $configuration['email_pepper']
        ),
        'ip' => adminLoginFingerprint(
            adminLoginDirectRemoteAddress($server),
            $configuration['ip_pepper']
        ),
    ];
}

/** @return array{pair_count:int,email_count:int,ip_count:int,pair_blocked:bool,email_blocked:bool,ip_blocked:bool} */
function fetchAdminLoginThrottleState(
    mysqli $conn,
    string $emailFingerprint,
    string $ipFingerprint
): array {
    $sql =
        'SELECT
            SUM(email_fingerprint = ? AND ip_fingerprint = ?) AS pair_count,
            SUM(email_fingerprint = ?) AS email_count,
            SUM(ip_fingerprint = ?) AS ip_count
         FROM admin_login_attempts
         WHERE attempted_at >= DATE_SUB(NOW(), INTERVAL '
            . ADMIN_LOGIN_THROTTLE_WINDOW_MINUTES . ' MINUTE)
           AND (email_fingerprint = ? OR ip_fingerprint = ?)';

    $statement = $conn->prepare($sql);
    $statement->bind_param(
        'ssssss',
        $emailFingerprint,
        $ipFingerprint,
        $emailFingerprint,
        $ipFingerprint,
        $emailFingerprint,
        $ipFingerprint
    );
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    $statement->close();

    $pairCount = (int) ($row['pair_count'] ?? 0);
    $emailCount = (int) ($row['email_count'] ?? 0);
    $ipCount = (int) ($row['ip_count'] ?? 0);

    return [
        'pair_count' => $pairCount,
        'email_count' => $emailCount,
        'ip_count' => $ipCount,
        'pair_blocked' => $pairCount >= ADMIN_LOGIN_PAIR_FAILURE_LIMIT,
        'email_blocked' => $emailCount >= ADMIN_LOGIN_EMAIL_FAILURE_LIMIT,
        'ip_blocked' => $ipCount >= ADMIN_LOGIN_IP_FAILURE_LIMIT,
    ];
}

function recordAdminLoginFailure(
    mysqli $conn,
    string $emailFingerprint,
    string $ipFingerprint
): void {
    $statement = $conn->prepare(
        'INSERT INTO admin_login_attempts (email_fingerprint, ip_fingerprint)
         VALUES (?, ?)'
    );
    $statement->bind_param('ss', $emailFingerprint, $ipFingerprint);
    $statement->execute();
    $statement->close();
}

function clearAdminLoginEmailFailures(mysqli $conn, string $emailFingerprint): void
{
    $statement = $conn->prepare(
        'DELETE FROM admin_login_attempts WHERE email_fingerprint = ?'
    );
    $statement->bind_param('s', $emailFingerprint);
    $statement->execute();
    $statement->close();
}

function cleanupAdminLoginAttempts(mysqli $conn): void
{
    $sql =
        'DELETE FROM admin_login_attempts
         WHERE attempted_at < DATE_SUB(NOW(), INTERVAL '
            . ADMIN_LOGIN_ATTEMPT_RETENTION_HOURS . ' HOUR)
         ORDER BY attempted_at
         LIMIT ' . ADMIN_LOGIN_ATTEMPT_CLEANUP_LIMIT;
    $statement = $conn->prepare($sql);
    $statement->execute();
    $statement->close();
}

function performAdminLoginDummyPasswordCheck(string $password): void
{
    password_verify(
        $password,
        '$2y$10$qTHL3SGCpfEntjyyDRH6nerSTRM4Kvktu5jSndvw2MMhuAqX95VJ2'
    );
}
