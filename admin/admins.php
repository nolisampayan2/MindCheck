<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth_bootstrap.php';
requireSuperAdmin($admin);
require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_accounts.php';
require_once __DIR__ . '/../includes/mindcheck_toast.php';

$showCreatedFlash = ($_SESSION['admin_account_created_flash'] ?? false) === true;
unset($_SESSION['admin_account_created_flash']);
$actionFlashCode = $_SESSION['admin_account_action_flash'] ?? null;
unset($_SESSION['admin_account_action_flash']);
$actionFlashMessages = [
    'promoted' => ['Administrator promoted', 'The account now has Super Admin access.'],
    'demoted' => ['Administrator demoted', 'The account now has regular Admin access.'],
    'deactivated' => ['Administrator deactivated', 'The account can no longer sign in.'],
    'reactivated' => ['Administrator reactivated', 'The account can sign in again.'],
];
$actionFlash = is_string($actionFlashCode)
    ? ($actionFlashMessages[$actionFlashCode] ?? null)
    : null;
$adminToasts = [];
if ($showCreatedFlash) {
    $adminToasts[] = [
        'type' => 'success',
        'message' => 'Administrator created successfully.',
    ];
}
if ($actionFlash !== null) {
    $adminToasts[] = [
        'type' => 'success',
        'message' => $actionFlash[0] . '. ' . $actionFlash[1],
    ];
}
$csrfToken = adminCsrfToken();
$adminAccounts = fetchAdminAccountDirectory($conn);
$currentAdminId = (int)$admin['admin_id'];
$adminName = (string)$admin['full_name'];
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
    <title>Admin Management | MindCheck</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/dashboard.css', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/admins.css', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/student-feedback.css', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/mindcheck-toast.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="admin-directory-page">
<a class="skip-link" href="#main-content">Skip to administrator directory</a>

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
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('announcements.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9671;</span><span>Announcements</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('content.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9636;</span><span>Content</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('testing/index.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9998;</span><span>Student Testing Mode</span></a>
            <a class="nav-item is-active" href="<?= htmlspecialchars(adminUrl('admins.php'), ENT_QUOTES, 'UTF-8') ?>" aria-current="page"><span class="nav-icon" aria-hidden="true">&#9881;</span><span>Admin Management</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('reports.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9637;</span><span>Reports</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('profile.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9787;</span><span>Profile</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('account_security.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9919;</span><span>Account Security</span></a>
        </nav>
        <div class="sidebar-footer"><div class="privacy-note"><span aria-hidden="true">&#9672;</span><p><strong>Privacy protected</strong><small>Administrator accounts only</small></p></div></div>
    </aside>

    <div class="admin-workspace">
        <header class="admin-header">
            <button class="menu-toggle" type="button" data-sidebar-toggle aria-controls="admin-sidebar" aria-expanded="false"><span class="menu-lines" aria-hidden="true"></span><span class="sr-only">Open navigation</span></button>
            <div class="header-title"><p>Administration</p><strong>Admin Management</strong></div>
            <div class="admin-identity">
                <span class="admin-avatar" aria-hidden="true"><?= htmlspecialchars($adminInitial, ENT_QUOTES, 'UTF-8') ?></span>
                <span class="admin-details"><strong><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></strong><small>Super Admin</small></span>
                <form method="POST" action="<?= htmlspecialchars(adminUrl('logout.php'), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <button class="logout-button" type="submit" aria-label="Log out of MindCheck Admin">Log out</button>
                </form>
            </div>
        </header>

        <main class="dashboard-main admin-directory-main" id="main-content">
            <section class="admin-page-header admin-directory-hero" aria-labelledby="admin-directory-heading">
                <div><p class="eyebrow">Secure account oversight</p><h1 id="admin-directory-heading">Administrator Directory</h1><p>Review authorized MindCheck administrators and their current access state. This directory is read only.</p></div>
                <div class="admin-page-actions"><a class="admin-create-button" href="<?= htmlspecialchars(adminUrl('admin_create.php'), ENT_QUOTES, 'UTF-8') ?>"><span aria-hidden="true">+</span> Add Administrator</a></div>
            </section>

            <section class="dashboard-card admin-panel admin-directory-card" aria-labelledby="admin-list-heading">
                <header class="admin-section-header card-header admin-directory-card-header">
                    <div><p class="eyebrow">Authorized accounts</p><h2 id="admin-list-heading">Administrators</h2></div>
                    <div class="admin-directory-header-actions"><span class="admin-count-badge"><?= count($adminAccounts) ?> total</span></div>
                </header>

                <?php if ($adminAccounts === []): ?>
                    <div class="admin-directory-empty" role="status"><span aria-hidden="true">M</span><h3>No administrator accounts found</h3><p>The directory will show authorized administrator accounts when they are available.</p></div>
                <?php else: ?>
                    <div class="admin-directory-table-wrap" tabindex="0" aria-label="Scrollable administrator directory">
                        <table class="admin-directory-table">
                            <thead><tr><th scope="col">Administrator</th><th scope="col">Role</th><th scope="col">Status</th><th scope="col">Created</th><th scope="col">Last login</th><th scope="col">Actions</th></tr></thead>
                            <tbody>
                            <?php foreach ($adminAccounts as $account): $isCurrent = $account['admin_id'] === $currentAdminId; ?>
                                <tr class="<?= $isCurrent ? 'is-current' : '' ?>">
                                    <td><div class="admin-person"><span class="directory-avatar" aria-hidden="true"><?= htmlspecialchars(mb_strtoupper(mb_substr($account['full_name'], 0, 1, 'UTF-8'), 'UTF-8'), ENT_QUOTES, 'UTF-8') ?></span><span><strong><?= htmlspecialchars($account['full_name'], ENT_QUOTES, 'UTF-8') ?><?php if ($isCurrent): ?> <small class="you-badge">You</small><?php endif; ?></strong><small><?= htmlspecialchars($account['email'], ENT_QUOTES, 'UTF-8') ?></small></span></div></td>
                                    <td><span class="role-badge role-badge--<?= $account['role'] === ADMIN_ROLE_SUPER_ADMIN ? 'super' : 'admin' ?>"><?= htmlspecialchars(adminRoleLabel($account['role']), ENT_QUOTES, 'UTF-8') ?></span></td>
                                    <td><span class="status-badge status-badge--<?= $account['account_status'] ?>"><span aria-hidden="true"></span><?= htmlspecialchars(adminAccountStatusLabel($account['account_status']), ENT_QUOTES, 'UTF-8') ?></span></td>
                                    <td><time datetime="<?= htmlspecialchars($account['created_at'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(formatAdminDirectoryDate($account['created_at'], 'Unknown'), ENT_QUOTES, 'UTF-8') ?></time></td>
                                    <td><?= htmlspecialchars(formatAdminDirectoryDate($account['last_login_at']), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <?php if ($isCurrent): ?>
                                            <span class="admin-self-note">Your role and status cannot be changed here.</span>
                                        <?php else: ?>
                                            <div class="admin-account-actions">
                                                <form method="POST" action="<?= htmlspecialchars(adminUrl('admin_action.php'), ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="target_admin_id" value="<?= $account['admin_id'] ?>">
                                                    <?php if ($account['role'] === ADMIN_ROLE_ADMIN): ?>
                                                        <button class="admin-action-button admin-action-button--positive" type="submit" name="action" value="promote" aria-label="Promote <?= htmlspecialchars($account['full_name'], ENT_QUOTES, 'UTF-8') ?> to Super Admin" data-admin-confirm data-confirm-title="Promote <?= htmlspecialchars($account['full_name'], ENT_QUOTES, 'UTF-8') ?> to Super Admin?" data-confirm-description="<?= htmlspecialchars($account['full_name'], ENT_QUOTES, 'UTF-8') ?> will gain Super Admin access, including administrator management." data-confirm-label="Promote administrator">Promote</button>
                                                    <?php else: ?>
                                                        <button class="admin-action-button admin-action-button--neutral" type="submit" name="action" value="demote" aria-label="Demote <?= htmlspecialchars($account['full_name'], ENT_QUOTES, 'UTF-8') ?> to Admin" data-admin-confirm data-confirm-title="Demote <?= htmlspecialchars($account['full_name'], ENT_QUOTES, 'UTF-8') ?> to Admin?" data-confirm-description="<?= htmlspecialchars($account['full_name'], ENT_QUOTES, 'UTF-8') ?> will lose Super Admin access and administrator-management permissions." data-confirm-label="Demote administrator">Demote</button>
                                                    <?php endif; ?>
                                                </form>
                                                <form method="POST" action="<?= htmlspecialchars(adminUrl('admin_action.php'), ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="target_admin_id" value="<?= $account['admin_id'] ?>">
                                                    <?php if ($account['account_status'] === 'active'): ?>
                                                        <button class="admin-action-button admin-action-button--warning" type="submit" name="action" value="deactivate" aria-label="Deactivate <?= htmlspecialchars($account['full_name'], ENT_QUOTES, 'UTF-8') ?> administrator account" data-admin-confirm data-confirm-title="Deactivate <?= htmlspecialchars($account['full_name'], ENT_QUOTES, 'UTF-8') ?>?" data-confirm-description="This administrator will no longer be able to sign in until a Super Admin reactivates the account." data-confirm-label="Deactivate administrator">Deactivate</button>
                                                    <?php else: ?>
                                                        <button class="admin-action-button admin-action-button--positive" type="submit" name="action" value="reactivate" aria-label="Reactivate <?= htmlspecialchars($account['full_name'], ENT_QUOTES, 'UTF-8') ?> administrator account">Reactivate</button>
                                                    <?php endif; ?>
                                                </form>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="admin-directory-mobile-list" aria-label="Administrator accounts">
                    <?php foreach ($adminAccounts as $account): $isCurrent = $account['admin_id'] === $currentAdminId; ?>
                        <article class="admin-account-card <?= $isCurrent ? 'is-current' : '' ?>">
                            <header><span class="directory-avatar" aria-hidden="true"><?= htmlspecialchars(mb_strtoupper(mb_substr($account['full_name'], 0, 1, 'UTF-8'), 'UTF-8'), ENT_QUOTES, 'UTF-8') ?></span><div><h3><?= htmlspecialchars($account['full_name'], ENT_QUOTES, 'UTF-8') ?><?php if ($isCurrent): ?> <small class="you-badge">You</small><?php endif; ?></h3><p><?= htmlspecialchars($account['email'], ENT_QUOTES, 'UTF-8') ?></p></div></header>
                            <dl><div><dt>Role</dt><dd><span class="role-badge role-badge--<?= $account['role'] === ADMIN_ROLE_SUPER_ADMIN ? 'super' : 'admin' ?>"><?= htmlspecialchars(adminRoleLabel($account['role']), ENT_QUOTES, 'UTF-8') ?></span></dd></div><div><dt>Status</dt><dd><span class="status-badge status-badge--<?= $account['account_status'] ?>"><span aria-hidden="true"></span><?= htmlspecialchars(adminAccountStatusLabel($account['account_status']), ENT_QUOTES, 'UTF-8') ?></span></dd></div><div><dt>Created</dt><dd><?= htmlspecialchars(formatAdminDirectoryDate($account['created_at'], 'Unknown'), ENT_QUOTES, 'UTF-8') ?></dd></div><div><dt>Last login</dt><dd><?= htmlspecialchars(formatAdminDirectoryDate($account['last_login_at']), ENT_QUOTES, 'UTF-8') ?></dd></div></dl>
                            <?php if ($isCurrent): ?>
                                <p class="admin-self-note">Your role and status cannot be changed here.</p>
                            <?php else: ?>
                                <div class="admin-account-actions admin-account-actions--mobile">
                                    <form method="POST" action="<?= htmlspecialchars(adminUrl('admin_action.php'), ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="target_admin_id" value="<?= $account['admin_id'] ?>"><?php if ($account['role'] === ADMIN_ROLE_ADMIN): ?><button class="admin-action-button admin-action-button--positive" type="submit" name="action" value="promote" aria-label="Promote <?= htmlspecialchars($account['full_name'], ENT_QUOTES, 'UTF-8') ?> to Super Admin" data-admin-confirm data-confirm-title="Promote <?= htmlspecialchars($account['full_name'], ENT_QUOTES, 'UTF-8') ?> to Super Admin?" data-confirm-description="<?= htmlspecialchars($account['full_name'], ENT_QUOTES, 'UTF-8') ?> will gain Super Admin access, including administrator management." data-confirm-label="Promote administrator">Promote to Super Admin</button><?php else: ?><button class="admin-action-button admin-action-button--neutral" type="submit" name="action" value="demote" aria-label="Demote <?= htmlspecialchars($account['full_name'], ENT_QUOTES, 'UTF-8') ?> to Admin" data-admin-confirm data-confirm-title="Demote <?= htmlspecialchars($account['full_name'], ENT_QUOTES, 'UTF-8') ?> to Admin?" data-confirm-description="<?= htmlspecialchars($account['full_name'], ENT_QUOTES, 'UTF-8') ?> will lose Super Admin access and administrator-management permissions." data-confirm-label="Demote administrator">Demote to Admin</button><?php endif; ?></form>
                                    <form method="POST" action="<?= htmlspecialchars(adminUrl('admin_action.php'), ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="target_admin_id" value="<?= $account['admin_id'] ?>"><?php if ($account['account_status'] === 'active'): ?><button class="admin-action-button admin-action-button--warning" type="submit" name="action" value="deactivate" aria-label="Deactivate <?= htmlspecialchars($account['full_name'], ENT_QUOTES, 'UTF-8') ?> administrator account" data-admin-confirm data-confirm-title="Deactivate <?= htmlspecialchars($account['full_name'], ENT_QUOTES, 'UTF-8') ?>?" data-confirm-description="This administrator will no longer be able to sign in until a Super Admin reactivates the account." data-confirm-label="Deactivate administrator">Deactivate</button><?php else: ?><button class="admin-action-button admin-action-button--positive" type="submit" name="action" value="reactivate" aria-label="Reactivate <?= htmlspecialchars($account['full_name'], ENT_QUOTES, 'UTF-8') ?> administrator account">Reactivate</button><?php endif; ?></form>
                                </div>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </main>
    </div>
</div>
<?php renderMindCheckToasts($adminToasts); ?>
<?php require __DIR__ . '/includes/admin_confirmation_dialog.php'; ?>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/dashboard.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/admin-confirmation.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/mindcheck-toast.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
