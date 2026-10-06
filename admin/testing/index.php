<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/admin_auth_bootstrap.php';
require_once dirname(__DIR__) . '/includes/admin_csrf.php';
require_once dirname(__DIR__) . '/includes/admin_test_journals.php';
require_once dirname(__DIR__) . '/includes/admin_test_journal_ai.php';
require_once dirname(__DIR__, 2) . '/auth/includes/journal_prompts.php';

const ADMIN_TEST_JOURNAL_NONCE_SESSION_KEY = 'admin_test_journal_submission_nonce';
const ADMIN_TEST_JOURNAL_HISTORY_PAGE_SIZE = 5;

function adminTestJournalSubmissionNonce(): string
{
    $nonce = $_SESSION[ADMIN_TEST_JOURNAL_NONCE_SESSION_KEY] ?? null;
    if (!is_string($nonce) || preg_match('/^[a-f0-9]{64}$/D', $nonce) !== 1) {
        $nonce = bin2hex(random_bytes(32));
        $_SESSION[ADMIN_TEST_JOURNAL_NONCE_SESSION_KEY] = $nonce;
    }
    return $nonce;
}

function rotateAdminTestJournalSubmissionNonce(): string
{
    $nonce = bin2hex(random_bytes(32));
    $_SESSION[ADMIN_TEST_JOURNAL_NONCE_SESSION_KEY] = $nonce;
    return $nonce;
}

function adminTestJournalPreview(string $text): string
{
    return mb_strlen($text, 'UTF-8') > 150
        ? mb_substr($text, 0, 147, 'UTF-8') . '...'
        : $text;
}

function adminTestJournalHistoryPage(mixed $value): int
{
    if ($value === null || $value === '') {
        return 1;
    }
    if (!is_scalar($value) || preg_match('/^[1-9][0-9]{0,8}$/D', (string)$value) !== 1) {
        return 1;
    }

    $page = filter_var((string)$value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 999999999],
    ]);
    return $page === false ? 1 : $page;
}

$csrfToken = adminCsrfToken();
$submissionNonce = adminTestJournalSubmissionNonce();
$journalText = '';
$selectedTheme = 'calm';
$selectedPromptId = null;
$formErrors = [];
$showDeletedNotice = isset($_SESSION['admin_test_journal_deleted'])
    && $_SESSION['admin_test_journal_deleted'] === true;
unset($_SESSION['admin_test_journal_deleted']);

try {
    cleanupExpiredAdminTestJournals($conn, $admin);
} catch (Throwable) {
    error_log('MindCheck Admin Testing Mode owner-scoped expiry cleanup failed.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidAdminCsrf($_POST['csrf_token'] ?? null);
    $submittedNonce = $_POST['submission_nonce'] ?? null;

    if (!is_string($submittedNonce) || !hash_equals($submissionNonce, $submittedNonce)) {
        http_response_code(409);
        $formErrors[] = 'This test-journal submission has already been used. Please submit again.';
        $submissionNonce = rotateAdminTestJournalSubmissionNonce();
    } else {
        $journalText = is_string($_POST['journal_text'] ?? null)
            ? trimAdminTestJournalText($_POST['journal_text'])
            : '';
        $selectedTheme = is_string($_POST['theme'] ?? null)
            ? strtolower(trim($_POST['theme']))
            : '';
        $selectedPromptId = parseAdminTestJournalId($_POST['prompt_id'] ?? null);

        try {
            $journalId = createAdminTestJournal(
                $conn,
                $admin,
                $journalText,
                $selectedTheme,
                $_POST['prompt_id'] ?? null
            );
            unset($_SESSION[ADMIN_TEST_JOURNAL_NONCE_SESSION_KEY]);
            try {
                analyzeOwnedAdminTestJournal($conn, $admin, $journalId);
            } catch (Throwable) {
                error_log('MindCheck Admin Testing Mode AI orchestration failed.');
            }
            $_SESSION['admin_test_journal_created_id'] = $journalId;
            header('Location: ' . adminUrl('testing/view.php?id=' . $journalId), true, 303);
            exit;
        } catch (InvalidArgumentException $exception) {
            http_response_code(422);
            $formErrors[] = $exception->getMessage();
            $submissionNonce = rotateAdminTestJournalSubmissionNonce();
        } catch (Throwable) {
            error_log('MindCheck Admin Testing Mode journal creation failed.');
            http_response_code(503);
            $formErrors[] = 'The test journal could not be saved. Please try again.';
            $submissionNonce = rotateAdminTestJournalSubmissionNonce();
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Method not allowed.');
}

$activePrompts = fetchActiveJournalPrompts($conn);
$historyUnavailable = false;
$requestedHistoryPage = adminTestJournalHistoryPage($_GET['page'] ?? null);
$historyPage = 1;
$historyTotalPages = 1;
try {
    $historyTotal = countOwnedAdminTestJournals($conn, $admin);
    $historyTotalPages = max(1, (int)ceil($historyTotal / ADMIN_TEST_JOURNAL_HISTORY_PAGE_SIZE));
    $historyPage = min($requestedHistoryPage, $historyTotalPages);
    $historyOffset = ($historyPage - 1) * ADMIN_TEST_JOURNAL_HISTORY_PAGE_SIZE;
    $testJournals = fetchOwnedAdminTestJournals(
        $conn,
        $admin,
        ADMIN_TEST_JOURNAL_HISTORY_PAGE_SIZE,
        $historyOffset
    );
} catch (Throwable) {
    error_log('MindCheck Admin Testing Mode history loading failed.');
    $testJournals = [];
    $historyUnavailable = true;
}

$themeLabels = [
    'default' => 'Classic', 'calm' => 'Calm', 'ocean' => 'Ocean',
    'blossom' => 'Blossom', 'dark' => 'Dark', 'sunny' => 'Sunny',
];
$historyStatusLabels = [
    'complete' => 'AI analysis complete',
    'failed' => 'AI analysis unavailable',
    'disabled' => 'AI analysis disabled',
    'pending' => 'AI analysis pending',
    'not_analyzed' => 'AI analysis not run yet',
];
$adminName = (string)$admin['full_name'];
$adminInitial = mb_strtoupper(mb_substr($adminName, 0, 1, 'UTF-8'), 'UTF-8');
$appBasePath = adminApplicationBasePath();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>Student Testing Mode | MindCheck Administration</title>
    <link rel="icon" href="<?= htmlspecialchars($appBasePath . '/assets/favicon/favicon.ico', ENT_QUOTES, 'UTF-8') ?>" sizes="any">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/dashboard.css', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/testing.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="testing-mode-page">
<a class="skip-link" href="#testing-main">Skip to Testing Mode</a>
<header class="testing-admin-bar">
    <a class="testing-brand" href="<?= htmlspecialchars(adminUrl('dashboard.php'), ENT_QUOTES, 'UTF-8') ?>">
        <img src="<?= htmlspecialchars($appBasePath . '/assets/favicon/android-chrome-192x192.png', ENT_QUOTES, 'UTF-8') ?>" alt="">
        <span><strong>MindCheck</strong><small>Administration</small></span>
    </a>
    <nav aria-label="Testing Mode navigation">
        <a href="<?= htmlspecialchars(adminUrl('dashboard.php'), ENT_QUOTES, 'UTF-8') ?>">Admin dashboard</a>
        <a class="is-current" href="<?= htmlspecialchars(adminUrl('testing/index.php'), ENT_QUOTES, 'UTF-8') ?>" aria-current="page">Testing Mode</a>
    </nav>
    <div class="testing-admin-identity">
        <span class="admin-avatar" aria-hidden="true"><?= htmlspecialchars($adminInitial, ENT_QUOTES, 'UTF-8') ?></span>
        <span><strong><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></strong><small>Admin session</small></span>
        <form method="post" action="<?= htmlspecialchars(adminUrl('logout.php'), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit">Log out</button>
        </form>
    </div>
</header>

<main class="testing-main" id="testing-main">
    <section class="testing-hero" aria-labelledby="testing-heading">
        <div><p class="testing-eyebrow">Isolated admin workspace</p><h1 id="testing-heading">Student Testing Mode</h1><p>Try the text-journaling experience while remaining signed in as an administrator.</p></div>
        <span class="testing-mode-badge">TEST DATA</span>
    </section>
    <aside class="testing-isolation-notice"><span aria-hidden="true">&#128274;</span><p><strong>Separate from student records.</strong> Test journals created here are admin-owned, isolated from real student journals, and excluded from student analytics and reports.</p></aside>
    <?php if ($showDeletedNotice): ?><div class="testing-success" role="status">Test journal deleted successfully.</div><?php endif; ?>

    <div class="testing-grid">
        <section class="testing-panel testing-compose" aria-labelledby="compose-heading">
            <header class="testing-panel-heading"><p class="testing-eyebrow">Text journal</p><h2 id="compose-heading">Create a test reflection</h2><p>Choose an active prompt, write a synthetic reflection, and preview the student-style themes.</p></header>

            <?php if ($formErrors !== []): ?><div class="testing-alert" role="alert" id="testing-form-error"><?php foreach ($formErrors as $error): ?><p><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p><?php endforeach; ?></div><?php endif; ?>

            <?php if ($activePrompts === []): ?>
                <div class="testing-empty" role="status"><strong>No active reflection prompts are available.</strong><p>Activate a prompt from Admin Content before creating a test journal.</p><a href="<?= htmlspecialchars(adminUrl('content.php'), ENT_QUOTES, 'UTF-8') ?>">Manage prompts</a></div>
            <?php else: ?>
                <form method="post" class="testing-journal-form" data-testing-journal-form novalidate>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="submission_nonce" value="<?= htmlspecialchars($submissionNonce, ENT_QUOTES, 'UTF-8') ?>">
                    <fieldset class="testing-prompt-options">
                        <legend>Choose a reflection prompt</legend>
                        <?php foreach ($activePrompts as $prompt): $promptId = (int)$prompt['prompt_id']; ?>
                            <label class="testing-prompt-card">
                                <input type="radio" name="prompt_id" value="<?= $promptId ?>" <?= $selectedPromptId === $promptId ? 'checked' : '' ?> required>
                                <span class="testing-prompt-icon" aria-hidden="true"><?= htmlspecialchars((string)$prompt['icon'], ENT_QUOTES, 'UTF-8') ?></span>
                                <span><strong><?= htmlspecialchars((string)$prompt['title'], ENT_QUOTES, 'UTF-8') ?></strong><small><?= htmlspecialchars((string)$prompt['prompt_text'], ENT_QUOTES, 'UTF-8') ?></small></span>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                    <div class="testing-theme-field">
                        <span class="testing-field-label">Choose a theme</span>
                        <div class="testing-theme-options" role="group" aria-label="Journal theme">
                            <?php foreach ($themeLabels as $theme => $label): ?><label class="testing-theme"><input type="radio" name="theme" value="<?= htmlspecialchars($theme, ENT_QUOTES, 'UTF-8') ?>" <?= $selectedTheme === $theme ? 'checked' : '' ?> required><span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span></label><?php endforeach; ?>
                        </div>
                    </div>
                    <div class="testing-writing-field" data-testing-theme-canvas data-theme="<?= htmlspecialchars($selectedTheme, ENT_QUOTES, 'UTF-8') ?>">
                        <label for="testing-journal-text">Synthetic journal reflection</label>
                        <div class="testing-writing-canvas">
                            <textarea id="testing-journal-text" name="journal_text" rows="9" maxlength="<?= ADMIN_TEST_JOURNAL_MAX_CHARACTERS ?>" required aria-describedby="testing-writing-note testing-character-count" placeholder="Write your test reflection here..."><?= htmlspecialchars($journalText, ENT_QUOTES, 'UTF-8') ?></textarea>
                        </div>
                        <div class="testing-writing-meta"><small id="testing-writing-note">Use non-sensitive test content only. Saving sends this text for AI analysis.</small><output id="testing-character-count" for="testing-journal-text"><?= mb_strlen($journalText, 'UTF-8') ?> / <?= ADMIN_TEST_JOURNAL_MAX_CHARACTERS ?></output></div>
                    </div>
                    <button class="testing-submit" type="submit" data-testing-submit data-busy-label="Saving test journal..."><span>Save test journal</span><span aria-hidden="true">&#8594;</span></button>
                </form>
            <?php endif; ?>
        </section>

        <section class="testing-panel testing-history" aria-labelledby="history-heading">
            <header class="testing-panel-heading"><p class="testing-eyebrow">Private test history</p><h2 id="history-heading">Your test journals</h2><p>Active entries expire seven days after creation.</p></header>
            <?php if ($historyUnavailable): ?><div class="testing-alert" role="alert"><p>Test-journal history is temporarily unavailable.</p></div><?php elseif ($testJournals === []): ?><div class="testing-empty"><strong>No active test journals yet.</strong><p>Your first isolated test entry will appear here.</p></div><?php else: ?>
                <div class="testing-history-list">
                    <?php foreach ($testJournals as $journal): $createdAt = new DateTimeImmutable((string)$journal['created_at']); $storedTheme = in_array($journal['theme'], array_keys($themeLabels), true) ? (string)$journal['theme'] : 'default'; $historyStatus = $historyStatusLabels[$journal['ai_analysis_status'] ?? ''] ?? $historyStatusLabels['not_analyzed']; ?>
                        <article class="testing-history-card" data-theme="<?= htmlspecialchars($storedTheme, ENT_QUOTES, 'UTF-8') ?>">
                            <div class="testing-history-meta"><span><?= htmlspecialchars($createdAt->format('M j, Y · g:i A'), ENT_QUOTES, 'UTF-8') ?></span><span class="testing-status"><?= htmlspecialchars($historyStatus, ENT_QUOTES, 'UTF-8') ?></span></div>
                            <h3><?= htmlspecialchars((string)$journal['prompt_text'], ENT_QUOTES, 'UTF-8') ?></h3>
                            <p><?= nl2br(htmlspecialchars(adminTestJournalPreview((string)$journal['journal_text']), ENT_QUOTES, 'UTF-8')) ?></p>
                            <a href="<?= htmlspecialchars(adminUrl('testing/view.php?id=' . (int)$journal['id']), ENT_QUOTES, 'UTF-8') ?>">View test journal <span aria-hidden="true">&#8594;</span></a>
                        </article>
                    <?php endforeach; ?>
                </div>
                <?php if ($historyTotalPages > 1): ?>
                    <nav class="testing-pagination" aria-label="Test journal history pages">
                        <?php if ($historyPage > 1): ?><a href="<?= htmlspecialchars(adminUrl('testing/index.php?page=' . ($historyPage - 1)), ENT_QUOTES, 'UTF-8') ?>" rel="prev">Previous</a><?php endif; ?>
                        <div class="testing-pagination-pages">
                            <?php $pageStart = max(1, $historyPage - 2); $pageEnd = min($historyTotalPages, $historyPage + 2); ?>
                            <?php if ($pageStart > 1): ?><a href="<?= htmlspecialchars(adminUrl('testing/index.php?page=1'), ENT_QUOTES, 'UTF-8') ?>">1</a><?php if ($pageStart > 2): ?><span aria-hidden="true">&hellip;</span><?php endif; ?><?php endif; ?>
                            <?php for ($pageNumber = $pageStart; $pageNumber <= $pageEnd; $pageNumber++): ?>
                                <a href="<?= htmlspecialchars(adminUrl('testing/index.php?page=' . $pageNumber), ENT_QUOTES, 'UTF-8') ?>"<?= $pageNumber === $historyPage ? ' class="is-current" aria-current="page"' : '' ?>><?= $pageNumber ?></a>
                            <?php endfor; ?>
                            <?php if ($pageEnd < $historyTotalPages): ?><?php if ($pageEnd < $historyTotalPages - 1): ?><span aria-hidden="true">&hellip;</span><?php endif; ?><a href="<?= htmlspecialchars(adminUrl('testing/index.php?page=' . $historyTotalPages), ENT_QUOTES, 'UTF-8') ?>"><?= $historyTotalPages ?></a><?php endif; ?>
                        </div>
                        <?php if ($historyPage < $historyTotalPages): ?><a href="<?= htmlspecialchars(adminUrl('testing/index.php?page=' . ($historyPage + 1)), ENT_QUOTES, 'UTF-8') ?>" rel="next">Next</a><?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </div>
</main>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/testing.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
