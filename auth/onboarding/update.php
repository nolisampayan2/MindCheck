<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_bootstrap.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

function onboardingResponse(int $status, bool $success, string $message): void
{
    http_response_code($status);
    echo json_encode([
        'success' => $success,
        'message' => $message,
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    onboardingResponse(405, false, 'Method Not Allowed');
}

$submittedToken = $_POST['csrf_token'] ?? null;
$sessionToken = $_SESSION['student_onboarding_csrf_token'] ?? null;

if (
    !is_string($submittedToken)
    || !is_string($sessionToken)
    || !hash_equals($sessionToken, $submittedToken)
) {
    onboardingResponse(403, false, 'Your session could not be verified. Refresh the Dashboard and try again.');
}

$action = $_POST['action'] ?? null;
$version = $_POST['version'] ?? null;

if (
    !is_string($action)
    || !in_array($action, ['finish', 'skip'], true)
    || !is_string($version)
    || $version !== '1'
) {
    onboardingResponse(400, false, 'Invalid onboarding request.');
}

$userId = (int) $_SESSION['user_id'];
$onboardingVersion = 1;

try {
    $statement = $conn->prepare(
        'UPDATE users
         SET student_onboarding_version = GREATEST(student_onboarding_version, ?)
         WHERE user_id = ?'
    );
    $statement->bind_param('ii', $onboardingVersion, $userId);
    $statement->execute();
    $statement->close();
} catch (Throwable $exception) {
    onboardingResponse(503, false, 'MindCheck could not save your choice yet. Please try again.');
}

onboardingResponse(200, true, 'Your onboarding choice was saved.');
