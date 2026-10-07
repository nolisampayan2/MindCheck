<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth_bootstrap.php';
require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_quotes.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}

requireValidAdminCsrf($_POST['csrf_token'] ?? null);
$quoteId = parseAdminQuoteId($_POST['quote_id'] ?? null);
$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
$allowedActions = ['activate', 'deactivate', 'move_up', 'move_down'];
if ($quoteId === null || !in_array($action, $allowedActions, true)) {
    http_response_code(400);
    exit('The quote request could not be completed.');
}

$result = in_array($action, ['activate', 'deactivate'], true)
    ? setAdminQuoteActiveState($conn, $quoteId, $action)
    : moveAdminQuote($conn, $quoteId, $action === 'move_up' ? 'up' : 'down');
if (!$result['success']) {
    http_response_code($result['code'] === 'NOT_FOUND' ? 404 : 409);
    exit($result['code'] === 'LAST_ACTIVE'
        ? 'At least one active quote must remain.'
        : 'The quote request could not be completed.');
}

$message = str_starts_with($action, 'move_') ? 'quote_moved' : ($action === 'activate' ? 'quote_activated' : 'quote_deactivated');
header('Location: ' . adminUrl('content.php') . '?message=' . $message . '#motivational-quotes', true, 303);
exit;
