<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/database/connection.php';
require_once dirname(__DIR__) . '/auth/includes/journal_safety_lifecycle.php';
require_once dirname(__DIR__) . '/admin/includes/journal_safety_human_review.php';

function humanReviewQaAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function humanReviewQaScalar(mysqli $conn, string $sql, int $id): int
{
    $statement = $conn->prepare($sql);
    $statement->bind_param('i', $id);
    $statement->execute();
    $value = (int)$statement->get_result()->fetch_row()[0];
    $statement->close();
    return $value;
}

function humanReviewQaCreateAdmin(
    mysqli $conn,
    string $suffix,
    string $role,
    string $status
): int {
    $email = 'review-' . $suffix . '-' . bin2hex(random_bytes(4)) . '@example.test';
    $statement = $conn->prepare(
        'INSERT INTO admin_accounts
            (full_name, email, password, role, account_status)
         VALUES (?, ?, ?, ?, ?)'
    );
    $name = 'Review QA ' . $suffix;
    $password = 'not-a-login-hash';
    $statement->bind_param('sssss', $name, $email, $password, $role, $status);
    $statement->execute();
    humanReviewQaAssert($statement->affected_rows === 1, 'QA Admin creation failed.');
    $id = (int)$conn->insert_id;
    $statement->close();
    return $id;
}

function humanReviewQaCreateJournal(mysqli $conn, int $userId, string $text): int
{
    $statement = $conn->prepare(
        "INSERT INTO journal_entries
            (user_id, entry_type, prompt, journal_text, mood, ai_analysis_status, theme)
         VALUES (?, 'text', 'QA prompt', ?, 'Neutral', 'disabled', 'calm')"
    );
    $statement->bind_param('is', $userId, $text);
    $statement->execute();
    humanReviewQaAssert($statement->affected_rows === 1, 'QA journal creation failed.');
    $id = (int)$conn->insert_id;
    $statement->close();
    return $id;
}

function humanReviewQaCreateGeneration(
    mysqli $conn,
    int $journalId,
    int $userId,
    string $text,
    string $state,
    ?string $classification = null
): int {
    $conn->begin_transaction();
    $result = establishJournalSafetyState(
        $conn,
        $journalId,
        $userId,
        $text,
        $state !== 'disabled'
    );
    humanReviewQaAssert($result['ok'] === true, 'QA generation creation failed.');
    $conn->commit();
    $screeningId = (int)$result['screening_id'];

    if ($state === 'complete') {
        humanReviewQaAssert(is_string($classification), 'Complete QA generation needs a classification.');
        $completion = persistJournalSafetySuccess(
            $conn,
            $screeningId,
            $journalId,
            $userId,
            $text,
            journalSafetyTextHash($text),
            $classification,
            'qa-safety-model',
            'qa-v1'
        );
        humanReviewQaAssert($completion['ok'] === true, 'QA generation completion failed.');
    } elseif ($state === 'failed') {
        $failure = persistJournalSafetyFailure(
            $conn,
            $screeningId,
            $journalId,
            $userId,
            $text,
            journalSafetyTextHash($text),
            'TIMEOUT',
            'qa-safety-model',
            'qa-v1'
        );
        humanReviewQaAssert($failure['ok'] === true, 'QA generation failure persistence failed.');
    } elseif ($state === 'not_screened') {
        $statement = $conn->prepare(
            "UPDATE journal_safety_screenings
             SET screening_status = 'not_screened'
             WHERE screening_id = ? AND BINARY screening_status = 'pending'"
        );
        $statement->bind_param('i', $screeningId);
        $statement->execute();
        humanReviewQaAssert($statement->affected_rows === 1, 'QA not-screened state setup failed.');
        $statement->close();
    }

    return $screeningId;
}

function humanReviewQaSafetySnapshot(mysqli $conn, int $screeningId): array
{
    $statement = $conn->prepare(
        'SELECT screening_status, classification, text_hash, error_code,
                screened_at, model, prompt_version
         FROM journal_safety_screenings WHERE screening_id = ?'
    );
    $statement->bind_param('i', $screeningId);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    $statement->close();
    humanReviewQaAssert(is_array($row), 'QA Safety snapshot was unavailable.');
    return $row;
}

$suffix = bin2hex(random_bytes(8));
$userId = 0;
$adminIds = [];

try {
    $requiredColumns = [
        'review_id', 'screening_id', 'status', 'created_by_admin_id',
        'created_at', 'updated_by_admin_id', 'updated_at', 'version',
    ];
    $columns = $conn->query(
        "SELECT column_name FROM information_schema.columns
         WHERE table_schema = DATABASE()
           AND table_name = 'journal_safety_human_reviews'
         ORDER BY ordinal_position"
    )->fetch_all(MYSQLI_ASSOC);
    humanReviewQaAssert(
        array_column($columns, 'column_name') === $requiredColumns,
        'Human Review schema columns are incorrect.'
    );
    $eventColumns = $conn->query(
        "SELECT column_name FROM information_schema.columns
         WHERE table_schema = DATABASE()
           AND table_name = 'journal_safety_human_review_events'"
    )->fetch_all(MYSQLI_ASSOC);
    humanReviewQaAssert(count($eventColumns) === 9, 'Human Review event schema is incorrect.');
    $foreignKeys = (int)$conn->query(
        "SELECT COUNT(*) AS total FROM information_schema.referential_constraints
         WHERE constraint_schema = DATABASE()
           AND table_name IN (
               'journal_safety_human_reviews',
               'journal_safety_human_review_events'
           )"
    )->fetch_assoc()['total'];
    humanReviewQaAssert($foreignKeys === 5, 'Human Review foreign keys are incomplete.');

    $superAdminId = humanReviewQaCreateAdmin($conn, $suffix . '-super', 'super_admin', 'active');
    $normalAdminId = humanReviewQaCreateAdmin($conn, $suffix . '-normal', 'admin', 'active');
    $disabledAdminId = humanReviewQaCreateAdmin($conn, $suffix . '-disabled', 'super_admin', 'disabled');
    $adminIds = [$superAdminId, $normalAdminId, $disabledAdminId];

    $studentId = 'review-qa-' . $suffix;
    $email = $studentId . '@example.test';
    $insertUser = $conn->prepare(
        "INSERT INTO users
            (full_name, student_id, email, password, security_question, security_answer)
         VALUES ('Human Review QA', ?, ?, 'not-a-login-hash', 'qa', 'qa')"
    );
    $insertUser->bind_param('ss', $studentId, $email);
    $insertUser->execute();
    humanReviewQaAssert($insertUser->affected_rows === 1, 'QA Student creation failed.');
    $userId = (int)$conn->insert_id;
    $insertUser->close();

    $ongoingText = 'Actionable ongoing ' . $suffix;
    $ongoingJournal = humanReviewQaCreateJournal($conn, $userId, $ongoingText);
    $ongoingScreening = humanReviewQaCreateGeneration(
        $conn, $ongoingJournal, $userId, $ongoingText, 'complete', 'potential_distress'
    );
    $safetyBefore = humanReviewQaSafetySnapshot($conn, $ongoingScreening);

    humanReviewQaAssert(
        transitionJournalSafetyHumanReview(
            $conn, $normalAdminId, $ongoingScreening, 0, JOURNAL_SAFETY_REVIEW_ONGOING
        )['code'] === JOURNAL_SAFETY_REVIEW_ACTOR_FORBIDDEN,
        'Normal Admin mutation was not rejected.'
    );
    humanReviewQaAssert(
        transitionJournalSafetyHumanReview(
            $conn, $disabledAdminId, $ongoingScreening, 0, JOURNAL_SAFETY_REVIEW_ONGOING
        )['code'] === JOURNAL_SAFETY_REVIEW_ACTOR_FORBIDDEN,
        'Disabled Super Admin mutation was not rejected.'
    );
    humanReviewQaAssert(
        transitionJournalSafetyHumanReview(
            $conn, PHP_INT_MAX, $ongoingScreening, 0, JOURNAL_SAFETY_REVIEW_ONGOING
        )['code'] === JOURNAL_SAFETY_REVIEW_ACTOR_FORBIDDEN,
        'Missing/stale Admin mutation was not rejected.'
    );

    $started = transitionJournalSafetyHumanReview(
        $conn, $superAdminId, $ongoingScreening, 0, JOURNAL_SAFETY_REVIEW_ONGOING
    );
    humanReviewQaAssert(
        $started['success'] === true && $started['version'] === 1 && $started['status'] === 'ongoing',
        'Super Admin could not start an actionable review.'
    );
    humanReviewQaAssert(
        humanReviewQaScalar(
            $conn,
            'SELECT COUNT(*) FROM journal_safety_human_review_events WHERE screening_id = ?',
            $ongoingScreening
        ) === 1,
        'Initial review event was not inserted.'
    );

    $duplicate = $conn->prepare(
        "INSERT INTO journal_safety_human_reviews
            (screening_id, status, created_by_admin_id, updated_by_admin_id, version)
         VALUES (?, 'ongoing', ?, ?, 1)"
    );
    $duplicate->bind_param('iii', $ongoingScreening, $superAdminId, $superAdminId);
    humanReviewQaAssert($duplicate->execute() === false, 'A second review was accepted for one screening.');
    $duplicate->close();

    $closed = transitionJournalSafetyHumanReview(
        $conn, $superAdminId, $ongoingScreening, 1, JOURNAL_SAFETY_REVIEW_CLOSED
    );
    humanReviewQaAssert(
        $closed['success'] === true && $closed['version'] === 2 && $closed['status'] === 'closed',
        'ongoing to closed transition failed.'
    );
    $staleUpdate = transitionJournalSafetyHumanReview(
        $conn, $superAdminId, $ongoingScreening, 1, JOURNAL_SAFETY_REVIEW_CLOSED
    );
    humanReviewQaAssert(
        $staleUpdate['code'] === JOURNAL_SAFETY_REVIEW_VERSION_CONFLICT,
        'A second update using the same expected version was not rejected.'
    );
    $reopen = transitionJournalSafetyHumanReview(
        $conn, $superAdminId, $ongoingScreening, 2, JOURNAL_SAFETY_REVIEW_ONGOING
    );
    humanReviewQaAssert(
        $reopen['code'] === JOURNAL_SAFETY_REVIEW_UNSUPPORTED_TRANSITION,
        'Unsupported reopening was accepted.'
    );
    humanReviewQaAssert(
        humanReviewQaScalar(
            $conn,
            'SELECT COUNT(*) FROM journal_safety_human_review_events WHERE screening_id = ?',
            $ongoingScreening
        ) === 2,
        'Failed/no-op mutations created misleading events.'
    );
    humanReviewQaAssert(
        humanReviewQaSafetySnapshot($conn, $ongoingScreening) === $safetyBefore,
        'Human Review changed automated Safety fields.'
    );

    $directText = 'Actionable direct close ' . $suffix;
    $directJournal = humanReviewQaCreateJournal($conn, $userId, $directText);
    $directScreening = humanReviewQaCreateGeneration(
        $conn, $directJournal, $userId, $directText, 'complete', 'potential_self_harm'
    );
    $directClose = transitionJournalSafetyHumanReview(
        $conn, $superAdminId, $directScreening, 0, JOURNAL_SAFETY_REVIEW_CLOSED
    );
    humanReviewQaAssert(
        $directClose['success'] === true && $directClose['version'] === 1,
        'Direct needs-follow-up to closed transition failed.'
    );
    $invalidStatus = $conn->prepare(
        "UPDATE journal_safety_human_reviews SET status = 'invalid' WHERE screening_id = ?"
    );
    $invalidStatus->bind_param('i', $directScreening);
    humanReviewQaAssert($invalidStatus->execute() === false, 'Review status CHECK constraint failed.');
    $invalidStatus->close();
    $invalidVersion = $conn->prepare(
        'UPDATE journal_safety_human_reviews SET version = 0 WHERE screening_id = ?'
    );
    $invalidVersion->bind_param('i', $directScreening);
    humanReviewQaAssert($invalidVersion->execute() === false, 'Review version CHECK constraint failed.');
    $invalidVersion->close();
    $invalidEvent = $conn->prepare(
        "INSERT INTO journal_safety_human_review_events
            (review_id, screening_id, actor_admin_id, actor_role,
             from_status, to_status, review_version)
         VALUES (?, ?, ?, 'admin', NULL, 'closed', 2)"
    );
    $directReviewId = (int)$directClose['review_id'];
    $invalidEvent->bind_param('iii', $directReviewId, $directScreening, $superAdminId);
    humanReviewQaAssert(
        $invalidEvent->execute() === false,
        'Review event actor-role CHECK constraint failed.'
    );
    $invalidEvent->close();

    $rollbackText = 'Audit rollback ' . $suffix;
    $rollbackJournal = humanReviewQaCreateJournal($conn, $userId, $rollbackText);
    $rollbackScreening = humanReviewQaCreateGeneration(
        $conn, $rollbackJournal, $userId, $rollbackText, 'complete', 'potential_distress'
    );
    $auditFailure = transitionJournalSafetyHumanReview(
        $conn,
        $superAdminId,
        $rollbackScreening,
        0,
        JOURNAL_SAFETY_REVIEW_ONGOING,
        static fn(): bool => false
    );
    humanReviewQaAssert(
        $auditFailure['code'] === JOURNAL_SAFETY_REVIEW_DATABASE_FAILURE
            && humanReviewQaScalar(
                $conn,
                'SELECT COUNT(*) FROM journal_safety_human_reviews WHERE screening_id = ?',
                $rollbackScreening
            ) === 0,
        'Event failure did not roll back the review mutation.'
    );

    $invalidCases = [];
    foreach ([
        ['no concern', 'complete', 'no_concern'],
        ['not screened', 'not_screened', null],
        ['pending', 'pending', null],
        ['failed', 'failed', null],
        ['disabled', 'disabled', null],
    ] as [$label, $state, $classification]) {
        $text = $label . ' ' . $suffix;
        $journalId = humanReviewQaCreateJournal($conn, $userId, $text);
        $invalidCases[$label] = humanReviewQaCreateGeneration(
            $conn, $journalId, $userId, $text, $state, $classification
        );
    }
    foreach ($invalidCases as $label => $screeningId) {
        $result = transitionJournalSafetyHumanReview(
            $conn, $superAdminId, $screeningId, 0, JOURNAL_SAFETY_REVIEW_ONGOING
        );
        humanReviewQaAssert(
            $result['code'] === JOURNAL_SAFETY_REVIEW_NOT_ACTIONABLE,
            $label . ' screening was accepted for Human Review.'
        );
    }
    humanReviewQaAssert(
        transitionJournalSafetyHumanReview(
            $conn, $superAdminId, PHP_INT_MAX, 0, JOURNAL_SAFETY_REVIEW_ONGOING
        )['code'] === JOURNAL_SAFETY_REVIEW_NOT_ACTIONABLE,
        'Forged/nonexistent screening was not rejected.'
    );

    $staleText = 'Stale screening ' . $suffix;
    $staleJournal = humanReviewQaCreateJournal($conn, $userId, $staleText);
    $staleScreening = humanReviewQaCreateGeneration(
        $conn, $staleJournal, $userId, $staleText, 'complete', 'potential_distress'
    );
    $changedText = $staleText . ' changed';
    $change = $conn->prepare('UPDATE journal_entries SET journal_text = ? WHERE id = ?');
    $change->bind_param('si', $changedText, $staleJournal);
    $change->execute();
    $change->close();
    humanReviewQaAssert(
        transitionJournalSafetyHumanReview(
            $conn, $superAdminId, $staleScreening, 0, JOURNAL_SAFETY_REVIEW_ONGOING
        )['code'] === JOURNAL_SAFETY_REVIEW_NOT_ACTIONABLE,
        'Stale/hash-mismatched screening was accepted.'
    );

    $malformedText = 'Malformed screening ' . $suffix;
    $malformedJournal = humanReviewQaCreateJournal($conn, $userId, $malformedText);
    $malformedScreening = humanReviewQaCreateGeneration(
        $conn, $malformedJournal, $userId, $malformedText, 'complete', 'potential_distress'
    );
    $malform = $conn->prepare(
        "UPDATE journal_safety_screenings SET model = '' WHERE screening_id = ?"
    );
    $malform->bind_param('i', $malformedScreening);
    $malform->execute();
    $malform->close();
    humanReviewQaAssert(
        transitionJournalSafetyHumanReview(
            $conn, $superAdminId, $malformedScreening, 0, JOURNAL_SAFETY_REVIEW_ONGOING
        )['code'] === JOURNAL_SAFETY_REVIEW_NOT_ACTIONABLE,
        'Malformed screening was accepted.'
    );

    $historicalText = 'Historical generation one ' . $suffix;
    $historicalJournal = humanReviewQaCreateJournal($conn, $userId, $historicalText);
    $historicalScreening = humanReviewQaCreateGeneration(
        $conn, $historicalJournal, $userId, $historicalText, 'complete', 'potential_distress'
    );
    $currentText = 'Historical generation two ' . $suffix;
    $edit = $conn->prepare('UPDATE journal_entries SET journal_text = ? WHERE id = ?');
    $edit->bind_param('si', $currentText, $historicalJournal);
    $edit->execute();
    $edit->close();
    $currentScreening = humanReviewQaCreateGeneration(
        $conn, $historicalJournal, $userId, $currentText, 'complete', 'potential_distress'
    );
    humanReviewQaAssert(
        transitionJournalSafetyHumanReview(
            $conn, $superAdminId, $historicalScreening, 0, JOURNAL_SAFETY_REVIEW_ONGOING
        )['code'] === JOURNAL_SAFETY_REVIEW_NOT_ACTIONABLE,
        'Historical screening was accepted.'
    );

    $otherText = 'Cross pointer target ' . $suffix;
    $otherJournal = humanReviewQaCreateJournal($conn, $userId, $otherText);
    $otherScreening = humanReviewQaCreateGeneration(
        $conn, $otherJournal, $userId, $otherText, 'complete', 'potential_distress'
    );
    $crossPointer = $conn->prepare(
        'UPDATE journal_safety_current_generations SET screening_id = ? WHERE journal_id = ?'
    );
    $crossPointer->bind_param('ii', $otherScreening, $historicalJournal);
    humanReviewQaAssert(
        $crossPointer->execute() === false,
        'Database accepted a cross-journal current-pointer inconsistency.'
    );
    $crossPointer->close();
    humanReviewQaAssert(
        transitionJournalSafetyHumanReview(
            $conn, $superAdminId, $currentScreening, 0, JOURNAL_SAFETY_REVIEW_ONGOING
        )['success'] === true,
        'Valid current generation was damaged by rejected cross-pointer write.'
    );

    $serviceSource = file_get_contents(
        dirname(__DIR__) . '/admin/includes/journal_safety_human_review.php'
    );
    humanReviewQaAssert(
        is_string($serviceSource)
            && !str_contains($serviceSource, 'screenJournalSafety(')
            && !str_contains($serviceSource, 'JOURNAL_SAFETY_ENDPOINT')
            && !str_contains($serviceSource, 'UPDATE journal_safety_screenings')
            && !str_contains($serviceSource, 'UPDATE journal_entries'),
        'Human Review service contains a Safety provider or protected-data write path.'
    );

    $delete = $conn->prepare('DELETE FROM journal_entries WHERE id = ? AND user_id = ?');
    $delete->bind_param('ii', $ongoingJournal, $userId);
    $delete->execute();
    humanReviewQaAssert($delete->affected_rows === 1, 'Reviewed journal deletion failed.');
    $delete->close();
    humanReviewQaAssert(
        humanReviewQaScalar(
            $conn,
            'SELECT COUNT(*) FROM journal_safety_human_reviews WHERE screening_id = ?',
            $ongoingScreening
        ) === 0
        && humanReviewQaScalar(
            $conn,
            'SELECT COUNT(*) FROM journal_safety_human_review_events WHERE screening_id = ?',
            $ongoingScreening
        ) === 0,
        'Journal deletion did not cascade Human Review state/events.'
    );

    echo "Journal Safety Human Review QA passed.\n";
} finally {
    $conn->rollback();
    if ($userId > 0) {
        $cleanup = $conn->prepare('DELETE FROM users WHERE user_id = ?');
        if ($cleanup !== false) {
            $cleanup->bind_param('i', $userId);
            $cleanup->execute();
            $cleanup->close();
        }
    }
    foreach ($adminIds as $adminId) {
        $cleanup = $conn->prepare('DELETE FROM admin_accounts WHERE admin_id = ?');
        if ($cleanup !== false) {
            $cleanup->bind_param('i', $adminId);
            $cleanup->execute();
            $cleanup->close();
        }
    }
}
