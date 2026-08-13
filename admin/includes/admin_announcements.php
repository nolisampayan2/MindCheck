<?php
declare(strict_types=1);

const ADMIN_ANNOUNCEMENTS_PER_PAGE = 20;
const ADMIN_ANNOUNCEMENT_TITLE_MAX_LENGTH = 150;
const ADMIN_ANNOUNCEMENT_CONTENT_MAX_LENGTH = 5000;

/** @return list<string> */
function adminAnnouncementStatusFilters(): array
{
    return ['All', 'Published', 'Draft', 'Archived'];
}

/** @return array{status:string,page:int} */
function normalizeAdminAnnouncementListParameters(array $input): array
{
    $statusInput = $input['status'] ?? 'All';
    $status = is_string($statusInput)
        && in_array($statusInput, adminAnnouncementStatusFilters(), true)
        ? $statusInput
        : 'All';

    $pageInput = $input['page'] ?? 1;
    $page = is_scalar($pageInput) && preg_match('/^\d+$/D', (string)$pageInput) === 1
        ? max(1, (int)$pageInput)
        : 1;

    return ['status' => $status, 'page' => $page];
}

function parseAdminAnnouncementId(mixed $value): ?int
{
    if (!is_scalar($value) || preg_match('/^[1-9]\d*$/D', (string)$value) !== 1) {
        return null;
    }

    $id = filter_var((string)$value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => PHP_INT_MAX],
    ]);

    return $id === false ? null : $id;
}

function trimAdminAnnouncementText(string $value): string
{
    $trimmed = preg_replace('/^\s+|\s+$/u', '', $value);

    return is_string($trimmed) ? $trimmed : trim($value);
}

function containsAdminAnnouncementMarkup(string $value): bool
{
    return preg_match('/<\/?[A-Za-z][^>]*>/u', $value) === 1;
}

/**
 * @return array{valid:bool,title:string,content:string,errors:list<string>}
 */
function validateAdminAnnouncementInput(mixed $titleInput, mixed $contentInput): array
{
    $title = is_string($titleInput) ? trimAdminAnnouncementText($titleInput) : '';
    $content = is_string($contentInput) ? trimAdminAnnouncementText($contentInput) : '';
    $errors = [];

    if ($title === '') {
        $errors[] = 'Enter an announcement title.';
    } elseif (mb_strlen($title, 'UTF-8') > ADMIN_ANNOUNCEMENT_TITLE_MAX_LENGTH) {
        $errors[] = 'The title must be 150 characters or fewer.';
    } elseif (preg_match('/[\r\n]/u', $title) === 1 || containsAdminAnnouncementMarkup($title)) {
        $errors[] = 'The title must contain plain text only.';
    }

    if ($content === '') {
        $errors[] = 'Enter announcement content.';
    } elseif (mb_strlen($content, 'UTF-8') > ADMIN_ANNOUNCEMENT_CONTENT_MAX_LENGTH) {
        $errors[] = 'The content must be 5,000 characters or fewer.';
    } elseif (containsAdminAnnouncementMarkup($content) || str_contains($content, "\0")) {
        $errors[] = 'The content must contain plain text only.';
    }

    return [
        'valid' => $errors === [],
        'title' => $title,
        'content' => $content,
        'errors' => $errors,
    ];
}

/**
 * @return array{
 *   announcements:list<array{announcement_id:int,title:string,status:string,published_at:?string,created_at:string,updated_at:?string}>,
 *   total:int,page:int,per_page:int,total_pages:int,first_result:int,last_result:int
 * }
 */
function fetchAdminAnnouncements(
    mysqli $conn,
    string $statusFilter,
    int $requestedPage,
    int $perPage = ADMIN_ANNOUNCEMENTS_PER_PAGE
): array {
    if (!in_array($statusFilter, adminAnnouncementStatusFilters(), true)) {
        throw new InvalidArgumentException('Invalid announcement status filter.');
    }

    if ($perPage < 1 || $perPage > 100) {
        throw new InvalidArgumentException('Invalid page size.');
    }

    $whereSql = '';
    $status = '';
    if ($statusFilter !== 'All') {
        $status = mb_strtolower($statusFilter, 'UTF-8');
        $whereSql = ' WHERE BINARY status = ?';
    }

    $countStmt = $conn->prepare('SELECT COUNT(*) AS total FROM announcements' . $whereSql);
    if ($status !== '') {
        $countStmt->bind_param('s', $status);
    }
    $countStmt->execute();
    $total = (int)$countStmt->get_result()->fetch_assoc()['total'];
    $countStmt->close();

    $totalPages = max(1, (int)ceil($total / $perPage));
    $page = min(max(1, $requestedPage), $totalPages);
    $offset = ($page - 1) * $perPage;

    $listSql = "SELECT
            announcement_id,
            title,
            status,
            published_at,
            created_at,
            updated_at
        FROM announcements" . $whereSql . "
        ORDER BY created_at DESC, announcement_id DESC
        LIMIT ? OFFSET ?";
    $listStmt = $conn->prepare($listSql);
    if ($status === '') {
        $listStmt->bind_param('ii', $perPage, $offset);
    } else {
        $listStmt->bind_param('sii', $status, $perPage, $offset);
    }
    $listStmt->execute();
    $result = $listStmt->get_result();
    $announcements = [];

    while ($row = $result->fetch_assoc()) {
        $announcements[] = [
            'announcement_id' => (int)$row['announcement_id'],
            'title' => (string)$row['title'],
            'status' => (string)$row['status'],
            'published_at' => $row['published_at'] === null ? null : (string)$row['published_at'],
            'created_at' => (string)$row['created_at'],
            'updated_at' => $row['updated_at'] === null ? null : (string)$row['updated_at'],
        ];
    }
    $listStmt->close();

    $firstResult = $total === 0 ? 0 : $offset + 1;
    $lastResult = $total === 0 ? 0 : min($offset + count($announcements), $total);

    return [
        'announcements' => $announcements,
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
        'total_pages' => $totalPages,
        'first_result' => $firstResult,
        'last_result' => $lastResult,
    ];
}

/** @return array{announcement_id:int,title:string,content:string,status:string,published_at:?string,created_at:string,updated_at:?string}|null */
function findAdminAnnouncement(mysqli $conn, int $announcementId): ?array
{
    if ($announcementId < 1) {
        throw new InvalidArgumentException('Invalid announcement ID.');
    }

    $stmt = $conn->prepare(
        'SELECT announcement_id, title, content, status, published_at, created_at, updated_at
         FROM announcements
         WHERE announcement_id = ?
         LIMIT 1'
    );
    $stmt->bind_param('i', $announcementId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return null;
    }

    return [
        'announcement_id' => (int)$row['announcement_id'],
        'title' => (string)$row['title'],
        'content' => (string)$row['content'],
        'status' => (string)$row['status'],
        'published_at' => $row['published_at'] === null ? null : (string)$row['published_at'],
        'created_at' => (string)$row['created_at'],
        'updated_at' => $row['updated_at'] === null ? null : (string)$row['updated_at'],
    ];
}

function createAdminAnnouncementDraft(
    mysqli $conn,
    string $title,
    string $content,
    int $authenticatedAdminId
): int {
    if ($authenticatedAdminId < 1) {
        throw new InvalidArgumentException('Invalid administrator ID.');
    }

    $validation = validateAdminAnnouncementInput($title, $content);
    if (!$validation['valid']) {
        throw new InvalidArgumentException('Invalid announcement content.');
    }

    $status = 'draft';
    $stmt = $conn->prepare(
        'INSERT INTO announcements (title, content, status, created_by_admin_id)
         VALUES (?, ?, ?, ?)'
    );
    $stmt->bind_param(
        'sssi',
        $validation['title'],
        $validation['content'],
        $status,
        $authenticatedAdminId
    );
    $stmt->execute();
    $announcementId = $conn->insert_id;
    $stmt->close();

    return (int)$announcementId;
}

/** @return array{success:bool,changed:bool,code:string} */
function updateAdminAnnouncementContent(
    mysqli $conn,
    int $announcementId,
    string $title,
    string $content
): array {
    if ($announcementId < 1) {
        return ['success' => false, 'changed' => false, 'code' => 'INVALID_ID'];
    }

    $validation = validateAdminAnnouncementInput($title, $content);
    if (!$validation['valid']) {
        return ['success' => false, 'changed' => false, 'code' => 'INVALID_CONTENT'];
    }

    $existing = findAdminAnnouncement($conn, $announcementId);
    if ($existing === null) {
        return ['success' => false, 'changed' => false, 'code' => 'NOT_FOUND'];
    }

    if ($existing['title'] === $validation['title'] && $existing['content'] === $validation['content']) {
        return ['success' => true, 'changed' => false, 'code' => 'UNCHANGED'];
    }

    $stmt = $conn->prepare(
        'UPDATE announcements
         SET title = ?, content = ?, updated_at = NOW()
         WHERE announcement_id = ?'
    );
    $stmt->bind_param('ssi', $validation['title'], $validation['content'], $announcementId);
    $stmt->execute();
    $changed = $stmt->affected_rows === 1;
    $stmt->close();

    return [
        'success' => $changed,
        'changed' => $changed,
        'code' => $changed ? 'UPDATED' : 'WRITE_FAILED',
    ];
}

/** @return array{success:bool,code:string,status:?string} */
function transitionAdminAnnouncement(mysqli $conn, int $announcementId, string $action): array
{
    if ($announcementId < 1) {
        return ['success' => false, 'code' => 'INVALID_ID', 'status' => null];
    }

    $transitions = [
        'publish' => ['from' => ['draft'], 'to' => 'published'],
        'unpublish' => ['from' => ['published'], 'to' => 'draft'],
        'archive' => ['from' => ['draft', 'published'], 'to' => 'archived'],
        'restore' => ['from' => ['archived'], 'to' => 'draft'],
    ];

    if (!array_key_exists($action, $transitions)) {
        return ['success' => false, 'code' => 'INVALID_ACTION', 'status' => null];
    }

    $announcement = findAdminAnnouncement($conn, $announcementId);
    if ($announcement === null) {
        return ['success' => false, 'code' => 'NOT_FOUND', 'status' => null];
    }

    $transition = $transitions[$action];
    if (!in_array($announcement['status'], $transition['from'], true)) {
        return ['success' => false, 'code' => 'INVALID_TRANSITION', 'status' => $announcement['status']];
    }

    $newStatus = $transition['to'];
    $oldStatus = $announcement['status'];
    if ($action === 'publish') {
        $sql = "UPDATE announcements
                SET status = ?, published_at = NOW(), updated_at = NOW()
                WHERE announcement_id = ? AND BINARY status = ?";
    } else {
        $sql = "UPDATE announcements
                SET status = ?, published_at = NULL, updated_at = NOW()
                WHERE announcement_id = ? AND BINARY status = ?";
    }

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('sis', $newStatus, $announcementId, $oldStatus);
    $stmt->execute();
    $changed = $stmt->affected_rows === 1;
    $stmt->close();

    return [
        'success' => $changed,
        'code' => $changed ? 'TRANSITIONED' : 'STALE_STATE',
        'status' => $changed ? $newStatus : $oldStatus,
    ];
}
