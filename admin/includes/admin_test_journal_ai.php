<?php
declare(strict_types=1);

require_once __DIR__ . '/admin_test_journals.php';
require_once dirname(__DIR__, 2) . '/auth/includes/journal_ai_service.php';

/** @return list<string> */
function adminTestJournalAiFailureCodes(): array
{
    return [
        'NOT_CONFIGURED',
        'INVALID_INPUT',
        'PROVIDER_ERROR',
        'TIMEOUT',
        'RATE_LIMIT',
        'INVALID_JSON',
        'INVALID_STRUCTURE',
        'INVALID_EMOTION',
        'OUTPUT_TOO_LONG',
    ];
}

function boundedAdminTestJournalAiErrorCode(mixed $errorCode): string
{
    return is_string($errorCode)
        && in_array($errorCode, adminTestJournalAiFailureCodes(), true)
            ? $errorCode
            : 'PROVIDER_ERROR';
}

/**
 * Runs at most one provider attempt for a newly created, Admin-owned test journal.
 * The journal is already persisted before this function is called and is never
 * deleted if analysis or result persistence fails.
 *
 * @return array{status:string,analysis_attempted:bool}
 */
function analyzeOwnedAdminTestJournal(mysqli $conn, array $admin, int $journalId): array
{
    if ($journalId < 1) {
        return ['status' => 'skipped', 'analysis_attempted' => false];
    }

    $adminId = authenticatedAdminTestJournalOwnerId($admin);

    if (!isJournalAiEnabled()) {
        $disabledStatement = $conn->prepare(
            "UPDATE admin_test_journal_entries
             SET ai_analysis_status = 'disabled', ai_error_code = NULL,
                 ai_emotion = NULL, ai_summary = NULL, ai_reflection = NULL,
                 ai_analyzed_at = NULL, ai_model = NULL, ai_prompt_version = NULL,
                 updated_at = NOW()
             WHERE id = ? AND admin_id = ? AND expires_at > NOW()
             AND ai_analysis_status = 'not_analyzed'"
        );
        if ($disabledStatement === false) {
            return ['status' => 'not_analyzed', 'analysis_attempted' => false];
        }

        try {
            $disabledStatement->bind_param('ii', $journalId, $adminId);
            if (!$disabledStatement->execute()) {
                return ['status' => 'not_analyzed', 'analysis_attempted' => false];
            }

            return [
                'status' => $disabledStatement->affected_rows === 1 ? 'disabled' : 'skipped',
                'analysis_attempted' => false,
            ];
        } finally {
            $disabledStatement->close();
        }
    }

    $claimStatement = $conn->prepare(
        "UPDATE admin_test_journal_entries
         SET ai_analysis_status = 'pending', ai_error_code = NULL,
             ai_emotion = NULL, ai_summary = NULL, ai_reflection = NULL,
             ai_analyzed_at = NULL, ai_model = NULL, ai_prompt_version = NULL,
             updated_at = NOW()
         WHERE id = ? AND admin_id = ? AND expires_at > NOW()
         AND ai_analysis_status = 'not_analyzed'"
    );
    if ($claimStatement === false) {
        return ['status' => 'not_analyzed', 'analysis_attempted' => false];
    }

    try {
        $claimStatement->bind_param('ii', $journalId, $adminId);
        if (!$claimStatement->execute() || $claimStatement->affected_rows !== 1) {
            return ['status' => 'skipped', 'analysis_attempted' => false];
        }
    } finally {
        $claimStatement->close();
    }

    $textStatement = $conn->prepare(
        "SELECT journal_text
         FROM admin_test_journal_entries
         WHERE id = ? AND admin_id = ? AND expires_at > NOW()
         AND ai_analysis_status = 'pending'
         LIMIT 1"
    );
    if ($textStatement === false) {
        return ['status' => 'pending', 'analysis_attempted' => false];
    }

    try {
        $textStatement->bind_param('ii', $journalId, $adminId);
        if (!$textStatement->execute()) {
            return ['status' => 'pending', 'analysis_attempted' => false];
        }
        $row = $textStatement->get_result()->fetch_assoc();
        if (!is_array($row) || !is_string($row['journal_text'] ?? null)) {
            return ['status' => 'pending', 'analysis_attempted' => false];
        }
        $journalText = $row['journal_text'];
    } finally {
        $textStatement->close();
    }

    try {
        $analysis = analyzeJournalText($journalText);
    } catch (Throwable) {
        $analysis = journalAiFailure('PROVIDER_ERROR');
    }

    $model = is_string($analysis['model'] ?? null) ? $analysis['model'] : null;
    $promptVersion = is_string($analysis['prompt_version'] ?? null)
        ? $analysis['prompt_version']
        : null;
    $successfulData = $analysis['data'] ?? null;
    $isSuccessful = ($analysis['ok'] ?? false) === true
        && is_array($successfulData)
        && $model !== null
        && $promptVersion !== null
        && in_array($successfulData['emotion'] ?? null, JOURNAL_AI_EMOTIONS, true)
        && is_string($successfulData['summary'] ?? null)
        && is_string($successfulData['reflection'] ?? null);

    if ($isSuccessful) {
        $emotion = $successfulData['emotion'];
        $summary = $successfulData['summary'];
        $reflection = $successfulData['reflection'];
        $completeStatement = $conn->prepare(
            "UPDATE admin_test_journal_entries
             SET ai_emotion = ?, ai_summary = ?, ai_reflection = ?,
                 ai_analysis_status = 'complete', ai_error_code = NULL,
                 ai_analyzed_at = NOW(), ai_model = ?, ai_prompt_version = ?,
                 updated_at = NOW()
             WHERE id = ? AND admin_id = ? AND expires_at > NOW()
             AND ai_analysis_status = 'pending' AND journal_text = ?"
        );
        if ($completeStatement !== false) {
            try {
                $completeStatement->bind_param(
                    'sssssiis',
                    $emotion,
                    $summary,
                    $reflection,
                    $model,
                    $promptVersion,
                    $journalId,
                    $adminId,
                    $journalText
                );
                if ($completeStatement->execute() && $completeStatement->affected_rows === 1) {
                    return ['status' => 'complete', 'analysis_attempted' => true];
                }
            } finally {
                $completeStatement->close();
            }
        }

        return ['status' => 'pending', 'analysis_attempted' => true];
    }

    $errorCode = boundedAdminTestJournalAiErrorCode($analysis['error_code'] ?? null);
    $failedStatement = $conn->prepare(
        "UPDATE admin_test_journal_entries
         SET ai_emotion = NULL, ai_summary = NULL, ai_reflection = NULL,
             ai_analysis_status = 'failed', ai_error_code = ?,
             ai_analyzed_at = NOW(), ai_model = ?, ai_prompt_version = ?,
             updated_at = NOW()
         WHERE id = ? AND admin_id = ? AND expires_at > NOW()
         AND ai_analysis_status = 'pending' AND journal_text = ?"
    );
    if ($failedStatement !== false) {
        try {
            $failedStatement->bind_param(
                'sssiis',
                $errorCode,
                $model,
                $promptVersion,
                $journalId,
                $adminId,
                $journalText
            );
            if ($failedStatement->execute() && $failedStatement->affected_rows === 1) {
                return ['status' => 'failed', 'analysis_attempted' => true];
            }
        } finally {
            $failedStatement->close();
        }
    }

    return ['status' => 'pending', 'analysis_attempted' => true];
}
