<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth_bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}

requireSuperAdmin($admin);
require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_journals.php';
require_once __DIR__ . '/includes/journal_safety_human_review.php';

requireValidAdminCsrf($_POST['csrf_token'] ?? null);

$screeningId = parseAdminSafetyScreeningId($_POST['screening_id'] ?? null);
$expectedVersion = parseAdminSafetyReviewExpectedVersion($_POST['expected_version'] ?? null);
$targetStatus = $_POST['target_status'] ?? null;
if ($screeningId === null
    || $expectedVersion === null
    || !is_string($targetStatus)
    || !in_array($targetStatus, [JOURNAL_SAFETY_REVIEW_ONGOING, JOURNAL_SAFETY_REVIEW_CLOSED], true)) {
    http_response_code(400);
    exit('The Human Follow-up request could not be completed.');
}

$journalStatement = $conn->prepare(
    'SELECT journal_id FROM journal_safety_screenings WHERE screening_id = ? LIMIT 1'
);
$journalStatement->bind_param('i', $screeningId);
$journalStatement->execute();
$journalRow = $journalStatement->get_result()->fetch_assoc();
$journalStatement->close();
$journalId = is_array($journalRow) ? (int)$journalRow['journal_id'] : null;

$result = transitionJournalSafetyHumanReview(
    $conn,
    (int)$admin['admin_id'],
    $screeningId,
    $expectedVersion,
    $targetStatus
);

if ($result['success'] === true) {
    $_SESSION['journal_safety_follow_up_flash'] = $targetStatus === JOURNAL_SAFETY_REVIEW_ONGOING
        ? 'started'
        : 'closed';
} else {
    $_SESSION['journal_safety_follow_up_flash'] = match ($result['code']) {
        JOURNAL_SAFETY_REVIEW_VERSION_CONFLICT => 'stale',
        JOURNAL_SAFETY_REVIEW_NOT_ACTIONABLE,
        JOURNAL_SAFETY_REVIEW_UNSUPPORTED_TRANSITION => 'unavailable',
        JOURNAL_SAFETY_REVIEW_ACTOR_FORBIDDEN => 'forbidden',
        default => 'failed',
    };
}

if ($journalId === null || $journalId < 1) {
    unset($_SESSION['journal_safety_follow_up_flash']);
    http_response_code($result['code'] === JOURNAL_SAFETY_REVIEW_ACTOR_FORBIDDEN ? 403 : 409);
    exit('The Human Follow-up request could not be completed.');
}

$returnParameters = normalizeAdminJournalListParameters($_POST);
$location = adminUrl('journal.php') . '?' . http_build_query([
    'id' => $journalId,
    'search' => $returnParameters['search'],
    'emotion' => $returnParameters['emotion'],
    'status' => $returnParameters['status'],
    'safety' => $returnParameters['safety'],
    'follow_up' => $returnParameters['follow_up'],
    'sort' => $returnParameters['sort'],
    'page' => $returnParameters['page'],
], '', '&', PHP_QUERY_RFC3986);

header('Location: ' . $location, true, 303);
exit;
