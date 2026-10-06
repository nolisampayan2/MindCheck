<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/admin_auth_bootstrap.php';
require_once dirname(__DIR__) . '/includes/admin_csrf.php';
require_once dirname(__DIR__) . '/includes/admin_test_journals.php';

$journalId = parseAdminTestJournalId($_GET['id'] ?? null);
$journal = null;
if ($journalId !== null) {
    try {
        $journal = fetchOwnedAdminTestJournal($conn, $admin, $journalId);
    } catch (Throwable) {
        error_log('MindCheck Admin Testing Mode journal view failed.');
        http_response_code(503);
        exit('Testing Mode is temporarily unavailable.');
    }
}
if (!is_array($journal)) {
    http_response_code(404);
    exit('The test journal was not found or is no longer available.');
}

$showCreatedNotice = ($_SESSION['admin_test_journal_created_id'] ?? null) === $journalId;
unset($_SESSION['admin_test_journal_created_id']);
$showUpdatedNotice = ($_SESSION['admin_test_journal_updated_id'] ?? null) === $journalId;
$updateChanged = ($_SESSION['admin_test_journal_update_changed'] ?? null) === true;
unset($_SESSION['admin_test_journal_updated_id'], $_SESSION['admin_test_journal_update_changed']);
$csrfToken = adminCsrfToken();
$deleteNonces = $_SESSION['admin_test_journal_delete_nonces'] ?? [];
if (!is_array($deleteNonces)) {
    $deleteNonces = [];
}
$deleteNonce = bin2hex(random_bytes(32));
$deleteNonces[(string)$journalId] = $deleteNonce;
$_SESSION['admin_test_journal_delete_nonces'] = $deleteNonces;
$storedTheme = in_array($journal['theme'], adminTestJournalThemes(), true) ? (string)$journal['theme'] : 'default';
$analysisStatus = in_array(
    $journal['ai_analysis_status'] ?? null,
    ['not_analyzed', 'pending', 'complete', 'failed', 'disabled'],
    true
) ? (string)$journal['ai_analysis_status'] : 'not_analyzed';
$hasCompleteAnalysis = $analysisStatus === 'complete'
    && in_array($journal['ai_emotion'] ?? null, ['Happy', 'Sad', 'Anxious', 'Angry', 'Calm', 'Neutral'], true)
    && is_string($journal['ai_summary'] ?? null)
    && trim((string)$journal['ai_summary']) !== ''
    && is_string($journal['ai_reflection'] ?? null)
    && trim((string)$journal['ai_reflection']) !== '';
if ($analysisStatus === 'complete' && !$hasCompleteAnalysis) {
    $analysisStatus = 'failed';
}
$analysisMessage = match ($analysisStatus) {
    'failed' => 'AI analysis could not be completed for this test journal.',
    'disabled' => 'AI analysis is currently disabled for Testing Mode.',
    'pending' => 'AI analysis did not finish. This page will not retry it automatically.',
    default => 'AI analysis has not been run for this test journal.',
};
$createdAt = new DateTimeImmutable((string)$journal['created_at']);
$expiresAt = new DateTimeImmutable((string)$journal['expires_at']);
$adminName = (string)$admin['full_name'];
$adminInitial = mb_strtoupper(mb_substr($adminName, 0, 1, 'UTF-8'), 'UTF-8');
$appBasePath = adminApplicationBasePath();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="color-scheme" content="light">
    <title>View Test Journal | MindCheck Administration</title>
    <link rel="icon" href="<?= htmlspecialchars($appBasePath . '/assets/favicon/favicon.ico', ENT_QUOTES, 'UTF-8') ?>" sizes="any">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/dashboard.css', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/student-feedback.css', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/testing.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="testing-mode-page">
<a class="skip-link" href="#testing-main">Skip to test journal</a>
<header class="testing-admin-bar">
    <a class="testing-brand" href="<?= htmlspecialchars(adminUrl('dashboard.php'), ENT_QUOTES, 'UTF-8') ?>"><img src="<?= htmlspecialchars($appBasePath . '/assets/favicon/android-chrome-192x192.png', ENT_QUOTES, 'UTF-8') ?>" alt=""><span><strong>MindCheck</strong><small>Administration</small></span></a>
    <nav aria-label="Testing Mode navigation"><a href="<?= htmlspecialchars(adminUrl('dashboard.php'), ENT_QUOTES, 'UTF-8') ?>">Admin dashboard</a><a class="is-current" href="<?= htmlspecialchars(adminUrl('testing/index.php'), ENT_QUOTES, 'UTF-8') ?>">Testing Mode</a></nav>
    <div class="testing-admin-identity"><span class="admin-avatar" aria-hidden="true"><?= htmlspecialchars($adminInitial, ENT_QUOTES, 'UTF-8') ?></span><span><strong><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></strong><small>Admin session</small></span><form method="post" action="<?= htmlspecialchars(adminUrl('logout.php'), ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><button type="submit">Log out</button></form></div>
</header>
<main class="testing-main testing-view-main" id="testing-main">
    <div class="testing-view-actions"><a href="<?= htmlspecialchars(adminUrl('testing/index.php'), ENT_QUOTES, 'UTF-8') ?>">&#8592; Back to Testing Mode</a><span class="testing-mode-badge">TEST DATA</span></div>
    <?php if ($showCreatedNotice): ?><div class="testing-success" role="status">Test journal saved successfully. Refreshing this page will not create another entry.</div><?php endif; ?>
    <?php if ($showUpdatedNotice): ?><div class="testing-success" role="status"><?= $updateChanged ? 'Test journal updated successfully.' : 'No changes were needed.' ?> Refreshing this page will not submit the edit again.</div><?php endif; ?>
    <aside class="testing-isolation-notice"><span aria-hidden="true">&#128274;</span><p><strong>Isolated admin test journal.</strong> This entry is not part of student history, analytics, or reports.</p></aside>
    <article class="testing-journal-view" data-theme="<?= htmlspecialchars($storedTheme, ENT_QUOTES, 'UTF-8') ?>">
        <header><p class="testing-eyebrow">Reflection prompt</p><h1><?= htmlspecialchars((string)$journal['prompt_text'], ENT_QUOTES, 'UTF-8') ?></h1><div class="testing-view-meta"><span>Created <?= htmlspecialchars($createdAt->format('M j, Y · g:i A'), ENT_QUOTES, 'UTF-8') ?></span><span>Expires <?= htmlspecialchars($expiresAt->format('M j, Y · g:i A'), ENT_QUOTES, 'UTF-8') ?></span></div></header>
        <div class="testing-journal-text"><?= nl2br(htmlspecialchars((string)$journal['journal_text'], ENT_QUOTES, 'UTF-8')) ?></div>
    </article>
    <section class="testing-ai-panel" data-analysis-status="<?= htmlspecialchars($analysisStatus, ENT_QUOTES, 'UTF-8') ?>" aria-labelledby="analysis-heading">
        <div class="testing-ai-heading"><div><p class="testing-eyebrow">AI journal analysis</p><h2 id="analysis-heading"><?= $hasCompleteAnalysis ? 'Reflection insights' : 'Analysis status' ?></h2></div><span><?= htmlspecialchars(ucfirst(str_replace('_', ' ', $analysisStatus)), ENT_QUOTES, 'UTF-8') ?></span></div>
        <?php if ($hasCompleteAnalysis): ?>
            <div class="testing-ai-results">
                <article><h3>Emotion</h3><p class="testing-ai-emotion"><?= htmlspecialchars((string)$journal['ai_emotion'], ENT_QUOTES, 'UTF-8') ?></p></article>
                <article><h3>Summary</h3><p><?= htmlspecialchars((string)$journal['ai_summary'], ENT_QUOTES, 'UTF-8') ?></p></article>
                <article><h3>Supportive Reflection</h3><p><?= htmlspecialchars((string)$journal['ai_reflection'], ENT_QUOTES, 'UTF-8') ?></p></article>
            </div>
            <p class="testing-ai-disclaimer"><strong>AI-generated insight:</strong> This analysis may be inaccurate and is intended only for general emotional support and self-reflection. It is not a medical diagnosis or clinical assessment.</p>
        <?php else: ?>
            <p class="testing-ai-state-message"><?= htmlspecialchars($analysisMessage, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>
    </section>
    <div class="testing-lifecycle-actions">
        <a class="testing-action-button" href="<?= htmlspecialchars(adminUrl('testing/edit.php?id=' . $journalId), ENT_QUOTES, 'UTF-8') ?>">Edit test journal</a>
        <form method="post" action="<?= htmlspecialchars(adminUrl('testing/delete.php'), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="journal_id" value="<?= $journalId ?>">
            <input type="hidden" name="submission_nonce" value="<?= htmlspecialchars($deleteNonce, ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit" class="testing-action-button testing-action-button--danger" data-admin-confirm data-confirm-title="Delete this test journal?" data-confirm-description="This permanently removes the isolated test journal and its saved AI analysis." data-confirm-label="Delete test journal">Delete test journal</button>
        </form>
    </div>
</main>
<?php require dirname(__DIR__) . '/includes/admin_confirmation_dialog.php'; ?>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/admin-confirmation.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
