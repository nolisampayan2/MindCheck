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
$appBasePath = dirname(adminUrl());
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <title><?= $isEditing ? 'Edit' : 'Create' ?> Announcement | MindCheck Admin</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/dashboard.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body>
<main class="dashboard-main" id="main-content">
    <section class="welcome-panel" aria-labelledby="announcement-form-heading">
        <div>
            <p class="eyebrow">Announcement workflow</p>
            <h1 id="announcement-form-heading"><?= $isEditing ? 'Edit announcement' : 'Create announcement' ?></h1>
            <p>Use plain text for general wellness programs, activities, workshops, and events.</p>
        </div>
    </section>

    <section class="dashboard-card">
        <p><a href="<?= htmlspecialchars(adminUrl('announcements.php'), ENT_QUOTES, 'UTF-8') ?>">Back to announcements</a></p>

        <?php if ($errors !== []): ?>
            <div role="alert">
                <p>The announcement could not be saved:</p>
                <ul><?php foreach ($errors as $error): ?><li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li><?php endforeach; ?></ul>
            </div>
        <?php endif; ?>

        <?php if ($isEditing && $announcement !== null): ?>
            <p>Current status: <strong><?= htmlspecialchars(ucfirst($announcement['status']), ENT_QUOTES, 'UTF-8') ?></strong></p>
        <?php endif; ?>

        <form method="POST" action="<?= htmlspecialchars(adminUrl('announcement_form.php') . ($isEditing ? '?' . http_build_query(['id' => $announcementId]) : ''), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="mode" value="<?= $isEditing ? 'edit' : 'create' ?>">
            <?php if ($isEditing): ?><input type="hidden" name="announcement_id" value="<?= $announcementId ?>"><?php endif; ?>

            <p>
                <label for="announcement-title">Title</label><br>
                <input id="announcement-title" name="title" type="text" maxlength="<?= ADMIN_ANNOUNCEMENT_TITLE_MAX_LENGTH ?>" required value="<?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?>">
                <br><small>Maximum 150 characters.</small>
            </p>
            <p>
                <label for="announcement-content">Content</label><br>
                <textarea id="announcement-content" name="content" maxlength="<?= ADMIN_ANNOUNCEMENT_CONTENT_MAX_LENGTH ?>" rows="12" required><?= htmlspecialchars($content, ENT_QUOTES, 'UTF-8') ?></textarea>
                <br><small>Plain text only, maximum 5,000 characters.</small>
            </p>
            <button type="submit"><?= $isEditing ? 'Save changes' : 'Save draft' ?></button>
        </form>
    </section>
</main>
</body>
</html>
