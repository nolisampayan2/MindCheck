<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/database/connection.php';
require_once dirname(__DIR__) . '/auth/includes/journal_safety_lifecycle.php';
require_once dirname(__DIR__) . '/admin/includes/admin_journals.php';
require_once dirname(__DIR__) . '/admin/includes/journal_safety_human_review.php';

function followUpListQaAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function followUpListQaJournal(mysqli $conn, int $userId, string $text): int
{
    $statement = $conn->prepare(
        "INSERT INTO journal_entries
            (user_id, entry_type, prompt, journal_text, mood, ai_analysis_status, theme)
         VALUES (?, 'text', 'Follow-up list QA', ?, 'Neutral', 'disabled', 'calm')"
    );
    $statement->bind_param('is', $userId, $text);
    $statement->execute();
    followUpListQaAssert($statement->affected_rows === 1, 'QA journal creation failed.');
    $journalId = (int)$conn->insert_id;
    $statement->close();
    return $journalId;
}

function followUpListQaScreening(
    mysqli $conn,
    int $journalId,
    int $userId,
    string $text,
    string $classification
): int {
    $conn->begin_transaction();
    $created = establishJournalSafetyState($conn, $journalId, $userId, $text, true);
    followUpListQaAssert($created['ok'] === true, 'QA screening creation failed.');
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
    followUpListQaAssert($completed['ok'] === true, 'QA screening completion failed.');
    return $screeningId;
}

function followUpListQaFetch(
    mysqli $conn,
    string $search = '',
    string $safety = 'all',
    string $followUp = 'all',
    string $sort = 'newest',
    int $page = 1
): array {
    return fetchAdminJournalList(
        $conn,
        $search,
        'All',
        'all',
        $sort,
        $page,
        $safety,
        $followUp
    );
}

$suffix = bin2hex(random_bytes(6));
$userId = 0;
$adminId = 0;

try {
    $adminName = 'Follow-up List QA Admin';
    $adminEmail = 'follow-up-list-' . $suffix . '@example.test';
    $password = 'not-a-login-hash';
    $insertAdmin = $conn->prepare(
        "INSERT INTO admin_accounts
            (full_name, email, password, role, account_status)
         VALUES (?, ?, ?, 'super_admin', 'active')"
    );
    $insertAdmin->bind_param('sss', $adminName, $adminEmail, $password);
    $insertAdmin->execute();
    followUpListQaAssert($insertAdmin->affected_rows === 1, 'QA Admin creation failed.');
    $adminId = (int)$conn->insert_id;
    $insertAdmin->close();

    $studentId = 'follow-up-list-' . $suffix;
    $studentEmail = $studentId . '@example.test';
    $insertUser = $conn->prepare(
        "INSERT INTO users
            (full_name, student_id, email, password, security_question, security_answer)
         VALUES ('Follow-up List QA Student', ?, ?, 'not-a-login-hash', 'qa', 'qa')"
    );
    $insertUser->bind_param('ss', $studentId, $studentEmail);
    $insertUser->execute();
    followUpListQaAssert($insertUser->affected_rows === 1, 'QA Student creation failed.');
    $userId = (int)$conn->insert_id;
    $insertUser->close();

    $needsJournalIds = [];
    for ($index = 1; $index <= 10; $index++) {
        $text = 'Needs follow-up list ' . $index . ' ' . $suffix;
        $journalId = followUpListQaJournal($conn, $userId, $text);
        followUpListQaScreening(
            $conn,
            $journalId,
            $userId,
            $text,
            $index % 2 === 0 ? 'potential_self_harm' : 'potential_distress'
        );
        $needsJournalIds[] = $journalId;
    }

    $ongoingText = 'Ongoing follow-up list ' . $suffix;
    $ongoingJournal = followUpListQaJournal($conn, $userId, $ongoingText);
    $ongoingScreening = followUpListQaScreening(
        $conn, $ongoingJournal, $userId, $ongoingText, 'potential_distress'
    );
    followUpListQaAssert(
        transitionJournalSafetyHumanReview(
            $conn, $adminId, $ongoingScreening, 0, JOURNAL_SAFETY_REVIEW_ONGOING
        )['success'] === true,
        'QA ongoing review creation failed.'
    );

    $closedText = 'Closed follow-up list ' . $suffix;
    $closedJournal = followUpListQaJournal($conn, $userId, $closedText);
    $closedScreening = followUpListQaScreening(
        $conn, $closedJournal, $userId, $closedText, 'potential_self_harm'
    );
    followUpListQaAssert(
        transitionJournalSafetyHumanReview(
            $conn, $adminId, $closedScreening, 0, JOURNAL_SAFETY_REVIEW_CLOSED
        )['success'] === true,
        'QA closed review creation failed.'
    );

    $noConcernText = 'No concern follow-up list ' . $suffix;
    $noConcernJournal = followUpListQaJournal($conn, $userId, $noConcernText);
    followUpListQaScreening(
        $conn, $noConcernJournal, $userId, $noConcernText, 'no_concern'
    );

    $historicalText = 'Historical closed follow-up list ' . $suffix;
    $historicalJournal = followUpListQaJournal($conn, $userId, $historicalText);
    $historicalScreening = followUpListQaScreening(
        $conn, $historicalJournal, $userId, $historicalText, 'potential_distress'
    );
    followUpListQaAssert(
        transitionJournalSafetyHumanReview(
            $conn, $adminId, $historicalScreening, 0, JOURNAL_SAFETY_REVIEW_CLOSED
        )['success'] === true,
        'QA historical review creation failed.'
    );
    $currentText = 'Fresh generation after closed review ' . $suffix;
    $edit = $conn->prepare('UPDATE journal_entries SET journal_text = ?, updated_at = NOW() WHERE id = ?');
    $edit->bind_param('si', $currentText, $historicalJournal);
    $edit->execute();
    followUpListQaAssert($edit->affected_rows === 1, 'QA journal edit failed.');
    $edit->close();
    followUpListQaScreening(
        $conn, $historicalJournal, $userId, $currentText, 'potential_distress'
    );

    $needs = followUpListQaFetch($conn, $studentId, 'all', 'needs_follow_up');
    followUpListQaAssert(
        $needs['total'] === 11 && count($needs['journals']) === 10 && $needs['total_pages'] === 2,
        'Needs follow-up filter or pagination is incorrect: ' . json_encode([
            'total' => $needs['total'],
            'rows' => count($needs['journals']),
            'pages' => $needs['total_pages'],
        ])
    );
    foreach ($needs['journals'] as $journal) {
        followUpListQaAssert(
            $journal['human_follow_up']['state'] === 'needs_follow_up',
            'Needs follow-up result contained another state.'
        );
    }
    $needsPageTwo = followUpListQaFetch(
        $conn, $studentId, 'all', 'needs_follow_up', 'newest', 2
    );
    followUpListQaAssert(count($needsPageTwo['journals']) === 1, 'Needs follow-up page two is incorrect.');

    $ongoing = followUpListQaFetch($conn, $studentId, 'review', 'ongoing');
    followUpListQaAssert(
        $ongoing['total'] === 1
            && $ongoing['journals'][0]['id'] === $ongoingJournal
            && $ongoing['journals'][0]['human_follow_up']['state'] === 'ongoing',
        'Search + Safety + Ongoing filter is incorrect.'
    );
    $closed = followUpListQaFetch($conn, $studentId, 'priority', 'closed');
    followUpListQaAssert(
        $closed['total'] === 1
            && $closed['journals'][0]['id'] === $closedJournal
            && $closed['journals'][0]['human_follow_up']['state'] === 'closed',
        'Safety + Closed filter included historical or unrelated review state.'
    );

    $all = followUpListQaFetch($conn, $studentId);
    $byId = [];
    foreach ($all['journals'] as $journal) {
        $byId[$journal['id']] = $journal;
    }
    followUpListQaAssert(
        isset($byId[$noConcernJournal])
            && $byId[$noConcernJournal]['human_follow_up'] === null,
        'Non-actionable Safety row received a Human Follow-up label.'
    );
    $historicalCurrent = followUpListQaFetch(
        $conn, $studentId, 'review', 'needs_follow_up', 'newest', 1
    );
    $historicalMatches = array_values(array_filter(
        $historicalCurrent['journals'],
        static fn(array $journal): bool => $journal['id'] === $historicalJournal
    ));
    followUpListQaAssert(
        count($historicalMatches) === 1
            && $historicalMatches[0]['human_follow_up']['state'] === 'needs_follow_up',
        'Historical closed review appeared as current after journal edit.'
    );

    $oldest = followUpListQaFetch($conn, $studentId, 'all', 'needs_follow_up', 'oldest', 1);
    $newest = followUpListQaFetch($conn, $studentId, 'all', 'needs_follow_up', 'newest', 1);
    followUpListQaAssert(
        $oldest['journals'][0]['id'] < $oldest['journals'][9]['id']
            && $newest['journals'][0]['id'] > $newest['journals'][9]['id'],
        'Human Follow-up filtering broke deterministic sorting.'
    );

    $normalized = normalizeAdminJournalListParameters([
        'search' => $studentId,
        'follow_up' => 'ongoing',
        'page' => '2',
    ]);
    followUpListQaAssert(
        $normalized['follow_up'] === 'ongoing' && $normalized['page'] === 2,
        'Human Follow-up navigation parameters were not preserved.'
    );

    $listSource = file_get_contents(dirname(__DIR__) . '/admin/journals.php');
    followUpListQaAssert(
        is_string($listSource)
            && str_contains($listSource, 'Human Follow-up')
            && str_contains($listSource, 'adminJournalHumanFollowUpFilters')
            && !str_contains($listSource, 'Start follow-up')
            && !str_contains($listSource, 'Close follow-up')
            && !str_contains($listSource, 'requireSuperAdmin(')
            && !str_contains($listSource, 'screenJournalSafety('),
        'Journal Monitoring list permissions, read-only behavior, or AI boundary regressed.'
    );

    foreach ([
        dirname(__DIR__) . '/auth/view_journal.php',
        dirname(__DIR__) . '/auth/history.php',
        dirname(__DIR__) . '/auth/dashboard.php',
        dirname(__DIR__) . '/student/journal.php',
        dirname(__DIR__) . '/admin/analytics.php',
        dirname(__DIR__) . '/admin/reports.php',
        dirname(__DIR__) . '/admin/report_export.php',
        dirname(__DIR__) . '/admin/feedback.php',
    ] as $unrelatedPath) {
        $source = file_get_contents($unrelatedPath);
        followUpListQaAssert(
            is_string($source)
                && !str_contains($source, 'journal_safety_human_reviews')
                && !str_contains($source, 'Human Follow-up'),
            basename($unrelatedPath) . ' exposes Human Follow-up data.'
        );
    }

    echo "Admin Journal Human Follow-up list QA passed.\n";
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
    if ($adminId > 0) {
        $cleanup = $conn->prepare('DELETE FROM admin_accounts WHERE admin_id = ?');
        if ($cleanup !== false) {
            $cleanup->bind_param('i', $adminId);
            $cleanup->execute();
            $cleanup->close();
        }
    }
}
