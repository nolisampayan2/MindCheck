<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/database/connection.php';
require_once dirname(__DIR__) . '/admin/includes/admin_quotes.php';
require_once dirname(__DIR__) . '/auth/includes/supportive_quotes.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$checks = 0;
$failures = [];
function checkContentQuotesQa(bool $condition, string $message): void
{
    global $checks, $failures;
    $checks++;
    if (!$condition) {
        $failures[] = $message;
        fwrite(STDERR, "FAIL: {$message}\n");
    }
}

try {
    $databaseName = (string)$conn->query('SELECT DATABASE()')->fetch_row()[0];
    if ($databaseName !== 'mindcheck_content_quotes_qa') {
        throw new RuntimeException('QA must run only against the dedicated mindcheck_content_quotes_qa database.');
    }

    $initialQuotes = fetchAdminQuotes($conn);
    checkContentQuotesQa(count($initialQuotes) === 8, 'Admin listing returns all seeded quote rows (found ' . count($initialQuotes) . ').');
    checkContentQuotesQa(
        array_column($initialQuotes, 'title') === [
            'Every feeling is worth understanding.', 'Small progress is still progress.', 'Healing takes time.',
            'Your emotions matter.', 'You are stronger than you think.', 'Take one step at a time.',
            'Be kind to yourself.', 'Every journal entry matters.',
        ],
        'All eight existing quote concepts are preserved in seed order.'
    );
    checkContentQuotesQa(parseAdminQuoteId('1') === 1 && parseAdminQuoteId('0') === null && parseAdminQuoteId('1x') === null, 'Quote IDs are parsed strictly.');
    checkContentQuotesQa(!validateAdminQuoteInput('', '')['valid'], 'Empty quote content is rejected.');
    checkContentQuotesQa(!validateAdminQuoteInput(str_repeat('a', 101), 'Valid text')['valid'], 'Oversized titles are rejected.');
    checkContentQuotesQa(!validateAdminQuoteInput('Valid title', str_repeat('a', 256))['valid'], 'Oversized quote text is rejected.');
    checkContentQuotesQa(!validateAdminQuoteInput('Unsafe <title>', 'Valid text')['valid'], 'Markup-like title input is rejected.');
    checkContentQuotesQa(!validateAdminQuoteInput('Valid title', "Control\x01text")['valid'], 'Control characters are rejected.');

    $created = createAdminQuote($conn, 'Created thought.', 'Created supportive message.');
    $quotesAfterCreate = fetchAdminQuotes($conn);
    checkContentQuotesQa($created['success'] && count($quotesAfterCreate) === 9, 'Admin can create an active quote (found ' . count($quotesAfterCreate) . ').');
    $createdQuote = $quotesAfterCreate[8];
    $createdId = $createdQuote['quote_id'];
    checkContentQuotesQa($createdQuote['status'] === 'active', 'New quotes start active.');

    $updated = updateAdminQuote($conn, $createdId, 'Updated thought.', 'Updated supportive message.');
    checkContentQuotesQa($updated['success'] && $updated['changed'], 'Admin can edit a quote.');
    checkContentQuotesQa(findAdminQuote($conn, $createdId)['title'] === 'Updated thought.', 'Edited content is persisted.');

    checkContentQuotesQa(setAdminQuoteActiveState($conn, $createdId, 'deactivate')['success'], 'Admin can deactivate a quote.');
    for ($i = 0; $i < 12; $i++) {
        checkContentQuotesQa(fetchRandomActiveSupportiveQuote($conn)['quote_id'] !== $createdId, 'Inactive quotes are excluded from Student selection.');
    }
    checkContentQuotesQa(setAdminQuoteActiveState($conn, $createdId, 'activate')['success'], 'Admin can reactivate a quote.');

    checkContentQuotesQa(moveAdminQuote($conn, $createdId, 'up')['success'], 'Admin can move a quote up.');
    checkContentQuotesQa(moveAdminQuote($conn, $createdId, 'down')['success'], 'Admin can move a quote down.');

    $conn->query("UPDATE supportive_quotes SET status = 'inactive' WHERE quote_id <> {$createdId}");
    $lastActive = setAdminQuoteActiveState($conn, $createdId, 'deactivate');
    checkContentQuotesQa(!$lastActive['success'] && $lastActive['code'] === 'LAST_ACTIVE', 'The final active quote cannot be deactivated.');
    $conn->query("UPDATE supportive_quotes SET status = 'inactive'");
    checkContentQuotesQa(fetchRandomActiveSupportiveQuote($conn) === null, 'No-active-quote state returns null for the safe Dashboard fallback.');

    $formSource = file_get_contents(dirname(__DIR__) . '/admin/content_quote_form.php');
    $actionSource = file_get_contents(dirname(__DIR__) . '/admin/content_quote_action.php');
    checkContentQuotesQa(is_string($formSource) && str_contains($formSource, 'requireValidAdminCsrf'), 'Create and edit mutations require Admin CSRF validation.');
    checkContentQuotesQa(is_string($actionSource) && str_contains($actionSource, "REQUEST_METHOD'] !== 'POST'") && str_contains($actionSource, 'requireValidAdminCsrf'), 'State mutations are POST-only and CSRF-protected.');
    checkContentQuotesQa(!str_contains((string)$actionSource, 'delete'), 'No physical quote deletion action is exposed.');
    $conn->query('DROP TABLE supportive_quotes');
    checkContentQuotesQa(fetchRandomActiveSupportiveQuote($conn) === null, 'A quote-query failure returns null for the safe Dashboard fallback.');
} catch (Throwable $exception) {
    $failures[] = 'QA raised an exception: ' . $exception->getMessage();
} finally {
    $conn->close();
}

if ($failures !== []) {
    fwrite(STDERR, 'Content quote QA failed with ' . count($failures) . " failure(s) across {$checks} checks.\n");
    exit(1);
}

fwrite(STDOUT, "Content quote QA passed {$checks} checks.\n");
