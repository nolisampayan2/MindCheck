<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth_bootstrap.php';
require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_content.php';

$csrfToken = adminCsrfToken();
$promptId = null; $prompt = null; $promptKey = ''; $title = ''; $promptText = ''; $icon = ''; $errors = [];
if (array_key_exists('id', $_GET)) {
    $promptId = parseAdminPromptId($_GET['id']);
    $prompt = $promptId === null ? null : findAdminPrompt($conn, $promptId);
    if ($prompt === null) {http_response_code(404); exit('The prompt could not be found.');}
    $promptKey=$prompt['prompt_key']; $title=$prompt['title']; $promptText=$prompt['prompt_text']; $icon=$prompt['icon'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidAdminCsrf($_POST['csrf_token'] ?? null);
    $mode = is_string($_POST['mode'] ?? null) ? $_POST['mode'] : '';
    if (!in_array($mode, ['create','edit'], true)) {http_response_code(400); exit('The prompt request could not be completed.');}
    if ($mode === 'edit') {
        $promptId = parseAdminPromptId($_POST['prompt_id'] ?? null);
        $prompt = $promptId === null ? null : findAdminPrompt($conn, $promptId);
        if ($prompt === null) {http_response_code(404); exit('The prompt could not be found.');}
        $promptKey = $prompt['prompt_key'];
    } else {
        $promptKey = is_string($_POST['prompt_key'] ?? null) ? trimAdminPromptValue($_POST['prompt_key']) : '';
    }
    $validation = validateAdminPromptInput($promptKey, $_POST['title'] ?? null, $_POST['prompt_text'] ?? null, $_POST['icon'] ?? null, $mode === 'create');
    $title=$validation['title']; $promptText=$validation['prompt_text']; $icon=$validation['icon']; $errors=$validation['errors'];
    if ($errors === []) {
        if ($mode === 'create') {
            $result = createAdminPrompt($conn, $promptKey, $title, $promptText, $icon);
            if ($result['success']) {header('Location: '.adminUrl('content.php').'?message=created',true,303);exit;}
            $errors[] = $result['code'] === 'DUPLICATE_KEY' ? 'That prompt key already exists.' : 'The prompt could not be saved.';
        } else {
            $result = updateAdminPrompt($conn, (int)$promptId, $title, $promptText, $icon);
            if ($result['success']) {header('Location: '.adminUrl('content.php').'?message='.($result['changed']?'updated':'unchanged'),true,303);exit;}
            $errors[] = 'The prompt could not be saved.';
        }
        http_response_code(422);
    } else {http_response_code(422);}
}

$isEditing = $promptId !== null;
$appBasePath=adminApplicationBasePath(); $adminName=(string)$_SESSION['admin_name']; $adminInitial=mb_strtoupper(mb_substr($adminName,0,1,'UTF-8'),'UTF-8');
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
    <title><?= $isEditing ? 'Edit' : 'Create' ?> Prompt | MindCheck Admin</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/dashboard.css', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/content.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="admin-content-page">
<a class="skip-link" href="#main-content">Skip to prompt form</a>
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
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('announcements.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9671;</span><span>Announcements</span></a>
            <a class="nav-item is-active" href="<?= htmlspecialchars(adminUrl('content.php'), ENT_QUOTES, 'UTF-8') ?>" aria-current="page"><span class="nav-icon" aria-hidden="true">&#9644;</span><span>Content</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('testing/index.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9998;</span><span>Student Testing Mode</span></a>
            <?php if (adminIsSuperAdmin($admin)): ?>
                <a class="nav-item" href="<?= htmlspecialchars(adminUrl('admins.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9881;</span><span>Admin Management</span></a>
            <?php endif; ?>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('reports.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9645;</span><span>Reports</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('profile.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9787;</span><span>Profile</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('account_security.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9919;</span><span>Account Security</span></a>
        </nav>
        <div class="sidebar-footer"><div class="privacy-note"><span aria-hidden="true">&#9672;</span><p><strong>Privacy protected</strong><small>Global prompts only</small></p></div></div>
    </aside>

    <div class="admin-workspace">
        <header class="admin-header">
            <button class="menu-toggle" type="button" data-sidebar-toggle aria-controls="admin-sidebar" aria-expanded="false"><span class="menu-lines" aria-hidden="true"></span><span class="sr-only">Open navigation</span></button>
            <div class="header-title"><p>Administration</p><strong><?= $isEditing ? 'Edit Prompt' : 'Create Prompt' ?></strong></div>
            <div class="admin-identity"><span class="admin-avatar" aria-hidden="true"><?= htmlspecialchars($adminInitial, ENT_QUOTES, 'UTF-8') ?></span><span class="admin-details"><strong><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></strong><small>Administrator</small></span><form method="POST" action="<?= htmlspecialchars(adminUrl('logout.php'), ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><button class="logout-button" type="submit" aria-label="Log out of MindCheck Admin">Log out</button></form></div>
        </header>

        <main class="dashboard-main content-form-main" id="main-content">
            <section class="welcome-panel content-form-hero" aria-labelledby="content-form-heading">
                <div><p class="eyebrow">Prompt catalog</p><h1 id="content-form-heading"><?= $isEditing ? 'Edit journal prompt' : 'Create journal prompt' ?></h1><p>Keep each reflection inviting, concise, and suitable for all students.</p></div>
                <div class="content-form-hero-mark" aria-hidden="true"><?= $isEditing ? '✎' : '+' ?></div>
            </section>

            <section class="dashboard-card content-form-card" aria-labelledby="prompt-details-heading">
                <div class="content-form-heading"><div><p class="eyebrow"><?= $isEditing ? 'Update prompt' : 'New prompt' ?></p><h2 id="prompt-details-heading">Prompt details</h2></div><?php if ($isEditing): ?><span class="content-status content-status--<?= htmlspecialchars((string)$prompt['status'], ENT_QUOTES, 'UTF-8') ?>">Current status: <?= htmlspecialchars(ucfirst((string)$prompt['status']), ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?></div>

                <?php if ($errors !== []): ?><div class="content-form-alert" role="alert"><strong>The prompt could not be saved.</strong><ul><?php foreach ($errors as $error): ?><li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li><?php endforeach; ?></ul></div><?php endif; ?>

                <form class="content-editor" method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="mode" value="<?= $isEditing ? 'edit' : 'create' ?>">
                    <?php if ($isEditing): ?><input type="hidden" name="prompt_id" value="<?= $promptId ?>"><?php endif; ?>

                    <div class="content-field">
                        <div class="content-label-row"><label for="prompt-key">Prompt Key</label><small>Lowercase letters, numbers, and underscores</small></div>
                        <input id="prompt-key" name="prompt_key" maxlength="<?= ADMIN_PROMPT_KEY_MAX_LENGTH ?>" required value="<?= htmlspecialchars($promptKey, ENT_QUOTES, 'UTF-8') ?>" <?= $isEditing ? 'readonly aria-readonly="true"' : '' ?> placeholder="example_prompt_key">
                        <p class="content-field-note"><?= $isEditing ? 'This stable key is immutable after creation.' : 'The key becomes immutable once this prompt is created.' ?></p>
                    </div>
                    <div class="content-field">
                        <div class="content-label-row"><label for="prompt-title">Title</label><small>Maximum <?= ADMIN_PROMPT_TITLE_MAX_LENGTH ?> characters</small></div>
                        <input id="prompt-title" name="title" maxlength="<?= ADMIN_PROMPT_TITLE_MAX_LENGTH ?>" required value="<?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?>" placeholder="A short prompt title">
                    </div>
                    <div class="content-field">
                        <div class="content-label-row"><label for="prompt-text">Prompt Text</label><small>Plain text · Maximum <?= ADMIN_PROMPT_TEXT_MAX_LENGTH ?> characters</small></div>
                        <textarea id="prompt-text" name="prompt_text" maxlength="<?= ADMIN_PROMPT_TEXT_MAX_LENGTH ?>" rows="4" required placeholder="Write the student-visible reflection question."><?= htmlspecialchars($promptText, ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>
                    <div class="content-field content-icon-field">
                        <div class="content-label-row"><label for="prompt-icon">Icon</label><small>Plain text or emoji · Maximum <?= ADMIN_PROMPT_ICON_MAX_LENGTH ?> characters</small></div>
                        <input id="prompt-icon" name="icon" maxlength="<?= ADMIN_PROMPT_ICON_MAX_LENGTH ?>" required value="<?= htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') ?>" placeholder="✦">
                    </div>
                    <div class="content-form-actions"><button class="content-save-button" type="submit"><?= $isEditing ? 'Save Changes' : 'Create Active Prompt' ?></button><a class="content-cancel-button" href="<?= htmlspecialchars(adminUrl('content.php'), ENT_QUOTES, 'UTF-8') ?>">Cancel</a></div>
                </form>
            </section>
        </main>
    </div>
</div>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/dashboard.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
