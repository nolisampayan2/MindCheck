<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth_bootstrap.php';
requireSuperAdmin($admin);
require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_accounts.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}

requireValidAdminCsrf($_POST['csrf_token'] ?? null);

$targetAdminId = parseAdminAccountId($_POST['target_admin_id'] ?? null);
$action = $_POST['action'] ?? null;

if ($targetAdminId === null || !isAdminAccountAction($action)) {
    http_response_code(400);
    exit('The administrator request could not be completed.');
}

try {
    $result = transitionAdminAccount(
        $conn,
        (int)$admin['admin_id'],
        $targetAdminId,
        (string)$action
    );
} catch (Throwable $exception) {
    http_response_code(500);
    exit('The administrator request could not be completed.');
}

if (!$result['success']) {
    $code = $result['code'];

    if ($code === 'ACTOR_FORBIDDEN') {
        http_response_code(403);
        exit('You are not authorized to complete this request.');
    }

    if ($code === 'NOT_FOUND') {
        http_response_code(404);
        exit('The administrator account could not be found.');
    }

    if ($code === 'SELF_MODIFICATION') {
        http_response_code(409);
        exit('You cannot change your own role or account status.');
    }

    if ($code === 'FINAL_ACTIVE_SUPER_ADMIN') {
        http_response_code(409);
        exit('At least one active Super Admin must remain.');
    }

    if ($code === 'LOCK_CONFLICT') {
        http_response_code(409);
        exit('The administrator account changed concurrently. Please try again.');
    }

    http_response_code($code === 'INVALID_REQUEST' ? 400 : 409);
    exit('The administrator account changed before this request completed. Please review it and try again.');
}

$successCodes = [
    'PROMOTED' => 'promoted',
    'DEMOTED' => 'demoted',
    'DEACTIVATED' => 'deactivated',
    'REACTIVATED' => 'reactivated',
];
$flashCode = $successCodes[$result['code']] ?? null;

if ($flashCode === null) {
    http_response_code(500);
    exit('The administrator request could not be completed.');
}

$_SESSION['admin_account_action_flash'] = $flashCode;
header('Location: ' . adminUrl('admins.php'), true, 303);
exit;
