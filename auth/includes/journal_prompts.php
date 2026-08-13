<?php

/**
 * Return the active student journal prompt catalog in deterministic order.
 *
 * @return array<int, array<string, int|string>>
 */
function fetchActiveJournalPrompts(mysqli $conn): array
{
    $prompts = [];
    $stmt = null;

    try {
        $stmt = $conn->prepare(
            "SELECT prompt_id, prompt_key, title, prompt_text, icon, display_order
             FROM journal_prompts
             WHERE BINARY status = 'active'
             ORDER BY display_order ASC, prompt_id ASC"
        );
        if ($stmt === false) {
            return [];
        }

        if (!$stmt->execute()) {
            return [];
        }

        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $prompts[] = [
                "prompt_id" => (int) $row["prompt_id"],
                "prompt_key" => (string) $row["prompt_key"],
                "title" => (string) $row["title"],
                "prompt_text" => (string) $row["prompt_text"],
                "icon" => (string) $row["icon"],
                "display_order" => (int) $row["display_order"],
            ];
        }
    } catch (Throwable $exception) {
        return [];
    } finally {
        if ($stmt instanceof mysqli_stmt) {
            $stmt->close();
        }
    }

    return $prompts;
}

/**
 * Parse a browser-submitted prompt identity without accepting coercion.
 */
function parseJournalPromptId(mixed $value): ?int
{
    if (!is_string($value) || !preg_match('/^[1-9][0-9]*$/D', $value)) {
        return null;
    }

    $promptId = filter_var($value, FILTER_VALIDATE_INT, [
        "options" => ["min_range" => 1],
    ]);

    return $promptId === false ? null : $promptId;
}

/**
 * Resolve one currently active prompt for server-side submission validation.
 *
 * @return array<string, int|string>|null
 */
function findActiveJournalPrompt(mysqli $conn, int $promptId): ?array
{
    $stmt = null;

    try {
        $stmt = $conn->prepare(
            "SELECT prompt_id, prompt_key, title, prompt_text, icon, display_order
             FROM journal_prompts
             WHERE prompt_id = ? AND BINARY status = 'active'
             LIMIT 1"
        );
        if ($stmt === false) {
            return null;
        }

        $stmt->bind_param("i", $promptId);
        if (!$stmt->execute()) {
            return null;
        }

        $row = $stmt->get_result()->fetch_assoc();
        if ($row === null) {
            return null;
        }

        return [
            "prompt_id" => (int) $row["prompt_id"],
            "prompt_key" => (string) $row["prompt_key"],
            "title" => (string) $row["title"],
            "prompt_text" => (string) $row["prompt_text"],
            "icon" => (string) $row["icon"],
            "display_order" => (int) $row["display_order"],
        ];
    } catch (Throwable $exception) {
        return null;
    } finally {
        if ($stmt instanceof mysqli_stmt) {
            $stmt->close();
        }
    }
}
