<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth_bootstrap.php';
require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_announcements.php';
require_once __DIR__ . '/../includes/mindcheck_toast.php';

$csrfToken = adminCsrfToken();
$parameters = normalizeAdminAnnouncementListParameters($_GET);
$announcementList = fetchAdminAnnouncements($conn, $parameters['status'], $parameters['page']);
$adminName = (string)$_SESSION['admin_name'];
$adminInitial = mb_strtoupper(mb_substr($adminName, 0, 1, 'UTF-8'), 'UTF-8');
$appBasePath = adminApplicationBasePath();
$messageKey = is_string($_GET['message'] ?? null) ? $_GET['message'] : '';
$message = [
    'created' => 'The announcement was saved as a draft.',
    'updated' => 'The announcement was updated.',
    'unchanged' => 'No announcement changes were needed.',
    'published' => 'The announcement was published.',
    'unpublished' => 'The announcement was returned to draft.',
    'archived' => 'The announcement was archived.',
    'restored' => 'The announcement was restored as a draft.',
][$messageKey] ?? '';

function adminAnnouncementsPageUrl(int $page, string $status): string
{
    return adminUrl('announcements.php') . '?' . http_build_query(['status' => $status, 'page' => $page]);
}

function adminAnnouncementDate(?string $value): string
{
    return $value === null ? 'Not published' : (new DateTimeImmutable($value))->format('M j, Y g:i A');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<link rel="icon" href="../assets/favicon/favicon.ico" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="../assets/favicon/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="../assets/favicon/favicon-16x16.png">
<link rel="apple-touch-icon" sizes="180x180" href="../assets/favicon/apple-touch-icon.png">
<link rel="manifest" href="../assets/favicon/site.webmanifest">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <title>Announcements | MindCheck Admin</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/dashboard.css', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/announcements.css', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/student-feedback.css', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/mindcheck-toast.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="admin-announcements-page">
<a class="skip-link" href="#main-content">Skip to announcements</a>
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
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('journals.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9636;</span><span>Journal Monitoring</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('analytics.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#8961;</span><span>Analytics</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('feedback.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9993;</span><span>Feedback</span></a>
            <a class="nav-item is-active" href="<?= htmlspecialchars(adminUrl('announcements.php'), ENT_QUOTES, 'UTF-8') ?>" aria-current="page"><span class="nav-icon" aria-hidden="true">&#9671;</span><span>Announcements</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('content.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9644;</span><span>Content</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('testing/index.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9998;</span><span>Student Testing Mode</span></a>
            <?php if (adminIsSuperAdmin($admin)): ?>
                <a class="nav-item" href="<?= htmlspecialchars(adminUrl('admins.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9881;</span><span>Admin Management</span></a>
            <?php endif; ?>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('reports.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9645;</span><span>Reports</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('profile.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9787;</span><span>Profile</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('account_security.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9919;</span><span>Account Security</span></a>
        </nav>
        <div class="sidebar-footer"><div class="privacy-note"><span aria-hidden="true">&#9672;</span><p><strong>Privacy protected</strong><small>Public wellness content only</small></p></div></div>
    </aside>

    <div class="admin-workspace">
        <header class="admin-header">
            <button class="menu-toggle" type="button" data-sidebar-toggle aria-controls="admin-sidebar" aria-expanded="false"><span class="menu-lines" aria-hidden="true"></span><span class="sr-only">Open navigation</span></button>
            <div class="header-title"><p>Administration</p><strong>Announcements</strong></div>
            <div class="admin-identity">
                <span class="admin-avatar" aria-hidden="true"><?= htmlspecialchars($adminInitial, ENT_QUOTES, 'UTF-8') ?></span>
                <span class="admin-details"><strong><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></strong><small>Administrator</small></span>
                <form method="POST" action="<?= htmlspecialchars(adminUrl('logout.php'), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <button class="logout-button" type="submit" aria-label="Log out of MindCheck Admin">Log out</button>
                </form>
            </div>
        </header>

        <main class="dashboard-main announcements-main" id="main-content">
            <section class="admin-page-header announcements-hero" aria-labelledby="announcements-heading">
                <div><p class="eyebrow">Community information</p><h1 id="announcements-heading">Announcements</h1><p>Create and manage general wellness programs, activities, workshops, and events without accessing student journals.</p></div>
                <div class="admin-page-actions"><a class="announcement-create-button" href="<?= htmlspecialchars(adminUrl('announcement_form.php'), ENT_QUOTES, 'UTF-8') ?>"><span aria-hidden="true">+</span>Create Announcement</a></div>
            </section>
            <section class="dashboard-card admin-panel announcements-list-card" aria-labelledby="announcement-list-heading">
                <header class="admin-section-header card-header announcements-card-header">
                    <div><p class="eyebrow">Publishing workflow</p><h2 id="announcement-list-heading">Announcement records</h2></div>
                </header>

                <form class="admin-toolbar announcement-filter" method="GET" action="<?= htmlspecialchars(adminUrl('announcements.php'), ENT_QUOTES, 'UTF-8') ?>">
                    <label for="announcement-status">Filter by status</label>
                    <select id="announcement-status" name="status">
                        <?php foreach (adminAnnouncementStatusFilters() as $filter): ?>
                            <option value="<?= htmlspecialchars($filter, ENT_QUOTES, 'UTF-8') ?>" <?= $parameters['status'] === $filter ? 'selected' : '' ?>><?= htmlspecialchars($filter, ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit">Apply Filter</button>
                    <?php if ($parameters['status'] !== 'All'): ?><a href="<?= htmlspecialchars(adminUrl('announcements.php'), ENT_QUOTES, 'UTF-8') ?>">Clear</a><?php endif; ?>
                </form>

                <?php if ($announcementList['total'] === 0): ?>
                    <div class="announcements-empty" role="status"><span aria-hidden="true">&#9671;</span><h3><?= $parameters['status'] === 'All' ? 'No announcements yet' : 'No matching announcements' ?></h3><p><?= $parameters['status'] === 'All' ? 'Create the first announcement to begin.' : 'No announcements have the selected status.' ?></p></div>
                <?php else: ?>
                    <p class="announcement-results">Showing <strong><?= $announcementList['first_result'] ?>&ndash;<?= $announcementList['last_result'] ?></strong> of <strong><?= $announcementList['total'] ?></strong> announcements.</p>
                    <div class="announcements-table-wrap" tabindex="0" aria-label="Scrollable announcements table">
                        <table class="announcements-table">
                            <thead><tr><th scope="col">Title</th><th scope="col">Status</th><th scope="col">Created</th><th scope="col">Published</th><th scope="col">Actions</th></tr></thead>
                            <tbody>
                            <?php foreach ($announcementList['announcements'] as $announcement): ?>
                                <tr>
                                    <td class="announcement-title-cell"><?= htmlspecialchars($announcement['title'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><span class="announcement-status announcement-status--<?= htmlspecialchars($announcement['status'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(ucfirst($announcement['status']), ENT_QUOTES, 'UTF-8') ?></span></td>
                                    <td><?= htmlspecialchars(adminAnnouncementDate($announcement['created_at']), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars(adminAnnouncementDate($announcement['published_at']), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><div class="announcement-actions">
                                        <a class="announcement-action announcement-action--edit" href="<?= htmlspecialchars(adminUrl('announcement_form.php') . '?' . http_build_query(['id' => $announcement['announcement_id']]), ENT_QUOTES, 'UTF-8') ?>">Edit</a>
                                        <?php
                                        $actions = match ($announcement['status']) {
                                            'draft' => ['publish' => 'Publish', 'archive' => 'Archive'],
                                            'published' => ['unpublish' => 'Unpublish', 'archive' => 'Archive'],
                                            'archived' => ['restore' => 'Restore'],
                                            default => [],
                                        };
                                        foreach ($actions as $action => $label):
                                        ?>
                                            <form method="POST" action="<?= htmlspecialchars(adminUrl('announcement_action.php'), ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="announcement_id" value="<?= $announcement['announcement_id'] ?>">
                                                <input type="hidden" name="action" value="<?= htmlspecialchars($action, ENT_QUOTES, 'UTF-8') ?>">
                                                <button class="announcement-action announcement-action--<?= htmlspecialchars($action, ENT_QUOTES, 'UTF-8') ?>" type="submit"<?= $action === 'publish' ? ' data-admin-confirm data-confirm-title="Publish ' . htmlspecialchars($announcement['title'], ENT_QUOTES, 'UTF-8') . '?" data-confirm-description="This announcement will become visible to students immediately." data-confirm-label="Publish announcement"' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></button>
                                            </form>
                                        <?php endforeach; ?>
                                    </div></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="announcements-mobile-list" aria-label="Announcement records">
                        <?php foreach ($announcementList['announcements'] as $index => $announcement): ?>
                            <article class="announcement-mobile-card" style="--announcement-order: <?= $index ?>">
                                <header><span class="announcement-status announcement-status--<?= htmlspecialchars($announcement['status'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(ucfirst($announcement['status']), ENT_QUOTES, 'UTF-8') ?></span><h3><?= htmlspecialchars($announcement['title'], ENT_QUOTES, 'UTF-8') ?></h3></header>
                                <dl>
                                    <div><dt>Created</dt><dd><?= htmlspecialchars(adminAnnouncementDate($announcement['created_at']), ENT_QUOTES, 'UTF-8') ?></dd></div>
                                    <div><dt>Published</dt><dd><?= htmlspecialchars(adminAnnouncementDate($announcement['published_at']), ENT_QUOTES, 'UTF-8') ?></dd></div>
                                </dl>
                                <div class="announcement-actions">
                                    <a class="announcement-action announcement-action--edit" href="<?= htmlspecialchars(adminUrl('announcement_form.php') . '?' . http_build_query(['id' => $announcement['announcement_id']]), ENT_QUOTES, 'UTF-8') ?>">Edit</a>
                                    <?php
                                    $mobileActions = match ($announcement['status']) {
                                        'draft' => ['publish' => 'Publish', 'archive' => 'Archive'],
                                        'published' => ['unpublish' => 'Unpublish', 'archive' => 'Archive'],
                                        'archived' => ['restore' => 'Restore'],
                                        default => [],
                                    };
                                    foreach ($mobileActions as $action => $label):
                                    ?>
                                        <form method="POST" action="<?= htmlspecialchars(adminUrl('announcement_action.php'), ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="announcement_id" value="<?= $announcement['announcement_id'] ?>">
                                            <input type="hidden" name="action" value="<?= htmlspecialchars($action, ENT_QUOTES, 'UTF-8') ?>">
                                            <button class="announcement-action announcement-action--<?= htmlspecialchars($action, ENT_QUOTES, 'UTF-8') ?>" type="submit"<?= $action === 'publish' ? ' data-admin-confirm data-confirm-title="Publish ' . htmlspecialchars($announcement['title'], ENT_QUOTES, 'UTF-8') . '?" data-confirm-description="This announcement will become visible to students immediately." data-confirm-label="Publish announcement"' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></button>
                                        </form>
                                    <?php endforeach; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($announcementList['total_pages'] > 1): ?>
                        <nav class="announcements-pagination" aria-label="Announcement pages">
                            <?php if ($announcementList['page'] > 1): ?><a class="announcement-page-link" href="<?= htmlspecialchars(adminAnnouncementsPageUrl($announcementList['page'] - 1, $parameters['status']), ENT_QUOTES, 'UTF-8') ?>">Previous</a><?php endif; ?>
                            <span class="announcement-page-status">Page <?= $announcementList['page'] ?> of <?= $announcementList['total_pages'] ?></span>
                            <?php if ($announcementList['page'] < $announcementList['total_pages']): ?><a class="announcement-page-link" href="<?= htmlspecialchars(adminAnnouncementsPageUrl($announcementList['page'] + 1, $parameters['status']), ENT_QUOTES, 'UTF-8') ?>">Next</a><?php endif; ?>
                        </nav>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        </main>
    </div>
</div>
<?php renderMindCheckToasts($message !== '' ? [[
    'type' => 'success',
    'message' => $message,
]] : []); ?>
<?php require __DIR__ . '/includes/admin_confirmation_dialog.php'; ?>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/dashboard.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/admin-confirmation.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/mindcheck-toast.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
