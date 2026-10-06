<?php
declare(strict_types=1);

const ADMIN_FEEDBACK_PER_PAGE = 20;

/** @return list<string> */
function adminFeedbackStatusFilters(): array
{
    return ['pending', 'approved', 'rejected', 'all'];
}

/** @return array{status:string,page:int} */
function normalizeAdminFeedbackListParameters(array $input): array
{
    $statusInput = $input['status'] ?? 'pending';
    $status = is_string($statusInput)
        && in_array($statusInput, adminFeedbackStatusFilters(), true)
        ? $statusInput
        : 'pending';

    $pageInput = $input['page'] ?? 1;
    $page = is_scalar($pageInput) && preg_match('/^\d+$/D', (string) $pageInput) === 1
        ? max(1, (int) $pageInput)
        : 1;

    return ['status' => $status, 'page' => $page];
}

function parseAdminFeedbackId(mixed $value): ?int
{
    if (!is_scalar($value) || preg_match('/^[1-9]\d*$/D', (string) $value) !== 1) {
        return null;
    }

    $id = filter_var((string) $value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => PHP_INT_MAX],
    ]);

    return $id === false ? null : $id;
}

/**
 * @return array{
 *   feedback:list<array{feedback_id:int,rating:int,feedback_text:string,allow_public_display:int,moderation_status:string,moderated_at:?string,created_at:string,updated_at:string}>,
 *   total:int,page:int,per_page:int,total_pages:int,first_result:int,last_result:int
 * }
 */
function fetchAdminFeedback(
    mysqli $conn,
    string $statusFilter,
    int $requestedPage,
    int $perPage = ADMIN_FEEDBACK_PER_PAGE
): array {
    if (!in_array($statusFilter, adminFeedbackStatusFilters(), true)) {
        throw new InvalidArgumentException('Invalid feedback status filter.');
    }
    if ($perPage < 1 || $perPage > 100) {
        throw new InvalidArgumentException('Invalid page size.');
    }

    $whereSql = ' WHERE allow_public_display = 1';
    $status = '';
    if ($statusFilter !== 'all') {
        $status = $statusFilter;
        $whereSql .= ' AND BINARY moderation_status = ?';
    }

    $countStmt = $conn->prepare('SELECT COUNT(*) AS total FROM student_feedback' . $whereSql);
    if ($countStmt === false) {
        throw new RuntimeException('Unable to prepare feedback count.');
    }
    if ($status !== '') {
        $countStmt->bind_param('s', $status);
    }
    if (!$countStmt->execute()) {
        $countStmt->close();
        throw new RuntimeException('Unable to count feedback.');
    }
    $total = (int) $countStmt->get_result()->fetch_assoc()['total'];
    $countStmt->close();

    $totalPages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, $requestedPage), $totalPages);
    $offset = ($page - 1) * $perPage;

    $listSql = 'SELECT feedback_id, rating, feedback_text, allow_public_display,
                       moderation_status, moderated_at, created_at, updated_at
                FROM student_feedback' . $whereSql . '
                ORDER BY updated_at DESC, feedback_id DESC
                LIMIT ? OFFSET ?';
    $listStmt = $conn->prepare($listSql);
    if ($listStmt === false) {
        throw new RuntimeException('Unable to prepare feedback list.');
    }
    if ($status === '') {
        $listStmt->bind_param('ii', $perPage, $offset);
    } else {
        $listStmt->bind_param('sii', $status, $perPage, $offset);
    }
    if (!$listStmt->execute()) {
        $listStmt->close();
        throw new RuntimeException('Unable to load feedback.');
    }

    $result = $listStmt->get_result();
    $feedback = [];
    while ($row = $result->fetch_assoc()) {
        $feedback[] = [
            'feedback_id' => (int) $row['feedback_id'],
            'rating' => max(1, min(5, (int) $row['rating'])),
            'feedback_text' => (string) $row['feedback_text'],
            'allow_public_display' => (int) $row['allow_public_display'],
            'moderation_status' => (string) $row['moderation_status'],
            'moderated_at' => $row['moderated_at'] === null ? null : (string) $row['moderated_at'],
            'created_at' => (string) $row['created_at'],
            'updated_at' => (string) $row['updated_at'],
        ];
    }
    $listStmt->close();

    $firstResult = $total === 0 ? 0 : $offset + 1;
    $lastResult = $total === 0 ? 0 : min($offset + count($feedback), $total);

    return [
        'feedback' => $feedback,
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
        'total_pages' => $totalPages,
        'first_result' => $firstResult,
        'last_result' => $lastResult,
    ];
}

/** @return array{success:bool,code:string,status:?string} */
function moderateAdminFeedback(mysqli $conn, int $feedbackId, string $action, int $adminId): array
{
    if ($feedbackId < 1 || $adminId < 1) {
        return ['success' => false, 'code' => 'INVALID_ID', 'status' => null];
    }
    if (!in_array($action, ['approve', 'reject'], true)) {
        return ['success' => false, 'code' => 'INVALID_ACTION', 'status' => null];
    }

    $newStatus = $action === 'approve' ? 'approved' : 'rejected';
    $pendingStatus = 'pending';
    $stmt = $conn->prepare(
        'UPDATE student_feedback
         SET moderation_status = ?, moderated_at = NOW(), moderated_by_admin_id = ?
         WHERE feedback_id = ?
           AND allow_public_display = 1
           AND BINARY moderation_status = ?'
    );
    if ($stmt === false) {
        throw new RuntimeException('Unable to prepare feedback moderation.');
    }
    $stmt->bind_param('siis', $newStatus, $adminId, $feedbackId, $pendingStatus);
    if (!$stmt->execute()) {
        $stmt->close();
        throw new RuntimeException('Unable to moderate feedback.');
    }
    $changed = $stmt->affected_rows === 1;
    $stmt->close();

    return [
        'success' => $changed,
        'code' => $changed ? 'MODERATED' : 'STALE_OR_INELIGIBLE',
        'status' => $changed ? $newStatus : null,
    ];
}
