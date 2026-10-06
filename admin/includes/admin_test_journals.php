<?php
declare(strict_types=1);

const ADMIN_TEST_JOURNAL_MAX_CHARACTERS = 5000;
const ADMIN_TEST_JOURNAL_RETENTION_DAYS = 7;
const ADMIN_TEST_JOURNAL_DEFAULT_LIST_LIMIT = 50;
const ADMIN_TEST_JOURNAL_MAX_LIST_LIMIT = 100;
const ADMIN_TEST_JOURNAL_MAX_CLEANUP_ROWS = 500;

/** @return list<string> */
function adminTestJournalThemes(): array
{
    return ['default', 'calm', 'ocean', 'blossom', 'dark', 'sunny'];
}

function parseAdminTestJournalId(mixed $value): ?int
{
    if (!is_scalar($value) || preg_match('/^[1-9][0-9]*$/D', (string)$value) !== 1) {
        return null;
    }

    $id = filter_var((string)$value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => PHP_INT_MAX],
    ]);

    return $id === false ? null : $id;
}

/**
 * Derive test-journal ownership only from the authenticated Admin session and
 * the account freshly loaded by admin_auth_bootstrap.php.
 */
function authenticatedAdminTestJournalOwnerId(array $admin): int
{
    $sessionAdminId = $_SESSION['admin_id'] ?? null;
    $databaseAdminId = filter_var($admin['admin_id'] ?? null, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => PHP_INT_MAX],
    ]);

    if (!is_int($sessionAdminId)
        || $sessionAdminId < 1
        || $databaseAdminId === false
        || $databaseAdminId !== $sessionAdminId) {
        throw new LogicException('An authenticated administrator is required.');
    }

    return $sessionAdminId;
}

function trimAdminTestJournalText(string $value): string
{
    $trimmed = preg_replace('/^\s+|\s+$/u', '', $value);

    return is_string($trimmed) ? $trimmed : trim($value);
}

/**
 * @return array{valid:bool,journal_text:string,theme:string,prompt_id:?int,errors:list<string>}
 */
function validateAdminTestJournalInput(
    mixed $journalTextInput,
    mixed $themeInput,
    mixed $promptIdInput
): array {
    $journalText = is_string($journalTextInput)
        ? trimAdminTestJournalText($journalTextInput)
        : '';
    $theme = is_string($themeInput) ? strtolower(trim($themeInput)) : '';
    $promptId = parseAdminTestJournalId($promptIdInput);
    $errors = [];

    if ($journalText === '') {
        $errors[] = 'Please write something before saving.';
    } elseif (mb_strlen($journalText, 'UTF-8') > ADMIN_TEST_JOURNAL_MAX_CHARACTERS) {
        $errors[] = 'The test journal entry must be 5,000 characters or fewer.';
    }

    if (!in_array($theme, adminTestJournalThemes(), true)) {
        $errors[] = 'Please choose one of the available journal themes.';
    }

    if ($promptId === null) {
        $errors[] = 'Please choose one of the available reflection prompts.';
    }

    return [
        'valid' => $errors === [],
        'journal_text' => $journalText,
        'theme' => $theme,
        'prompt_id' => $promptId,
        'errors' => $errors,
    ];
}

/** @return array{prompt_id:int,prompt_text:string}|null */
function findActiveAdminTestJournalPrompt(mysqli $conn, int $promptId): ?array
{
    $statement = $conn->prepare(
        "SELECT prompt_id, prompt_text
         FROM journal_prompts
         WHERE prompt_id = ? AND BINARY status = 'active'
         LIMIT 1"
    );
    if ($statement === false) {
        throw new RuntimeException('The reflection prompt could not be checked.');
    }

    try {
        $statement->bind_param('i', $promptId);
        if (!$statement->execute()) {
            throw new RuntimeException('The reflection prompt could not be checked.');
        }

        $row = $statement->get_result()->fetch_assoc();
        if (!is_array($row)) {
            return null;
        }

        return [
            'prompt_id' => (int)$row['prompt_id'],
            'prompt_text' => (string)$row['prompt_text'],
        ];
    } finally {
        $statement->close();
    }
}

/**
 * @return array{valid:bool,journal_text:string,theme:string,prompt_id:?int,errors:list<string>}
 */
function validateAdminTestJournalForPersistence(
    mysqli $conn,
    mixed $journalTextInput,
    mixed $themeInput,
    mixed $promptIdInput
): array {
    $validation = validateAdminTestJournalInput(
        $journalTextInput,
        $themeInput,
        $promptIdInput
    );

    if ($validation['valid']
        && $validation['prompt_id'] !== null
        && findActiveAdminTestJournalPrompt($conn, $validation['prompt_id']) === null) {
        $validation['valid'] = false;
        $validation['errors'][] = 'That reflection prompt is no longer available.';
    }

    return $validation;
}

/**
 * @throws InvalidArgumentException when journal input or prompt selection is invalid.
 */
function createAdminTestJournal(
    mysqli $conn,
    array $admin,
    mixed $journalTextInput,
    mixed $themeInput,
    mixed $promptIdInput
): int {
    $adminId = authenticatedAdminTestJournalOwnerId($admin);
    $validation = validateAdminTestJournalForPersistence(
        $conn,
        $journalTextInput,
        $themeInput,
        $promptIdInput
    );
    if (!$validation['valid'] || $validation['prompt_id'] === null) {
        throw new InvalidArgumentException(implode(' ', $validation['errors']));
    }

    $journalText = $validation['journal_text'];
    $theme = $validation['theme'];
    $promptId = $validation['prompt_id'];
    $retentionDays = ADMIN_TEST_JOURNAL_RETENTION_DAYS;
    $statement = $conn->prepare(
        "INSERT INTO admin_test_journal_entries (
            admin_id, prompt_id, prompt_text, journal_text, theme,
            ai_analysis_status, expires_at
         )
         SELECT ?, prompt_id, prompt_text, ?, ?, 'not_analyzed',
                DATE_ADD(NOW(), INTERVAL ? DAY)
         FROM journal_prompts
         WHERE prompt_id = ? AND BINARY status = 'active'"
    );
    if ($statement === false) {
        throw new RuntimeException('The test journal could not be created.');
    }

    try {
        $statement->bind_param(
            'issii',
            $adminId,
            $journalText,
            $theme,
            $retentionDays,
            $promptId
        );
        if (!$statement->execute() || $statement->affected_rows !== 1) {
            throw new RuntimeException('The test journal could not be created.');
        }

        $journalId = (int)$conn->insert_id;
        if ($journalId < 1) {
            throw new RuntimeException('The test journal could not be created.');
        }

        return $journalId;
    } finally {
        $statement->close();
    }
}

/** @return array<string,mixed>|null */
function fetchOwnedAdminTestJournal(mysqli $conn, array $admin, int $journalId): ?array
{
    if ($journalId < 1) {
        return null;
    }

    $adminId = authenticatedAdminTestJournalOwnerId($admin);
    $statement = $conn->prepare(
        'SELECT id, admin_id, prompt_id, prompt_text, journal_text, theme,
                local_mood, ai_emotion, ai_summary, ai_reflection,
                ai_analysis_status, ai_error_code, ai_analyzed_at, ai_model,
                ai_prompt_version, created_at, updated_at, expires_at
         FROM admin_test_journal_entries
         WHERE id = ? AND admin_id = ? AND expires_at > NOW()
         LIMIT 1'
    );
    if ($statement === false) {
        throw new RuntimeException('The test journal could not be loaded.');
    }

    try {
        $statement->bind_param('ii', $journalId, $adminId);
        if (!$statement->execute()) {
            throw new RuntimeException('The test journal could not be loaded.');
        }

        $row = $statement->get_result()->fetch_assoc();
        return is_array($row) ? $row : null;
    } finally {
        $statement->close();
    }
}

/** @return list<array<string,mixed>> */
function fetchOwnedAdminTestJournals(
    mysqli $conn,
    array $admin,
    int $limit = ADMIN_TEST_JOURNAL_DEFAULT_LIST_LIMIT,
    int $offset = 0
): array {
    $adminId = authenticatedAdminTestJournalOwnerId($admin);
    $boundedLimit = max(1, min(ADMIN_TEST_JOURNAL_MAX_LIST_LIMIT, $limit));
    $boundedOffset = max(0, $offset);
    $statement = $conn->prepare(
        'SELECT id, admin_id, prompt_id, prompt_text, journal_text, theme,
                local_mood, ai_emotion, ai_summary, ai_reflection,
                ai_analysis_status, ai_error_code, ai_analyzed_at, ai_model,
                ai_prompt_version, created_at, updated_at, expires_at
         FROM admin_test_journal_entries
         WHERE admin_id = ? AND expires_at > NOW()
         ORDER BY created_at DESC, id DESC
         LIMIT ? OFFSET ?'
    );
    if ($statement === false) {
        throw new RuntimeException('The test journals could not be loaded.');
    }

    try {
        $statement->bind_param('iii', $adminId, $boundedLimit, $boundedOffset);
        if (!$statement->execute()) {
            throw new RuntimeException('The test journals could not be loaded.');
        }

        $journals = [];
        $result = $statement->get_result();
        while ($row = $result->fetch_assoc()) {
            $journals[] = $row;
        }

        return $journals;
    } finally {
        $statement->close();
    }
}

function countOwnedAdminTestJournals(mysqli $conn, array $admin): int
{
    $adminId = authenticatedAdminTestJournalOwnerId($admin);
    $statement = $conn->prepare(
        'SELECT COUNT(*) AS total
         FROM admin_test_journal_entries
         WHERE admin_id = ? AND expires_at > NOW()'
    );
    if ($statement === false) {
        throw new RuntimeException('The test journals could not be counted.');
    }

    try {
        $statement->bind_param('i', $adminId);
        if (!$statement->execute()) {
            throw new RuntimeException('The test journals could not be counted.');
        }

        $row = $statement->get_result()->fetch_assoc();
        return is_array($row) ? max(0, (int)$row['total']) : 0;
    } finally {
        $statement->close();
    }
}

/**
 * @return array{success:bool,changed:bool,analysis_required:bool,code:string}
 * @throws InvalidArgumentException when journal input or prompt selection is invalid.
 */
function updateOwnedAdminTestJournal(
    mysqli $conn,
    array $admin,
    int $journalId,
    mixed $journalTextInput,
    mixed $themeInput,
    mixed $promptIdInput
): array {
    if ($journalId < 1) {
        return ['success' => false, 'changed' => false, 'analysis_required' => false, 'code' => 'NOT_FOUND'];
    }

    $adminId = authenticatedAdminTestJournalOwnerId($admin);
    $validation = validateAdminTestJournalForPersistence(
        $conn,
        $journalTextInput,
        $themeInput,
        $promptIdInput
    );
    if (!$validation['valid'] || $validation['prompt_id'] === null) {
        throw new InvalidArgumentException(implode(' ', $validation['errors']));
    }

    $prompt = findActiveAdminTestJournalPrompt($conn, $validation['prompt_id']);
    if ($prompt === null) {
        throw new InvalidArgumentException('That reflection prompt is no longer available.');
    }

    $current = fetchOwnedAdminTestJournal($conn, $admin, $journalId);
    if ($current === null) {
        return ['success' => false, 'changed' => false, 'analysis_required' => false, 'code' => 'NOT_FOUND'];
    }

    $journalText = $validation['journal_text'];
    $theme = $validation['theme'];
    $promptId = $prompt['prompt_id'];
    $promptText = $prompt['prompt_text'];
    $textChanged = $journalText !== (string)$current['journal_text'];
    $metadataChanged = $promptId !== (int)$current['prompt_id']
        || $promptText !== (string)$current['prompt_text']
        || $theme !== (string)$current['theme'];

    if (!$textChanged && !$metadataChanged) {
        return ['success' => true, 'changed' => false, 'analysis_required' => false, 'code' => 'UNCHANGED'];
    }

    $oldJournalText = (string)$current['journal_text'];
    $oldTheme = (string)$current['theme'];
    $oldPromptId = $current['prompt_id'] === null ? null : (int)$current['prompt_id'];
    $sql = $textChanged
        ? "UPDATE admin_test_journal_entries
           SET prompt_id = ?, prompt_text = ?, journal_text = ?, theme = ?,
               local_mood = NULL,
               ai_emotion = NULL, ai_summary = NULL, ai_reflection = NULL,
               ai_analysis_status = 'not_analyzed', ai_error_code = NULL,
               ai_analyzed_at = NULL, ai_model = NULL, ai_prompt_version = NULL,
               updated_at = NOW()
           WHERE id = ? AND admin_id = ? AND expires_at > NOW()
           AND journal_text = ? AND theme = ? AND prompt_id <=> ?"
        : "UPDATE admin_test_journal_entries
           SET prompt_id = ?, prompt_text = ?, journal_text = ?, theme = ?,
               updated_at = NOW()
           WHERE id = ? AND admin_id = ? AND expires_at > NOW()
           AND journal_text = ? AND theme = ? AND prompt_id <=> ?";
    $statement = $conn->prepare($sql);
    if ($statement === false) {
        throw new RuntimeException('The test journal could not be updated.');
    }

    try {
        $statement->bind_param(
            'isssiissi',
            $promptId,
            $promptText,
            $journalText,
            $theme,
            $journalId,
            $adminId,
            $oldJournalText,
            $oldTheme,
            $oldPromptId
        );
        if (!$statement->execute()) {
            throw new RuntimeException('The test journal could not be updated.');
        }

        if ($statement->affected_rows === 1) {
            return [
                'success' => true,
                'changed' => true,
                'analysis_required' => $textChanged,
                'code' => $textChanged ? 'TEXT_CHANGED' : 'METADATA_CHANGED',
            ];
        }
    } finally {
        $statement->close();
    }

    return fetchOwnedAdminTestJournal($conn, $admin, $journalId) === null
        ? ['success' => false, 'changed' => false, 'analysis_required' => false, 'code' => 'NOT_FOUND']
        : ['success' => false, 'changed' => false, 'analysis_required' => false, 'code' => 'CONFLICT'];
}

function deleteOwnedAdminTestJournal(mysqli $conn, array $admin, int $journalId): bool
{
    if ($journalId < 1) {
        return false;
    }

    $adminId = authenticatedAdminTestJournalOwnerId($admin);
    $statement = $conn->prepare(
        'DELETE FROM admin_test_journal_entries
         WHERE id = ? AND admin_id = ? AND expires_at > NOW()'
    );
    if ($statement === false) {
        throw new RuntimeException('The test journal could not be deleted.');
    }

    try {
        $statement->bind_param('ii', $journalId, $adminId);
        if (!$statement->execute()) {
            throw new RuntimeException('The test journal could not be deleted.');
        }

        return $statement->affected_rows === 1;
    } finally {
        $statement->close();
    }
}

function cleanupExpiredAdminTestJournals(
    mysqli $conn,
    array $admin,
    int $limit = 100
): int {
    $adminId = authenticatedAdminTestJournalOwnerId($admin);
    $boundedLimit = max(1, min(ADMIN_TEST_JOURNAL_MAX_CLEANUP_ROWS, $limit));
    $statement = $conn->prepare(
        'DELETE FROM admin_test_journal_entries
         WHERE admin_id = ? AND expires_at <= NOW()
         ORDER BY expires_at ASC, id ASC
         LIMIT ?'
    );
    if ($statement === false) {
        throw new RuntimeException('Expired test journals could not be cleaned up.');
    }

    try {
        $statement->bind_param('ii', $adminId, $boundedLimit);
        if (!$statement->execute()) {
            throw new RuntimeException('Expired test journals could not be cleaned up.');
        }

        return max(0, $statement->affected_rows);
    } finally {
        $statement->close();
    }
}
