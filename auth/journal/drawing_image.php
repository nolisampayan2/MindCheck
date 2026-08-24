<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth_bootstrap.php';
require_once dirname(__DIR__) . '/includes/journal_drawing_service.php';

function drawingImageNotFound(): void
{
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    echo 'Drawing not found.';
    exit;
}

$rawJournalId = $_GET['journal_id'] ?? null;
if (!is_string($rawJournalId) || preg_match('/\A[1-9][0-9]*\z/D', $rawJournalId) !== 1) {
    drawingImageNotFound();
}

$journalId = filter_var($rawJournalId, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
if ($journalId === false) {
    drawingImageNotFound();
}

$downloadRequested = isset($_GET['download']) && $_GET['download'] === '1';

$userId = (int) $_SESSION['user_id'];
$stmt = $conn->prepare(
    "SELECT
        journal_drawings.storage_name,
        journal_entries.created_at
     FROM journal_entries
     INNER JOIN journal_drawings
        ON journal_drawings.journal_id = journal_entries.id
     WHERE journal_entries.id = ?
       AND journal_entries.user_id = ?
       AND BINARY journal_entries.entry_type = 'drawing'
     LIMIT 1"
);
$stmt->bind_param('ii', $journalId, $userId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows !== 1) {
    $stmt->close();
    drawingImageNotFound();
}

$drawing = $result->fetch_assoc();
$stmt->close();

try {
    $path = resolveStoredJournalDrawing((string) $drawing['storage_name']);
} catch (JournalDrawingStorageException) {
    drawingImageNotFound();
}

$byteSize = filesize($path);
if ($byteSize === false) {
    drawingImageNotFound();
}

header('Content-Type: image/png');
header('Content-Length: ' . $byteSize);
if ($downloadRequested) {
    $createdTimestamp = strtotime((string) $drawing['created_at']);
    $drawingDate = $createdTimestamp === false ? date('Y-m-d') : date('Y-m-d', $createdTimestamp);
    header('Content-Disposition: attachment; filename="mindcheck-drawing-' . $drawingDate . '.png"');
} else {
    header('Content-Disposition: inline');
}
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (readfile($path) === false) {
    exit;
}
