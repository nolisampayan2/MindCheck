<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_bootstrap.php';
require_once __DIR__ . '/../includes/journal_drawing_service.php';

function drawingSaveExpectsJson(): bool
{
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    return is_string($accept) && str_contains(strtolower($accept), 'application/json');
}

function rejectDrawingSave(int $statusCode, string $message): never
{
    http_response_code($statusCode);
    header('Cache-Control: no-store');
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    if (drawingSaveExpectsJson()) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'ok' => false,
            'message' => $message,
        ], JSON_UNESCAPED_SLASHES);
    } else {
        header('Content-Type: text/plain; charset=UTF-8');
        echo $message;
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    rejectDrawingSave(405, 'Method Not Allowed');
}

$submittedCsrf = $_POST['csrf_token'] ?? null;
$sessionCsrf = $_SESSION['csrf_token'] ?? null;
if (
    !is_string($submittedCsrf)
    || !is_string($sessionCsrf)
    || !hash_equals($sessionCsrf, $submittedCsrf)
) {
    rejectDrawingSave(403, 'Invalid request token.');
}

rejectDrawingSave(410, 'Creating new drawing journals is no longer available.');

$submittedNonce = $_POST['submission_nonce'] ?? null;
$sessionNonce = $_SESSION['creative_journal_submission_nonce'] ?? null;
if (
    !is_string($submittedNonce)
    || !is_string($sessionNonce)
    || !hash_equals($sessionNonce, $submittedNonce)
) {
    rejectDrawingSave(409, 'This creative journal submission is no longer available.');
}

$backgroundKey = $_POST['background_key'] ?? null;
$allowedBackgrounds = ['plain', 'calm', 'ocean', 'blossom', 'dark', 'sunny'];
if (!is_string($backgroundKey) || !in_array($backgroundKey, $allowedBackgrounds, true)) {
    rejectDrawingSave(400, 'The selected creative background is invalid.');
}

$drawingUpload = $_FILES['drawing_png'] ?? null;
if (
    !is_array($drawingUpload)
    || ($drawingUpload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
    || !isset($drawingUpload['tmp_name'], $drawingUpload['size'])
    || !is_string($drawingUpload['tmp_name'])
    || !is_uploaded_file($drawingUpload['tmp_name'])
    || (int) $drawingUpload['size'] < 1
    || (int) $drawingUpload['size'] > JOURNAL_DRAWING_MAX_SOURCE_BYTES
) {
    rejectDrawingSave(400, 'The creative journal image is invalid.');
}

$userId = (int) $_SESSION['user_id'];

$preparedDrawing = null;
$transactionStarted = false;

try {
    $preparedDrawing = prepareValidatedJournalDrawing($drawingUpload['tmp_name']);
    $metadata = journalDrawingPublicMetadata($preparedDrawing);

    $conn->begin_transaction();
    $transactionStarted = true;

    $parent = $conn->prepare(
        "INSERT INTO journal_entries (
            user_id,
            prompt_id,
            entry_type,
            prompt,
            journal_text,
            mood,
            ai_emotion,
            ai_summary,
            ai_reflection,
            ai_analysis_status,
            ai_analyzed_at,
            ai_model,
            ai_prompt_version,
            theme,
            updated_at
         ) VALUES (
            ?, NULL, 'drawing', NULL, NULL, NULL,
            NULL, NULL, NULL, 'not_applicable',
            NULL, NULL, NULL, NULL, NULL
         )"
    );
    $parent->bind_param('i', $userId);
    $parent->execute();
    if ($parent->affected_rows !== 1) {
        throw new RuntimeException('Drawing parent insert failed.');
    }
    $journalId = (int) $conn->insert_id;
    $parent->close();

    $child = $conn->prepare(
        'INSERT INTO journal_drawings (
            journal_id,
            storage_name,
            mime_type,
            width,
            height,
            byte_size,
            background_key
         ) VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $storageName = $metadata['storage_name'];
    $mimeType = $metadata['mime_type'];
    $width = $metadata['width'];
    $height = $metadata['height'];
    $byteSize = $metadata['byte_size'];
    $child->bind_param(
        'issiiis',
        $journalId,
        $storageName,
        $mimeType,
        $width,
        $height,
        $byteSize,
        $backgroundKey
    );
    $child->execute();
    if ($child->affected_rows !== 1) {
        throw new RuntimeException('Drawing metadata insert failed.');
    }
    $child->close();

    finalizePreparedJournalDrawing($preparedDrawing);
    $conn->commit();
    $transactionStarted = false;

    unset($_SESSION['creative_journal_submission_nonce']);
    session_write_close();

    $redirectLocation = '../view_journal.php?id=' . $journalId;
    if (drawingSaveExpectsJson()) {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        echo json_encode([
            'ok' => true,
            'redirect' => $redirectLocation,
        ], JSON_UNESCAPED_SLASHES);
        exit;
    }

    header('Location: ' . $redirectLocation, true, 303);
    exit;
} catch (Throwable) {
    if ($transactionStarted) {
        $conn->rollback();
    }

    if (is_array($preparedDrawing)) {
        discardPreparedJournalDrawing($preparedDrawing);
    }

    rejectDrawingSave(500, 'Your creative journal could not be saved. Please try again.');
}
