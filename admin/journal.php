<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth_bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit('Method Not Allowed');
}

require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_journals.php';

$followUpFlash = $_SESSION['journal_safety_follow_up_flash'] ?? null;
unset($_SESSION['journal_safety_follow_up_flash']);
$followUpNotice = match ($followUpFlash) {
    'started' => ['tone' => 'success', 'message' => 'Human Follow-up is now ongoing.'],
    'closed' => ['tone' => 'success', 'message' => 'Human Follow-up was closed.'],
    'stale' => ['tone' => 'error', 'message' => 'Human Follow-up changed since this page was loaded. Review the current status and try again.'],
    'unavailable' => ['tone' => 'error', 'message' => 'Human Follow-up is not available for this current Safety screening.'],
    'forbidden' => ['tone' => 'error', 'message' => 'You are not authorized to update Human Follow-up.'],
    'failed' => ['tone' => 'error', 'message' => 'Human Follow-up could not be updated. No changes were saved.'],
    default => null,
};

$journalId = parseAdminJournalId($_GET['id'] ?? null);
$journal = $journalId === null ? null : fetchAdminJournalDetail($conn, $journalId);
if ($journal === null) {
    http_response_code(404);
}

$returnParameters = normalizeAdminJournalListParameters($_GET);
$backUrl = adminUrl('journals.php') . '?' . http_build_query([
    'search' => $returnParameters['search'],
    'emotion' => $returnParameters['emotion'],
    'status' => $returnParameters['status'],
    'safety' => $returnParameters['safety'],
    'follow_up' => $returnParameters['follow_up'],
    'sort' => $returnParameters['sort'],
    'page' => $returnParameters['page'],
], '', '&', PHP_QUERY_RFC3986);
$csrfToken = adminCsrfToken();
$adminName = (string)$_SESSION['admin_name'];
$adminInitial = mb_strtoupper(mb_substr($adminName, 0, 1, 'UTF-8'), 'UTF-8');
$appBasePath = adminApplicationBasePath();
$analysisAvailable = $journal !== null && adminJournalAnalysisIsAvailable($journal);
$safetyState = $journal['safety']['state'] ?? 'unavailable';
if (!in_array($safetyState, ['no_attention', 'review_recommended', 'priority_review', 'unavailable'], true)) {
    $safetyState = 'unavailable';
}
$safetyLabel = $safetyState === 'no_attention'
    ? 'No attention indicated'
    : ($journal['safety']['label'] ?? 'Screening unavailable — invalid stored state');
$safetyScreenedAt = is_string($journal['safety']['screened_at'] ?? null)
    ? $journal['safety']['screened_at']
    : null;
$safetyReviewRecommended = in_array($safetyState, ['review_recommended', 'priority_review'], true);
$humanFollowUp = is_array($journal['human_follow_up'] ?? null)
    ? $journal['human_follow_up']
    : null;
$humanFollowUpAvailable = ($humanFollowUp['available'] ?? false) === true;
$humanFollowUpState = $humanFollowUpAvailable
    ? (string)($humanFollowUp['state'] ?? '')
    : 'unavailable';
$humanFollowUpCanMutate = $journal !== null
    && adminJournalCanMutateHumanFollowUp($admin, $humanFollowUp);

function adminJournalFormattedTimestamp(?string $value): ?string
{
    if ($value === null || trim($value) === '') {
        return null;
    }

    try {
        return (new DateTimeImmutable($value))->format('M j, Y g:i A');
    } catch (Throwable) {
        return null;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" href="../assets/favicon/favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="../assets/favicon/favicon-32x32.png">
    <link rel="apple-touch-icon" sizes="180x180" href="../assets/favicon/apple-touch-icon.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <title>Journal Review | MindCheck Admin</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/dashboard.css', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/journals.css', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/student-feedback.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="admin-journals-page">
<a class="skip-link" href="#main-content">Skip to journal review</a>
<div class="admin-shell">
    <div class="sidebar-backdrop" data-sidebar-backdrop hidden></div>
    <aside class="admin-sidebar" id="admin-sidebar" aria-label="Admin navigation">
        <div class="sidebar-brand">
            <img class="brand-mark" src="../assets/favicon/android-chrome-192x192.png" alt="">
            <span><strong>MindCheck</strong><small>Administration</small></span>
            <button class="sidebar-close" type="button" data-sidebar-close aria-label="Close navigation"><span aria-hidden="true">&times;</span></button>
        </div>
        <nav class="sidebar-nav" aria-label="Primary admin navigation">
            <p class="nav-label">Workspace</p>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('dashboard.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#8962;</span><span>Dashboard</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('users.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9817;</span><span>Users</span></a>
            <a class="nav-item is-active" href="<?= htmlspecialchars(adminUrl('journals.php'), ENT_QUOTES, 'UTF-8') ?>" aria-current="page"><span class="nav-icon" aria-hidden="true">&#9636;</span><span>Journal Monitoring</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('analytics.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#8961;</span><span>Analytics</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('feedback.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9993;</span><span>Feedback</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('announcements.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9671;</span><span>Announcements</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('content.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9644;</span><span>Content</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('testing/index.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9998;</span><span>Student Testing Mode</span></a>
            <?php if (adminIsSuperAdmin($admin)): ?>
                <a class="nav-item" href="<?= htmlspecialchars(adminUrl('admins.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9881;</span><span>Admin Management</span></a>
            <?php endif; ?>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('reports.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9645;</span><span>Reports</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('profile.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9787;</span><span>Profile</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('account_security.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9919;</span><span>Account Security</span></a>
        </nav>
        <div class="sidebar-footer"><div class="privacy-note"><span aria-hidden="true">&#9672;</span><p><strong>Sensitive access</strong><small>Read-only monitoring</small></p></div></div>
    </aside>

    <div class="admin-workspace">
        <header class="admin-header">
            <button class="menu-toggle" type="button" data-sidebar-toggle aria-controls="admin-sidebar" aria-expanded="false"><span class="menu-lines" aria-hidden="true"></span><span class="sr-only">Open navigation</span></button>
            <div class="header-title"><p>Administration</p><strong>Journal Monitoring</strong></div>
            <div class="admin-identity">
                <span class="admin-avatar" aria-hidden="true"><?= htmlspecialchars($adminInitial, ENT_QUOTES, 'UTF-8') ?></span>
                <span class="admin-details"><strong><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></strong><small>Administrator</small></span>
                <form method="POST" action="<?= htmlspecialchars(adminUrl('logout.php'), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <button class="logout-button" type="submit" aria-label="Log out of MindCheck Admin">Log out</button>
                </form>
            </div>
        </header>

        <main class="dashboard-main journal-detail-main" id="main-content">
            <a class="journal-back-link" href="<?= htmlspecialchars($backUrl, ENT_QUOTES, 'UTF-8') ?>">&larr; Back to Journal Monitoring</a>
            <?php if ($followUpNotice !== null): ?>
                <div class="journal-follow-up-notice journal-follow-up-notice--<?= htmlspecialchars($followUpNotice['tone'], ENT_QUOTES, 'UTF-8') ?>" role="<?= $followUpNotice['tone'] === 'success' ? 'status' : 'alert' ?>"><?= htmlspecialchars($followUpNotice['message'], ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
            <?php if ($journal === null): ?>
                <section class="dashboard-card admin-panel journal-unavailable" aria-labelledby="journal-unavailable-heading">
                    <p class="eyebrow">Read-only journal review</p>
                    <h1 id="journal-unavailable-heading">Journal unavailable</h1>
                    <p>The requested journal could not be found or is not available for monitoring.</p>
                </section>
            <?php else: ?>
                <section class="admin-page-header journal-detail-hero" aria-labelledby="journal-detail-heading">
                    <div><p class="eyebrow">Read-only journal review</p><h1 id="journal-detail-heading">Journal Monitoring</h1><p>Compare the student’s original journal with the stored AI analysis.</p></div>
                </section>

                <section class="dashboard-card admin-panel journal-detail-section" aria-labelledby="student-heading">
                    <header class="card-header"><div><p class="eyebrow">Student</p><h2 id="student-heading">Student identification</h2></div></header>
                    <dl class="journal-detail-grid"><div><dt>Full Name</dt><dd><?= htmlspecialchars($journal['full_name'], ENT_QUOTES, 'UTF-8') ?></dd></div><div><dt>Student ID</dt><dd><?= htmlspecialchars($journal['student_id'], ENT_QUOTES, 'UTF-8') ?></dd></div></dl>
                </section>

                <section class="dashboard-card admin-panel journal-detail-section" aria-labelledby="journal-heading">
                    <header class="card-header"><div><p class="eyebrow">Journal</p><h2 id="journal-heading">Original journal</h2></div><span class="journal-read-only-badge">Read-only</span></header>
                    <div class="journal-prompt"><h3>Stored prompt</h3><p><?= htmlspecialchars(trim((string)$journal['prompt']) !== '' ? (string)$journal['prompt'] : 'Prompt unavailable', ENT_QUOTES, 'UTF-8') ?></p></div>
                    <div class="journal-original"><h3>Original journal text</h3><p><?= nl2br(htmlspecialchars((string)$journal['journal_text'], ENT_QUOTES, 'UTF-8')) ?></p></div>
                    <dl class="journal-detail-grid journal-time-grid"><div><dt>Submitted</dt><dd><?= htmlspecialchars(adminJournalFormattedTimestamp($journal['created_at']) ?? 'Unavailable', ENT_QUOTES, 'UTF-8') ?></dd></div><?php if (adminJournalFormattedTimestamp($journal['updated_at']) !== null): ?><div><dt>Updated</dt><dd><?= htmlspecialchars((string)adminJournalFormattedTimestamp($journal['updated_at']), ENT_QUOTES, 'UTF-8') ?></dd></div><?php endif; ?></dl>
                </section>

                <section class="dashboard-card admin-panel journal-detail-section journal-safety-panel journal-safety-panel--<?= htmlspecialchars($safetyState, ENT_QUOTES, 'UTF-8') ?>" aria-labelledby="safety-review-heading">
                    <header class="card-header">
                        <div><p class="eyebrow">Safety screening</p><h2 id="safety-review-heading">Safety review</h2></div>
                        <span class="journal-attention journal-attention--<?= htmlspecialchars($safetyState, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($safetyLabel, ENT_QUOTES, 'UTF-8') ?></span>
                    </header>

                    <?php if ($safetyReviewRecommended): ?>
                        <p class="journal-safety-guidance">Review the student's journal in context and follow the institution's approved student-support procedures. This screening signal is not a diagnosis.</p>
                    <?php elseif ($safetyState === 'no_attention'): ?>
                        <p class="journal-safety-guidance">This refers only to the valid current stored Safety screening result and does not replace review of the journal in context.</p>
                    <?php else: ?>
                        <p class="journal-safety-guidance">A current Safety screening result is not available for this journal.</p>
                    <?php endif; ?>

                    <?php if (adminJournalFormattedTimestamp($safetyScreenedAt) !== null): ?>
                        <dl class="journal-safety-meta">
                            <div><dt>Screened at</dt><dd><?= htmlspecialchars((string)adminJournalFormattedTimestamp($safetyScreenedAt), ENT_QUOTES, 'UTF-8') ?></dd></div>
                        </dl>
                    <?php endif; ?>

                    <p class="journal-safety-disclaimer">Safety screening signals support human review and are not a diagnosis.</p>
                </section>

                <section class="dashboard-card admin-panel journal-detail-section journal-follow-up-panel" aria-labelledby="human-follow-up-heading">
                    <header class="card-header">
                        <div><p class="eyebrow">Authorized human workflow</p><h2 id="human-follow-up-heading">Human Follow-up</h2></div>
                        <span class="journal-follow-up-status journal-follow-up-status--<?= htmlspecialchars($humanFollowUpState, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($humanFollowUp['label'] ?? 'Not available', ENT_QUOTES, 'UTF-8') ?></span>
                    </header>

                    <?php if ($humanFollowUp === null): ?>
                        <p class="journal-follow-up-guidance">Human Follow-up is not available because the current Safety screening does not indicate an actionable review signal.</p>
                    <?php elseif (!$humanFollowUpAvailable): ?>
                        <p class="journal-follow-up-guidance">Human Follow-up is unavailable for the current stored Safety state. No workflow action can be recorded.</p>
                    <?php else: ?>
                        <p class="journal-follow-up-guidance">This status records authorized human follow-up only. It does not change or override the automated Safety screening result.</p>

                        <?php if ($humanFollowUpState !== 'needs_follow_up'): ?>
                            <dl class="journal-follow-up-meta">
                                <div><dt>Created by</dt><dd><?= htmlspecialchars((string)$humanFollowUp['created_by_name'], ENT_QUOTES, 'UTF-8') ?></dd></div>
                                <div><dt>Created</dt><dd><?= htmlspecialchars(adminJournalFormattedTimestamp($humanFollowUp['created_at']) ?? 'Unavailable', ENT_QUOTES, 'UTF-8') ?></dd></div>
                                <div><dt>Last updated by</dt><dd><?= htmlspecialchars((string)$humanFollowUp['updated_by_name'], ENT_QUOTES, 'UTF-8') ?></dd></div>
                                <div><dt>Last updated</dt><dd><?= htmlspecialchars(adminJournalFormattedTimestamp($humanFollowUp['updated_at']) ?? 'Unavailable', ENT_QUOTES, 'UTF-8') ?></dd></div>
                            </dl>
                        <?php endif; ?>

                        <?php if ($humanFollowUpCanMutate): ?>
                            <div class="journal-follow-up-actions" aria-label="Human Follow-up actions">
                                <?php if ($humanFollowUpState === 'needs_follow_up'): ?>
                                    <form method="POST" action="<?= htmlspecialchars(adminUrl('journal_safety_follow_up_action.php'), ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="screening_id" value="<?= (int)$humanFollowUp['screening_id'] ?>">
                                        <input type="hidden" name="expected_version" value="0">
                                        <input type="hidden" name="target_status" value="ongoing">
                                        <?php foreach (['search', 'emotion', 'status', 'safety', 'follow_up', 'sort', 'page'] as $returnKey): ?><input type="hidden" name="<?= $returnKey ?>" value="<?= htmlspecialchars((string)$returnParameters[$returnKey], ENT_QUOTES, 'UTF-8') ?>"><?php endforeach; ?>
                                        <button class="journal-follow-up-button journal-follow-up-button--primary" type="submit">Start follow-up</button>
                                    </form>
                                <?php endif; ?>
                                <form method="POST" action="<?= htmlspecialchars(adminUrl('journal_safety_follow_up_action.php'), ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="screening_id" value="<?= (int)$humanFollowUp['screening_id'] ?>">
                                    <input type="hidden" name="expected_version" value="<?= (int)$humanFollowUp['version'] ?>">
                                    <input type="hidden" name="target_status" value="closed">
                                    <?php foreach (['search', 'emotion', 'status', 'safety', 'follow_up', 'sort', 'page'] as $returnKey): ?><input type="hidden" name="<?= $returnKey ?>" value="<?= htmlspecialchars((string)$returnParameters[$returnKey], ENT_QUOTES, 'UTF-8') ?>"><?php endforeach; ?>
                                    <button class="journal-follow-up-button journal-follow-up-button--close" type="submit" data-admin-confirm data-confirm-title="Close this Human Follow-up?" data-confirm-description="This records the human workflow as closed. It does not change the automated Safety result, and reopening is not currently supported." data-confirm-label="Close follow-up">Close follow-up</button>
                                </form>
                            </div>
                        <?php elseif (!adminIsSuperAdmin($admin) && in_array($humanFollowUpState, ['needs_follow_up', 'ongoing'], true)): ?>
                            <p class="journal-follow-up-read-only">Human Follow-up is read-only for your Admin role.</p>
                        <?php endif; ?>
                    <?php endif; ?>
                </section>

                <section class="dashboard-card admin-panel journal-detail-section" aria-labelledby="analysis-heading">
                    <header class="card-header"><div><p class="eyebrow">AI analysis</p><h2 id="analysis-heading">Stored analysis</h2></div><span class="journal-status journal-status--<?= htmlspecialchars($journal['ai_analysis_status'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(adminJournalDetailStatusLabel($journal), ENT_QUOTES, 'UTF-8') ?></span></header>
                    <?php if ($analysisAvailable): ?>
                        <dl class="journal-analysis-grid">
                            <div><dt>Detected Emotion</dt><dd><?= htmlspecialchars((string)$journal['ai_emotion'], ENT_QUOTES, 'UTF-8') ?></dd></div>
                            <div class="journal-analysis-wide"><dt>Summary</dt><dd><?= nl2br(htmlspecialchars((string)$journal['ai_summary'], ENT_QUOTES, 'UTF-8')) ?></dd></div>
                            <div class="journal-analysis-wide"><dt>Supportive Reflection</dt><dd><?= nl2br(htmlspecialchars((string)$journal['ai_reflection'], ENT_QUOTES, 'UTF-8')) ?></dd></div>
                        </dl>
                    <?php else: ?>
                        <p class="journal-analysis-unavailable">Stored AI emotion, summary, and supportive reflection are not available as a complete, valid analysis.</p>
                    <?php endif; ?>
                    <div class="journal-analysis-details"><h3>Analysis details</h3><dl class="journal-detail-grid"><div><dt>Analyzed At</dt><dd><?= htmlspecialchars(adminJournalFormattedTimestamp($analysisAvailable ? $journal['ai_analyzed_at'] : null) ?? '—', ENT_QUOTES, 'UTF-8') ?></dd></div><div><dt>Model</dt><dd><?= htmlspecialchars($analysisAvailable && trim((string)$journal['ai_model']) !== '' ? (string)$journal['ai_model'] : '—', ENT_QUOTES, 'UTF-8') ?></dd></div><div><dt>Prompt Version</dt><dd><?= htmlspecialchars($analysisAvailable && trim((string)$journal['ai_prompt_version']) !== '' ? (string)$journal['ai_prompt_version'] : '—', ENT_QUOTES, 'UTF-8') ?></dd></div></dl></div>
                    <p class="journal-ai-disclaimer"><strong>AI-generated analysis may be inaccurate and should be reviewed in context.</strong> It is intended for supportive self-reflection and is not a medical diagnosis or clinical assessment.</p>
                </section>
            <?php endif; ?>
            <footer class="dashboard-footer"><p>MindCheck Admin &middot; Journal content and automated Safety results remain read-only.</p></footer>
        </main>
    </div>
</div>
<?php if ($humanFollowUpCanMutate): ?>
    <?php require __DIR__ . '/includes/admin_confirmation_dialog.php'; ?>
<?php endif; ?>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/dashboard.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/admin-confirmation.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
