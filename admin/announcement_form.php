<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth_bootstrap.php';
require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_announcements.php';

$csrfToken = adminCsrfToken();
$announcementId = null;
$announcement = null;
$title = '';
$content = '';
$errors = [];

if (array_key_exists('id', $_GET)) {
    $announcementId = parseAdminAnnouncementId($_GET['id']);
    if ($announcementId === null) {
        http_response_code(404);
        exit('The announcement could not be found.');
    }
    $announcement = findAdminAnnouncement($conn, $announcementId);
    if ($announcement === null) {
        http_response_code(404);
        exit('The announcement could not be found.');
    }
    $title = $announcement['title'];
    $content = $announcement['content'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidAdminCsrf($_POST['csrf_token'] ?? null);
    $mode = is_string($_POST['mode'] ?? null) ? $_POST['mode'] : '';
    $validation = validateAdminAnnouncementInput($_POST['title'] ?? null, $_POST['content'] ?? null);
    $title = $validation['title'];
    $content = $validation['content'];
    $errors = $validation['errors'];

    if (!in_array($mode, ['create', 'edit'], true)) {
        http_response_code(400);
        exit('The announcement request could not be completed.');
    }

    if ($mode === 'edit') {
        $announcementId = parseAdminAnnouncementId($_POST['announcement_id'] ?? null);
        if ($announcementId === null) {
            http_response_code(400);
            exit('The announcement request could not be completed.');
        }
        $announcement = findAdminAnnouncement($conn, $announcementId);
        if ($announcement === null) {
            http_response_code(404);
            exit('The announcement could not be found.');
        }
    }

    if ($errors === []) {
        try {
            if ($mode === 'create') {
                createAdminAnnouncementDraft($conn, $title, $content, (int)$_SESSION['admin_id']);
                header('Location: ' . adminUrl('announcements.php') . '?message=created', true, 303);
                exit;
            }

            $result = updateAdminAnnouncementContent($conn, (int)$announcementId, $title, $content);
            if (!$result['success']) {
                throw new RuntimeException('Announcement update failed.');
            }
            header(
                'Location: ' . adminUrl('announcements.php')
                    . '?message=' . ($result['changed'] ? 'updated' : 'unchanged'),
                true,
                303
            );
            exit;
        } catch (Throwable $exception) {
            http_response_code(500);
            $errors[] = 'The announcement could not be saved. Please try again.';
        }
    } else {
        http_response_code(422);
    }
}

$isEditing = $announcementId !== null;
$appBasePath = adminApplicationBasePath();
$adminName = (string)$_SESSION['admin_name'];
$adminInitial = mb_strtoupper(mb_substr($adminName, 0, 1, 'UTF-8'), 'UTF-8');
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
    <title><?= $isEditing ? 'Edit' : 'Create' ?> Announcement | MindCheck Admin</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/dashboard.css', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/announcements.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="admin-announcements-page">
<a class="skip-link" href="#main-content">Skip to announcement form</a>
<div class="admin-shell">
    <div class="sidebar-backdrop" data-sidebar-backdrop hidden></div>
    <aside class="admin-sidebar" id="admin-sidebar" aria-label="Admin navigation">
        <div class="sidebar-brand"><img class="brand-mark" src="../assets/favicon/android-chrome-192x192.png" alt=""><span><strong>MindCheck</strong><small>Administration</small></span><button class="sidebar-close" type="button" data-sidebar-close aria-label="Close navigation"><span aria-hidden="true">&times;</span></button></div>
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
            <div class="header-title"><p>Administration</p><strong><?= $isEditing ? 'Edit Announcement' : 'Create Announcement' ?></strong></div>
            <div class="admin-identity"><span class="admin-avatar" aria-hidden="true"><?= htmlspecialchars($adminInitial, ENT_QUOTES, 'UTF-8') ?></span><span class="admin-details"><strong><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></strong><small>Administrator</small></span><form method="POST" action="<?= htmlspecialchars(adminUrl('logout.php'), ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><button class="logout-button" type="submit" aria-label="Log out of MindCheck Admin">Log out</button></form></div>
        </header>

        <main class="dashboard-main announcement-form-main" id="main-content">
            <section class="welcome-panel announcement-form-hero" aria-labelledby="announcement-form-heading">
                <div><p class="eyebrow">Announcement workflow</p><h1 id="announcement-form-heading"><?= $isEditing ? 'Edit announcement' : 'Create announcement' ?></h1><p>Share clear, supportive information about wellness programs, activities, workshops, and events.</p></div>
                <div class="announcement-form-hero-mark" aria-hidden="true">&#9671;</div>
            </section>

            <section class="dashboard-card announcement-form-card">
                <div class="announcement-form-heading">
                    <div><p class="eyebrow"><?= $isEditing ? 'Update content' : 'New draft' ?></p><h2><?= $isEditing ? 'Announcement details' : 'Prepare an announcement' ?></h2></div>
                    <?php if ($isEditing && $announcement !== null): ?><span class="announcement-status announcement-status--<?= htmlspecialchars($announcement['status'], ENT_QUOTES, 'UTF-8') ?>">Current status: <?= htmlspecialchars(ucfirst($announcement['status']), ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                </div>

                <?php if ($errors !== []): ?><div class="announcement-form-alert" role="alert"><strong>The announcement could not be saved.</strong><ul><?php foreach ($errors as $error): ?><li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li><?php endforeach; ?></ul></div><?php endif; ?>

                <form class="announcement-editor" method="POST" action="<?= htmlspecialchars(adminUrl('announcement_form.php') . ($isEditing ? '?' . http_build_query(['id' => $announcementId]) : ''), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="mode" value="<?= $isEditing ? 'edit' : 'create' ?>">
                    <?php if ($isEditing): ?><input type="hidden" name="announcement_id" value="<?= $announcementId ?>"><?php endif; ?>

                    <div class="announcement-field">
                        <div class="announcement-label-row"><label for="announcement-title">Title</label><small>Maximum 150 characters</small></div>
                        <input id="announcement-title" name="title" type="text" maxlength="<?= ADMIN_ANNOUNCEMENT_TITLE_MAX_LENGTH ?>" required value="<?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?>" placeholder="Enter a clear announcement title">
                    </div>
                    <div class="announcement-field">
                        <div class="announcement-label-row"><label for="announcement-content">Content</label><small>Plain text only &middot; Maximum 5,000 characters</small></div>
                        <textarea id="announcement-content" name="content" maxlength="<?= ADMIN_ANNOUNCEMENT_CONTENT_MAX_LENGTH ?>" rows="12" required placeholder="Write the announcement content here."><?= htmlspecialchars($content, ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>
                    <div class="announcement-form-actions"><button class="announcement-save-button" type="submit"><?= $isEditing ? 'Save Changes' : 'Save Draft' ?></button><a class="announcement-cancel-button" href="<?= htmlspecialchars(adminUrl('announcements.php'), ENT_QUOTES, 'UTF-8') ?>">Cancel</a></div>
                </form>
            </section>
        </main>
    </div>
</div>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/dashboard.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
