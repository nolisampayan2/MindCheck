<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth_bootstrap.php';
requireSuperAdmin($admin);
require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_users.php';
require_once __DIR__ . '/includes/student_account_control.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}

requireValidAdminCsrf($_POST['csrf_token'] ?? null);

$targetUserId = parseAdminStudentUserId($_POST['target_user_id'] ?? null);
$controlVersion = parseStudentAccountControlVersion(
    $_POST['account_control_version'] ?? null
);
$action = $_POST['action'] ?? null;

if ($targetUserId === null
    || $controlVersion === null
    || !isStudentAccountControlAction($action)) {
    http_response_code(400);
    exit('The student account request could not be completed.');
}

$returnParameters = normalizeAdminUserListParameters($_POST);
$detailUrl = adminUrl('user.php') . '?' . http_build_query([
    'id' => $targetUserId,
] + $returnParameters);

$result = match ($action) {
    STUDENT_ACCOUNT_CONTROL_RECOVERY => initiateAdminStudentPasswordRecovery(
        $conn,
        (int)$admin['admin_id'],
        $targetUserId,
        $controlVersion,
        $_SERVER
    ),
    STUDENT_ACCOUNT_CONTROL_EMAIL => correctStudentRegisteredEmail(
        $conn,
        (int)$admin['admin_id'],
        $targetUserId,
        $controlVersion,
        $_POST['replacement_email'] ?? null
    ),
    STUDENT_ACCOUNT_CONTROL_SECURITY_RECOVERY_RESET => resetStudentSecurityRecovery(
        $conn,
        (int)$admin['admin_id'],
        $targetUserId,
        $controlVersion
    ),
    default => performStudentAccountControl(
        $conn,
        (int)$admin['admin_id'],
        $targetUserId,
        $controlVersion,
        (string)$action
    ),
};

if ($result['success']) {
    $_SESSION['student_account_control_flash'] = match ($action) {
        STUDENT_ACCOUNT_CONTROL_DISABLE => 'disabled',
        STUDENT_ACCOUNT_CONTROL_REACTIVATE => 'reactivated',
        STUDENT_ACCOUNT_CONTROL_REVOKE => 'revoked',
        STUDENT_ACCOUNT_CONTROL_RECOVERY => 'recovery_initiated',
        STUDENT_ACCOUNT_CONTROL_EMAIL => 'email_corrected',
        STUDENT_ACCOUNT_CONTROL_SECURITY_RECOVERY_RESET => 'security_recovery_reset',
    };
} else {
    $_SESSION['student_account_control_flash'] = match ($result['code']) {
        STUDENT_ACCOUNT_CONTROL_STALE,
        STUDENT_ACCOUNT_CONTROL_INVALID_TRANSITION => 'stale',
        STUDENT_ACCOUNT_CONTROL_NOT_FOUND => 'not_found',
        STUDENT_ACCOUNT_CONTROL_RATE_LIMITED => 'recovery_limited',
        STUDENT_ACCOUNT_CONTROL_DELIVERY_FAILED => 'recovery_failed',
        STUDENT_ACCOUNT_CONTROL_INVALID_EMAIL => 'invalid_email',
        STUDENT_ACCOUNT_CONTROL_DUPLICATE_EMAIL => 'duplicate_email',
        STUDENT_ACCOUNT_CONTROL_UNCHANGED => 'unchanged_email',
        STUDENT_ACCOUNT_CONTROL_ALREADY_RESET => 'security_recovery_already_reset',
        default => 'failed',
    };
}

header('Location: ' . $detailUrl, true, 303);
exit;
