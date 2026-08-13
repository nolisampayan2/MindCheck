<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth_bootstrap.php';
require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_content.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}

requireValidAdminCsrf($_POST['csrf_token'] ?? null);
$promptId = parseAdminPromptId($_POST['prompt_id'] ?? null);
$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
$allowedActions = ['activate', 'deactivate', 'move_up', 'move_down'];

if ($promptId === null || !in_array($action, $allowedActions, true)) {
    http_response_code(400);
    exit('The prompt request could not be completed.');
}

$result = in_array($action, ['activate', 'deactivate'], true)
    ? setAdminPromptActiveState($conn, $promptId, $action)
    : moveAdminPrompt($conn, $promptId, $action === 'move_up' ? 'up' : 'down');

if (!$result['success']) {
    $code = $result['code'];
    http_response_code(in_array($code, ['NOT_FOUND', 'INVALID_ID'], true) ? 404 : 409);
    exit($code === 'LAST_ACTIVE'
        ? 'At least one active prompt must remain.'
        : 'The prompt request could not be completed.');
}

$message = in_array($action, ['move_up', 'move_down'], true) ? 'moved' : ($action === 'activate' ? 'activated' : 'deactivated');
header('Location: ' . adminUrl('content.php') . '?message=' . $message, true, 303);
exit;
