<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/admin_auth_bootstrap.php';
require_once dirname(__DIR__) . '/includes/admin_csrf.php';
require_once dirname(__DIR__) . '/includes/admin_test_journals.php';
require_once dirname(__DIR__) . '/includes/admin_test_journal_ai.php';
require_once dirname(__DIR__, 2) . '/auth/includes/journal_prompts.php';

const ADMIN_TEST_JOURNAL_EDIT_NONCES_KEY = 'admin_test_journal_edit_nonces';

function adminTestJournalEditNonce(int $journalId, bool $rotate = false): string
{
    $key = (string)$journalId;
    $nonces = $_SESSION[ADMIN_TEST_JOURNAL_EDIT_NONCES_KEY] ?? [];
    if (!is_array($nonces)) {
        $nonces = [];
    }
    $nonce = $nonces[$key] ?? null;
    if ($rotate || !is_string($nonce) || preg_match('/^[a-f0-9]{64}$/D', $nonce) !== 1) {
        $nonce = bin2hex(random_bytes(32));
        $nonces[$key] = $nonce;
        $_SESSION[ADMIN_TEST_JOURNAL_EDIT_NONCES_KEY] = $nonces;
    }
    return $nonce;
}

$journalId = parseAdminTestJournalId($_GET['id'] ?? null);
$journal = null;
if ($journalId !== null) {
    try {
        $journal = fetchOwnedAdminTestJournal($conn, $admin, $journalId);
    } catch (Throwable) {
        error_log('MindCheck Admin Testing Mode journal edit loading failed.');
        http_response_code(503);
        exit('Testing Mode is temporarily unavailable.');
    }
}
if (!is_array($journal) || $journalId === null) {
    http_response_code(404);
    exit('The test journal was not found or is no longer available.');
}

$csrfToken = adminCsrfToken();
$submissionNonce = adminTestJournalEditNonce($journalId);
$journalText = (string)$journal['journal_text'];
$selectedTheme = in_array($journal['theme'], adminTestJournalThemes(), true)
    ? (string)$journal['theme']
    : 'default';
$selectedPromptId = $journal['prompt_id'] === null ? null : (int)$journal['prompt_id'];
$formErrors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidAdminCsrf($_POST['csrf_token'] ?? null);
    $submittedNonce = $_POST['submission_nonce'] ?? null;

    if (!is_string($submittedNonce) || !hash_equals($submissionNonce, $submittedNonce)) {
        http_response_code(409);
        $formErrors[] = 'This edit submission has already been used. Please submit again.';
        $submissionNonce = adminTestJournalEditNonce($journalId, true);
    } else {
        $journalText = is_string($_POST['journal_text'] ?? null)
            ? trimAdminTestJournalText($_POST['journal_text'])
            : '';
        $selectedTheme = is_string($_POST['theme'] ?? null)
            ? strtolower(trim($_POST['theme']))
            : '';
        $selectedPromptId = parseAdminTestJournalId($_POST['prompt_id'] ?? null);

        try {
            $result = updateOwnedAdminTestJournal(
                $conn,
                $admin,
                $journalId,
                $journalText,
                $selectedTheme,
                $_POST['prompt_id'] ?? null
            );
            if (!$result['success']) {
                if ($result['code'] === 'NOT_FOUND') {
                    http_response_code(404);
                    exit('The test journal was not found or is no longer available.');
                }
                http_response_code(409);
                $formErrors[] = 'This test journal changed in another tab. Reload it before editing again.';
                $submissionNonce = adminTestJournalEditNonce($journalId, true);
            } else {
                $nonces = $_SESSION[ADMIN_TEST_JOURNAL_EDIT_NONCES_KEY] ?? [];
                if (is_array($nonces)) {
                    unset($nonces[(string)$journalId]);
                    $_SESSION[ADMIN_TEST_JOURNAL_EDIT_NONCES_KEY] = $nonces;
                }
                if ($result['analysis_required']) {
                    try {
                        analyzeOwnedAdminTestJournal($conn, $admin, $journalId);
                    } catch (Throwable) {
                        error_log('MindCheck Admin Testing Mode edit AI orchestration failed.');
                    }
                }
                $_SESSION['admin_test_journal_updated_id'] = $journalId;
                $_SESSION['admin_test_journal_update_changed'] = $result['changed'];
                header('Location: ' . adminUrl('testing/view.php?id=' . $journalId), true, 303);
                exit;
            }
        } catch (InvalidArgumentException $exception) {
            http_response_code(422);
            $formErrors[] = $exception->getMessage();
            $submissionNonce = adminTestJournalEditNonce($journalId, true);
        } catch (Throwable) {
            error_log('MindCheck Admin Testing Mode journal edit failed.');
            http_response_code(503);
            $formErrors[] = 'The test journal could not be updated. Please try again.';
            $submissionNonce = adminTestJournalEditNonce($journalId, true);
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Method not allowed.');
}

$activePrompts = fetchActiveJournalPrompts($conn);
$themeLabels = [
    'default' => 'Classic', 'calm' => 'Calm', 'ocean' => 'Ocean',
    'blossom' => 'Blossom', 'dark' => 'Dark', 'sunny' => 'Sunny',
];
$adminName = (string)$admin['full_name'];
$adminInitial = mb_strtoupper(mb_substr($adminName, 0, 1, 'UTF-8'), 'UTF-8');
$appBasePath = adminApplicationBasePath();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="color-scheme" content="light">
    <title>Edit Test Journal | MindCheck Administration</title>
    <link rel="icon" href="<?= htmlspecialchars($appBasePath . '/assets/favicon/favicon.ico', ENT_QUOTES, 'UTF-8') ?>" sizes="any">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/dashboard.css', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/testing.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="testing-mode-page">
<a class="skip-link" href="#testing-main">Skip to edit form</a>
<header class="testing-admin-bar">
    <a class="testing-brand" href="<?= htmlspecialchars(adminUrl('dashboard.php'), ENT_QUOTES, 'UTF-8') ?>"><img src="<?= htmlspecialchars($appBasePath . '/assets/favicon/android-chrome-192x192.png', ENT_QUOTES, 'UTF-8') ?>" alt=""><span><strong>MindCheck</strong><small>Administration</small></span></a>
    <nav aria-label="Testing Mode navigation"><a href="<?= htmlspecialchars(adminUrl('dashboard.php'), ENT_QUOTES, 'UTF-8') ?>">Admin dashboard</a><a class="is-current" href="<?= htmlspecialchars(adminUrl('testing/index.php'), ENT_QUOTES, 'UTF-8') ?>">Testing Mode</a></nav>
    <div class="testing-admin-identity"><span class="admin-avatar" aria-hidden="true"><?= htmlspecialchars($adminInitial, ENT_QUOTES, 'UTF-8') ?></span><span><strong><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></strong><small>Admin session</small></span><form method="post" action="<?= htmlspecialchars(adminUrl('logout.php'), ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><button type="submit">Log out</button></form></div>
</header>
<main class="testing-main testing-edit-main" id="testing-main">
    <div class="testing-view-actions"><a href="<?= htmlspecialchars(adminUrl('testing/view.php?id=' . $journalId), ENT_QUOTES, 'UTF-8') ?>">&#8592; Cancel editing</a><span class="testing-mode-badge">TEST DATA</span></div>
    <aside class="testing-isolation-notice"><span aria-hidden="true">&#128274;</span><p><strong>Isolated admin test journal.</strong> Changing the journal text runs one fresh AI analysis. Prompt- or theme-only changes preserve the saved analysis.</p></aside>
    <section class="testing-panel testing-compose" aria-labelledby="edit-heading">
        <header class="testing-panel-heading"><p class="testing-eyebrow">Private test journal</p><h1 id="edit-heading">Edit test reflection</h1><p>Update this isolated entry without affecting production student journals.</p></header>
        <?php if ($formErrors !== []): ?><div class="testing-alert" role="alert" id="testing-form-error"><?php foreach ($formErrors as $error): ?><p><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p><?php endforeach; ?></div><?php endif; ?>
        <?php if ($activePrompts === []): ?>
            <div class="testing-empty" role="status"><strong>No active reflection prompts are available.</strong><p>This test journal has not been changed. Return to its saved view or Testing Mode until a prompt is available.</p><a href="<?= htmlspecialchars(adminUrl('testing/view.php?id=' . $journalId), ENT_QUOTES, 'UTF-8') ?>">Return to saved test journal</a></div>
        <?php else: ?>
            <form method="post" action="<?= htmlspecialchars(adminUrl('testing/edit.php?id=' . $journalId), ENT_QUOTES, 'UTF-8') ?>" class="testing-journal-form" data-testing-journal-form novalidate>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="submission_nonce" value="<?= htmlspecialchars($submissionNonce, ENT_QUOTES, 'UTF-8') ?>">
            <fieldset class="testing-prompt-options"><legend>Choose a reflection prompt</legend>
                <?php foreach ($activePrompts as $prompt): $promptId = (int)$prompt['prompt_id']; ?><label class="testing-prompt-card"><input type="radio" name="prompt_id" value="<?= $promptId ?>" <?= $selectedPromptId === $promptId ? 'checked' : '' ?> required><span class="testing-prompt-icon" aria-hidden="true"><?= htmlspecialchars((string)$prompt['icon'], ENT_QUOTES, 'UTF-8') ?></span><span><strong><?= htmlspecialchars((string)$prompt['title'], ENT_QUOTES, 'UTF-8') ?></strong><small><?= htmlspecialchars((string)$prompt['prompt_text'], ENT_QUOTES, 'UTF-8') ?></small></span></label><?php endforeach; ?>
            </fieldset>
            <div class="testing-theme-field"><span class="testing-field-label">Choose a theme</span><div class="testing-theme-options" role="group" aria-label="Journal theme"><?php foreach ($themeLabels as $theme => $label): ?><label class="testing-theme"><input type="radio" name="theme" value="<?= htmlspecialchars($theme, ENT_QUOTES, 'UTF-8') ?>" <?= $selectedTheme === $theme ? 'checked' : '' ?> required><span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span></label><?php endforeach; ?></div></div>
            <div class="testing-writing-field" data-testing-theme-canvas data-theme="<?= htmlspecialchars($selectedTheme, ENT_QUOTES, 'UTF-8') ?>"><label for="testing-journal-text">Synthetic journal reflection</label><div class="testing-writing-canvas"><textarea id="testing-journal-text" name="journal_text" rows="9" maxlength="<?= ADMIN_TEST_JOURNAL_MAX_CHARACTERS ?>" required aria-describedby="testing-writing-note testing-character-count"><?= htmlspecialchars($journalText, ENT_QUOTES, 'UTF-8') ?></textarea></div><div class="testing-writing-meta"><small id="testing-writing-note">Use non-sensitive test content only.</small><output id="testing-character-count" for="testing-journal-text"><?= mb_strlen($journalText, 'UTF-8') ?> / <?= ADMIN_TEST_JOURNAL_MAX_CHARACTERS ?></output></div></div>
            <button class="testing-submit" type="submit" data-testing-submit data-busy-label="Saving changes..."><span>Save changes</span><span aria-hidden="true">&#8594;</span></button>
            </form>
        <?php endif; ?>
    </section>
</main>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/testing.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
