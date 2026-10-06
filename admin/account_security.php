<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth_bootstrap.php';
require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_accounts.php';

$csrfToken = adminCsrfToken();
$errors = [];

if (isset($_SESSION['admin_password_flash']) && is_string($_SESSION['admin_password_flash'])) {
    $successMessage = $_SESSION['admin_password_flash'];
    unset($_SESSION['admin_password_flash']);
} else {
    $successMessage = '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidAdminCsrf($_POST['csrf_token'] ?? null);

    $currentPassword = $_POST['current_password'] ?? null;
    $newPassword = $_POST['new_password'] ?? null;
    $confirmPassword = $_POST['confirm_password'] ?? null;
    $validation = validateAdminPasswordChangeInput($currentPassword, $newPassword, $confirmPassword);
    $errors = $validation['errors'];

    if ($errors === []) {
        $result = changeAuthenticatedAdminPassword(
            $conn,
            (int)$_SESSION['admin_id'],
            $currentPassword,
            $newPassword
        );

        if ($result['success']) {
            session_regenerate_id(true);
            $_SESSION['admin_auth_version'] = $result['auth_version'];
            rotateAdminCsrfToken();
            $_SESSION['admin_password_flash'] = 'Your password has been updated. Other active Admin sessions have been signed out.';

            header('Location: ' . adminUrl('account_security.php'), true, 303);
            exit;
        }

        if ($result['code'] === 'ACCOUNT_UNAVAILABLE') {
            clearAdminSession();
            header('Location: ' . adminUrl('login.php'), true, 303);
            exit;
        }

        $errors['form'] = $result['code'] === 'CURRENT_PASSWORD_INCORRECT'
            ? 'Your current password is incorrect.'
            : 'Your password could not be updated. Please try again.';
    }
}

$adminInitial = strtoupper(mb_substr((string)$admin['full_name'], 0, 1, 'UTF-8'));
$adminName = (string)$admin['full_name'];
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
    <title>Account Security | MindCheck Administration</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/dashboard.css', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/security.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="admin-shell admin-security-page">
<a class="skip-link" href="#main-content">Skip to main content</a>
<div class="sidebar-backdrop" data-sidebar-backdrop></div>
<div class="admin-layout">
    <aside class="admin-sidebar" id="admin-sidebar" aria-label="Admin navigation">
        <div class="sidebar-brand"><img class="brand-mark" src="<?= htmlspecialchars($appBasePath . '/assets/favicon/android-chrome-192x192.png', ENT_QUOTES, 'UTF-8') ?>" alt=""><span><strong>MindCheck</strong><small>Administration</small></span><button class="sidebar-close" type="button" data-sidebar-close aria-label="Close navigation"><span aria-hidden="true">&times;</span></button></div>
        <nav class="sidebar-nav" aria-label="Primary admin navigation">
            <p class="nav-label">Workspace</p>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('dashboard.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#8962;</span><span>Dashboard</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('users.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9817;</span><span>Users</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('journals.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9636;</span><span>Journal Monitoring</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('analytics.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#8961;</span><span>Analytics</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('feedback.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9993;</span><span>Feedback</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('announcements.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9671;</span><span>Announcements</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('content.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9644;</span><span>Content</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('testing/index.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9998;</span><span>Student Testing Mode</span></a>
            <?php if (adminIsSuperAdmin($admin)): ?><a class="nav-item" href="<?= htmlspecialchars(adminUrl('admins.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9881;</span><span>Admin Management</span></a><?php endif; ?>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('reports.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9637;</span><span>Reports</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('profile.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9787;</span><span>Profile</span></a>
            <a class="nav-item is-active" href="<?= htmlspecialchars(adminUrl('account_security.php'), ENT_QUOTES, 'UTF-8') ?>" aria-current="page"><span class="nav-icon" aria-hidden="true">&#9919;</span><span>Account Security</span></a>
        </nav>
        <div class="sidebar-footer"><div class="privacy-note"><span aria-hidden="true">&#9678;</span><p><strong>Privacy protected</strong><small>Aggregate data only</small></p></div></div>
    </aside>
    <div class="admin-workspace">
        <header class="admin-header"><button class="menu-toggle" type="button" data-sidebar-toggle aria-controls="admin-sidebar" aria-expanded="false"><span class="menu-lines" aria-hidden="true"></span><span class="sr-only">Open navigation</span></button><div class="header-title"><p>Administration</p><strong>Account Security</strong></div><div class="admin-identity"><span class="admin-avatar" aria-hidden="true"><?= htmlspecialchars($adminInitial, ENT_QUOTES, 'UTF-8') ?></span><span class="admin-details"><strong><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></strong><small><?= adminIsSuperAdmin($admin) ? 'Super Admin' : 'Administrator' ?></small></span><form method="POST" action="<?= htmlspecialchars(adminUrl('logout.php'), ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><button class="logout-button" type="submit" aria-label="Log out of MindCheck Admin">Log out</button></form></div></header>
        <main class="dashboard-main admin-security-main" id="main-content">
            <section class="admin-page-header" aria-labelledby="account-security-heading"><div><p class="eyebrow">Account security</p><h1 id="account-security-heading">Change password</h1><p>Changing your password signs out other active Admin sessions for this account.</p></div></section>
            <section class="admin-security-panel" aria-labelledby="change-password-heading">
                <header class="admin-section-header"><div><p class="eyebrow">Password</p><h2 id="change-password-heading">Update your password</h2></div></header>
                <?php if ($successMessage !== ''): ?><div class="admin-security-notice admin-security-notice--success" role="status"><?= htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
                <?php if (isset($errors['form'])): ?><div class="admin-security-notice admin-security-notice--error" role="alert"><?= htmlspecialchars($errors['form'], ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
                <form class="admin-security-form" method="POST" action="<?= htmlspecialchars(adminUrl('account_security.php'), ENT_QUOTES, 'UTF-8') ?>" data-admin-password-form>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <div class="admin-security-field"><label for="current-password">Current Password</label><input id="current-password" name="current_password" type="password" autocomplete="current-password" required aria-describedby="<?= isset($errors['current_password']) ? 'current-password-error' : '' ?>" <?= isset($errors['current_password']) ? 'aria-invalid="true"' : '' ?>><?php if (isset($errors['current_password'])): ?><small id="current-password-error" class="field-error"><?= htmlspecialchars($errors['current_password'], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?></div>
                    <div class="admin-security-field"><label for="new-password">New Password</label><input id="new-password" name="new_password" type="password" autocomplete="new-password" minlength="<?= ADMIN_ACCOUNT_PASSWORD_MIN_LENGTH ?>" maxlength="<?= ADMIN_ACCOUNT_PASSWORD_MAX_LENGTH ?>" required aria-describedby="new-password-help<?= isset($errors['new_password']) ? ' new-password-error' : '' ?>" <?= isset($errors['new_password']) ? 'aria-invalid="true"' : '' ?>><small id="new-password-help">Use at least <?= ADMIN_ACCOUNT_PASSWORD_MIN_LENGTH ?> characters.</small><?php if (isset($errors['new_password'])): ?><small id="new-password-error" class="field-error"><?= htmlspecialchars($errors['new_password'], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?></div>
                    <div class="admin-security-field"><label for="confirm-new-password">Confirm New Password</label><input id="confirm-new-password" name="confirm_password" type="password" autocomplete="new-password" minlength="<?= ADMIN_ACCOUNT_PASSWORD_MIN_LENGTH ?>" maxlength="<?= ADMIN_ACCOUNT_PASSWORD_MAX_LENGTH ?>" required aria-describedby="<?= isset($errors['confirm_password']) ? 'confirm-password-error' : '' ?>" <?= isset($errors['confirm_password']) ? 'aria-invalid="true"' : '' ?>><?php if (isset($errors['confirm_password'])): ?><small id="confirm-password-error" class="field-error"><?= htmlspecialchars($errors['confirm_password'], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?></div>
                    <div class="admin-security-actions"><button class="admin-security-submit" type="submit">Change Password</button><a class="admin-security-cancel" href="<?= htmlspecialchars(adminUrl('dashboard.php'), ENT_QUOTES, 'UTF-8') ?>">Cancel</a></div>
                </form>
            </section>
        </main>
    </div>
</div>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/dashboard.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/account-security.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
