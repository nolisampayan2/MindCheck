<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth_bootstrap.php';
require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_content.php';
require_once __DIR__ . '/../includes/mindcheck_toast.php';

$csrfToken = adminCsrfToken();
$prompts = fetchAdminPrompts($conn);
$messageKey = is_string($_GET['message'] ?? null) ? $_GET['message'] : '';
$messages = [
    'created' => 'Prompt created.', 'updated' => 'Prompt updated.', 'unchanged' => 'No prompt changes were needed.',
    'activated' => 'Prompt activated.', 'deactivated' => 'Prompt deactivated.', 'moved' => 'Prompt order updated.',
];
$message = $messages[$messageKey] ?? '';
$adminName = (string)$_SESSION['admin_name'];
$adminInitial = mb_strtoupper(mb_substr($adminName, 0, 1, 'UTF-8'), 'UTF-8');
$appBasePath = adminApplicationBasePath();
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
    <title>Journal Prompts | MindCheck Admin</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/dashboard.css', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/content.css', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/student-feedback.css', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/mindcheck-toast.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="admin-content-page">
<a class="skip-link" href="#main-content">Skip to prompt management</a>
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
            <div class="header-title"><p>Administration</p><strong>Content</strong></div>
            <div class="admin-identity"><span class="admin-avatar" aria-hidden="true"><?= htmlspecialchars($adminInitial, ENT_QUOTES, 'UTF-8') ?></span><span class="admin-details"><strong><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></strong><small>Administrator</small></span><form method="POST" action="<?= htmlspecialchars(adminUrl('logout.php'), ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><button class="logout-button" type="submit">Log out</button></form></div>
        </header>
        <main class="dashboard-main content-main" id="main-content">
            <section class="admin-page-header content-hero" aria-labelledby="content-heading">
                <div><p class="eyebrow">Public journaling resources</p><h1 id="content-heading">Journal Prompt Management</h1><p>Shape the global reflection catalog without accessing student journals or private reflections.</p></div>
                <div class="admin-page-actions"><a class="content-create-button" href="<?= htmlspecialchars(adminUrl('content_prompt_form.php'), ENT_QUOTES, 'UTF-8') ?>"><span aria-hidden="true">+</span>Create Prompt</a></div>
            </section>
            <section class="dashboard-card admin-panel content-list-card" aria-labelledby="prompt-list-heading">
                <header class="admin-section-header card-header content-card-header">
                    <div><p class="eyebrow">Prompt catalog</p><h2 id="prompt-list-heading">Available prompts</h2><p class="content-card-description">Active prompts appear in this order on the student Journal page.</p></div>
                </header>
                <?php if ($prompts === []): ?>
                    <div class="content-empty" role="status"><span aria-hidden="true">✦</span><h3>No prompts are available</h3><p>Create at least one prompt to keep the student reflection catalog available.</p></div>
                <?php else: ?>
                    <div class="content-table-wrap" tabindex="0" aria-label="Scrollable journal prompt table">
                    <table class="content-table">
                        <thead><tr><th scope="col">Order</th><th scope="col">Icon</th><th scope="col">Title</th><th scope="col">Prompt text</th><th scope="col">Prompt key</th><th scope="col">Status</th><th scope="col">Actions</th></tr></thead>
                        <tbody>
                        <?php foreach ($prompts as $index => $prompt): ?>
                            <tr>
                                <td><span class="content-order"><?= $prompt['display_order'] ?></span></td><td><span class="content-icon" aria-label="Prompt icon"><?= htmlspecialchars($prompt['icon'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td class="content-title-cell"><?= htmlspecialchars($prompt['title'], ENT_QUOTES, 'UTF-8') ?></td><td class="content-text-cell"><?= htmlspecialchars($prompt['prompt_text'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><code class="content-key"><?= htmlspecialchars($prompt['prompt_key'], ENT_QUOTES, 'UTF-8') ?></code></td><td><span class="content-status content-status--<?= htmlspecialchars($prompt['status'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(ucfirst($prompt['status']), ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td><div class="content-actions">
                                    <a class="content-action content-action--edit" href="<?= htmlspecialchars(adminUrl('content_prompt_form.php') . '?' . http_build_query(['id'=>$prompt['prompt_id']]), ENT_QUOTES, 'UTF-8') ?>">Edit</a>
                                    <?php foreach ([['move_up','Move up',$index === 0],['move_down','Move down',$index === count($prompts)-1],[$prompt['status']==='active'?'deactivate':'activate',$prompt['status']==='active'?'Deactivate':'Activate',false]] as [$action,$label,$disabled]): ?>
                                        <form method="POST" action="<?= htmlspecialchars(adminUrl('content_prompt_action.php'), ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="prompt_id" value="<?= $prompt['prompt_id'] ?>"><input type="hidden" name="action" value="<?= $action ?>">
                                            <button class="content-action content-action--<?= htmlspecialchars($action, ENT_QUOTES, 'UTF-8') ?>" type="submit" <?= $disabled ? 'disabled' : '' ?><?= $action === 'deactivate' ? ' data-admin-confirm data-confirm-title="Deactivate ' . htmlspecialchars($prompt['title'], ENT_QUOTES, 'UTF-8') . '?" data-confirm-description="Students will no longer be able to choose this prompt for new journal entries. Existing entries will not be changed." data-confirm-label="Deactivate prompt"' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></button>
                                        </form>
                                    <?php endforeach; ?>
                                </div></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>

                    <div class="content-mobile-list" aria-label="Journal prompt records">
                        <?php foreach ($prompts as $index => $prompt): ?>
                            <article class="content-mobile-card" style="--content-order: <?= $index ?>">
                                <header><div class="content-mobile-identity"><span class="content-icon" aria-hidden="true"><?= htmlspecialchars($prompt['icon'], ENT_QUOTES, 'UTF-8') ?></span><div><p>Order <?= $prompt['display_order'] ?></p><h3><?= htmlspecialchars($prompt['title'], ENT_QUOTES, 'UTF-8') ?></h3></div></div><span class="content-status content-status--<?= htmlspecialchars($prompt['status'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(ucfirst($prompt['status']), ENT_QUOTES, 'UTF-8') ?></span></header>
                                <p class="content-mobile-text"><?= htmlspecialchars($prompt['prompt_text'], ENT_QUOTES, 'UTF-8') ?></p>
                                <dl><div><dt>Prompt key</dt><dd><code class="content-key"><?= htmlspecialchars($prompt['prompt_key'], ENT_QUOTES, 'UTF-8') ?></code></dd></div></dl>
                                <div class="content-actions">
                                    <a class="content-action content-action--edit" href="<?= htmlspecialchars(adminUrl('content_prompt_form.php') . '?' . http_build_query(['id'=>$prompt['prompt_id']]), ENT_QUOTES, 'UTF-8') ?>">Edit</a>
                                    <?php foreach ([['move_up','Move Up',$index === 0],['move_down','Move Down',$index === count($prompts)-1],[$prompt['status']==='active'?'deactivate':'activate',$prompt['status']==='active'?'Deactivate':'Activate',false]] as [$action,$label,$disabled]): ?>
                                        <form method="POST" action="<?= htmlspecialchars(adminUrl('content_prompt_action.php'), ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="prompt_id" value="<?= $prompt['prompt_id'] ?>"><input type="hidden" name="action" value="<?= $action ?>">
                                            <button class="content-action content-action--<?= htmlspecialchars($action, ENT_QUOTES, 'UTF-8') ?>" type="submit" <?= $disabled ? 'disabled' : '' ?><?= $action === 'deactivate' ? ' data-admin-confirm data-confirm-title="Deactivate ' . htmlspecialchars($prompt['title'], ENT_QUOTES, 'UTF-8') . '?" data-confirm-description="Students will no longer be able to choose this prompt for new journal entries. Existing entries will not be changed." data-confirm-label="Deactivate prompt"' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></button>
                                        </form>
                                    <?php endforeach; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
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
