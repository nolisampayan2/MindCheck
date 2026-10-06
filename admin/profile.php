<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth_bootstrap.php';
require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_accounts.php';
require_once __DIR__ . '/includes/admin_password_recovery.php';

$csrfToken = adminCsrfToken();
$errors = [];
$fullName = (string)$admin['full_name'];
$email = (string)$admin['email'];

if (isset($_SESSION['admin_profile_flash']) && is_string($_SESSION['admin_profile_flash'])) {
    $successMessage = $_SESSION['admin_profile_flash'];
    unset($_SESSION['admin_profile_flash']);
} else {
    $successMessage = '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidAdminCsrf($_POST['csrf_token'] ?? null);

    $validation = validateAdminProfileInput(
        $_POST['full_name'] ?? null,
        $_POST['email'] ?? null,
        $_POST['current_password'] ?? null
    );
    $fullName = $validation['full_name'];
    $email = $validation['email'];
    $errors = $validation['errors'];

    if ($errors === []) {
        $currentEmail = strtolower(trim((string)$admin['email']));
        if ($fullName === (string)$admin['full_name'] && $email === $currentEmail) {
            $_SESSION['admin_profile_flash'] = 'Your profile is already up to date.';
            header('Location: ' . adminUrl('profile.php'), true, 303);
            exit;
        }

        $result = updateAuthenticatedAdminProfileEmail(
            $conn,
            (int)$admin['admin_id'],
            $fullName,
            $email,
            $validation['current_password']
        );

        if ($result['success']) {
            $emailChanged = $result['code'] === 'EMAIL_UPDATED';
            if ($emailChanged) {
                session_regenerate_id(true);
                $_SESSION['admin_auth_version'] = $result['auth_version'];
                $_SESSION['admin_email'] = $email;
                rotateAdminCsrfToken();
            }
            $_SESSION['admin_name'] = $fullName;
            $_SESSION['admin_profile_flash'] = $emailChanged
                ? 'Your profile email has been updated. Other active Admin sessions have been signed out.'
                : 'Your profile name has been updated.';
            header('Location: ' . adminUrl('profile.php'), true, 303);
            exit;
        }

        if ($result['code'] === 'CURRENT_PASSWORD_REQUIRED') {
            $errors['current_password'] = 'Enter your current password to change your email.';
        } elseif ($result['code'] === 'CURRENT_PASSWORD_INCORRECT') {
            $errors['current_password'] = 'Your current password is incorrect.';
        } elseif ($result['code'] === 'DUPLICATE_EMAIL') {
            $errors['email'] = 'An administrator account already uses this email address.';
        } else {
            $errors['form'] = 'Your profile could not be updated. Please try again.';
        }
    }
}

$adminInitial = mb_strtoupper(mb_substr((string)$admin['full_name'], 0, 1, 'UTF-8'), 'UTF-8');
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
    <title>Profile | MindCheck Administration</title>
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
            <a class="nav-item is-active" href="<?= htmlspecialchars(adminUrl('profile.php'), ENT_QUOTES, 'UTF-8') ?>" aria-current="page"><span class="nav-icon" aria-hidden="true">&#9787;</span><span>Profile</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('account_security.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9919;</span><span>Account Security</span></a>
        </nav>
        <div class="sidebar-footer"><div class="privacy-note"><span aria-hidden="true">&#9678;</span><p><strong>Privacy protected</strong><small>Aggregate data only</small></p></div></div>
    </aside>
    <div class="admin-workspace">
        <header class="admin-header"><button class="menu-toggle" type="button" data-sidebar-toggle aria-controls="admin-sidebar" aria-expanded="false"><span class="menu-lines" aria-hidden="true"></span><span class="sr-only">Open navigation</span></button><div class="header-title"><p>Administration</p><strong>Profile</strong></div><div class="admin-identity"><span class="admin-avatar" aria-hidden="true"><?= htmlspecialchars($adminInitial, ENT_QUOTES, 'UTF-8') ?></span><span class="admin-details"><strong><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></strong><small><?= adminIsSuperAdmin($admin) ? 'Super Admin' : 'Administrator' ?></small></span><form method="POST" action="<?= htmlspecialchars(adminUrl('logout.php'), ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><button class="logout-button" type="submit" aria-label="Log out of MindCheck Admin">Log out</button></form></div></header>
        <main class="dashboard-main admin-security-main" id="main-content">
            <section class="admin-page-header" aria-labelledby="profile-heading"><div><p class="eyebrow">Your account</p><h1 id="profile-heading">Profile</h1><p>Keep your administrator profile information current.</p></div></section>
            <section class="admin-security-panel" aria-labelledby="profile-details-heading">
                <header class="admin-section-header"><div><p class="eyebrow">Profile details</p><h2 id="profile-details-heading">Your information</h2></div></header>
                <?php if ($successMessage !== ''): ?><div class="admin-security-notice admin-security-notice--success" role="status"><?= htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
                <?php if (isset($errors['form'])): ?><div class="admin-security-notice admin-security-notice--error" role="alert"><?= htmlspecialchars($errors['form'], ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
                <form class="admin-security-form" method="POST" action="<?= htmlspecialchars(adminUrl('profile.php'), ENT_QUOTES, 'UTF-8') ?>" data-admin-profile-form>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <div class="admin-security-field"><label for="admin-full-name">Full Name</label><input id="admin-full-name" name="full_name" type="text" maxlength="<?= ADMIN_ACCOUNT_NAME_MAX_LENGTH ?>" autocomplete="name" required value="<?= htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') ?>" <?= isset($errors['full_name']) ? 'aria-invalid="true" aria-describedby="full-name-error"' : '' ?>><?php if (isset($errors['full_name'])): ?><small id="full-name-error" class="field-error"><?= htmlspecialchars($errors['full_name'], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?></div>
                    <div class="admin-security-field"><label for="admin-email">Email Address</label><input id="admin-email" name="email" type="email" maxlength="<?= ADMIN_ACCOUNT_EMAIL_MAX_LENGTH ?>" autocomplete="email" required value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>" aria-describedby="admin-email-help<?= isset($errors['email']) ? ' admin-email-error' : '' ?>" <?= isset($errors['email']) ? 'aria-invalid="true"' : '' ?>><small id="admin-email-help">Changing your email requires your current password and signs out other active Admin sessions.</small><?php if (isset($errors['email'])): ?><small id="admin-email-error" class="field-error"><?= htmlspecialchars($errors['email'], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?></div>
                    <div class="admin-security-field"><label for="current-password">Current Password <span class="admin-profile-optional">(required for email changes)</span></label><input id="current-password" name="current_password" type="password" autocomplete="current-password" aria-describedby="<?= isset($errors['current_password']) ? 'current-password-error' : '' ?>" <?= isset($errors['current_password']) ? 'aria-invalid="true"' : '' ?>><?php if (isset($errors['current_password'])): ?><small id="current-password-error" class="field-error"><?= htmlspecialchars($errors['current_password'], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?></div>
                    <div class="admin-security-field"><span class="admin-security-label">Role</span><p class="admin-profile-role"><span class="role-badge role-badge--<?= adminIsSuperAdmin($admin) ? 'super' : 'admin' ?>"><?= htmlspecialchars(adminRoleLabel((string)$admin['role']), ENT_QUOTES, 'UTF-8') ?></span></p></div>
                    <div class="admin-security-actions"><button class="admin-security-submit" type="submit">Save Profile</button><a class="admin-security-cancel" href="<?= htmlspecialchars(adminUrl('dashboard.php'), ENT_QUOTES, 'UTF-8') ?>">Cancel</a></div>
                </form>
            </section>
        </main>
    </div>
</div>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/dashboard.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/profile.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
