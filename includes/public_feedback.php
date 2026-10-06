<?php
declare(strict_types=1);

const PUBLIC_FEEDBACK_LIMIT = 6;

function normalizePublicFeedbackRating(mixed $value): ?int
{
    if (!is_string($value) || preg_match('/\A[1-5]\z/D', $value) !== 1) {
        return null;
    }

    return (int) $value;
}

/** @return list<array{feedback_id:int,rating:int,feedback_text:string,moderated_at:string}> */
function fetchPublicFeedback(mysqli $conn, ?int $rating, int $limit = PUBLIC_FEEDBACK_LIMIT): array
{
    if ($rating !== null && ($rating < 1 || $rating > 5)) {
        throw new InvalidArgumentException('Invalid public feedback rating.');
    }
    if ($limit < 1 || $limit > PUBLIC_FEEDBACK_LIMIT) {
        throw new InvalidArgumentException('Invalid public feedback limit.');
    }

    $approvedStatus = 'approved';
    $sql = 'SELECT feedback_id, rating, feedback_text, moderated_at
            FROM student_feedback
            WHERE allow_public_display = 1
              AND BINARY moderation_status = ?';
    if ($rating !== null) {
        $sql .= ' AND rating = ?';
    }
    $sql .= ' ORDER BY moderated_at DESC, feedback_id DESC LIMIT ?';

    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        throw new RuntimeException('Unable to prepare public feedback.');
    }
    if ($rating === null) {
        $stmt->bind_param('si', $approvedStatus, $limit);
    } else {
        $stmt->bind_param('sii', $approvedStatus, $rating, $limit);
    }
    if (!$stmt->execute()) {
        $stmt->close();
        throw new RuntimeException('Unable to load public feedback.');
    }

    $result = $stmt->get_result();
    $reviews = [];
    while ($row = $result->fetch_assoc()) {
        $reviews[] = [
            'feedback_id' => (int) $row['feedback_id'],
            'rating' => max(1, min(5, (int) $row['rating'])),
            'feedback_text' => (string) $row['feedback_text'],
            'moderated_at' => (string) $row['moderated_at'],
        ];
    }
    $stmt->close();

    return $reviews;
}
