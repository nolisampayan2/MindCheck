<?php
declare(strict_types=1);

/** @return array{quote_id:int,title:string,quote_text:string}|null */
function fetchRandomActiveSupportiveQuote(mysqli $conn): ?array
{
    $stmt = null;

    try {
        $stmt = $conn->prepare(
            "SELECT quote_id, title, quote_text
             FROM supportive_quotes
             WHERE BINARY status = 'active'
             ORDER BY RAND()
             LIMIT 1"
        );
        if ($stmt === false || !$stmt->execute()) {
            return null;
        }

        $row = $stmt->get_result()->fetch_assoc();
        if (!is_array($row)) {
            return null;
        }

        return [
            'quote_id' => (int)$row['quote_id'],
            'title' => (string)$row['title'],
            'quote_text' => (string)$row['quote_text'],
        ];
    } catch (Throwable) {
        return null;
    } finally {
        if ($stmt instanceof mysqli_stmt) {
            $stmt->close();
        }
    }
}
