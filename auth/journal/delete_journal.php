<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_bootstrap.php';
require_once __DIR__ . '/../includes/journal_drawing_service.php';

$userId = (int) $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method Not Allowed');
}

$submittedToken = $_POST['csrf_token'] ?? null;
$sessionToken = $_SESSION['csrf_token'] ?? null;

if (
    !is_string($submittedToken)
    || !is_string($sessionToken)
    || !hash_equals($sessionToken, $submittedToken)
) {
    http_response_code(403);
    exit('Invalid request token');
}

$rawJournalId = $_POST['journal_id'] ?? null;
if (!is_string($rawJournalId) || preg_match('/\A[1-9][0-9]*\z/D', $rawJournalId) !== 1) {
    http_response_code(400);
    exit('Invalid journal request');
}

$journalId = filter_var($rawJournalId, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
if ($journalId === false) {
    http_response_code(400);
    exit('Invalid journal request');
}

$allowedMoods = ['All', 'Happy', 'Sad', 'Anxious', 'Calm', 'Angry', 'Neutral'];
$allowedTypes = ['all', 'text', 'drawing'];
$returnPage = isset($_POST['return_page'])
    ? max(1, (int) $_POST['return_page'])
    : 1;
$returnType = isset($_POST['return_type']) && is_string($_POST['return_type'])
    ? strtolower($_POST['return_type'])
    : 'all';
$returnMood = isset($_POST['return_mood']) && is_string($_POST['return_mood'])
    ? $_POST['return_mood']
    : 'All';
$returnSearch = isset($_POST['return_search']) && is_string($_POST['return_search'])
    ? trim($_POST['return_search'])
    : '';

if (!in_array($returnMood, $allowedMoods, true)) {
    $returnMood = 'All';
}

if (!in_array($returnType, $allowedTypes, true)) {
    $returnType = 'all';
}

if ($returnType === 'drawing') {
    $returnMood = 'All';
    $returnSearch = '';
}

$historyQuery = http_build_query([
    'page' => $returnPage,
    'type' => $returnType,
    'mood' => $returnMood,
    'search' => $returnSearch,
], '', '&', PHP_QUERY_RFC3986);
$historyLocation = '../history.php?' . $historyQuery;

$originalPath = null;
$quarantinePath = null;
$transactionStarted = false;

try {
    $conn->begin_transaction();
    $transactionStarted = true;

    $select = $conn->prepare(
        "SELECT
            journal_entries.entry_type,
            journal_drawings.storage_name
         FROM journal_entries
         LEFT JOIN journal_drawings
            ON journal_drawings.journal_id = journal_entries.id
         WHERE journal_entries.id = ?
           AND journal_entries.user_id = ?
         LIMIT 1
         FOR UPDATE"
    );
    $select->bind_param('ii', $journalId, $userId);
    $select->execute();
    $result = $select->get_result();

    if ($result->num_rows !== 1) {
        $select->close();
        $conn->rollback();
        $transactionStarted = false;
        header('Location: ' . $historyLocation, true, 303);
        exit;
    }

    $journal = $result->fetch_assoc();
    $select->close();
    $isDrawing = ($journal['entry_type'] ?? 'text') === 'drawing';

    if ($isDrawing) {
        $storageName = $journal['storage_name'] ?? null;
        if (!is_string($storageName) || !isValidJournalDrawingStorageName($storageName)) {
            throw new RuntimeException('Drawing metadata is inconsistent.');
        }

        $originalPath = resolveStoredJournalDrawing($storageName);
        $storageDirectory = journalDrawingStorageDirectory();

        do {
            $quarantinePath = $storageDirectory . DIRECTORY_SEPARATOR
                . '.quarantine-' . bin2hex(random_bytes(32)) . '.png';
        } while (file_exists($quarantinePath));

        if (!rename($originalPath, $quarantinePath)) {
            throw new RuntimeException('Drawing quarantine failed.');
        }
    } elseif ($journal['storage_name'] !== null) {
        throw new RuntimeException('Journal metadata is inconsistent.');
    }

    $delete = $conn->prepare(
        'DELETE FROM journal_entries
         WHERE id = ? AND user_id = ?'
    );
    $delete->bind_param('ii', $journalId, $userId);
    $delete->execute();
    $deleted = $delete->affected_rows === 1;
    $delete->close();

    if (!$deleted) {
        throw new RuntimeException('Journal deletion failed.');
    }

    $conn->commit();
    $transactionStarted = false;

    if (is_string($quarantinePath) && is_file($quarantinePath)) {
        @unlink($quarantinePath);
    }
} catch (Throwable) {
    if ($transactionStarted) {
        $conn->rollback();
    }

    if (
        is_string($quarantinePath)
        && is_file($quarantinePath)
        && is_string($originalPath)
        && !file_exists($originalPath)
    ) {
        @rename($quarantinePath, $originalPath);
    }

    http_response_code(409);
    exit('The journal could not be deleted.');
}

header('Location: ' . $historyLocation, true, 303);
exit;
