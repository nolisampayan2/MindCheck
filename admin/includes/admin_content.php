<?php
declare(strict_types=1);

const ADMIN_PROMPT_KEY_MAX_LENGTH = 64;
const ADMIN_PROMPT_TITLE_MAX_LENGTH = 100;
const ADMIN_PROMPT_TEXT_MAX_LENGTH = 255;
const ADMIN_PROMPT_ICON_MAX_LENGTH = 16;

function parseAdminPromptId(mixed $value): ?int
{
    if (!is_scalar($value) || preg_match('/^[1-9]\d*$/D', (string)$value) !== 1) {
        return null;
    }

    $id = filter_var((string)$value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => PHP_INT_MAX],
    ]);

    return $id === false ? null : $id;
}

function trimAdminPromptValue(string $value): string
{
    $trimmed = preg_replace('/^\s+|\s+$/u', '', $value);

    return is_string($trimmed) ? $trimmed : trim($value);
}

function adminPromptHasUnsafeText(string $value): bool
{
    return str_contains($value, '<')
        || str_contains($value, '>')
        || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $value) === 1;
}

/** @return array{valid:bool,prompt_key:string,title:string,prompt_text:string,icon:string,errors:list<string>} */
function validateAdminPromptInput(
    mixed $promptKeyInput,
    mixed $titleInput,
    mixed $promptTextInput,
    mixed $iconInput,
    bool $requireKey = true
): array {
    $promptKey = is_string($promptKeyInput) ? trimAdminPromptValue($promptKeyInput) : '';
    $title = is_string($titleInput) ? trimAdminPromptValue($titleInput) : '';
    $promptText = is_string($promptTextInput) ? trimAdminPromptValue($promptTextInput) : '';
    $icon = is_string($iconInput) ? trimAdminPromptValue($iconInput) : '';
    $errors = [];

    if ($requireKey) {
        if ($promptKey === '') {
            $errors[] = 'Enter a prompt key.';
        } elseif (mb_strlen($promptKey, 'UTF-8') > ADMIN_PROMPT_KEY_MAX_LENGTH
            || preg_match('/^[a-z][a-z0-9]*(?:_[a-z0-9]+)*$/D', $promptKey) !== 1) {
            $errors[] = 'Use a lowercase prompt key containing letters, numbers, and single underscores.';
        }
    }

    if ($title === '') {
        $errors[] = 'Enter a prompt title.';
    } elseif (mb_strlen($title, 'UTF-8') > ADMIN_PROMPT_TITLE_MAX_LENGTH
        || preg_match('/[\r\n]/u', $title) === 1
        || adminPromptHasUnsafeText($title)) {
        $errors[] = 'The title must be plain text and 100 characters or fewer.';
    }

    if ($promptText === '') {
        $errors[] = 'Enter prompt text.';
    } elseif (mb_strlen($promptText, 'UTF-8') > ADMIN_PROMPT_TEXT_MAX_LENGTH
        || preg_match('/[\r\n]/u', $promptText) === 1
        || adminPromptHasUnsafeText($promptText)) {
        $errors[] = 'The prompt text must be plain text and 255 characters or fewer.';
    }

    if ($icon === '') {
        $errors[] = 'Enter a prompt icon.';
    } elseif (mb_strlen($icon, 'UTF-8') > ADMIN_PROMPT_ICON_MAX_LENGTH
        || preg_match('/[\r\n]/u', $icon) === 1
        || adminPromptHasUnsafeText($icon)) {
        $errors[] = 'The icon must be plain text or emoji and 16 characters or fewer.';
    }

    return [
        'valid' => $errors === [],
        'prompt_key' => $promptKey,
        'title' => $title,
        'prompt_text' => $promptText,
        'icon' => $icon,
        'errors' => $errors,
    ];
}

/** @return list<array{prompt_id:int,prompt_key:string,title:string,prompt_text:string,icon:string,display_order:int,status:string,created_at:string,updated_at:?string}> */
function fetchAdminPrompts(mysqli $conn): array
{
    $stmt = $conn->prepare(
        'SELECT prompt_id, prompt_key, title, prompt_text, icon, display_order, status, created_at, updated_at
         FROM journal_prompts
         ORDER BY display_order ASC, prompt_id ASC'
    );
    $stmt->execute();
    $result = $stmt->get_result();
    $prompts = [];
    while ($row = $result->fetch_assoc()) {
        $prompts[] = [
            'prompt_id' => (int)$row['prompt_id'],
            'prompt_key' => (string)$row['prompt_key'],
            'title' => (string)$row['title'],
            'prompt_text' => (string)$row['prompt_text'],
            'icon' => (string)$row['icon'],
            'display_order' => (int)$row['display_order'],
            'status' => (string)$row['status'],
            'created_at' => (string)$row['created_at'],
            'updated_at' => $row['updated_at'] === null ? null : (string)$row['updated_at'],
        ];
    }
    $stmt->close();

    return $prompts;
}

/** @return array{prompt_id:int,prompt_key:string,title:string,prompt_text:string,icon:string,display_order:int,status:string,created_at:string,updated_at:?string}|null */
function findAdminPrompt(mysqli $conn, int $promptId): ?array
{
    if ($promptId < 1) {
        return null;
    }
    $stmt = $conn->prepare(
        'SELECT prompt_id, prompt_key, title, prompt_text, icon, display_order, status, created_at, updated_at
         FROM journal_prompts WHERE prompt_id = ? LIMIT 1'
    );
    $stmt->bind_param('i', $promptId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return null;
    }

    return [
        'prompt_id' => (int)$row['prompt_id'], 'prompt_key' => (string)$row['prompt_key'],
        'title' => (string)$row['title'], 'prompt_text' => (string)$row['prompt_text'],
        'icon' => (string)$row['icon'], 'display_order' => (int)$row['display_order'],
        'status' => (string)$row['status'], 'created_at' => (string)$row['created_at'],
        'updated_at' => $row['updated_at'] === null ? null : (string)$row['updated_at'],
    ];
}

/** @return array{success:bool,code:string,prompt_id:?int} */
function createAdminPrompt(mysqli $conn, string $promptKey, string $title, string $promptText, string $icon): array
{
    $validation = validateAdminPromptInput($promptKey, $title, $promptText, $icon);
    if (!$validation['valid']) {
        return ['success' => false, 'code' => 'INVALID_INPUT', 'prompt_id' => null];
    }

    $conn->begin_transaction();
    try {
        $orderResult = $conn->query('SELECT display_order FROM journal_prompts ORDER BY display_order DESC LIMIT 1 FOR UPDATE');
        $last = $orderResult->fetch_assoc();
        $displayOrder = $last ? (int)$last['display_order'] + 1 : 1;
        $status = 'active';
        $stmt = $conn->prepare(
            'INSERT INTO journal_prompts (prompt_key, title, prompt_text, icon, display_order, status)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->bind_param('ssssis', $validation['prompt_key'], $validation['title'], $validation['prompt_text'], $validation['icon'], $displayOrder, $status);
        $stmt->execute();
        $promptId = (int)$conn->insert_id;
        $stmt->close();
        $conn->commit();
        return ['success' => true, 'code' => 'CREATED', 'prompt_id' => $promptId];
    } catch (mysqli_sql_exception $exception) {
        $conn->rollback();
        return ['success' => false, 'code' => $exception->getCode() === 1062 ? 'DUPLICATE_KEY' : 'WRITE_FAILED', 'prompt_id' => null];
    } catch (Throwable $exception) {
        $conn->rollback();
        return ['success' => false, 'code' => 'WRITE_FAILED', 'prompt_id' => null];
    }
}

/** @return array{success:bool,changed:bool,code:string} */
function updateAdminPrompt(mysqli $conn, int $promptId, string $title, string $promptText, string $icon): array
{
    if ($promptId < 1) {
        return ['success' => false, 'changed' => false, 'code' => 'INVALID_ID'];
    }
    $validation = validateAdminPromptInput('existing_key', $title, $promptText, $icon, false);
    if (!$validation['valid']) {
        return ['success' => false, 'changed' => false, 'code' => 'INVALID_INPUT'];
    }
    $existing = findAdminPrompt($conn, $promptId);
    if ($existing === null) {
        return ['success' => false, 'changed' => false, 'code' => 'NOT_FOUND'];
    }
    if ($existing['title'] === $validation['title'] && $existing['prompt_text'] === $validation['prompt_text']
        && $existing['icon'] === $validation['icon']) {
        return ['success' => true, 'changed' => false, 'code' => 'UNCHANGED'];
    }
    $stmt = $conn->prepare(
        'UPDATE journal_prompts SET title = ?, prompt_text = ?, icon = ?, updated_at = NOW() WHERE prompt_id = ?'
    );
    $stmt->bind_param('sssi', $validation['title'], $validation['prompt_text'], $validation['icon'], $promptId);
    $stmt->execute();
    $changed = $stmt->affected_rows === 1;
    $stmt->close();
    return ['success' => $changed, 'changed' => $changed, 'code' => $changed ? 'UPDATED' : 'WRITE_FAILED'];
}

/** @return array{success:bool,code:string,status:?string} */
function setAdminPromptActiveState(mysqli $conn, int $promptId, string $action): array
{
    if ($promptId < 1 || !in_array($action, ['activate', 'deactivate'], true)) {
        return ['success' => false, 'code' => $promptId < 1 ? 'INVALID_ID' : 'INVALID_ACTION', 'status' => null];
    }
    $target = $action === 'activate' ? 'active' : 'inactive';
    $expected = $action === 'activate' ? 'inactive' : 'active';
    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare('SELECT status FROM journal_prompts WHERE prompt_id = ? FOR UPDATE');
        $stmt->bind_param('i', $promptId); $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$row) {$conn->rollback(); return ['success'=>false,'code'=>'NOT_FOUND','status'=>null];}
        if ($row['status'] !== $expected) {$conn->rollback(); return ['success'=>false,'code'=>'INVALID_TRANSITION','status'=>(string)$row['status']];}
        if ($action === 'deactivate') {
            $active = $conn->query("SELECT prompt_id FROM journal_prompts WHERE BINARY status = 'active' FOR UPDATE");
            if ($active->num_rows <= 1) {$conn->rollback(); return ['success'=>false,'code'=>'LAST_ACTIVE','status'=>'active'];}
        }
        $update = $conn->prepare('UPDATE journal_prompts SET status = ?, updated_at = NOW() WHERE prompt_id = ? AND BINARY status = ?');
        $update->bind_param('sis', $target, $promptId, $expected); $update->execute();
        $changed = $update->affected_rows === 1; $update->close();
        if (!$changed) {$conn->rollback(); return ['success'=>false,'code'=>'STALE_STATE','status'=>$expected];}
        $conn->commit();
        return ['success'=>true,'code'=>'UPDATED','status'=>$target];
    } catch (Throwable $exception) {
        $conn->rollback();
        return ['success'=>false,'code'=>'WRITE_FAILED','status'=>null];
    }
}

/** @return array{success:bool,code:string} */
function moveAdminPrompt(mysqli $conn, int $promptId, string $direction): array
{
    if ($promptId < 1 || !in_array($direction, ['up', 'down'], true)) {
        return ['success'=>false,'code'=>$promptId < 1 ? 'INVALID_ID' : 'INVALID_DIRECTION'];
    }
    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare('SELECT display_order FROM journal_prompts WHERE prompt_id = ? FOR UPDATE');
        $stmt->bind_param('i', $promptId); $stmt->execute(); $row = $stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$row) {$conn->rollback(); return ['success'=>false,'code'=>'NOT_FOUND'];}
        $currentOrder = (int)$row['display_order'];
        $operator = $direction === 'up' ? '<' : '>';
        $sort = $direction === 'up' ? 'DESC' : 'ASC';
        $adjacentStmt = $conn->prepare("SELECT prompt_id, display_order FROM journal_prompts WHERE display_order {$operator} ? ORDER BY display_order {$sort} LIMIT 1 FOR UPDATE");
        $adjacentStmt->bind_param('i', $currentOrder); $adjacentStmt->execute();
        $adjacent = $adjacentStmt->get_result()->fetch_assoc(); $adjacentStmt->close();
        if (!$adjacent) {$conn->rollback(); return ['success'=>false,'code'=>'BOUNDARY'];}
        $adjacentId = (int)$adjacent['prompt_id']; $adjacentOrder = (int)$adjacent['display_order'];
        $temporaryOrder = (int)$conn->query('SELECT COALESCE(MAX(display_order), 0) + 1 AS temporary_order FROM journal_prompts FOR UPDATE')->fetch_assoc()['temporary_order'];
        $update = $conn->prepare('UPDATE journal_prompts SET display_order = ?, updated_at = NOW() WHERE prompt_id = ?');
        $update->bind_param('ii', $temporaryOrder, $promptId); $update->execute();
        $update->bind_param('ii', $currentOrder, $adjacentId); $update->execute();
        $update->bind_param('ii', $adjacentOrder, $promptId); $update->execute(); $update->close();
        $conn->commit();
        return ['success'=>true,'code'=>'MOVED'];
    } catch (Throwable $exception) {
        $conn->rollback();
        return ['success'=>false,'code'=>'WRITE_FAILED'];
    }
}
