<?php
declare(strict_types=1);

const JOURNAL_SAFETY_LIFECYCLE_CLASSIFICATIONS = [
    'no_concern',
    'potential_distress',
    'potential_self_harm',
];

const JOURNAL_SAFETY_LIFECYCLE_ERROR_CODES = [
    'SAFETY_DISABLED',
    'NOT_CONFIGURED',
    'INVALID_INPUT',
    'PROVIDER_ERROR',
    'TIMEOUT',
    'RATE_LIMIT',
    'INVALID_JSON',
    'INVALID_STRUCTURE',
    'INVALID_CLASSIFICATION',
    'OUTPUT_TOO_LONG',
];

function journalSafetyTextHash(string $journalText): string
{
    return hash('sha256', $journalText);
}

/**
 * Creates a new immutable screening generation and makes it current without
 * owning the caller's transaction. Creation/edit callers must first insert or
 * update the journal row in the same transaction; that journal-row lock
 * serializes competing edits before this function switches the pointer.
 *
 * Provider persistence never switches the pointer. Its guarded UPDATE must
 * match both this returned screening_id and the current pointer, so a delayed
 * response for an older generation becomes a no-op.
 */
function establishJournalSafetyState(
    mysqli $conn,
    int $journalId,
    int $userId,
    string $journalText,
    bool $enabled
): array {
    if ($journalId <= 0 || $userId <= 0) {
        return journalSafetyLifecycleResult('invalid_input');
    }

    $status = $enabled ? 'pending' : 'disabled';
    $textHash = journalSafetyTextHash($journalText);

    try {
        $stmt = $conn->prepare(
            "INSERT INTO journal_safety_screenings
                (journal_id, screening_status, classification, text_hash,
                 error_code, screened_at, model, prompt_version, updated_at)
             SELECT id, ?, NULL, ?, NULL, NULL, NULL, NULL, NOW()
             FROM journal_entries
             WHERE id = ?
               AND user_id = ?
               AND BINARY entry_type = 'text'
               AND BINARY journal_text = BINARY ?"
        );
        if ($stmt === false) {
            return journalSafetyLifecycleResult('database_failure');
        }

        $stmt->bind_param('ssiis', $status, $textHash, $journalId, $userId, $journalText);
        $executed = $stmt->execute();
        $inserted = $executed && $stmt->affected_rows === 1;
        $screeningId = $inserted ? (int)$conn->insert_id : 0;
        $stmt->close();

        if (!$inserted || $screeningId <= 0) {
            return journalSafetyLifecycleResult('database_failure');
        }

        $current = $conn->prepare(
            "INSERT INTO journal_safety_current_generations (journal_id, screening_id)
             VALUES (?, ?)
             ON DUPLICATE KEY UPDATE screening_id = VALUES(screening_id)"
        );
        if ($current === false) {
            return journalSafetyLifecycleResult('database_failure');
        }
        $current->bind_param('ii', $journalId, $screeningId);
        $currentPersisted = $current->execute() && $current->affected_rows >= 1;
        $current->close();
        if (!$currentPersisted) {
            return journalSafetyLifecycleResult('database_failure');
        }

        if (!journalSafetyStateMatches(
            $conn,
            $screeningId,
            $journalId,
            $userId,
            $journalText,
            $status,
            $textHash
        )) {
            return journalSafetyLifecycleResult('not_persisted');
        }

        return journalSafetyLifecycleResult('persisted', $screeningId);
    } catch (Throwable) {
        return journalSafetyLifecycleResult('database_failure');
    }
}

function persistJournalSafetySuccess(
    mysqli $conn,
    int $screeningId,
    int $journalId,
    int $userId,
    string $journalText,
    string $textHash,
    string $classification,
    string $model,
    string $promptVersion
): array {
    if (
        $screeningId <= 0
        || $journalId <= 0
        || $userId <= 0
        || !hash_equals(journalSafetyTextHash($journalText), $textHash)
        || !in_array($classification, JOURNAL_SAFETY_LIFECYCLE_CLASSIFICATIONS, true)
        || !journalSafetyValidProvenance($model, 64)
        || !journalSafetyValidProvenance($promptVersion, 32)
    ) {
        return journalSafetyLifecycleResult('invalid_input');
    }

    try {
        $stmt = $conn->prepare(
            "UPDATE journal_safety_screenings AS safety
             INNER JOIN journal_safety_current_generations AS current_generation
                ON current_generation.journal_id = safety.journal_id
               AND current_generation.screening_id = safety.screening_id
             INNER JOIN journal_entries AS journal
                ON journal.id = safety.journal_id
             SET safety.screening_status = 'complete',
                 safety.classification = ?,
                 safety.error_code = NULL,
                 safety.screened_at = NOW(),
                 safety.model = ?,
                 safety.prompt_version = ?,
                 safety.updated_at = NOW()
             WHERE safety.screening_id = ?
               AND safety.journal_id = ?
               AND journal.user_id = ?
               AND BINARY journal.entry_type = 'text'
               AND BINARY journal.journal_text = BINARY ?
               AND BINARY safety.screening_status = 'pending'
               AND BINARY safety.text_hash = BINARY ?"
        );
        if ($stmt === false) {
            return journalSafetyLifecycleResult('database_failure');
        }

        $stmt->bind_param(
            'sssiiiss',
            $classification,
            $model,
            $promptVersion,
            $screeningId,
            $journalId,
            $userId,
            $journalText,
            $textHash
        );
        $persisted = $stmt->execute() && $stmt->affected_rows === 1;
        $stmt->close();

        return journalSafetyLifecycleResult($persisted ? 'persisted' : 'not_persisted');
    } catch (Throwable) {
        return journalSafetyLifecycleResult('database_failure');
    }
}

function persistJournalSafetyFailure(
    mysqli $conn,
    int $screeningId,
    int $journalId,
    int $userId,
    string $journalText,
    string $textHash,
    string $errorCode,
    ?string $model,
    ?string $promptVersion
): array {
    if (
        $screeningId <= 0
        || $journalId <= 0
        || $userId <= 0
        || !hash_equals(journalSafetyTextHash($journalText), $textHash)
    ) {
        return journalSafetyLifecycleResult('invalid_input');
    }

    $normalizedErrorCode = in_array(
        $errorCode,
        JOURNAL_SAFETY_LIFECYCLE_ERROR_CODES,
        true
    ) ? $errorCode : 'PROVIDER_ERROR';
    $normalizedModel = journalSafetyNormalizedProvenance($model, 64);
    $normalizedPromptVersion = journalSafetyNormalizedProvenance($promptVersion, 32);

    try {
        $stmt = $conn->prepare(
            "UPDATE journal_safety_screenings AS safety
             INNER JOIN journal_safety_current_generations AS current_generation
                ON current_generation.journal_id = safety.journal_id
               AND current_generation.screening_id = safety.screening_id
             INNER JOIN journal_entries AS journal
                ON journal.id = safety.journal_id
             SET safety.screening_status = 'failed',
                 safety.classification = NULL,
                 safety.error_code = ?,
                 safety.screened_at = NULL,
                 safety.model = ?,
                 safety.prompt_version = ?,
                 safety.updated_at = NOW()
             WHERE safety.screening_id = ?
               AND safety.journal_id = ?
               AND journal.user_id = ?
               AND BINARY journal.entry_type = 'text'
               AND BINARY journal.journal_text = BINARY ?
               AND BINARY safety.screening_status = 'pending'
               AND BINARY safety.text_hash = BINARY ?"
        );
        if ($stmt === false) {
            return journalSafetyLifecycleResult('database_failure');
        }

        $stmt->bind_param(
            'sssiiiss',
            $normalizedErrorCode,
            $normalizedModel,
            $normalizedPromptVersion,
            $screeningId,
            $journalId,
            $userId,
            $journalText,
            $textHash
        );
        $persisted = $stmt->execute() && $stmt->affected_rows === 1;
        $stmt->close();

        return journalSafetyLifecycleResult($persisted ? 'persisted' : 'not_persisted');
    } catch (Throwable) {
        return journalSafetyLifecycleResult('database_failure');
    }
}

function journalSafetyStateMatches(
    mysqli $conn,
    int $screeningId,
    int $journalId,
    int $userId,
    string $journalText,
    string $status,
    string $textHash
): bool {
    $stmt = $conn->prepare(
        "SELECT 1
         FROM journal_safety_screenings AS safety
         INNER JOIN journal_safety_current_generations AS current_generation
            ON current_generation.journal_id = safety.journal_id
           AND current_generation.screening_id = safety.screening_id
         INNER JOIN journal_entries AS journal
            ON journal.id = safety.journal_id
         WHERE safety.screening_id = ?
           AND safety.journal_id = ?
           AND journal.user_id = ?
           AND BINARY journal.entry_type = 'text'
           AND BINARY journal.journal_text = BINARY ?
           AND BINARY safety.screening_status = BINARY ?
           AND BINARY safety.text_hash = BINARY ?
           AND safety.classification IS NULL
           AND safety.error_code IS NULL
           AND safety.screened_at IS NULL
           AND safety.model IS NULL
           AND safety.prompt_version IS NULL
         LIMIT 1"
    );
    if ($stmt === false) {
        return false;
    }

    $stmt->bind_param('iiisss', $screeningId, $journalId, $userId, $journalText, $status, $textHash);
    $stmt->execute();
    $result = $stmt->get_result();
    $matches = $result->num_rows === 1;
    $stmt->close();

    return $matches;
}

function journalSafetyValidProvenance(string $value, int $maximumLength): bool
{
    return trim($value) !== ''
        && mb_check_encoding($value, 'UTF-8')
        && mb_strlen($value, 'UTF-8') <= $maximumLength
        && preg_match('/[\x00-\x1F\x7F]/u', $value) !== 1;
}

function journalSafetyNormalizedProvenance(?string $value, int $maximumLength): ?string
{
    if ($value === null || !journalSafetyValidProvenance($value, $maximumLength)) {
        return null;
    }

    return $value;
}

function journalSafetyLifecycleResult(string $result, ?int $screeningId = null): array
{
    return [
        'ok' => $result === 'persisted',
        'result' => $result,
        'screening_id' => $screeningId,
    ];
}
