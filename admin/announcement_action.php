<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth_bootstrap.php';
require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_announcements.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}

requireValidAdminCsrf($_POST['csrf_token'] ?? null);

$announcementId = parseAdminAnnouncementId($_POST['announcement_id'] ?? null);
$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
$allowedActions = ['publish', 'unpublish', 'archive', 'restore'];

if ($announcementId === null || !in_array($action, $allowedActions, true)) {
    http_response_code(400);
    exit('The announcement request could not be completed.');
}

try {
    $result = transitionAdminAnnouncement($conn, $announcementId, $action);
} catch (Throwable $exception) {
    http_response_code(500);
    exit('The announcement request could not be completed.');
}

if (!$result['success']) {
    http_response_code(in_array($result['code'], ['NOT_FOUND', 'INVALID_ID'], true) ? 404 : 409);
    exit('The announcement request could not be completed.');
}

$messages = [
    'publish' => 'published',
    'unpublish' => 'unpublished',
    'archive' => 'archived',
    'restore' => 'restored',
];

header('Location: ' . adminUrl('announcements.php') . '?message=' . $messages[$action], true, 303);
exit;
