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
$appBasePath=dirname(adminUrl()); $adminName=(string)$_SESSION['admin_name']; $adminInitial=mb_strtoupper(mb_substr($adminName,0,1,'UTF-8'),'UTF-8');
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title><?= $isEditing?'Edit':'Create' ?> Prompt | MindCheck Admin</title><link rel="stylesheet" href="<?= htmlspecialchars($appBasePath.'/assets/css/admin/dashboard.css',ENT_QUOTES,'UTF-8') ?>"></head><body>
<a class="skip-link" href="#main-content">Skip to prompt form</a><div class="admin-shell"><div class="sidebar-backdrop" data-sidebar-backdrop hidden></div>
<aside class="admin-sidebar" id="admin-sidebar" aria-label="Admin navigation"><div class="sidebar-brand"><span class="brand-mark" aria-hidden="true">M</span><span><strong>MindCheck</strong><small>Administration</small></span><button class="sidebar-close" type="button" data-sidebar-close aria-label="Close navigation"><span aria-hidden="true">&times;</span></button></div><nav class="sidebar-nav"><p class="nav-label">Workspace</p><a class="nav-item" href="<?= htmlspecialchars(adminUrl('dashboard.php'),ENT_QUOTES,'UTF-8') ?>">Dashboard</a><a class="nav-item" href="<?= htmlspecialchars(adminUrl('users.php'),ENT_QUOTES,'UTF-8') ?>">Users</a><a class="nav-item" href="<?= htmlspecialchars(adminUrl('analytics.php'),ENT_QUOTES,'UTF-8') ?>">Analytics</a><a class="nav-item" href="<?= htmlspecialchars(adminUrl('announcements.php'),ENT_QUOTES,'UTF-8') ?>">Announcements</a><a class="nav-item is-active" href="<?= htmlspecialchars(adminUrl('content.php'),ENT_QUOTES,'UTF-8') ?>" aria-current="page">Content</a><span class="nav-item is-placeholder" aria-disabled="true">Reports <small>Soon</small></span></nav></aside>
<div class="admin-workspace"><header class="admin-header"><button class="menu-toggle" type="button" data-sidebar-toggle aria-controls="admin-sidebar" aria-expanded="false"><span class="menu-lines"></span><span class="sr-only">Open navigation</span></button><div class="header-title"><p>Administration</p><strong><?= $isEditing?'Edit Prompt':'Create Prompt' ?></strong></div><div class="admin-identity"><span class="admin-avatar"><?= htmlspecialchars($adminInitial,ENT_QUOTES,'UTF-8') ?></span><span class="admin-details"><strong><?= htmlspecialchars($adminName,ENT_QUOTES,'UTF-8') ?></strong><small>Administrator</small></span><form method="POST" action="<?= htmlspecialchars(adminUrl('logout.php'),ENT_QUOTES,'UTF-8') ?>"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken,ENT_QUOTES,'UTF-8') ?>"><button class="logout-button" type="submit">Log out</button></form></div></header>
<main class="dashboard-main" id="main-content"><section class="welcome-panel"><div><p class="eyebrow">Prompt catalog</p><h1><?= $isEditing?'Edit journal prompt':'Create journal prompt' ?></h1><p>Prompt keys are stable identities. Visible prompt content can be updated without exposing student journals.</p></div></section><section class="dashboard-card">
<?php if($errors!==[]): ?><div role="alert"><strong>The prompt could not be saved.</strong><ul><?php foreach($errors as $error): ?><li><?= htmlspecialchars($error,ENT_QUOTES,'UTF-8') ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<form method="POST"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken,ENT_QUOTES,'UTF-8') ?>"><input type="hidden" name="mode" value="<?= $isEditing?'edit':'create' ?>"><?php if($isEditing): ?><input type="hidden" name="prompt_id" value="<?= $promptId ?>"><?php endif; ?>
<p><label for="prompt-key">Prompt key</label><br><input id="prompt-key" name="prompt_key" maxlength="<?= ADMIN_PROMPT_KEY_MAX_LENGTH ?>" required value="<?= htmlspecialchars($promptKey,ENT_QUOTES,'UTF-8') ?>" <?= $isEditing?'readonly':'' ?>></p>
<p><label for="prompt-title">Title</label><br><input id="prompt-title" name="title" maxlength="<?= ADMIN_PROMPT_TITLE_MAX_LENGTH ?>" required value="<?= htmlspecialchars($title,ENT_QUOTES,'UTF-8') ?>"></p>
<p><label for="prompt-text">Prompt text</label><br><input id="prompt-text" name="prompt_text" maxlength="<?= ADMIN_PROMPT_TEXT_MAX_LENGTH ?>" required value="<?= htmlspecialchars($promptText,ENT_QUOTES,'UTF-8') ?>"></p>
<p><label for="prompt-icon">Icon</label><br><input id="prompt-icon" name="icon" maxlength="<?= ADMIN_PROMPT_ICON_MAX_LENGTH ?>" required value="<?= htmlspecialchars($icon,ENT_QUOTES,'UTF-8') ?>"></p>
<button type="submit"><?= $isEditing?'Save changes':'Create active prompt' ?></button> <a href="<?= htmlspecialchars(adminUrl('content.php'),ENT_QUOTES,'UTF-8') ?>">Cancel</a>
</form></section></main></div></div></div><script src="<?= htmlspecialchars($appBasePath.'/assets/js/admin/dashboard.js',ENT_QUOTES,'UTF-8') ?>" defer></script></body></html>
