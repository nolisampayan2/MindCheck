<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/auth/includes/journal_safety_lifecycle.php';

const ADMIN_JOURNALS_PER_PAGE = 10;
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
function adminJournalSafetyFilters(): array
{
    return [
        'all' => 'All Safety states',
        'review' => 'Review recommended',
        'priority' => 'Priority review recommended',
        'unavailable' => 'Screening unavailable',
    ];
}

/** @return array<string,string> */
function adminJournalHumanFollowUpFilters(): array
{
    return [
        'all' => 'All follow-up states',
        'needs_follow_up' => 'Needs follow-up',
        'ongoing' => 'Ongoing',
        'closed' => 'Closed',
    ];
}

/** @return array<string,string> */
function adminJournalSortOptions(): array
{
    return ['newest' => 'Newest', 'oldest' => 'Oldest'];
}

/** @return array{search:string,emotion:string,status:string,safety:string,follow_up:string,sort:string,page:int} */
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

    $safetyInput = $input['safety'] ?? 'all';
    $safety = is_string($safetyInput)
        && array_key_exists($safetyInput, adminJournalSafetyFilters())
        ? $safetyInput
        : 'all';

    $followUpInput = $input['follow_up'] ?? 'all';
    $follow_up = is_string($followUpInput)
        && array_key_exists($followUpInput, adminJournalHumanFollowUpFilters())
        ? $followUpInput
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

    return compact('search', 'emotion', 'status', 'safety', 'follow_up', 'sort', 'page');
}

/** @return array{state:string,label:?string,screened_at:?string} */
function adminJournalSafetyState(array $journal): array
{
    $unavailable = static fn(string $label): array => [
        'state' => 'unavailable',
        'label' => $label,
        'screened_at' => null,
    ];

    if (($journal['safety_journal_id'] ?? null) === null) {
        return $unavailable('Not screened');
    }

    if (($journal['entry_type'] ?? null) !== 'text') {
        return $unavailable('Screening unavailable — invalid stored state');
    }

    $status = $journal['safety_screening_status'] ?? null;
    $classification = $journal['safety_classification'] ?? null;

    if ($status === 'not_screened') {
        return $classification === null
            ? $unavailable('Not screened')
            : $unavailable('Screening unavailable — invalid stored state');
    }

    if (!in_array($status, ['pending', 'failed', 'disabled', 'complete'], true)) {
        return $unavailable('Screening unavailable — invalid stored state');
    }

    if ($status !== 'complete' && $classification !== null) {
        return $unavailable('Screening unavailable — invalid stored state');
    }

    $textHash = $journal['safety_text_hash'] ?? null;
    $journalText = $journal['journal_text'] ?? null;
    if (!is_string($textHash)
        || preg_match('/\A[a-f0-9]{64}\z/D', $textHash) !== 1
        || !is_string($journalText)
        || !hash_equals($textHash, journalSafetyTextHash($journalText))) {
        return $unavailable('Screening unavailable — result is not current');
    }

    if ($status === 'pending') {
        return $unavailable('Screening pending');
    }
    if ($status === 'failed' || $status === 'disabled') {
        return $unavailable('Screening unavailable');
    }

    $screenedAt = $journal['safety_screened_at'] ?? null;
    $model = $journal['safety_model'] ?? null;
    $promptVersion = $journal['safety_prompt_version'] ?? null;
    $errorCodeIsNull = array_key_exists('safety_error_code', $journal)
        && $journal['safety_error_code'] === null;
    $timestamp = is_string($screenedAt)
        ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $screenedAt)
        : false;
    $timestampErrors = DateTimeImmutable::getLastErrors();
    $timestampIsValid = $timestamp !== false
        && ($timestampErrors === false
            || ($timestampErrors['warning_count'] === 0 && $timestampErrors['error_count'] === 0))
        && $timestamp->format('Y-m-d H:i:s') === $screenedAt;

    if (!$errorCodeIsNull
        || !$timestampIsValid
        || !is_string($model)
        || !journalSafetyValidProvenance($model, 64)
        || !is_string($promptVersion)
        || !journalSafetyValidProvenance($promptVersion, 32)) {
        return $unavailable('Screening unavailable — invalid stored state');
    }

    return match ($classification) {
        'no_concern' => [
            'state' => 'no_attention',
            'label' => null,
            'screened_at' => $screenedAt,
        ],
        'potential_distress' => [
            'state' => 'review_recommended',
            'label' => 'Review recommended',
            'screened_at' => $screenedAt,
        ],
        'potential_self_harm' => [
            'state' => 'priority_review',
            'label' => 'Priority review recommended',
            'screened_at' => $screenedAt,
        ],
        default => $unavailable('Screening unavailable — invalid stored state'),
    };
}

/**
 * Returns Human Follow-up state only for a valid current actionable screening.
 * A missing review is the derived needs_follow_up state; malformed persisted
 * review data fails closed and never exposes mutation controls.
 */
function adminJournalHumanFollowUpState(array $journal, array $safety): ?array
{
    if (!in_array($safety['state'] ?? null, ['review_recommended', 'priority_review'], true)) {
        return null;
    }

    $screeningId = filter_var($journal['safety_screening_id'] ?? null, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
    if ($screeningId === false) {
        return [
            'available' => false,
            'state' => 'unavailable',
            'label' => 'Follow-up unavailable',
        ];
    }

    if (($journal['human_review_id'] ?? null) === null) {
        $reviewFields = [
            'human_review_status', 'human_review_version', 'human_review_created_at',
            'human_review_updated_at', 'human_review_created_by_name',
            'human_review_updated_by_name',
        ];
        foreach ($reviewFields as $field) {
            if (($journal[$field] ?? null) !== null) {
                return [
                    'available' => false,
                    'state' => 'unavailable',
                    'label' => 'Follow-up unavailable',
                ];
            }
        }

        return [
            'available' => true,
            'state' => 'needs_follow_up',
            'label' => 'Needs follow-up',
            'screening_id' => (int)$screeningId,
            'review_id' => null,
            'version' => 0,
            'created_at' => null,
            'updated_at' => null,
            'created_by_name' => null,
            'updated_by_name' => null,
        ];
    }

    $reviewId = filter_var($journal['human_review_id'], FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
    $version = filter_var($journal['human_review_version'] ?? null, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
    $status = $journal['human_review_status'] ?? null;
    $createdAt = $journal['human_review_created_at'] ?? null;
    $updatedAt = $journal['human_review_updated_at'] ?? null;
    $createdByName = $journal['human_review_created_by_name'] ?? null;
    $updatedByName = $journal['human_review_updated_by_name'] ?? null;
    if ($reviewId === false
        || $version === false
        || !in_array($status, ['ongoing', 'closed'], true)
        || !adminJournalTimestampIsValid($createdAt)
        || !adminJournalTimestampIsValid($updatedAt)
        || !is_string($createdByName)
        || trim($createdByName) === ''
        || !is_string($updatedByName)
        || trim($updatedByName) === '') {
        return [
            'available' => false,
            'state' => 'unavailable',
            'label' => 'Follow-up unavailable',
        ];
    }

    return [
        'available' => true,
        'state' => $status,
        'label' => $status === 'ongoing' ? 'Ongoing' : 'Closed',
        'screening_id' => (int)$screeningId,
        'review_id' => (int)$reviewId,
        'version' => (int)$version,
        'created_at' => $createdAt,
        'updated_at' => $updatedAt,
        'created_by_name' => $createdByName,
        'updated_by_name' => $updatedByName,
    ];
}

/** Returns the compact list state without exposing reviewer provenance. */
function adminJournalListHumanFollowUpState(array $journal, array $safety): ?array
{
    if (!in_array($safety['state'] ?? null, ['review_recommended', 'priority_review'], true)) {
        return null;
    }

    if (($journal['human_review_id'] ?? null) === null) {
        return ($journal['human_review_status'] ?? null) === null
            && ($journal['human_review_version'] ?? null) === null
            ? ['state' => 'needs_follow_up', 'label' => 'Needs follow-up']
            : null;
    }

    $reviewId = filter_var($journal['human_review_id'], FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
    $version = filter_var($journal['human_review_version'] ?? null, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
    $status = $journal['human_review_status'] ?? null;
    if ($reviewId === false || $version === false || !in_array($status, ['ongoing', 'closed'], true)) {
        return null;
    }

    return [
        'state' => $status,
        'label' => $status === 'ongoing' ? 'Ongoing' : 'Closed',
    ];
}

function adminJournalTimestampIsValid(mixed $value): bool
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

function adminJournalSafetyValidCompleteSql(string $classification): string
{
    if (!in_array($classification, JOURNAL_SAFETY_LIFECYCLE_CLASSIFICATIONS, true)) {
        throw new InvalidArgumentException('Invalid Safety classification.');
    }

    return "journal_safety_screenings.journal_id IS NOT NULL
        AND BINARY journal_safety_screenings.screening_status = 'complete'
        AND BINARY journal_safety_screenings.classification = '" . $classification . "'
        AND BINARY journal_safety_screenings.text_hash REGEXP '^[0-9a-f]{64}$'
        AND BINARY journal_safety_screenings.text_hash = BINARY SHA2(journal_entries.journal_text, 256)
        AND journal_safety_screenings.screened_at IS NOT NULL
        AND journal_safety_screenings.model IS NOT NULL
        AND TRIM(journal_safety_screenings.model) <> ''
        AND CHAR_LENGTH(journal_safety_screenings.model) <= 64
        AND journal_safety_screenings.model NOT REGEXP '[[:cntrl:]]'
        AND journal_safety_screenings.prompt_version IS NOT NULL
        AND TRIM(journal_safety_screenings.prompt_version) <> ''
        AND CHAR_LENGTH(journal_safety_screenings.prompt_version) <= 32
        AND journal_safety_screenings.prompt_version NOT REGEXP '[[:cntrl:]]'
        AND journal_safety_screenings.error_code IS NULL";
}

function adminJournalSafetyFilterSql(string $filter): ?string
{
    if (!array_key_exists($filter, adminJournalSafetyFilters())) {
        throw new InvalidArgumentException('Invalid Safety filter.');
    }
    if ($filter === 'all') {
        return null;
    }
    if ($filter === 'review') {
        return '(' . adminJournalSafetyValidCompleteSql('potential_distress') . ')';
    }
    if ($filter === 'priority') {
        return '(' . adminJournalSafetyValidCompleteSql('potential_self_harm') . ')';
    }

    $validCompleteStates = array_map(
        static fn(string $classification): string => '('
            . adminJournalSafetyValidCompleteSql($classification) . ')',
        JOURNAL_SAFETY_LIFECYCLE_CLASSIFICATIONS
    );

    return 'NOT (' . implode(' OR ', $validCompleteStates) . ')';
}

function adminJournalActionableSafetySql(): string
{
    return '((' . adminJournalSafetyValidCompleteSql('potential_distress') . ') OR ('
        . adminJournalSafetyValidCompleteSql('potential_self_harm') . '))';
}

function adminJournalHumanFollowUpFilterSql(string $filter): ?string
{
    if (!array_key_exists($filter, adminJournalHumanFollowUpFilters())) {
        throw new InvalidArgumentException('Invalid Human Follow-up filter.');
    }
    if ($filter === 'all') {
        return null;
    }

    $actionable = adminJournalActionableSafetySql();
    if ($filter === 'needs_follow_up') {
        return $actionable . ' AND journal_safety_human_reviews.review_id IS NULL';
    }

    return $actionable
        . " AND journal_safety_human_reviews.review_id IS NOT NULL"
        . " AND BINARY journal_safety_human_reviews.status = '" . $filter . "'"
        . ' AND journal_safety_human_reviews.version >= 1';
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

function parseAdminSafetyScreeningId(mixed $value): ?int
{
    if (!is_string($value) || preg_match('/^[1-9][0-9]*$/D', $value) !== 1) {
        return null;
    }
    $parsed = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $parsed === false ? null : (int)$parsed;
}

function parseAdminSafetyReviewExpectedVersion(mixed $value): ?int
{
    if (!is_string($value) || preg_match('/^(?:0|[1-9][0-9]*)$/D', $value) !== 1) {
        return null;
    }
    $parsed = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    return $parsed === false ? null : (int)$parsed;
}

function adminJournalCanMutateHumanFollowUp(array $admin, ?array $humanFollowUp): bool
{
    return ($admin['role'] ?? null) === 'super_admin'
        && ($humanFollowUp['available'] ?? false) === true
        && in_array(
            $humanFollowUp['state'] ?? null,
            ['needs_follow_up', 'ongoing'],
            true
        );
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
 *   created_at:string,updated_at:?string,full_name:string,student_id:string,
 *   safety:array{state:string,label:?string,screened_at:?string}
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
            journal_entries.entry_type,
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
            users.student_id,
            journal_safety_screenings.screening_id AS safety_screening_id,
            journal_safety_screenings.journal_id AS safety_journal_id,
            journal_safety_screenings.screening_status AS safety_screening_status,
            journal_safety_screenings.classification AS safety_classification,
            journal_safety_screenings.text_hash AS safety_text_hash,
            journal_safety_screenings.screened_at AS safety_screened_at,
            journal_safety_screenings.model AS safety_model,
            journal_safety_screenings.prompt_version AS safety_prompt_version,
            journal_safety_screenings.error_code AS safety_error_code,
            journal_safety_human_reviews.review_id AS human_review_id,
            journal_safety_human_reviews.status AS human_review_status,
            journal_safety_human_reviews.version AS human_review_version,
            journal_safety_human_reviews.created_at AS human_review_created_at,
            journal_safety_human_reviews.updated_at AS human_review_updated_at,
            review_creator.full_name AS human_review_created_by_name,
            review_updater.full_name AS human_review_updated_by_name
         FROM journal_entries
         INNER JOIN users ON users.user_id = journal_entries.user_id
         LEFT JOIN journal_safety_current_generations
            ON journal_safety_current_generations.journal_id = journal_entries.id
         LEFT JOIN journal_safety_screenings
            ON journal_safety_screenings.journal_id = journal_safety_current_generations.journal_id
           AND journal_safety_screenings.screening_id = journal_safety_current_generations.screening_id
         LEFT JOIN journal_safety_human_reviews
            ON journal_safety_human_reviews.screening_id = journal_safety_screenings.screening_id
         LEFT JOIN admin_accounts AS review_creator
            ON review_creator.admin_id = journal_safety_human_reviews.created_by_admin_id
         LEFT JOIN admin_accounts AS review_updater
            ON review_updater.admin_id = journal_safety_human_reviews.updated_by_admin_id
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

    $safety = adminJournalSafetyState($row);
    $humanFollowUp = adminJournalHumanFollowUpState($row, $safety);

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
        'safety' => $safety,
        'human_follow_up' => $humanFollowUp,
    ];
}

/**
 * Returns only production text-journal metadata required by the monitoring list.
 *
 * @return array{
 *   journals:list<array{id:int,prompt:?string,ai_emotion:?string,ai_analysis_status:string,created_at:string,full_name:string,student_id:string,safety:array{state:string,label:?string,screened_at:?string}}>,
 *   total:int,page:int,per_page:int,total_pages:int,first_result:int,last_result:int
 * }
 */
function fetchAdminJournalList(
    mysqli $conn,
    string $search,
    string $emotion,
    string $status,
    string $sort,
    int $requestedPage,
    string $safety = 'all',
    string $followUp = 'all'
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
    if (!array_key_exists($safety, adminJournalSafetyFilters())) {
        throw new InvalidArgumentException('Invalid Safety filter.');
    }
    if (!array_key_exists($followUp, adminJournalHumanFollowUpFilters())) {
        throw new InvalidArgumentException('Invalid Human Follow-up filter.');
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

    $safetyFilterSql = adminJournalSafetyFilterSql($safety);
    if ($safetyFilterSql !== null) {
        $conditions[] = '(' . $safetyFilterSql . ')';
    }
    $followUpFilterSql = adminJournalHumanFollowUpFilterSql($followUp);
    if ($followUpFilterSql !== null) {
        $conditions[] = '(' . $followUpFilterSql . ')';
    }

    $whereSql = ' WHERE ' . implode(' AND ', $conditions);
    $joinSql = ' FROM journal_entries
        INNER JOIN users ON users.user_id = journal_entries.user_id
        LEFT JOIN journal_safety_current_generations
            ON journal_safety_current_generations.journal_id = journal_entries.id
        LEFT JOIN journal_safety_screenings
            ON journal_safety_screenings.journal_id = journal_safety_current_generations.journal_id
           AND journal_safety_screenings.screening_id = journal_safety_current_generations.screening_id
        LEFT JOIN journal_safety_human_reviews
            ON journal_safety_human_reviews.screening_id = journal_safety_screenings.screening_id';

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
            journal_entries.entry_type,
            journal_entries.prompt,
            journal_entries.journal_text,
            journal_entries.ai_emotion,
            journal_entries.ai_analysis_status,
            journal_entries.created_at,
            users.full_name,
            users.student_id,
            journal_safety_screenings.journal_id AS safety_journal_id,
            journal_safety_screenings.screening_status AS safety_screening_status,
            journal_safety_screenings.classification AS safety_classification,
            journal_safety_screenings.text_hash AS safety_text_hash,
            journal_safety_screenings.screened_at AS safety_screened_at,
            journal_safety_screenings.model AS safety_model,
            journal_safety_screenings.prompt_version AS safety_prompt_version,
            journal_safety_screenings.error_code AS safety_error_code,
            journal_safety_human_reviews.review_id AS human_review_id,
            journal_safety_human_reviews.status AS human_review_status,
            journal_safety_human_reviews.version AS human_review_version'
        . $joinSql . $whereSql . $orderSql . ' LIMIT ? OFFSET ?';
    $listTypes = $types . 'ii';
    $listParameters = [...$parameters, $perPage, $offset];
    $listStatement = $conn->prepare($listSql);
    $listStatement->bind_param($listTypes, ...$listParameters);
    $listStatement->execute();
    $result = $listStatement->get_result();
    $journals = [];

    while ($row = $result->fetch_assoc()) {
        $safetyState = adminJournalSafetyState($row);
        $journals[] = [
            'id' => (int)$row['id'],
            'prompt' => $row['prompt'] === null ? null : (string)$row['prompt'],
            'ai_emotion' => $row['ai_emotion'] === null ? null : (string)$row['ai_emotion'],
            'ai_analysis_status' => (string)$row['ai_analysis_status'],
            'created_at' => (string)$row['created_at'],
            'full_name' => (string)$row['full_name'],
            'student_id' => (string)$row['student_id'],
            'safety' => $safetyState,
            'human_follow_up' => adminJournalListHumanFollowUpState($row, $safetyState),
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
