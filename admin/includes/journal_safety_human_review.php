<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/auth/includes/journal_safety_lifecycle.php';

const JOURNAL_SAFETY_REVIEW_ONGOING = 'ongoing';
const JOURNAL_SAFETY_REVIEW_CLOSED = 'closed';

const JOURNAL_SAFETY_REVIEW_SUCCESS = 'success';
const JOURNAL_SAFETY_REVIEW_INVALID_REQUEST = 'invalid_request';
const JOURNAL_SAFETY_REVIEW_ACTOR_FORBIDDEN = 'actor_forbidden';
const JOURNAL_SAFETY_REVIEW_NOT_ACTIONABLE = 'screening_not_actionable';
const JOURNAL_SAFETY_REVIEW_VERSION_CONFLICT = 'version_conflict';
const JOURNAL_SAFETY_REVIEW_UNSUPPORTED_TRANSITION = 'unsupported_transition';
const JOURNAL_SAFETY_REVIEW_DATABASE_FAILURE = 'database_failure';

function journalSafetyReviewFailure(string $code): array
{
    return ['success' => false, 'code' => $code];
}

function journalSafetyReviewSuccess(int $reviewId, string $status, int $version): array
{
    return [
        'success' => true,
        'code' => JOURNAL_SAFETY_REVIEW_SUCCESS,
        'review_id' => $reviewId,
        'status' => $status,
        'version' => $version,
    ];
}

function journalSafetyReviewTimestampIsValid(mixed $value): bool
{
    if (!is_string($value)) {
        return false;
    }

    $timestamp = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);
    $errors = DateTimeImmutable::getLastErrors();
    return $timestamp !== false
        && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
        && $timestamp->format('Y-m-d H:i:s') === $value;
}

function journalSafetyReviewScreeningIsActionable(array $screening): bool
{
    $journalText = $screening['journal_text'] ?? null;
    $textHash = $screening['text_hash'] ?? null;
    $model = $screening['model'] ?? null;
    $promptVersion = $screening['prompt_version'] ?? null;

    return ($screening['entry_type'] ?? null) === 'text'
        && ($screening['screening_status'] ?? null) === 'complete'
        && in_array(
            $screening['classification'] ?? null,
            ['potential_distress', 'potential_self_harm'],
            true
        )
        && is_string($journalText)
        && is_string($textHash)
        && preg_match('/\A[a-f0-9]{64}\z/D', $textHash) === 1
        && hash_equals($textHash, journalSafetyTextHash($journalText))
        && ($screening['error_code'] ?? null) === null
        && journalSafetyReviewTimestampIsValid($screening['screened_at'] ?? null)
        && is_string($model)
        && journalSafetyValidProvenance($model, 64)
        && is_string($promptVersion)
        && journalSafetyValidProvenance($promptVersion, 32);
}

function recordJournalSafetyReviewEvent(
    mysqli $conn,
    int $reviewId,
    int $screeningId,
    int $actorAdminId,
    string $actorRole,
    ?string $fromStatus,
    string $toStatus,
    int $reviewVersion
): bool {
    $statement = $conn->prepare(
        'INSERT INTO journal_safety_human_review_events
            (review_id, screening_id, actor_admin_id, actor_role,
             from_status, to_status, review_version)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    if ($statement === false) {
        return false;
    }

    $statement->bind_param(
        'iiisssi',
        $reviewId,
        $screeningId,
        $actorAdminId,
        $actorRole,
        $fromStatus,
        $toStatus,
        $reviewVersion
    );
    $inserted = $statement->execute() && $statement->affected_rows === 1;
    $statement->close();
    return $inserted;
}

/**
 * Applies one approved Human Follow-up transition.
 *
 * Lock order is actor, journal, exact current screening relationship, review.
 * Student journal edits already lock the journal before switching the current
 * screening pointer, so a racing review can only validate the old generation
 * before the edit or the new generation after it, never a mixed state.
 *
 * expectedVersion is zero when no review exists and the exact positive version
 * for an existing review. The optional event writer is a QA failure-injection
 * seam; production callers must omit it.
 */
function transitionJournalSafetyHumanReview(
    mysqli $conn,
    int $actorAdminId,
    int $screeningId,
    int $expectedVersion,
    string $targetStatus,
    ?callable $eventWriter = null
): array {
    if ($actorAdminId < 1
        || $screeningId < 1
        || $expectedVersion < 0
        || !in_array(
            $targetStatus,
            [JOURNAL_SAFETY_REVIEW_ONGOING, JOURNAL_SAFETY_REVIEW_CLOSED],
            true
        )) {
        return journalSafetyReviewFailure(JOURNAL_SAFETY_REVIEW_INVALID_REQUEST);
    }

    $transactionStarted = false;
    try {
        if (!$conn->begin_transaction()) {
            return journalSafetyReviewFailure(JOURNAL_SAFETY_REVIEW_DATABASE_FAILURE);
        }
        $transactionStarted = true;

        $actorStatement = $conn->prepare(
            "SELECT role
             FROM admin_accounts
             WHERE admin_id = ?
               AND BINARY account_status = 'active'
               AND BINARY role = 'super_admin'
             LIMIT 1
             FOR UPDATE"
        );
        if ($actorStatement === false) {
            throw new RuntimeException('Actor lookup could not be prepared.');
        }
        $actorStatement->bind_param('i', $actorAdminId);
        $actorStatement->execute();
        $actor = $actorStatement->get_result()->fetch_assoc();
        $actorStatement->close();
        if (!is_array($actor)) {
            $conn->rollback();
            return journalSafetyReviewFailure(JOURNAL_SAFETY_REVIEW_ACTOR_FORBIDDEN);
        }
        $actorRole = (string)$actor['role'];

        $identityStatement = $conn->prepare(
            'SELECT journal_id
             FROM journal_safety_screenings
             WHERE screening_id = ?
             LIMIT 1'
        );
        if ($identityStatement === false) {
            throw new RuntimeException('Screening identity lookup could not be prepared.');
        }
        $identityStatement->bind_param('i', $screeningId);
        $identityStatement->execute();
        $identity = $identityStatement->get_result()->fetch_assoc();
        $identityStatement->close();
        if (!is_array($identity)) {
            $conn->rollback();
            return journalSafetyReviewFailure(JOURNAL_SAFETY_REVIEW_NOT_ACTIONABLE);
        }
        $journalId = (int)$identity['journal_id'];

        $journalStatement = $conn->prepare(
            'SELECT id
             FROM journal_entries
             WHERE id = ?
             LIMIT 1
             FOR UPDATE'
        );
        if ($journalStatement === false) {
            throw new RuntimeException('Journal lock could not be prepared.');
        }
        $journalStatement->bind_param('i', $journalId);
        $journalStatement->execute();
        $journal = $journalStatement->get_result()->fetch_assoc();
        $journalStatement->close();
        if (!is_array($journal)) {
            $conn->rollback();
            return journalSafetyReviewFailure(JOURNAL_SAFETY_REVIEW_NOT_ACTIONABLE);
        }

        $screeningStatement = $conn->prepare(
            'SELECT journal.entry_type, journal.journal_text,
                    safety.screening_status, safety.classification, safety.text_hash,
                    safety.error_code, safety.screened_at, safety.model,
                    safety.prompt_version
             FROM journal_entries AS journal
             INNER JOIN journal_safety_current_generations AS current_generation
                ON current_generation.journal_id = journal.id
               AND current_generation.screening_id = ?
             INNER JOIN journal_safety_screenings AS safety
                ON safety.journal_id = current_generation.journal_id
               AND safety.screening_id = current_generation.screening_id
             WHERE journal.id = ?
               AND safety.screening_id = ?
             LIMIT 1
             FOR UPDATE'
        );
        if ($screeningStatement === false) {
            throw new RuntimeException('Current screening lock could not be prepared.');
        }
        $screeningStatement->bind_param('iii', $screeningId, $journalId, $screeningId);
        $screeningStatement->execute();
        $screening = $screeningStatement->get_result()->fetch_assoc();
        $screeningStatement->close();
        if (!is_array($screening) || !journalSafetyReviewScreeningIsActionable($screening)) {
            $conn->rollback();
            return journalSafetyReviewFailure(JOURNAL_SAFETY_REVIEW_NOT_ACTIONABLE);
        }

        $reviewStatement = $conn->prepare(
            'SELECT review_id, status, version
             FROM journal_safety_human_reviews
             WHERE screening_id = ?
             LIMIT 1
             FOR UPDATE'
        );
        if ($reviewStatement === false) {
            throw new RuntimeException('Review lock could not be prepared.');
        }
        $reviewStatement->bind_param('i', $screeningId);
        $reviewStatement->execute();
        $review = $reviewStatement->get_result()->fetch_assoc();
        $reviewStatement->close();

        $fromStatus = null;
        if (!is_array($review)) {
            if ($expectedVersion !== 0) {
                $conn->rollback();
                return journalSafetyReviewFailure(JOURNAL_SAFETY_REVIEW_VERSION_CONFLICT);
            }

            $insert = $conn->prepare(
                'INSERT INTO journal_safety_human_reviews
                    (screening_id, status, created_by_admin_id, updated_by_admin_id, version)
                 VALUES (?, ?, ?, ?, 1)'
            );
            if ($insert === false) {
                throw new RuntimeException('Review insert could not be prepared.');
            }
            $insert->bind_param('isii', $screeningId, $targetStatus, $actorAdminId, $actorAdminId);
            $inserted = $insert->execute() && $insert->affected_rows === 1;
            $reviewId = $inserted ? (int)$conn->insert_id : 0;
            $insert->close();
            if (!$inserted || $reviewId < 1) {
                throw new RuntimeException('Review insert failed.');
            }
            $newVersion = 1;
        } else {
            $reviewId = (int)$review['review_id'];
            $fromStatus = (string)$review['status'];
            $currentVersion = (int)$review['version'];
            if ($expectedVersion !== $currentVersion) {
                $conn->rollback();
                return journalSafetyReviewFailure(JOURNAL_SAFETY_REVIEW_VERSION_CONFLICT);
            }
            if ($fromStatus !== JOURNAL_SAFETY_REVIEW_ONGOING
                || $targetStatus !== JOURNAL_SAFETY_REVIEW_CLOSED) {
                $conn->rollback();
                return journalSafetyReviewFailure(JOURNAL_SAFETY_REVIEW_UNSUPPORTED_TRANSITION);
            }

            $newVersion = $currentVersion + 1;
            $update = $conn->prepare(
                "UPDATE journal_safety_human_reviews
                 SET status = 'closed', updated_by_admin_id = ?,
                     updated_at = NOW(), version = ?
                 WHERE review_id = ?
                   AND screening_id = ?
                   AND BINARY status = 'ongoing'
                   AND version = ?"
            );
            if ($update === false) {
                throw new RuntimeException('Review update could not be prepared.');
            }
            $update->bind_param(
                'iiiii',
                $actorAdminId,
                $newVersion,
                $reviewId,
                $screeningId,
                $currentVersion
            );
            $updated = $update->execute() && $update->affected_rows === 1;
            $update->close();
            if (!$updated) {
                $conn->rollback();
                return journalSafetyReviewFailure(JOURNAL_SAFETY_REVIEW_VERSION_CONFLICT);
            }
        }

        $writeEvent = $eventWriter ?? 'recordJournalSafetyReviewEvent';
        $eventWritten = $writeEvent(
            $conn,
            $reviewId,
            $screeningId,
            $actorAdminId,
            $actorRole,
            $fromStatus,
            $targetStatus,
            $newVersion
        );
        if ($eventWritten !== true) {
            throw new RuntimeException('Review event insert failed.');
        }

        if (!$conn->commit()) {
            throw new RuntimeException('Review transaction could not be committed.');
        }
        $transactionStarted = false;
        return journalSafetyReviewSuccess($reviewId, $targetStatus, $newVersion);
    } catch (Throwable) {
        if ($transactionStarted) {
            $conn->rollback();
        }
        return journalSafetyReviewFailure(JOURNAL_SAFETY_REVIEW_DATABASE_FAILURE);
    }
}
