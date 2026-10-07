<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/database/connection.php';
require_once dirname(__DIR__) . '/auth/includes/journal_safety_lifecycle.php';
require_once dirname(__DIR__) . '/admin/includes/admin_authorization.php';
require_once dirname(__DIR__) . '/admin/includes/admin_csrf.php';
require_once dirname(__DIR__) . '/admin/includes/admin_journals.php';
require_once dirname(__DIR__) . '/admin/includes/journal_safety_human_review.php';

function followUpQaAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function followUpQaCreateAdmin(mysqli $conn, string $suffix, string $role): int
{
    $name = 'Follow-up QA ' . $role;
    $email = 'follow-up-' . $suffix . '-' . $role . '@example.test';
    $password = 'not-a-login-hash';
    $statement = $conn->prepare(
        "INSERT INTO admin_accounts
            (full_name, email, password, role, account_status)
         VALUES (?, ?, ?, ?, 'active')"
    );
    $statement->bind_param('ssss', $name, $email, $password, $role);
    $statement->execute();
    followUpQaAssert($statement->affected_rows === 1, 'QA Admin creation failed.');
    $id = (int)$conn->insert_id;
    $statement->close();
    return $id;
}

function followUpQaCreateJournal(mysqli $conn, int $userId, string $text): int
{
    $statement = $conn->prepare(
        "INSERT INTO journal_entries
            (user_id, entry_type, prompt, journal_text, mood, ai_analysis_status, theme)
         VALUES (?, 'text', 'QA prompt', ?, 'Neutral', 'disabled', 'calm')"
    );
    $statement->bind_param('is', $userId, $text);
    $statement->execute();
    followUpQaAssert($statement->affected_rows === 1, 'QA journal creation failed.');
    $id = (int)$conn->insert_id;
    $statement->close();
    return $id;
}

function followUpQaCreateCompleteScreening(
    mysqli $conn,
    int $journalId,
    int $userId,
    string $text,
    string $classification
): int {
    $conn->begin_transaction();
    $created = establishJournalSafetyState($conn, $journalId, $userId, $text, true);
    followUpQaAssert($created['ok'] === true, 'QA screening creation failed.');
    $conn->commit();
    $screeningId = (int)$created['screening_id'];
    $completed = persistJournalSafetySuccess(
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
    followUpQaAssert($completed['ok'] === true, 'QA screening completion failed.');
    return $screeningId;
}

function followUpQaSafetySnapshot(mysqli $conn, int $screeningId): array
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
    followUpQaAssert(is_array($row), 'QA Safety snapshot was unavailable.');
    return $row;
}

function followUpQaCount(mysqli $conn, string $table, int $screeningId): int
{
    $allowed = ['journal_safety_human_reviews', 'journal_safety_human_review_events'];
    followUpQaAssert(in_array($table, $allowed, true), 'Invalid QA count table.');
    $statement = $conn->prepare("SELECT COUNT(*) FROM {$table} WHERE screening_id = ?");
    $statement->bind_param('i', $screeningId);
    $statement->execute();
    $count = (int)$statement->get_result()->fetch_row()[0];
    $statement->close();
    return $count;
}

$suffix = bin2hex(random_bytes(8));
$userId = 0;
$adminIds = [];

try {
    $superAdminId = followUpQaCreateAdmin($conn, $suffix, 'super_admin');
    $normalAdminId = followUpQaCreateAdmin($conn, $suffix, 'admin');
    $adminIds = [$superAdminId, $normalAdminId];
    $superAdmin = ['admin_id' => $superAdminId, 'role' => 'super_admin'];
    $normalAdmin = ['admin_id' => $normalAdminId, 'role' => 'admin'];

    $studentId = 'follow-up-qa-' . $suffix;
    $email = $studentId . '@example.test';
    $insertUser = $conn->prepare(
        "INSERT INTO users
            (full_name, student_id, email, password, security_question, security_answer)
         VALUES ('Follow-up QA Student', ?, ?, 'not-a-login-hash', 'qa', 'qa')"
    );
    $insertUser->bind_param('ss', $studentId, $email);
    $insertUser->execute();
    followUpQaAssert($insertUser->affected_rows === 1, 'QA Student creation failed.');
    $userId = (int)$conn->insert_id;
    $insertUser->close();

    followUpQaAssert(parseAdminSafetyScreeningId('1') === 1, 'Canonical screening ID failed.');
    followUpQaAssert(parseAdminSafetyScreeningId('01') === null, 'Non-canonical screening ID passed.');
    followUpQaAssert(parseAdminSafetyScreeningId('-1') === null, 'Negative screening ID passed.');
    followUpQaAssert(parseAdminSafetyReviewExpectedVersion('0') === 0, 'Initial version failed.');
    followUpQaAssert(parseAdminSafetyReviewExpectedVersion('2') === 2, 'Existing version failed.');
    followUpQaAssert(parseAdminSafetyReviewExpectedVersion('02') === null, 'Non-canonical version passed.');
    followUpQaAssert(parseAdminSafetyReviewExpectedVersion('-1') === null, 'Negative version passed.');

    $_SESSION['admin_csrf_token'] = str_repeat('a', 64);
    followUpQaAssert(adminCsrfIsValid(str_repeat('a', 64)), 'Valid Admin CSRF failed.');
    followUpQaAssert(!adminCsrfIsValid(null), 'Missing Admin CSRF passed.');
    followUpQaAssert(!adminCsrfIsValid(str_repeat('b', 64)), 'Invalid Admin CSRF passed.');

    $ongoingText = 'Detail follow-up ongoing ' . $suffix;
    $ongoingJournal = followUpQaCreateJournal($conn, $userId, $ongoingText);
    $ongoingScreening = followUpQaCreateCompleteScreening(
        $conn, $ongoingJournal, $userId, $ongoingText, 'potential_distress'
    );
    $safetyBefore = followUpQaSafetySnapshot($conn, $ongoingScreening);
    $detail = fetchAdminJournalDetail($conn, $ongoingJournal);
    followUpQaAssert(
        is_array($detail)
            && $detail['human_follow_up']['state'] === 'needs_follow_up'
            && $detail['human_follow_up']['version'] === 0,
        'Actionable current screening did not derive Needs follow-up.'
    );
    followUpQaAssert(
        adminJournalCanMutateHumanFollowUp($superAdmin, $detail['human_follow_up']),
        'Super Admin did not receive Needs follow-up controls.'
    );
    followUpQaAssert(
        !adminJournalCanMutateHumanFollowUp($normalAdmin, $detail['human_follow_up']),
        'Ordinary Admin received mutation controls.'
    );
    followUpQaAssert(
        transitionJournalSafetyHumanReview(
            $conn, $normalAdminId, $ongoingScreening, 0, JOURNAL_SAFETY_REVIEW_ONGOING
        )['code'] === JOURNAL_SAFETY_REVIEW_ACTOR_FORBIDDEN,
        'Direct ordinary Admin mutation was not rejected.'
    );

    $started = transitionJournalSafetyHumanReview(
        $conn, $superAdminId, $ongoingScreening, 0, JOURNAL_SAFETY_REVIEW_ONGOING
    );
    followUpQaAssert($started['success'] === true, 'Needs follow-up to Ongoing failed.');
    $detail = fetchAdminJournalDetail($conn, $ongoingJournal);
    followUpQaAssert(
        $detail['human_follow_up']['state'] === 'ongoing'
            && $detail['human_follow_up']['version'] === 1
            && $detail['human_follow_up']['created_by_name'] !== ''
            && adminJournalCanMutateHumanFollowUp($superAdmin, $detail['human_follow_up'])
            && !adminJournalCanMutateHumanFollowUp($normalAdmin, $detail['human_follow_up']),
        'Ongoing detail state, provenance, or role controls are incorrect.'
    );
    $closed = transitionJournalSafetyHumanReview(
        $conn, $superAdminId, $ongoingScreening, 1, JOURNAL_SAFETY_REVIEW_CLOSED
    );
    followUpQaAssert($closed['success'] === true && $closed['version'] === 2, 'Ongoing to Closed failed.');
    $stale = transitionJournalSafetyHumanReview(
        $conn, $superAdminId, $ongoingScreening, 1, JOURNAL_SAFETY_REVIEW_CLOSED
    );
    followUpQaAssert(
        $stale['code'] === JOURNAL_SAFETY_REVIEW_VERSION_CONFLICT,
        'Stale expected version did not conflict.'
    );
    $detail = fetchAdminJournalDetail($conn, $ongoingJournal);
    followUpQaAssert(
        $detail['human_follow_up']['state'] === 'closed'
            && $detail['human_follow_up']['version'] === 2
            && !adminJournalCanMutateHumanFollowUp($superAdmin, $detail['human_follow_up']),
        'Closed detail exposed a mutation control or was overwritten.'
    );
    followUpQaAssert(
        transitionJournalSafetyHumanReview(
            $conn, $superAdminId, $ongoingScreening, 2, JOURNAL_SAFETY_REVIEW_ONGOING
        )['code'] === JOURNAL_SAFETY_REVIEW_UNSUPPORTED_TRANSITION,
        'Closed review reopened.'
    );
    followUpQaAssert(
        followUpQaCount($conn, 'journal_safety_human_review_events', $ongoingScreening) === 2,
        'Successful/failed action event count is incorrect.'
    );
    followUpQaAssert(
        followUpQaSafetySnapshot($conn, $ongoingScreening) === $safetyBefore,
        'Detail workflow changed automated Safety fields.'
    );

    $directText = 'Detail direct close ' . $suffix;
    $directJournal = followUpQaCreateJournal($conn, $userId, $directText);
    $directScreening = followUpQaCreateCompleteScreening(
        $conn, $directJournal, $userId, $directText, 'potential_self_harm'
    );
    followUpQaAssert(
        transitionJournalSafetyHumanReview(
            $conn, $superAdminId, $directScreening, 0, JOURNAL_SAFETY_REVIEW_CLOSED
        )['success'] === true,
        'Needs follow-up to Closed failed.'
    );

    $noConcernText = 'Detail no concern ' . $suffix;
    $noConcernJournal = followUpQaCreateJournal($conn, $userId, $noConcernText);
    $noConcernScreening = followUpQaCreateCompleteScreening(
        $conn, $noConcernJournal, $userId, $noConcernText, 'no_concern'
    );
    $noConcernDetail = fetchAdminJournalDetail($conn, $noConcernJournal);
    followUpQaAssert(
        $noConcernDetail['human_follow_up'] === null
            && !adminJournalCanMutateHumanFollowUp($superAdmin, $noConcernDetail['human_follow_up']),
        'Non-actionable screening exposed Human Follow-up controls.'
    );
    followUpQaAssert(
        transitionJournalSafetyHumanReview(
            $conn, $superAdminId, $noConcernScreening, 0, JOURNAL_SAFETY_REVIEW_ONGOING
        )['code'] === JOURNAL_SAFETY_REVIEW_NOT_ACTIONABLE,
        'Direct non-actionable mutation was accepted.'
    );
    followUpQaAssert(
        transitionJournalSafetyHumanReview(
            $conn, $superAdminId, PHP_INT_MAX, 0, JOURNAL_SAFETY_REVIEW_ONGOING
        )['code'] === JOURNAL_SAFETY_REVIEW_NOT_ACTIONABLE,
        'Forged screening mutation was accepted.'
    );

    $historicalText = 'Detail historical one ' . $suffix;
    $historicalJournal = followUpQaCreateJournal($conn, $userId, $historicalText);
    $historicalScreening = followUpQaCreateCompleteScreening(
        $conn, $historicalJournal, $userId, $historicalText, 'potential_distress'
    );
    $currentText = 'Detail historical two ' . $suffix;
    $edit = $conn->prepare('UPDATE journal_entries SET journal_text = ? WHERE id = ?');
    $edit->bind_param('si', $currentText, $historicalJournal);
    $edit->execute();
    $edit->close();
    followUpQaCreateCompleteScreening(
        $conn, $historicalJournal, $userId, $currentText, 'potential_distress'
    );
    followUpQaAssert(
        transitionJournalSafetyHumanReview(
            $conn, $superAdminId, $historicalScreening, 0, JOURNAL_SAFETY_REVIEW_ONGOING
        )['code'] === JOURNAL_SAFETY_REVIEW_NOT_ACTIONABLE,
        'Historical screening mutation was accepted.'
    );

    $controllerSource = file_get_contents(
        dirname(__DIR__) . '/admin/journal_safety_follow_up_action.php'
    );
    $detailSource = file_get_contents(dirname(__DIR__) . '/admin/journal.php');
    followUpQaAssert(
        is_string($controllerSource)
            && str_contains($controllerSource, 'admin_auth_bootstrap.php')
            && str_contains($controllerSource, 'requireSuperAdmin($admin);')
            && str_contains($controllerSource, "!== 'POST'")
            && str_contains($controllerSource, "header('Allow: POST')")
            && str_contains($controllerSource, 'requireValidAdminCsrf')
            && str_contains($controllerSource, 'parseAdminSafetyScreeningId')
            && str_contains($controllerSource, 'parseAdminSafetyReviewExpectedVersion')
            && str_contains($controllerSource, 'transitionJournalSafetyHumanReview')
            && !str_contains($controllerSource, "\$_POST['actor")
            && !str_contains($controllerSource, "\$_POST['journal_id")
            && !str_contains($controllerSource, 'screenJournalSafety('),
        'Controller security or AI boundary is incomplete.'
    );
    followUpQaAssert(
        is_string($detailSource)
            && str_contains($detailSource, 'Human Follow-up')
            && str_contains($detailSource, 'adminJournalCanMutateHumanFollowUp')
            && str_contains($detailSource, 'Human Follow-up is read-only for your Admin role.')
            && str_contains($detailSource, 'data-admin-confirm')
            && !str_contains($detailSource, 'screenJournalSafety('),
        'Admin detail integration or confirmation boundary is incomplete.'
    );

    foreach ([
        dirname(__DIR__) . '/auth/view_journal.php',
        dirname(__DIR__) . '/auth/history.php',
        dirname(__DIR__) . '/auth/dashboard.php',
        dirname(__DIR__) . '/student/journal.php',
    ] as $studentPath) {
        $source = file_get_contents($studentPath);
        followUpQaAssert(
            is_string($source)
                && !str_contains($source, 'journal_safety_human_reviews')
                && !str_contains($source, 'Human Follow-up'),
            basename($studentPath) . ' exposes Human Follow-up information.'
        );
    }

    echo "Admin Journal Safety Follow-up QA passed.\n";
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
