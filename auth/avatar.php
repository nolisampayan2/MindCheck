<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth_bootstrap.php';
require_once __DIR__ . '/includes/avatar_storage.php';

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}

$userId = (int) $_SESSION['user_id'];
$statement = $conn->prepare('SELECT profile_image FROM users WHERE user_id = ? LIMIT 1');
$statement->bind_param('i', $userId);
$statement->execute();
$row = $statement->get_result()->fetch_assoc();
$statement->close();

$reference = is_array($row) && is_string($row['profile_image'] ?? null)
    ? $row['profile_image']
    : '';

try {
    $avatar = $reference === '' ? null : resolveStudentAvatar($reference);
} catch (Throwable $exception) {
    error_log('MindCheck avatar delivery failed.');
    $avatar = null;
}

if ($avatar === null) {
    http_response_code(404);
    header('Cache-Control: private, no-store');
    exit;
}

$etag = '"' . hash('sha256', $reference) . '"';
header('ETag: ' . $etag);
header('Cache-Control: private, no-cache, must-revalidate');
header('Content-Disposition: inline');
header('X-Content-Type-Options: nosniff');

$ifNoneMatch = $_SERVER['HTTP_IF_NONE_MATCH'] ?? null;
if (is_string($ifNoneMatch)) {
    $validators = array_map('trim', explode(',', $ifNoneMatch));
    if (
        in_array('*', $validators, true)
        || in_array($etag, $validators, true)
        || in_array('W/' . $etag, $validators, true)
    ) {
        http_response_code(304);
        exit;
    }
}

header('Content-Type: ' . $avatar['mime_type']);
$avatarSize = filesize($avatar['path']);
if ($avatarSize !== false) {
    header('Content-Length: ' . (string) $avatarSize);
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    readfile($avatar['path']);
}
