<?php
declare(strict_types=1);

const STUDENT_ANNOUNCEMENTS_PER_PAGE = 10;

function normalizeStudentAnnouncementsPage(mixed $value): int
{
    if (!is_scalar($value) || preg_match('/^[1-9]\d*$/D', (string)$value) !== 1) {
        return 1;
    }

    $page = filter_var((string)$value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => PHP_INT_MAX],
    ]);

    return $page === false ? 1 : $page;
}

/**
 * Returns public announcement content only. Draft, archived, and unpublished
 * records are excluded by a fixed server-side rule.
 *
 * @return array{
 *   announcements:list<array{title:string,content:string,published_at:string}>,
 *   total:int,
 *   page:int,
 *   per_page:int,
 *   total_pages:int,
 *   first_result:int,
 *   last_result:int
 * }
 */
function fetchPublishedStudentAnnouncements(
    mysqli $conn,
    int $requestedPage,
    int $perPage = STUDENT_ANNOUNCEMENTS_PER_PAGE
): array {
    if ($perPage < 1 || $perPage > 100) {
        throw new InvalidArgumentException('Invalid page size.');
    }

    $publishedStatus = 'published';
    $countStmt = $conn->prepare(
        'SELECT COUNT(*) AS total
         FROM announcements
         WHERE BINARY status = ?
         AND published_at IS NOT NULL'
    );
    $countStmt->bind_param('s', $publishedStatus);
    $countStmt->execute();
    $total = (int)$countStmt->get_result()->fetch_assoc()['total'];
    $countStmt->close();

    $totalPages = max(1, (int)ceil($total / $perPage));
    $page = min(max(1, $requestedPage), $totalPages);
    $offset = ($page - 1) * $perPage;

    $listStmt = $conn->prepare(
        'SELECT title, content, published_at
         FROM announcements
         WHERE BINARY status = ?
         AND published_at IS NOT NULL
         ORDER BY published_at DESC, announcement_id DESC
         LIMIT ? OFFSET ?'
    );
    $listStmt->bind_param('sii', $publishedStatus, $perPage, $offset);
    $listStmt->execute();
    $result = $listStmt->get_result();
    $announcements = [];

    while ($row = $result->fetch_assoc()) {
        $announcements[] = [
            'title' => (string)$row['title'],
            'content' => (string)$row['content'],
            'published_at' => (string)$row['published_at'],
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
