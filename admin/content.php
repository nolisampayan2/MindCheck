<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth_bootstrap.php';
require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_content.php';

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
$appBasePath = dirname(adminUrl());
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Journal Prompts | MindCheck Admin</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/dashboard.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body>
<a class="skip-link" href="#main-content">Skip to prompt management</a>
<div class="admin-shell">
    <div class="sidebar-backdrop" data-sidebar-backdrop hidden></div>
    <aside class="admin-sidebar" id="admin-sidebar" aria-label="Admin navigation">
        <div class="sidebar-brand"><span class="brand-mark" aria-hidden="true">M</span><span><strong>MindCheck</strong><small>Administration</small></span><button class="sidebar-close" type="button" data-sidebar-close aria-label="Close navigation"><span aria-hidden="true">&times;</span></button></div>
        <nav class="sidebar-nav" aria-label="Primary admin navigation">
            <p class="nav-label">Workspace</p>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('dashboard.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#8962;</span><span>Dashboard</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('users.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9817;</span><span>Users</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('analytics.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#8961;</span><span>Analytics</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('announcements.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9671;</span><span>Announcements</span></a>
            <a class="nav-item is-active" href="<?= htmlspecialchars(adminUrl('content.php'), ENT_QUOTES, 'UTF-8') ?>" aria-current="page"><span class="nav-icon" aria-hidden="true">&#9644;</span><span>Content</span></a>
            <span class="nav-item is-placeholder" aria-disabled="true" title="Coming in a future admin batch"><span class="nav-icon" aria-hidden="true">&#9645;</span><span>Reports</span><small>Soon</small></span>
        </nav>
        <div class="sidebar-footer"><div class="privacy-note"><span aria-hidden="true">&#9672;</span><p><strong>Privacy protected</strong><small>Global prompts only</small></p></div></div>
    </aside>
    <div class="admin-workspace">
        <header class="admin-header">
            <button class="menu-toggle" type="button" data-sidebar-toggle aria-controls="admin-sidebar" aria-expanded="false"><span class="menu-lines" aria-hidden="true"></span><span class="sr-only">Open navigation</span></button>
            <div class="header-title"><p>Administration</p><strong>Content</strong></div>
            <div class="admin-identity"><span class="admin-avatar" aria-hidden="true"><?= htmlspecialchars($adminInitial, ENT_QUOTES, 'UTF-8') ?></span><span class="admin-details"><strong><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></strong><small>Administrator</small></span><form method="POST" action="<?= htmlspecialchars(adminUrl('logout.php'), ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><button class="logout-button" type="submit">Log out</button></form></div>
        </header>
        <main class="dashboard-main" id="main-content">
            <section class="welcome-panel" aria-labelledby="content-heading"><div><p class="eyebrow">Public journaling resources</p><h1 id="content-heading">Journal Prompt Management</h1><p>Manage the global prompt catalog without accessing student journals or private reflections.</p></div></section>
            <?php if ($message !== ''): ?><p role="status"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
            <section class="dashboard-card" aria-labelledby="prompt-list-heading">
                <header class="card-header"><div><p class="eyebrow">Prompt catalog</p><h2 id="prompt-list-heading">Available prompts</h2></div><a href="<?= htmlspecialchars(adminUrl('content_prompt_form.php'), ENT_QUOTES, 'UTF-8') ?>">Create prompt</a></header>
                <?php if ($prompts === []): ?>
                    <p>No prompts are available. Create at least one prompt before student integration.</p>
                <?php else: ?>
                    <div style="overflow-x:auto">
                    <table>
                        <thead><tr><th>Order</th><th>Icon</th><th>Title</th><th>Prompt text</th><th>Key</th><th>Status</th><th>Actions</th></tr></thead>
                        <tbody>
                        <?php foreach ($prompts as $index => $prompt): ?>
                            <tr>
                                <td><?= $prompt['display_order'] ?></td><td><?= htmlspecialchars($prompt['icon'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($prompt['title'], ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars($prompt['prompt_text'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><code><?= htmlspecialchars($prompt['prompt_key'], ENT_QUOTES, 'UTF-8') ?></code></td><td><?= htmlspecialchars(ucfirst($prompt['status']), ENT_QUOTES, 'UTF-8') ?></td>
                                <td>
                                    <a href="<?= htmlspecialchars(adminUrl('content_prompt_form.php') . '?' . http_build_query(['id'=>$prompt['prompt_id']]), ENT_QUOTES, 'UTF-8') ?>">Edit</a>
                                    <?php foreach ([['move_up','Move up',$index === 0],['move_down','Move down',$index === count($prompts)-1],[$prompt['status']==='active'?'deactivate':'activate',$prompt['status']==='active'?'Deactivate':'Activate',false]] as [$action,$label,$disabled]): ?>
                                        <form method="POST" action="<?= htmlspecialchars(adminUrl('content_prompt_action.php'), ENT_QUOTES, 'UTF-8') ?>" style="display:inline">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="prompt_id" value="<?= $prompt['prompt_id'] ?>"><input type="hidden" name="action" value="<?= $action ?>">
                                            <button type="submit" <?= $disabled ? 'disabled' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></button>
                                        </form>
                                    <?php endforeach; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>
                <?php endif; ?>
            </section>
        </main>
    </div>
</div>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/dashboard.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
