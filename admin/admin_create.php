<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth_bootstrap.php';
requireSuperAdmin($admin);
require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_accounts.php';

$csrfToken = adminCsrfToken();
$fullName = '';
$email = '';
$role = ADMIN_ROLE_ADMIN;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidAdminCsrf($_POST['csrf_token'] ?? null);

    $validation = validateAdminAccountCreationInput(
        $_POST['full_name'] ?? null,
        $_POST['email'] ?? null,
        $_POST['role'] ?? null,
        $_POST['password'] ?? null,
        $_POST['confirm_password'] ?? null
    );
    $fullName = $validation['full_name'];
    $email = $validation['email'];
    $role = $validation['role'];
    $errors = $validation['errors'];

    if ($errors === []) {
        try {
            $result = createAdminAccount(
                $conn,
                $fullName,
                $email,
                $role,
                (string)$_POST['password']
            );

            if ($result['success']) {
                $_SESSION['admin_account_created_flash'] = true;
                header('Location: ' . adminUrl('admins.php'), true, 303);
                exit;
            }

            if ($result['code'] === 'DUPLICATE_EMAIL') {
                $errors['email'] = 'An administrator account already uses this email address.';
                http_response_code(422);
            } else {
                throw new RuntimeException('Administrator creation failed.');
            }
        } catch (Throwable $exception) {
            http_response_code(500);
            $errors['form'] = 'The administrator account could not be created. Please try again.';
        }
    } else {
        http_response_code(422);
    }
}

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
    <title>Add Administrator | MindCheck</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/dashboard.css', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/admins.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="admin-directory-page admin-create-page">
<a class="skip-link" href="#main-content">Skip to administrator form</a>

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
            <div class="header-title"><p>Admin Management</p><strong>Add Administrator</strong></div>
            <div class="admin-identity">
                <span class="admin-avatar" aria-hidden="true"><?= htmlspecialchars($adminInitial, ENT_QUOTES, 'UTF-8') ?></span>
                <span class="admin-details"><strong><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></strong><small>Super Admin</small></span>
                <form method="POST" action="<?= htmlspecialchars(adminUrl('logout.php'), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <button class="logout-button" type="submit" aria-label="Log out of MindCheck Admin">Log out</button>
                </form>
            </div>
        </header>

        <main class="dashboard-main admin-create-main" id="main-content">
            <section class="welcome-panel admin-directory-hero" aria-labelledby="admin-create-heading">
                <div><p class="eyebrow">Authorized access</p><h1 id="admin-create-heading">Add an Administrator</h1><p>Create a secure administrator account and assign only the access level they need.</p></div>
                <div class="admin-directory-mark" aria-hidden="true"><span></span><span></span><span></span></div>
            </section>

            <section class="dashboard-card admin-create-card" aria-labelledby="admin-create-form-heading">
                <header class="admin-create-form-heading"><div><p class="eyebrow">Account details</p><h2 id="admin-create-form-heading">New administrator</h2></div><p>All fields are required.</p></header>

                <?php if ($errors !== []): ?>
                    <div class="admin-form-errors" role="alert" tabindex="-1"><strong>Please correct the following:</strong><ul><?php foreach (array_values($errors) as $error): ?><li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li><?php endforeach; ?></ul></div>
                <?php endif; ?>

                <form class="admin-create-form" method="POST" action="<?= htmlspecialchars(adminUrl('admin_create.php'), ENT_QUOTES, 'UTF-8') ?>" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

                    <div class="admin-form-field">
                        <label for="admin-full-name">Full Name</label>
                        <input id="admin-full-name" name="full_name" type="text" maxlength="<?= ADMIN_ACCOUNT_NAME_MAX_LENGTH ?>" autocomplete="name" required value="<?= htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') ?>" <?= isset($errors['full_name']) ? 'aria-invalid="true" aria-describedby="full-name-error"' : '' ?>>
                        <?php if (isset($errors['full_name'])): ?><small class="field-error" id="full-name-error"><?= htmlspecialchars($errors['full_name'], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?>
                    </div>

                    <div class="admin-form-field">
                        <label for="admin-email">Email</label>
                        <input id="admin-email" name="email" type="email" maxlength="<?= ADMIN_ACCOUNT_EMAIL_MAX_LENGTH ?>" autocomplete="email" required value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>" <?= isset($errors['email']) ? 'aria-invalid="true" aria-describedby="email-error"' : '' ?>>
                        <?php if (isset($errors['email'])): ?><small class="field-error" id="email-error"><?= htmlspecialchars($errors['email'], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?>
                    </div>

                    <div class="admin-form-field admin-form-field--full">
                        <label for="admin-role">Role</label>
                        <select id="admin-role" name="role" required aria-describedby="role-help<?= isset($errors['role']) ? ' role-error' : '' ?>" <?= isset($errors['role']) ? 'aria-invalid="true"' : '' ?>>
                            <option value="admin" <?= $role === ADMIN_ROLE_ADMIN ? 'selected' : '' ?>>Admin</option>
                            <option value="super_admin" <?= $role === ADMIN_ROLE_SUPER_ADMIN ? 'selected' : '' ?>>Super Admin</option>
                        </select>
                        <small class="field-help" id="role-help">Super Admins receive access to administrator management. Choose this role deliberately.</small>
                        <?php if (isset($errors['role'])): ?><small class="field-error" id="role-error"><?= htmlspecialchars($errors['role'], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?>
                    </div>

                    <div class="admin-form-field">
                        <label for="admin-password">Password</label>
                        <input id="admin-password" name="password" type="password" minlength="<?= ADMIN_ACCOUNT_PASSWORD_MIN_LENGTH ?>" maxlength="<?= ADMIN_ACCOUNT_PASSWORD_MAX_LENGTH ?>" autocomplete="new-password" required aria-describedby="password-help<?= isset($errors['password']) ? ' password-error' : '' ?>" <?= isset($errors['password']) ? 'aria-invalid="true"' : '' ?>>
                        <small class="field-help" id="password-help">Use at least <?= ADMIN_ACCOUNT_PASSWORD_MIN_LENGTH ?> characters.</small>
                        <?php if (isset($errors['password'])): ?><small class="field-error" id="password-error"><?= htmlspecialchars($errors['password'], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?>
                    </div>

                    <div class="admin-form-field">
                        <label for="admin-confirm-password">Confirm Password</label>
                        <input id="admin-confirm-password" name="confirm_password" type="password" minlength="<?= ADMIN_ACCOUNT_PASSWORD_MIN_LENGTH ?>" maxlength="<?= ADMIN_ACCOUNT_PASSWORD_MAX_LENGTH ?>" autocomplete="new-password" required <?= isset($errors['confirm_password']) ? 'aria-invalid="true" aria-describedby="confirm-password-error"' : '' ?>>
                        <?php if (isset($errors['confirm_password'])): ?><small class="field-error" id="confirm-password-error"><?= htmlspecialchars($errors['confirm_password'], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?>
                    </div>

                    <div class="admin-create-actions admin-form-field--full"><button class="admin-save-button" type="submit">Create Administrator</button><a class="admin-cancel-button" href="<?= htmlspecialchars(adminUrl('admins.php'), ENT_QUOTES, 'UTF-8') ?>">Cancel</a></div>
                </form>
            </section>
        </main>
    </div>
</div>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/dashboard.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
