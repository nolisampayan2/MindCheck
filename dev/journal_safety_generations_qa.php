<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/auth/includes/journal_safety_lifecycle.php';
require_once dirname(__DIR__) . '/auth/includes/journal_safety_support.php';

function safetyGenerationQaAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function safetyGenerationQaScalar(mysqli $conn, string $sql, int $id): int
{
    $statement = $conn->prepare($sql);
    $statement->bind_param('i', $id);
    $statement->execute();
    $value = (int)$statement->get_result()->fetch_row()[0];
    $statement->close();
    return $value;
}

function safetyGenerationQaRow(mysqli $conn, int $screeningId): array
{
    $statement = $conn->prepare(
        'SELECT screening_id, journal_id, screening_status, classification, text_hash,
                error_code, screened_at, model, prompt_version, created_at, updated_at
         FROM journal_safety_screenings
         WHERE screening_id = ?'
    );
    $statement->bind_param('i', $screeningId);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    $statement->close();
    safetyGenerationQaAssert(is_array($row), 'Expected Safety generation was not found.');
    return $row;
}

function safetyGenerationQaCompletedAi(string $emotion = 'Neutral'): array
{
    return [
        'entry_type' => 'text',
        'ai_analysis_status' => 'complete',
        'ai_emotion' => $emotion,
        'ai_summary' => 'A valid stored summary.',
        'ai_reflection' => 'A valid stored supportive reflection.',
    ];
}

$approvedDisclaimer = 'AI-generated analysis may be inaccurate and should be reviewed in context. It is intended for supportive self-reflection and is not a medical diagnosis or clinical assessment.';
safetyGenerationQaAssert(
    journalAiDisclaimerText() === $approvedDisclaimer,
    'The Student AI disclaimer does not match the approved wording.'
);
safetyGenerationQaAssert(
    journalAiReflectionIsDisplayable(safetyGenerationQaCompletedAi()),
    'A valid completed AI reflection is not displayable.'
);
safetyGenerationQaAssert(
    trim(journalAiGeneralSupportMessage()) !== '',
    'The general Student support message is unavailable.'
);

foreach (['Sad', 'Anxious', 'Angry'] as $ordinaryEmotion) {
    safetyGenerationQaAssert(
        journalAiReflectionIsDisplayable(safetyGenerationQaCompletedAi($ordinaryEmotion)),
        $ordinaryEmotion . ' was not accepted as an ordinary completed AI emotion.'
    );
    safetyGenerationQaAssert(
        journalSafetySupportPresentation($ordinaryEmotion) === null,
        $ordinaryEmotion . ' incorrectly triggered targeted Safety support.'
    );
}

foreach (['1553', '0917-899-8727', '911'] as $crisisContact) {
    safetyGenerationQaAssert(
        !str_contains(journalAiGeneralSupportMessage(), $crisisContact),
        'General AI support copy contains a crisis contact.'
    );
}

$distressSupport = journalSafetySupportPresentation('potential_distress');
safetyGenerationQaAssert(
    is_array($distressSupport)
        && $distressSupport['show_resources'] === false
        && $distressSupport['resources'] === [],
    'Potential-distress support behavior changed unexpectedly.'
);
$selfHarmSupport = journalSafetySupportPresentation('potential_self_harm');
safetyGenerationQaAssert(
    is_array($selfHarmSupport)
        && $selfHarmSupport['show_resources'] === true
        && $selfHarmSupport['resources'] === journalSafetyPhilippineSupportResources(),
    'Potential-self-harm support resources changed unexpectedly.'
);
foreach (['no_concern', 'missing', 'failed', 'pending', 'stale'] as $nonTargetedSafetyState) {
    safetyGenerationQaAssert(
        journalSafetySupportPresentation($nonTargetedSafetyState) === null,
        $nonTargetedSafetyState . ' incorrectly triggered targeted Safety support.'
    );
}

$invalidAiCases = [
    array_merge(safetyGenerationQaCompletedAi(), ['entry_type' => 'drawing']),
    array_merge(safetyGenerationQaCompletedAi(), ['ai_analysis_status' => 'pending']),
    array_merge(safetyGenerationQaCompletedAi(), ['ai_analysis_status' => 'failed']),
    array_merge(safetyGenerationQaCompletedAi(), ['ai_emotion' => '']),
    array_merge(safetyGenerationQaCompletedAi(), ['ai_summary' => '']),
    array_merge(safetyGenerationQaCompletedAi(), ['ai_reflection' => '   ']),
];
foreach ($invalidAiCases as $invalidAiCase) {
    safetyGenerationQaAssert(
        !journalAiReflectionIsDisplayable($invalidAiCase),
        'An invalid or incomplete AI state was treated as displayable.'
    );
}

$studentDisplaySource = file_get_contents(dirname(__DIR__) . '/auth/view_journal.php');
safetyGenerationQaAssert(
    is_string($studentDisplaySource)
        && !str_contains($studentDisplaySource, 'screenJournalSafety(')
        && !str_contains($studentDisplaySource, 'analyzeJournalText('),
    'Student journal display invokes an AI provider service.'
);
safetyGenerationQaAssert(
    str_contains($studentDisplaySource, 'journalAiReflectionIsDisplayable($journal)')
        && str_contains($studentDisplaySource, 'journalAiDisclaimerText()')
        && str_contains($studentDisplaySource, 'journalAiGeneralSupportMessage()'),
    'Student completed-analysis messaging is not using the centralized presentation helpers.'
);
foreach (['safety_screening_status', 'safety_classification', 'safety_text_hash'] as $internalField) {
    safetyGenerationQaAssert(
        !preg_match('/<\?=\s*[^?]*' . preg_quote($internalField, '/') . '/s', $studentDisplaySource),
        'Student display renders internal Safety field ' . $internalField . '.'
    );
}
safetyGenerationQaAssert(
    !str_contains($studentDisplaySource, 'human_follow_up')
        && !str_contains($studentDisplaySource, 'safety_model')
        && !str_contains($studentDisplaySource, 'safety_prompt_version'),
    'Student display references internal Safety or Human Follow-up metadata.'
);

if (in_array('--presentation-only', $argv ?? [], true)) {
    echo "Journal AI disclaimer and support presentation QA passed.\n";
    exit(0);
}

require_once dirname(__DIR__) . '/database/connection.php';
require_once dirname(__DIR__) . '/admin/includes/admin_journals.php';

$suffix = bin2hex(random_bytes(8));
$studentId = 'safety-qa-' . $suffix;
$email = $studentId . '@example.test';
$userId = 0;
$journalIds = [];

try {
    $insertUser = $conn->prepare(
        "INSERT INTO users
            (full_name, student_id, email, password, security_question, security_answer)
         VALUES ('Safety Generation QA', ?, ?, 'not-a-login-hash', 'qa', 'qa')"
    );
    $insertUser->bind_param('ss', $studentId, $email);
    $insertUser->execute();
    safetyGenerationQaAssert($insertUser->affected_rows === 1, 'QA Student creation failed.');
    $userId = (int)$conn->insert_id;
    $insertUser->close();

    $textOne = 'Safety generation one ' . $suffix;
    $insertJournal = $conn->prepare(
        "INSERT INTO journal_entries
            (user_id, entry_type, prompt, journal_text, mood, ai_analysis_status, theme)
         VALUES (?, 'text', 'QA prompt', ?, 'Neutral', 'disabled', 'calm')"
    );
    $insertJournal->bind_param('is', $userId, $textOne);
    $insertJournal->execute();
    safetyGenerationQaAssert($insertJournal->affected_rows === 1, 'QA journal creation failed.');
    $journalId = (int)$conn->insert_id;
    $journalIds[] = $journalId;
    $insertJournal->close();

    $conn->begin_transaction();
    $generationOne = establishJournalSafetyState($conn, $journalId, $userId, $textOne, true);
    safetyGenerationQaAssert($generationOne['ok'] === true, 'Initial generation was not created.');
    $conn->commit();
    $screeningOne = (int)$generationOne['screening_id'];

    safetyGenerationQaAssert(
        persistJournalSafetySuccess(
            $conn,
            $screeningOne,
            $journalId,
            $userId,
            $textOne,
            journalSafetyTextHash($textOne),
            'no_concern',
            'qa-safety-model',
            'qa-v1'
        )['ok'] === true,
        'Initial generation did not complete.'
    );
    $immutableOne = safetyGenerationQaRow($conn, $screeningOne);

    $textTwo = 'Safety generation two ' . $suffix;
    $conn->begin_transaction();
    $edit = $conn->prepare(
        'UPDATE journal_entries SET journal_text = ?, updated_at = NOW()
         WHERE id = ? AND user_id = ? AND BINARY journal_text = BINARY ?'
    );
    $edit->bind_param('siis', $textTwo, $journalId, $userId, $textOne);
    $edit->execute();
    safetyGenerationQaAssert($edit->affected_rows === 1, 'First QA edit failed.');
    $edit->close();
    $generationTwo = establishJournalSafetyState($conn, $journalId, $userId, $textTwo, true);
    safetyGenerationQaAssert($generationTwo['ok'] === true, 'Second generation was not created.');
    $conn->commit();
    $screeningTwo = (int)$generationTwo['screening_id'];

    safetyGenerationQaAssert($screeningTwo !== $screeningOne, 'Journal edit reused a screening identity.');
    safetyGenerationQaAssert(
        persistJournalSafetyFailure(
            $conn,
            $screeningOne,
            $journalId,
            $userId,
            $textOne,
            journalSafetyTextHash($textOne),
            'TIMEOUT',
            'qa-safety-model',
            'qa-v1'
        )['ok'] === false,
        'Delayed failure changed an older generation.'
    );
    safetyGenerationQaAssert(
        persistJournalSafetySuccess(
            $conn,
            $screeningTwo,
            $journalId,
            $userId,
            $textTwo,
            journalSafetyTextHash($textTwo),
            'potential_self_harm',
            'qa-safety-model',
            'qa-v1'
        )['ok'] === true,
        'Second generation did not complete.'
    );

    safetyGenerationQaAssert(
        safetyGenerationQaRow($conn, $screeningOne) === $immutableOne,
        'The completed first generation was modified by a later edit.'
    );
    $detail = fetchAdminJournalDetail($conn, $journalId);
    safetyGenerationQaAssert(
        is_array($detail) && $detail['safety']['state'] === 'priority_review',
        'Admin detail did not select the valid current generation.'
    );
    safetyGenerationQaAssert(
        journalSafetySupportPresentation('potential_self_harm') !== null,
        'Preset Student support mapping changed unexpectedly.'
    );

    $textThree = 'Safety generation three ' . $suffix;
    $conn->begin_transaction();
    $edit = $conn->prepare(
        'UPDATE journal_entries SET journal_text = ?, updated_at = NOW()
         WHERE id = ? AND user_id = ? AND BINARY journal_text = BINARY ?'
    );
    $edit->bind_param('siis', $textThree, $journalId, $userId, $textTwo);
    $edit->execute();
    safetyGenerationQaAssert($edit->affected_rows === 1, 'Second QA edit failed.');
    $edit->close();
    $generationThree = establishJournalSafetyState($conn, $journalId, $userId, $textThree, true);
    safetyGenerationQaAssert($generationThree['ok'] === true, 'Third generation was not created.');
    $conn->commit();
    $screeningThree = (int)$generationThree['screening_id'];

    safetyGenerationQaAssert(
        persistJournalSafetyFailure(
            $conn,
            $screeningThree,
            $journalId,
            $userId,
            $textThree,
            journalSafetyTextHash($textThree),
            'TIMEOUT',
            'qa-safety-model',
            'qa-v1'
        )['ok'] === true,
        'Failure did not target the exact current generation.'
    );
    safetyGenerationQaAssert(
        safetyGenerationQaScalar(
            $conn,
            'SELECT COUNT(*) FROM journal_safety_screenings WHERE journal_id = ?',
            $journalId
        ) === 3,
        'Repeated edits did not retain three distinct generations.'
    );
    $currentStatement = $conn->prepare(
        'SELECT screening_id FROM journal_safety_current_generations WHERE journal_id = ?'
    );
    $currentStatement->bind_param('i', $journalId);
    $currentStatement->execute();
    $currentId = (int)$currentStatement->get_result()->fetch_row()[0];
    $currentStatement->close();
    safetyGenerationQaAssert($currentId === $screeningThree, 'Current-generation selection was not deterministic.');
    $detail = fetchAdminJournalDetail($conn, $journalId);
    safetyGenerationQaAssert(
        is_array($detail) && $detail['safety']['state'] === 'unavailable',
        'Admin detail treated a failed current generation as actionable.'
    );

    $missingText = 'No Safety generation ' . $suffix;
    $insertJournal = $conn->prepare(
        "INSERT INTO journal_entries
            (user_id, entry_type, prompt, journal_text, mood, ai_analysis_status, theme)
         VALUES (?, 'text', 'QA prompt', ?, 'Neutral', 'disabled', 'calm')"
    );
    $insertJournal->bind_param('is', $userId, $missingText);
    $insertJournal->execute();
    $missingJournalId = (int)$conn->insert_id;
    $journalIds[] = $missingJournalId;
    $insertJournal->close();
    $missingDetail = fetchAdminJournalDetail($conn, $missingJournalId);
    safetyGenerationQaAssert(
        is_array($missingDetail)
            && $missingDetail['safety']['state'] === 'unavailable'
            && $missingDetail['safety']['label'] === 'Not screened',
        'Missing screening was not kept distinct from no_concern.'
    );

    $stale = adminJournalSafetyState([
        'safety_journal_id' => $journalId,
        'entry_type' => 'text',
        'journal_text' => $textThree,
        'safety_screening_status' => 'complete',
        'safety_classification' => 'potential_self_harm',
        'safety_text_hash' => str_repeat('0', 64),
    ]);
    safetyGenerationQaAssert($stale['state'] === 'unavailable', 'Stale Safety state did not fail closed.');
    $malformed = adminJournalSafetyState([
        'safety_journal_id' => $journalId,
        'entry_type' => 'text',
        'journal_text' => $textThree,
        'safety_screening_status' => 'complete',
        'safety_classification' => 'potential_self_harm',
        'safety_text_hash' => journalSafetyTextHash($textThree),
        'safety_screened_at' => 'invalid',
        'safety_model' => '',
        'safety_prompt_version' => '',
        'safety_error_code' => null,
    ]);
    safetyGenerationQaAssert($malformed['state'] === 'unavailable', 'Malformed Safety state did not fail closed.');

    foreach ([
        dirname(__DIR__) . '/auth/view_journal.php',
        dirname(__DIR__) . '/admin/journals.php',
        dirname(__DIR__) . '/admin/journal.php',
    ] as $displayPath) {
        $source = file_get_contents($displayPath);
        safetyGenerationQaAssert(
            is_string($source) && !str_contains($source, 'screenJournalSafety('),
            basename($displayPath) . ' invokes Safety screening during display.'
        );
    }
    $studentSource = file_get_contents(dirname(__DIR__) . '/auth/view_journal.php');
    $adminSource = file_get_contents(dirname(__DIR__) . '/admin/includes/admin_journals.php');
    safetyGenerationQaAssert(
        is_string($studentSource) && str_contains($studentSource, 'journal_safety_current_generations'),
        'Student display does not use the explicit current generation.'
    );
    safetyGenerationQaAssert(
        is_string($adminSource) && substr_count($adminSource, 'journal_safety_current_generations') >= 2,
        'Admin list/detail do not both use the explicit current generation.'
    );

    $delete = $conn->prepare('DELETE FROM journal_entries WHERE id = ? AND user_id = ?');
    $delete->bind_param('ii', $journalId, $userId);
    $delete->execute();
    safetyGenerationQaAssert($delete->affected_rows === 1, 'Journal deletion failed.');
    $delete->close();
    safetyGenerationQaAssert(
        safetyGenerationQaScalar(
            $conn,
            'SELECT COUNT(*) FROM journal_safety_screenings WHERE journal_id = ?',
            $journalId
        ) === 0,
        'Journal deletion did not cascade Safety generations.'
    );
    safetyGenerationQaAssert(
        safetyGenerationQaScalar(
            $conn,
            'SELECT COUNT(*) FROM journal_safety_current_generations WHERE journal_id = ?',
            $journalId
        ) === 0,
        'Journal deletion did not remove the current-generation pointer.'
    );

    echo "Journal Safety generations QA passed.\n";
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
}
