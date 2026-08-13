<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth_bootstrap.php';
require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_announcements.php';

$csrfToken = adminCsrfToken();
$parameters = normalizeAdminAnnouncementListParameters($_GET);
$announcementList = fetchAdminAnnouncements($conn, $parameters['status'], $parameters['page']);
$adminName = (string)$_SESSION['admin_name'];
$adminInitial = mb_strtoupper(mb_substr($adminName, 0, 1, 'UTF-8'), 'UTF-8');
$appBasePath = dirname(adminUrl());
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
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <title>Announcements | MindCheck Admin</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/dashboard.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body>
<a class="skip-link" href="#main-content">Skip to announcements</a>
<div class="admin-shell">
    <div class="sidebar-backdrop" data-sidebar-backdrop hidden></div>
    <aside class="admin-sidebar" id="admin-sidebar" aria-label="Admin navigation">
        <div class="sidebar-brand">
            <span class="brand-mark" aria-hidden="true">M</span>
            <span><strong>MindCheck</strong><small>Administration</small></span>
            <button class="sidebar-close" type="button" data-sidebar-close aria-label="Close navigation"><span aria-hidden="true">&times;</span></button>
        </div>
        <nav class="sidebar-nav" aria-label="Primary admin navigation">
            <p class="nav-label">Workspace</p>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('dashboard.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#8962;</span><span>Dashboard</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('users.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9817;</span><span>Users</span></a>
            <span class="nav-item is-placeholder" aria-disabled="true" title="Coming in a future admin batch"><span class="nav-icon" aria-hidden="true">&#8961;</span><span>Analytics</span><small>Soon</small></span>
            <a class="nav-item is-active" href="<?= htmlspecialchars(adminUrl('announcements.php'), ENT_QUOTES, 'UTF-8') ?>" aria-current="page"><span class="nav-icon" aria-hidden="true">&#9671;</span><span>Announcements</span></a>
            <?php foreach (['Content' => '&#9644;', 'Reports' => '&#9645;'] as $label => $icon): ?>
                <span class="nav-item is-placeholder" aria-disabled="true" title="Coming in a future admin batch"><span class="nav-icon" aria-hidden="true"><?= $icon ?></span><span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span><small>Soon</small></span>
            <?php endforeach; ?>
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

        <main class="dashboard-main" id="main-content">
            <section class="welcome-panel" aria-labelledby="announcements-heading">
                <div><p class="eyebrow">Community information</p><h1 id="announcements-heading">Announcements</h1><p>Create and manage general wellness programs, activities, workshops, and events without accessing student journals.</p></div>
            </section>
            <?php if ($message !== ''): ?><p role="status"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>

            <section class="dashboard-card" aria-labelledby="announcement-list-heading">
                <header class="card-header">
                    <div><p class="eyebrow">Publishing workflow</p><h2 id="announcement-list-heading">Announcement records</h2></div>
                    <a href="<?= htmlspecialchars(adminUrl('announcement_form.php'), ENT_QUOTES, 'UTF-8') ?>">Create announcement</a>
                </header>

                <form method="GET" action="<?= htmlspecialchars(adminUrl('announcements.php'), ENT_QUOTES, 'UTF-8') ?>">
                    <label for="announcement-status">Status</label>
                    <select id="announcement-status" name="status">
                        <?php foreach (adminAnnouncementStatusFilters() as $filter): ?>
                            <option value="<?= htmlspecialchars($filter, ENT_QUOTES, 'UTF-8') ?>" <?= $parameters['status'] === $filter ? 'selected' : '' ?>><?= htmlspecialchars($filter, ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit">Filter</button>
                </form>

                <?php if ($announcementList['total'] === 0): ?>
                    <div role="status"><h3><?= $parameters['status'] === 'All' ? 'No announcements yet' : 'No matching announcements' ?></h3><p><?= $parameters['status'] === 'All' ? 'Create the first announcement to begin.' : 'No announcements have the selected status.' ?></p></div>
                <?php else: ?>
                    <p>Showing <?= $announcementList['first_result'] ?>&ndash;<?= $announcementList['last_result'] ?> of <?= $announcementList['total'] ?> announcements.</p>
                    <div tabindex="0" aria-label="Scrollable announcements table">
                        <table>
                            <thead><tr><th scope="col">Title</th><th scope="col">Status</th><th scope="col">Created</th><th scope="col">Published</th><th scope="col">Actions</th></tr></thead>
                            <tbody>
                            <?php foreach ($announcementList['announcements'] as $announcement): ?>
                                <tr>
                                    <td><?= htmlspecialchars($announcement['title'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars(ucfirst($announcement['status']), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars(adminAnnouncementDate($announcement['created_at']), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars(adminAnnouncementDate($announcement['published_at']), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <a href="<?= htmlspecialchars(adminUrl('announcement_form.php') . '?' . http_build_query(['id' => $announcement['announcement_id']]), ENT_QUOTES, 'UTF-8') ?>">Edit</a>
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
                                                <button type="submit"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></button>
                                            </form>
                                        <?php endforeach; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ($announcementList['total_pages'] > 1): ?>
                        <nav aria-label="Announcement pages">
                            <?php if ($announcementList['page'] > 1): ?><a href="<?= htmlspecialchars(adminAnnouncementsPageUrl($announcementList['page'] - 1, $parameters['status']), ENT_QUOTES, 'UTF-8') ?>">Previous</a><?php endif; ?>
                            <span>Page <?= $announcementList['page'] ?> of <?= $announcementList['total_pages'] ?></span>
                            <?php if ($announcementList['page'] < $announcementList['total_pages']): ?><a href="<?= htmlspecialchars(adminAnnouncementsPageUrl($announcementList['page'] + 1, $parameters['status']), ENT_QUOTES, 'UTF-8') ?>">Next</a><?php endif; ?>
                        </nav>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        </main>
    </div>
</div>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/dashboard.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
