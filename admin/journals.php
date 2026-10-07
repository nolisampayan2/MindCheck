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

$csrfToken = adminCsrfToken();
$parameters = normalizeAdminJournalListParameters($_GET);
$journalList = fetchAdminJournalList(
    $conn,
    $parameters['search'],
    $parameters['emotion'],
    $parameters['status'],
    $parameters['sort'],
    $parameters['page'],
    $parameters['safety'],
    $parameters['follow_up']
);
$adminName = (string)$_SESSION['admin_name'];
$adminInitial = mb_strtoupper(mb_substr($adminName, 0, 1, 'UTF-8'), 'UTF-8');
$appBasePath = adminApplicationBasePath();

function adminJournalListUrl(int $page, array $parameters): string
{
    return adminUrl('journals.php') . '?' . http_build_query([
        'search' => $parameters['search'],
        'emotion' => $parameters['emotion'],
        'status' => $parameters['status'],
        'safety' => $parameters['safety'],
        'follow_up' => $parameters['follow_up'],
        'sort' => $parameters['sort'],
        'page' => $page,
    ], '', '&', PHP_QUERY_RFC3986);
}

function adminJournalDetailUrl(int $journalId, array $parameters): string
{
    return adminUrl('journal.php') . '?' . http_build_query([
        'id' => $journalId,
        'search' => $parameters['search'],
        'emotion' => $parameters['emotion'],
        'status' => $parameters['status'],
        'safety' => $parameters['safety'],
        'follow_up' => $parameters['follow_up'],
        'sort' => $parameters['sort'],
        'page' => $parameters['page'],
    ], '', '&', PHP_QUERY_RFC3986);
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
    <title>Journal Monitoring | MindCheck Admin</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/dashboard.css', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/journals.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="admin-journals-page">
<a class="skip-link" href="#main-content">Skip to journal monitoring</a>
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

        <main class="dashboard-main journals-main" id="main-content">
            <section class="admin-page-header journals-hero" aria-labelledby="journals-heading">
                <div><p class="eyebrow">Authorized student support</p><h1 id="journals-heading">Journal Monitoring</h1><p>Review student journal activity and stored AI analysis. Monitoring is read-only.</p></div>
            </section>

            <section class="admin-toolbar journals-toolbar" aria-labelledby="journal-filters-heading">
                <div class="journals-section-heading"><div><p class="eyebrow">List controls</p><h2 id="journal-filters-heading">Find journal entries</h2></div><p>Searches student identity only. Journal content is not searched.</p></div>
                <form class="journals-filter-form" method="GET" action="<?= htmlspecialchars(adminUrl('journals.php'), ENT_QUOTES, 'UTF-8') ?>">
                    <div class="journals-field journals-field--search"><label for="journal-search">Student name or ID</label><input id="journal-search" name="search" type="search" maxlength="<?= ADMIN_JOURNALS_MAX_SEARCH_LENGTH ?>" value="<?= htmlspecialchars($parameters['search'], ENT_QUOTES, 'UTF-8') ?>"></div>
                    <div class="journals-field"><label for="emotion-filter">Detected emotion</label><select id="emotion-filter" name="emotion"><?php foreach (adminJournalEmotionFilters() as $emotion): ?><option value="<?= htmlspecialchars($emotion, ENT_QUOTES, 'UTF-8') ?>" <?= $parameters['emotion'] === $emotion ? 'selected' : '' ?>><?= htmlspecialchars($emotion === 'All' ? 'All emotions' : $emotion, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
                    <div class="journals-field"><label for="status-filter">AI status</label><select id="status-filter" name="status"><?php foreach (adminJournalStatusFilters() as $value => $label): ?><option value="<?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?>" <?= $parameters['status'] === $value ? 'selected' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
                    <div class="journals-field"><label for="safety-filter">Safety attention</label><select id="safety-filter" name="safety"><?php foreach (adminJournalSafetyFilters() as $value => $label): ?><option value="<?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?>" <?= $parameters['safety'] === $value ? 'selected' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
                    <div class="journals-field"><label for="follow-up-filter">Human Follow-up</label><select id="follow-up-filter" name="follow_up"><?php foreach (adminJournalHumanFollowUpFilters() as $value => $label): ?><option value="<?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?>" <?= $parameters['follow_up'] === $value ? 'selected' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
                    <div class="journals-field"><label for="sort-filter">Order</label><select id="sort-filter" name="sort"><?php foreach (adminJournalSortOptions() as $value => $label): ?><option value="<?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?>" <?= $parameters['sort'] === $value ? 'selected' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
                    <button class="journals-apply" type="submit">Apply</button>
                    <?php if ($parameters['search'] !== '' || $parameters['emotion'] !== 'All' || $parameters['status'] !== 'all' || $parameters['safety'] !== 'all' || $parameters['follow_up'] !== 'all' || $parameters['sort'] !== 'newest'): ?><a class="journals-clear" href="<?= htmlspecialchars(adminUrl('journals.php'), ENT_QUOTES, 'UTF-8') ?>">Clear</a><?php endif; ?>
                </form>
                <p class="journals-safety-note">Safety screening signals support human review and are not a diagnosis.</p>
            </section>

            <section class="dashboard-card admin-panel journals-list-card" aria-labelledby="journal-list-heading">
                <header class="card-header"><div><p class="eyebrow">Production text journals</p><h2 id="journal-list-heading">Student journals</h2></div><span class="journals-count"><?= (int)$journalList['total'] ?> matching</span></header>
                <?php if ($journalList['total'] === 0): ?>
                    <div class="journals-empty" role="status"><h3>No matching journals</h3><p>No production text journals match the current search and filters.</p></div>
                <?php else: ?>
                    <p class="journals-summary">Showing <strong><?= (int)$journalList['first_result'] ?>&ndash;<?= (int)$journalList['last_result'] ?></strong> of <strong><?= (int)$journalList['total'] ?></strong> journals.</p>
                    <div class="journals-table-wrap" tabindex="0" aria-label="Scrollable journal monitoring table">
                        <table class="journals-table"><thead><tr><th scope="col">Student</th><th scope="col">Prompt</th><th scope="col">Detected Emotion</th><th scope="col">AI Analysis Status</th><th scope="col">Safety attention</th><th scope="col">Human Follow-up</th><th scope="col">Submitted</th><th scope="col">View</th></tr></thead><tbody>
                        <?php foreach ($journalList['journals'] as $journal):
                            $detectedEmotion = adminJournalDetectedEmotion($journal['ai_analysis_status'], $journal['ai_emotion']);
                            $safetyState = $journal['safety']['state'];
                            $safetyLabel = $safetyState === 'no_attention'
                                ? 'No attention indicated'
                                : ($journal['safety']['label'] ?? 'Screening unavailable');
                            $followUp = $journal['human_follow_up'];
                        ?>
                            <tr>
                                <td data-label="Student"><strong><?= htmlspecialchars($journal['full_name'], ENT_QUOTES, 'UTF-8') ?></strong><small><?= htmlspecialchars($journal['student_id'], ENT_QUOTES, 'UTF-8') ?></small></td>
                                <td data-label="Prompt"><?= htmlspecialchars(adminJournalPromptPreview($journal['prompt']), ENT_QUOTES, 'UTF-8') ?></td>
                                <td data-label="Detected Emotion"><?= htmlspecialchars($detectedEmotion ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
                                <td data-label="AI Analysis Status"><span class="journal-status journal-status--<?= htmlspecialchars($journal['ai_analysis_status'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(adminJournalStatusLabel($journal['ai_analysis_status'], $journal['ai_emotion']), ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td data-label="Safety attention"><span class="journal-attention journal-attention--<?= htmlspecialchars($safetyState, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($safetyLabel, ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td data-label="Human Follow-up"><?php if ($followUp !== null): ?><span class="journal-follow-up-status journal-follow-up-status--<?= htmlspecialchars($followUp['state'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($followUp['label'], ENT_QUOTES, 'UTF-8') ?></span><?php else: ?><span class="journals-empty-value" aria-label="Not applicable">&mdash;</span><?php endif; ?></td>
                                <td data-label="Submitted"><time datetime="<?= htmlspecialchars((new DateTimeImmutable($journal['created_at']))->format('c'), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((new DateTimeImmutable($journal['created_at']))->format('M j, Y g:i A'), ENT_QUOTES, 'UTF-8') ?></time></td>
                                <td data-label="View"><a class="journal-view-link" href="<?= htmlspecialchars(adminJournalDetailUrl($journal['id'], $parameters), ENT_QUOTES, 'UTF-8') ?>" aria-label="View journal for <?= htmlspecialchars($journal['full_name'], ENT_QUOTES, 'UTF-8') ?>">View</a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody></table>
                    </div>
                    <?php if ($journalList['total_pages'] > 1): ?><nav class="journals-pagination" aria-label="Journal monitoring pages">
                        <?php if ($journalList['page'] > 1): ?><a href="<?= htmlspecialchars(adminJournalListUrl($journalList['page'] - 1, $parameters), ENT_QUOTES, 'UTF-8') ?>">Previous</a><?php endif; ?>
                        <span>Page <?= (int)$journalList['page'] ?> of <?= (int)$journalList['total_pages'] ?></span>
                        <?php if ($journalList['page'] < $journalList['total_pages']): ?><a href="<?= htmlspecialchars(adminJournalListUrl($journalList['page'] + 1, $parameters), ENT_QUOTES, 'UTF-8') ?>">Next</a><?php endif; ?>
                    </nav><?php endif; ?>
                <?php endif; ?>
            </section>
            <footer class="dashboard-footer"><p>MindCheck Admin &middot; Sensitive journal access is read-only.</p></footer>
        </main>
    </div>
</div>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/dashboard.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
