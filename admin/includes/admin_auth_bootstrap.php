<?php
declare(strict_types=1);

require_once __DIR__ . '/admin_session.php';
startAdminSession();
require_once __DIR__ . '/admin_authorization.php';

require_once dirname(__DIR__, 2) . '/database/connection.php';

$adminId = $_SESSION['admin_id'] ?? null;
$sessionStartedAt = $_SESSION['admin_session_started_at'] ?? null;
$lastActivityAt = $_SESSION['admin_last_activity_at'] ?? null;
$sessionAuthVersion = $_SESSION['admin_auth_version'] ?? null;
$now = time();

$sessionIsValid = is_int($adminId)
    && $adminId > 0
    && is_int($sessionStartedAt)
    && is_int($lastActivityAt)
    && is_int($sessionAuthVersion)
    && $sessionAuthVersion > 0
    && ($now - $sessionStartedAt) <= ADMIN_ABSOLUTE_TIMEOUT_SECONDS
    && ($now - $lastActivityAt) <= ADMIN_IDLE_TIMEOUT_SECONDS;

if (!$sessionIsValid) {
    clearAdminSession();
    header('Location: ' . adminUrl('login.php'), true, 303);
    exit;
}

$stmt = $conn->prepare(
    "SELECT admin_id, full_name, email, role, account_status, auth_version
     FROM admin_accounts
     WHERE admin_id = ?
     LIMIT 1"
);
$stmt->bind_param('i', $adminId);
$stmt->execute();
$result = $stmt->get_result();
$admin = $result->fetch_assoc();
$stmt->close();

$databaseAuthVersion = is_array($admin)
    ? filter_var($admin['auth_version'] ?? null, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ])
    : false;

if (!$admin
    || $admin['account_status'] !== 'active'
    || $databaseAuthVersion === false
    || (int)$databaseAuthVersion !== $sessionAuthVersion) {
    clearAdminSession();
    header('Location: ' . adminUrl('login.php'), true, 303);
    exit;
}

$admin['role'] = normalizeAdminRole($admin['role'] ?? null);

$_SESSION['admin_id'] = (int)$admin['admin_id'];
$_SESSION['admin_name'] = $admin['full_name'];
$_SESSION['admin_email'] = $admin['email'];
$_SESSION['admin_role'] = $admin['role'];
$_SESSION['admin_last_activity_at'] = $now;
