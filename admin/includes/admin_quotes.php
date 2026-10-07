<?php
declare(strict_types=1);

const ADMIN_QUOTE_TITLE_MAX_LENGTH = 100;
const ADMIN_QUOTE_TEXT_MAX_LENGTH = 255;

function parseAdminQuoteId(mixed $value): ?int
{
    if (!is_scalar($value) || preg_match('/^[1-9]\d*$/D', (string)$value) !== 1) {
        return null;
    }
    $id = filter_var((string)$value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? null : $id;
}

function trimAdminQuoteValue(string $value): string
{
    $trimmed = preg_replace('/^\s+|\s+$/u', '', $value);
    return is_string($trimmed) ? $trimmed : trim($value);
}

function adminQuoteHasUnsafeText(string $value): bool
{
    return str_contains($value, '<')
        || str_contains($value, '>')
        || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $value) === 1;
}

/** @return array{valid:bool,title:string,quote_text:string,errors:list<string>} */
function validateAdminQuoteInput(mixed $titleInput, mixed $quoteTextInput): array
{
    $title = is_string($titleInput) ? trimAdminQuoteValue($titleInput) : '';
    $quoteText = is_string($quoteTextInput) ? trimAdminQuoteValue($quoteTextInput) : '';
    $errors = [];

    if ($title === '') {
        $errors[] = 'Enter a quote title.';
    } elseif (mb_strlen($title, 'UTF-8') > ADMIN_QUOTE_TITLE_MAX_LENGTH
        || preg_match('/[\r\n]/u', $title) === 1
        || adminQuoteHasUnsafeText($title)) {
        $errors[] = 'The title must be plain text and 100 characters or fewer.';
    }

    if ($quoteText === '') {
        $errors[] = 'Enter quote text.';
    } elseif (mb_strlen($quoteText, 'UTF-8') > ADMIN_QUOTE_TEXT_MAX_LENGTH
        || preg_match('/[\r\n]/u', $quoteText) === 1
        || adminQuoteHasUnsafeText($quoteText)) {
        $errors[] = 'The quote text must be plain text and 255 characters or fewer.';
    }

    return ['valid' => $errors === [], 'title' => $title, 'quote_text' => $quoteText, 'errors' => $errors];
}

/** @return list<array{quote_id:int,title:string,quote_text:string,display_order:int,status:string}> */
function fetchAdminQuotes(mysqli $conn): array
{
    $result = $conn->query(
        'SELECT quote_id, title, quote_text, display_order, status
         FROM supportive_quotes ORDER BY display_order ASC, quote_id ASC'
    );
    $quotes = [];
    while ($row = $result->fetch_assoc()) {
        $quotes[] = [
            'quote_id' => (int)$row['quote_id'], 'title' => (string)$row['title'],
            'quote_text' => (string)$row['quote_text'], 'display_order' => (int)$row['display_order'],
            'status' => (string)$row['status'],
        ];
    }
    $result->free();
    return $quotes;
}

/** @return array{quote_id:int,title:string,quote_text:string,display_order:int,status:string}|null */
function findAdminQuote(mysqli $conn, int $quoteId): ?array
{
    $stmt = $conn->prepare(
        'SELECT quote_id, title, quote_text, display_order, status FROM supportive_quotes WHERE quote_id = ? LIMIT 1'
    );
    $stmt->bind_param('i', $quoteId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return is_array($row) ? [
        'quote_id' => (int)$row['quote_id'], 'title' => (string)$row['title'],
        'quote_text' => (string)$row['quote_text'], 'display_order' => (int)$row['display_order'],
        'status' => (string)$row['status'],
    ] : null;
}

/** @return array{success:bool,changed?:bool,code:string} */
function createAdminQuote(mysqli $conn, string $title, string $quoteText): array
{
    $validation = validateAdminQuoteInput($title, $quoteText);
    if (!$validation['valid']) return ['success' => false, 'code' => 'INVALID_INPUT'];
    $conn->begin_transaction();
    try {
        $result = $conn->query('SELECT display_order FROM supportive_quotes ORDER BY display_order DESC LIMIT 1 FOR UPDATE');
        $row = $result->fetch_assoc();
        $order = $row ? (int)$row['display_order'] + 1 : 1;
        $status = 'active';
        $stmt = $conn->prepare('INSERT INTO supportive_quotes (title, quote_text, display_order, status) VALUES (?, ?, ?, ?)');
        $stmt->bind_param('ssis', $validation['title'], $validation['quote_text'], $order, $status);
        $stmt->execute(); $stmt->close(); $conn->commit();
        return ['success' => true, 'code' => 'CREATED'];
    } catch (Throwable) {
        $conn->rollback();
        return ['success' => false, 'code' => 'WRITE_FAILED'];
    }
}

/** @return array{success:bool,changed:bool,code:string} */
function updateAdminQuote(mysqli $conn, int $quoteId, string $title, string $quoteText): array
{
    $validation = validateAdminQuoteInput($title, $quoteText);
    if ($quoteId < 1 || !$validation['valid']) return ['success'=>false,'changed'=>false,'code'=>'INVALID_INPUT'];
    $existing = findAdminQuote($conn, $quoteId);
    if ($existing === null) return ['success'=>false,'changed'=>false,'code'=>'NOT_FOUND'];
    if ($existing['title'] === $validation['title'] && $existing['quote_text'] === $validation['quote_text']) {
        return ['success'=>true,'changed'=>false,'code'=>'UNCHANGED'];
    }
    $stmt = $conn->prepare('UPDATE supportive_quotes SET title = ?, quote_text = ?, updated_at = NOW() WHERE quote_id = ?');
    $stmt->bind_param('ssi', $validation['title'], $validation['quote_text'], $quoteId);
    $stmt->execute(); $changed = $stmt->affected_rows === 1; $stmt->close();
    return ['success'=>$changed,'changed'=>$changed,'code'=>$changed?'UPDATED':'WRITE_FAILED'];
}

/** @return array{success:bool,code:string} */
function setAdminQuoteActiveState(mysqli $conn, int $quoteId, string $action): array
{
    if ($quoteId < 1 || !in_array($action, ['activate','deactivate'], true)) return ['success'=>false,'code'=>'INVALID_ACTION'];
    $target = $action === 'activate' ? 'active' : 'inactive';
    $expected = $action === 'activate' ? 'inactive' : 'active';
    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare('SELECT status FROM supportive_quotes WHERE quote_id = ? FOR UPDATE');
        $stmt->bind_param('i',$quoteId); $stmt->execute(); $row=$stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$row) { $conn->rollback(); return ['success'=>false,'code'=>'NOT_FOUND']; }
        if ($row['status'] !== $expected) { $conn->rollback(); return ['success'=>false,'code'=>'INVALID_TRANSITION']; }
        if ($action === 'deactivate') {
            $active = $conn->query("SELECT quote_id FROM supportive_quotes WHERE BINARY status = 'active' FOR UPDATE");
            if ($active->num_rows <= 1) { $conn->rollback(); return ['success'=>false,'code'=>'LAST_ACTIVE']; }
        }
        $update=$conn->prepare('UPDATE supportive_quotes SET status = ?, updated_at = NOW() WHERE quote_id = ? AND BINARY status = ?');
        $update->bind_param('sis',$target,$quoteId,$expected); $update->execute(); $changed=$update->affected_rows===1; $update->close();
        if (!$changed) { $conn->rollback(); return ['success'=>false,'code'=>'STALE_STATE']; }
        $conn->commit(); return ['success'=>true,'code'=>'UPDATED'];
    } catch (Throwable) { $conn->rollback(); return ['success'=>false,'code'=>'WRITE_FAILED']; }
}

/** @return array{success:bool,code:string} */
function moveAdminQuote(mysqli $conn, int $quoteId, string $direction): array
{
    if ($quoteId < 1 || !in_array($direction,['up','down'],true)) return ['success'=>false,'code'=>'INVALID_DIRECTION'];
    $conn->begin_transaction();
    try {
        $stmt=$conn->prepare('SELECT display_order FROM supportive_quotes WHERE quote_id = ? FOR UPDATE');
        $stmt->bind_param('i',$quoteId); $stmt->execute(); $row=$stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$row) { $conn->rollback(); return ['success'=>false,'code'=>'NOT_FOUND']; }
        $current=(int)$row['display_order']; $operator=$direction==='up'?'<':'>'; $sort=$direction==='up'?'DESC':'ASC';
        $stmt=$conn->prepare("SELECT quote_id, display_order FROM supportive_quotes WHERE display_order {$operator} ? ORDER BY display_order {$sort} LIMIT 1 FOR UPDATE");
        $stmt->bind_param('i',$current); $stmt->execute(); $adjacent=$stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$adjacent) { $conn->rollback(); return ['success'=>false,'code'=>'BOUNDARY']; }
        $adjacentId=(int)$adjacent['quote_id']; $adjacentOrder=(int)$adjacent['display_order'];
        $temporary=(int)$conn->query('SELECT COALESCE(MAX(display_order),0)+1 AS value FROM supportive_quotes FOR UPDATE')->fetch_assoc()['value'];
        $update=$conn->prepare('UPDATE supportive_quotes SET display_order = ?, updated_at = NOW() WHERE quote_id = ?');
        $update->bind_param('ii',$temporary,$quoteId); $update->execute();
        $update->bind_param('ii',$current,$adjacentId); $update->execute();
        $update->bind_param('ii',$adjacentOrder,$quoteId); $update->execute(); $update->close();
        $conn->commit(); return ['success'=>true,'code'=>'MOVED'];
    } catch (Throwable) { $conn->rollback(); return ['success'=>false,'code'=>'WRITE_FAILED']; }
}
