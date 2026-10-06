<?php
declare(strict_types=1);

const ADMIN_JOURNALS_PER_PAGE = 20;
const ADMIN_JOURNALS_MAX_SEARCH_LENGTH = 100;
const ADMIN_JOURNALS_PROMPT_PREVIEW_LENGTH = 120;

/** @return list<string> */
function adminJournalEmotionFilters(): array
{
    return ['All', 'Happy', 'Sad', 'Anxious', 'Angry', 'Calm', 'Neutral'];
}

/** @return array<string,string> */
function adminJournalStatusFilters(): array
{
    return [
        'all' => 'All statuses',
        'complete' => 'Analysis available',
        'failed' => 'Analysis failed',
        'disabled' => 'Analysis unavailable — disabled',
        'pending' => 'Analysis pending',
        'not_analyzed' => 'Not analyzed',
    ];
}

/** @return array<string,string> */
function adminJournalSortOptions(): array
{
    return ['newest' => 'Newest', 'oldest' => 'Oldest'];
}

/** @return array{search:string,emotion:string,status:string,sort:string,page:int} */
function normalizeAdminJournalListParameters(array $input): array
{
    $searchInput = $input['search'] ?? '';
    $search = is_string($searchInput) ? trim($searchInput) : '';
    if (mb_strlen($search, 'UTF-8') > ADMIN_JOURNALS_MAX_SEARCH_LENGTH) {
        $search = mb_substr($search, 0, ADMIN_JOURNALS_MAX_SEARCH_LENGTH, 'UTF-8');
    }

    $emotionInput = $input['emotion'] ?? 'All';
    $emotion = is_string($emotionInput)
        && in_array($emotionInput, adminJournalEmotionFilters(), true)
        ? $emotionInput
        : 'All';

    $statusInput = $input['status'] ?? 'all';
    $status = is_string($statusInput)
        && array_key_exists($statusInput, adminJournalStatusFilters())
        ? $statusInput
        : 'all';

    $sortInput = $input['sort'] ?? 'newest';
    $sort = is_string($sortInput)
        && array_key_exists($sortInput, adminJournalSortOptions())
        ? $sortInput
        : 'newest';

    $pageInput = $input['page'] ?? 1;
    $page = is_scalar($pageInput) && preg_match('/^[0-9]+$/D', (string)$pageInput) === 1
        ? max(1, (int)$pageInput)
        : 1;

    return compact('search', 'emotion', 'status', 'sort', 'page');
}

function adminJournalEscapeLikeLiteral(string $value): string
{
    return str_replace(['=', '%', '_'], ['==', '=%', '=_'], $value);
}

function adminJournalStatusLabel(string $status, ?string $emotion): string
{
    return match ($status) {
        'complete' => in_array($emotion, array_slice(adminJournalEmotionFilters(), 1), true)
            ? 'Analysis available'
            : 'Analysis unavailable',
        'failed' => 'Analysis failed',
        'disabled' => 'Analysis unavailable — disabled',
        'pending' => 'Analysis pending',
        'not_analyzed' => 'Not analyzed',
        'not_applicable' => 'Not applicable',
        default => 'Analysis unavailable',
    };
}

function adminJournalDetectedEmotion(string $status, ?string $emotion): ?string
{
    return $status === 'complete'
        && in_array($emotion, array_slice(adminJournalEmotionFilters(), 1), true)
        ? $emotion
        : null;
}

function adminJournalPromptPreview(?string $prompt): string
{
    $normalized = trim((string)$prompt);
    if ($normalized === '') {
        return 'Prompt unavailable';
    }

    return mb_strlen($normalized, 'UTF-8') > ADMIN_JOURNALS_PROMPT_PREVIEW_LENGTH
        ? rtrim(mb_substr($normalized, 0, ADMIN_JOURNALS_PROMPT_PREVIEW_LENGTH - 1, 'UTF-8')) . '…'
        : $normalized;
}

function parseAdminJournalId(mixed $value): ?int
{
    if (!is_string($value) || preg_match('/^[1-9][0-9]*$/D', $value) !== 1) {
        return null;
    }

    $journalId = filter_var($value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);

    return $journalId === false ? null : $journalId;
}

function adminJournalAnalysisIsAvailable(array $journal): bool
{
    return ($journal['ai_analysis_status'] ?? null) === 'complete'
        && adminJournalDetectedEmotion('complete', $journal['ai_emotion'] ?? null) !== null
        && is_string($journal['ai_summary'] ?? null)
        && trim($journal['ai_summary']) !== ''
        && is_string($journal['ai_reflection'] ?? null)
        && trim($journal['ai_reflection']) !== '';
}

function adminJournalDetailStatusLabel(array $journal): string
{
    $status = is_string($journal['ai_analysis_status'] ?? null)
        ? $journal['ai_analysis_status']
        : '';

    if ($status === 'complete') {
        return adminJournalAnalysisIsAvailable($journal)
            ? 'Analysis available'
            : 'Analysis unavailable';
    }

    return adminJournalStatusLabel($status, null);
}

/**
 * Returns one production text journal with only the fields required for Admin review.
 *
 * @return array{
 *   id:int,prompt:?string,journal_text:?string,mood:?string,ai_emotion:?string,
 *   ai_summary:?string,ai_reflection:?string,ai_analysis_status:string,
 *   ai_analyzed_at:?string,ai_model:?string,ai_prompt_version:?string,
 *   created_at:string,updated_at:?string,full_name:string,student_id:string
 * }|null
 */
function fetchAdminJournalDetail(mysqli $conn, int $journalId): ?array
{
    if ($journalId < 1) {
        return null;
    }

    $statement = $conn->prepare(
        "SELECT
            journal_entries.id,
            journal_entries.prompt,
            journal_entries.journal_text,
            journal_entries.mood,
            journal_entries.ai_emotion,
            journal_entries.ai_summary,
            journal_entries.ai_reflection,
            journal_entries.ai_analysis_status,
            journal_entries.ai_analyzed_at,
            journal_entries.ai_model,
            journal_entries.ai_prompt_version,
            journal_entries.created_at,
            journal_entries.updated_at,
            users.full_name,
            users.student_id
         FROM journal_entries
         INNER JOIN users ON users.user_id = journal_entries.user_id
         WHERE journal_entries.id = ?
           AND BINARY journal_entries.entry_type = 'text'
         LIMIT 1"
    );
    $statement->bind_param('i', $journalId);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    $statement->close();

    if (!is_array($row)) {
        return null;
    }

    return [
        'id' => (int)$row['id'],
        'prompt' => $row['prompt'] === null ? null : (string)$row['prompt'],
        'journal_text' => $row['journal_text'] === null ? null : (string)$row['journal_text'],
        'mood' => $row['mood'] === null ? null : (string)$row['mood'],
        'ai_emotion' => $row['ai_emotion'] === null ? null : (string)$row['ai_emotion'],
        'ai_summary' => $row['ai_summary'] === null ? null : (string)$row['ai_summary'],
        'ai_reflection' => $row['ai_reflection'] === null ? null : (string)$row['ai_reflection'],
        'ai_analysis_status' => (string)$row['ai_analysis_status'],
        'ai_analyzed_at' => $row['ai_analyzed_at'] === null ? null : (string)$row['ai_analyzed_at'],
        'ai_model' => $row['ai_model'] === null ? null : (string)$row['ai_model'],
        'ai_prompt_version' => $row['ai_prompt_version'] === null ? null : (string)$row['ai_prompt_version'],
        'created_at' => (string)$row['created_at'],
        'updated_at' => $row['updated_at'] === null ? null : (string)$row['updated_at'],
        'full_name' => (string)$row['full_name'],
        'student_id' => (string)$row['student_id'],
    ];
}

/**
 * Returns only production text-journal metadata required by the monitoring list.
 *
 * @return array{
 *   journals:list<array{id:int,prompt:?string,ai_emotion:?string,ai_analysis_status:string,created_at:string,full_name:string,student_id:string}>,
 *   total:int,page:int,per_page:int,total_pages:int,first_result:int,last_result:int
 * }
 */
function fetchAdminJournalList(
    mysqli $conn,
    string $search,
    string $emotion,
    string $status,
    string $sort,
    int $requestedPage
): array {
    if (mb_strlen($search, 'UTF-8') > ADMIN_JOURNALS_MAX_SEARCH_LENGTH) {
        throw new InvalidArgumentException('Search input is too long.');
    }
    if (!in_array($emotion, adminJournalEmotionFilters(), true)) {
        throw new InvalidArgumentException('Invalid emotion filter.');
    }
    if (!array_key_exists($status, adminJournalStatusFilters())) {
        throw new InvalidArgumentException('Invalid status filter.');
    }
    if (!array_key_exists($sort, adminJournalSortOptions())) {
        throw new InvalidArgumentException('Invalid sort option.');
    }

    $conditions = ["BINARY journal_entries.entry_type = 'text'"];
    $types = '';
    $parameters = [];

    if ($search !== '') {
        $conditions[] = "(
            users.full_name LIKE ? ESCAPE '='
            OR users.student_id LIKE ? ESCAPE '='
        )";
        $literalSearch = '%' . adminJournalEscapeLikeLiteral($search) . '%';
        $types .= 'ss';
        array_push($parameters, $literalSearch, $literalSearch);
    }

    if ($emotion !== 'All') {
        $conditions[] = "journal_entries.ai_analysis_status = 'complete'
            AND BINARY journal_entries.ai_emotion = ?";
        $types .= 's';
        $parameters[] = $emotion;
    }

    if ($status !== 'all') {
        $conditions[] = 'BINARY journal_entries.ai_analysis_status = ?';
        $types .= 's';
        $parameters[] = $status;
    }

    $whereSql = ' WHERE ' . implode(' AND ', $conditions);
    $joinSql = ' FROM journal_entries INNER JOIN users ON users.user_id = journal_entries.user_id';

    $countStatement = $conn->prepare('SELECT COUNT(*) AS total' . $joinSql . $whereSql);
    if ($types !== '') {
        $countStatement->bind_param($types, ...$parameters);
    }
    $countStatement->execute();
    $total = (int)$countStatement->get_result()->fetch_assoc()['total'];
    $countStatement->close();

    $perPage = ADMIN_JOURNALS_PER_PAGE;
    $totalPages = max(1, (int)ceil($total / $perPage));
    $page = min(max(1, $requestedPage), $totalPages);
    $offset = ($page - 1) * $perPage;
    $orderSql = $sort === 'oldest'
        ? ' ORDER BY journal_entries.created_at ASC, journal_entries.id ASC'
        : ' ORDER BY journal_entries.created_at DESC, journal_entries.id DESC';

    $listSql = 'SELECT
            journal_entries.id,
            journal_entries.prompt,
            journal_entries.ai_emotion,
            journal_entries.ai_analysis_status,
            journal_entries.created_at,
            users.full_name,
            users.student_id'
        . $joinSql . $whereSql . $orderSql . ' LIMIT ? OFFSET ?';
    $listTypes = $types . 'ii';
    $listParameters = [...$parameters, $perPage, $offset];
    $listStatement = $conn->prepare($listSql);
    $listStatement->bind_param($listTypes, ...$listParameters);
    $listStatement->execute();
    $result = $listStatement->get_result();
    $journals = [];

    while ($row = $result->fetch_assoc()) {
        $journals[] = [
            'id' => (int)$row['id'],
            'prompt' => $row['prompt'] === null ? null : (string)$row['prompt'],
            'ai_emotion' => $row['ai_emotion'] === null ? null : (string)$row['ai_emotion'],
            'ai_analysis_status' => (string)$row['ai_analysis_status'],
            'created_at' => (string)$row['created_at'],
            'full_name' => (string)$row['full_name'],
            'student_id' => (string)$row['student_id'],
        ];
    }
    $listStatement->close();

    return [
        'journals' => $journals,
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
        'total_pages' => $totalPages,
        'first_result' => $total === 0 ? 0 : $offset + 1,
        'last_result' => $total === 0 ? 0 : min($offset + count($journals), $total),
    ];
}
