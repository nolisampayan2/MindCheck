<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/admin_password_recovery.php';
require_once dirname(__DIR__, 2) . '/database/connection.php';

adminPasswordRecoveryEnsureSession();
if (getValidAdminPasswordRecoveryAuthorization() === null) {
    header('Location: ' . adminUrl('recovery/request.php'), true, 303);
    exit;
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateAdminPasswordRecoveryResetCsrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $error = 'Your password reset request could not be verified. Please try again.';
    } elseif (isset($_POST['cancel_recovery'])) {
        clearAdminPasswordRecoverySessionState(); regenerateMindcheckSessionId();
        header('Location: ' . adminUrl('login.php'), true, 303); exit;
    } else {
        $newPassword = $_POST['new_password'] ?? null; $confirmation = $_POST['confirm_password'] ?? null;
        $validation = validateAdminNewPasswordInput($newPassword, $confirmation);
        if ($validation['errors'] !== []) {
            $error = reset($validation['errors']);
        } else {
            $result = resetAdminPasswordWithRecoveryAuthorization($conn, $newPassword, $_POST['csrf_token'] ?? null);
            if ($result['success']) {
                unset(
                    $_SESSION['admin_id'],
                    $_SESSION['admin_name'],
                    $_SESSION['admin_email'],
                    $_SESSION['admin_role'],
                    $_SESSION['admin_auth_version'],
                    $_SESSION['admin_session_started_at'],
                    $_SESSION['admin_last_activity_at']
                );
                $_SESSION['admin_password_reset_success'] = true;
                header('Location: ' . adminUrl('login.php'), true, 303); exit;
            }
            $error = 'This password reset is no longer available. Start a new recovery request.';
        }
    }
}
$authorization = getValidAdminPasswordRecoveryAuthorization();
if ($authorization === null) { header('Location: ' . adminUrl('recovery/request.php'), true, 303); exit; }
$appBasePath = adminApplicationBasePath();
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="icon" href="<?= htmlspecialchars($appBasePath . '/assets/favicon/favicon.ico', ENT_QUOTES, 'UTF-8') ?>" sizes="any"><link rel="icon" type="image/png" sizes="32x32" href="<?= htmlspecialchars($appBasePath . '/assets/favicon/favicon-32x32.png', ENT_QUOTES, 'UTF-8') ?>"><link rel="icon" type="image/png" sizes="16x16" href="<?= htmlspecialchars($appBasePath . '/assets/favicon/favicon-16x16.png', ENT_QUOTES, 'UTF-8') ?>"><link rel="apple-touch-icon" sizes="180x180" href="<?= htmlspecialchars($appBasePath . '/assets/favicon/apple-touch-icon.png', ENT_QUOTES, 'UTF-8') ?>"><link rel="manifest" href="<?= htmlspecialchars($appBasePath . '/assets/favicon/site.webmanifest', ENT_QUOTES, 'UTF-8') ?>"><title>Reset Password | MindCheck Administration</title><link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/login.css', ENT_QUOTES, 'UTF-8') ?>"></head>
<body class="admin-login-page"><main class="admin-login-shell"><section class="admin-login-card" aria-labelledby="reset-heading"><div class="admin-brand" aria-label="MindCheck Administration"><span class="admin-brand-mark" aria-hidden="true"><span class="brand-leaf brand-leaf--left"></span><span class="brand-leaf brand-leaf--right"></span><span class="brand-stem"></span></span><span class="admin-brand-copy"><strong>MindCheck</strong><small>Administration</small></span></div><header class="admin-login-header"><p class="admin-login-eyebrow">Password recovery</p><h1 id="reset-heading">Create a new password</h1><p>Use at least <?= ADMIN_ACCOUNT_PASSWORD_MIN_LENGTH ?> characters. You will return to Admin Login when finished.</p></header><?php if ($error !== ''): ?><div id="reset-error" class="admin-login-alert" role="alert"><span aria-hidden="true">!</span><p><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p></div><?php endif; ?><form class="admin-login-form" method="post" novalidate data-admin-recovery-reset-form data-busy-label="Resetting…"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($authorization['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"><div class="admin-login-field"><label for="new-password">New password</label><div class="admin-input-wrap"><input id="new-password" name="new_password" type="password" minlength="<?= ADMIN_ACCOUNT_PASSWORD_MIN_LENGTH ?>" maxlength="<?= ADMIN_ACCOUNT_PASSWORD_MAX_LENGTH ?>" autocomplete="new-password" required></div></div><div class="admin-login-field"><label for="confirm-password">Confirm new password</label><div class="admin-input-wrap"><input id="confirm-password" name="confirm_password" type="password" minlength="<?= ADMIN_ACCOUNT_PASSWORD_MIN_LENGTH ?>" maxlength="<?= ADMIN_ACCOUNT_PASSWORD_MAX_LENGTH ?>" autocomplete="new-password" required></div></div><button class="admin-login-button" type="submit"><span>Reset Password</span><span aria-hidden="true">&#8594;</span></button></form><form method="post" class="admin-login-link-row"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($authorization['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"><button type="submit" name="cancel_recovery" value="1" class="admin-recovery-link-button">Cancel and return to Admin Login</button></form></section><p class="admin-login-caption">MindCheck &middot; A calm space for responsible administration</p></main><div class="login-decoration login-decoration--top" aria-hidden="true"></div><div class="login-decoration login-decoration--bottom" aria-hidden="true"></div><script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/recovery-request.js', ENT_QUOTES, 'UTF-8') ?>" defer></script></body></html>
