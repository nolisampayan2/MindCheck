<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/admin_auth_bootstrap.php';
require_once dirname(__DIR__) . '/includes/admin_csrf.php';
require_once dirname(__DIR__) . '/includes/admin_test_journals.php';

const ADMIN_TEST_JOURNAL_DELETE_NONCES_KEY = 'admin_test_journal_delete_nonces';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}

requireValidAdminCsrf($_POST['csrf_token'] ?? null);
$journalId = parseAdminTestJournalId($_POST['journal_id'] ?? null);
$nonces = $_SESSION[ADMIN_TEST_JOURNAL_DELETE_NONCES_KEY] ?? [];
$storedNonce = is_array($nonces) && $journalId !== null
    ? ($nonces[(string)$journalId] ?? null)
    : null;
$submittedNonce = $_POST['submission_nonce'] ?? null;

if ($journalId === null
    || !is_string($storedNonce)
    || !is_string($submittedNonce)
    || !hash_equals($storedNonce, $submittedNonce)) {
    http_response_code(409);
    exit('This delete request is invalid or has already been used.');
}

unset($nonces[(string)$journalId]);
$_SESSION[ADMIN_TEST_JOURNAL_DELETE_NONCES_KEY] = $nonces;

try {
    if (!deleteOwnedAdminTestJournal($conn, $admin, $journalId)) {
        http_response_code(404);
        exit('The test journal was not found or is no longer available.');
    }
} catch (Throwable) {
    error_log('MindCheck Admin Testing Mode journal deletion failed.');
    http_response_code(503);
    exit('The test journal could not be deleted. Please try again.');
}

$_SESSION['admin_test_journal_deleted'] = true;
header('Location: ' . adminUrl('testing/index.php?page=1'), true, 303);
exit;
