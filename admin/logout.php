<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_session.php';
startAdminSession();
require_once __DIR__ . '/includes/admin_csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}

requireValidAdminCsrf($_POST['csrf_token'] ?? null);
clearAdminSession();

header('Location: ' . adminUrl('login.php'), true, 303);
exit;
