<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/admin_password_recovery.php';
require_once dirname(__DIR__) . '/includes/admin_email_recovery_flow.php';
require_once dirname(__DIR__, 2) . '/database/connection.php';

adminPasswordRecoveryEnsureSession();

$enabled = resendRecoveryEmailEnabled();
$email = '';
$error = '';
$notice = $_SESSION['admin_email_recovery_notice'] ?? '';
unset($_SESSION['admin_email_recovery_notice']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $timingWindow = $enabled ? beginAdminEmailRecoveryRequestTimingWindow() : null;
    $redirect = false;

    try {
        if (!$enabled) {
            unset(
                $_SESSION[ADMIN_PASSWORD_RECOVERY_SESSION_ATTEMPT_KEY],
                $_SESSION[ADMIN_PASSWORD_RECOVERY_SESSION_AUTH_KEY]
            );
            http_response_code(503);
            $error = 'Email recovery is currently unavailable. Please try again later.';
        } elseif (!validateAdminPasswordRecoveryCsrf('request', $_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            $error = 'Your recovery request could not be verified. Please try again.';
        } else {
            $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
            try {
                normalizeAdminPasswordRecoveryEmail($email);
                requestAdminEmailPasswordRecovery($conn, $email, $_SERVER);
                $_SESSION['admin_email_recovery_notice'] = ADMIN_EMAIL_RECOVERY_GENERIC_NOTICE;
                $redirect = true;
            } catch (AdminPasswordRecoveryThrottledException) {
                // A selector with no matching database row keeps this public
                // transition indistinguishable from accepted requests.
                storeAdminPasswordRecoveryAttemptSelector(generateAdminPasswordRecoverySelector());
                $_SESSION['admin_email_recovery_notice'] = ADMIN_EMAIL_RECOVERY_GENERIC_NOTICE;
                $redirect = true;
            } catch (InvalidArgumentException) {
                $error = 'Enter a valid email address.';
            } catch (Throwable) {
                $error = 'We could not process the recovery request right now. Please try again later.';
            }
            rotateAdminPasswordRecoveryCsrf('request');
        }
    } finally {
        if ($timingWindow !== null) {
            completeAdminEmailRecoveryRequestTimingWindow($timingWindow);
        }
    }

    if ($redirect) {
        header('Location: ' . adminUrl('recovery/verify.php'), true, 303);
        exit;
    }
}

$csrfToken = $enabled ? adminPasswordRecoveryCsrfToken('request') : '';
$appBasePath = adminApplicationBasePath();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" href="<?= htmlspecialchars($appBasePath . '/assets/favicon/favicon.ico', ENT_QUOTES, 'UTF-8') ?>" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= htmlspecialchars($appBasePath . '/assets/favicon/favicon-32x32.png', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="icon" type="image/png" sizes="16x16" href="<?= htmlspecialchars($appBasePath . '/assets/favicon/favicon-16x16.png', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= htmlspecialchars($appBasePath . '/assets/favicon/apple-touch-icon.png', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="manifest" href="<?= htmlspecialchars($appBasePath . '/assets/favicon/site.webmanifest', ENT_QUOTES, 'UTF-8') ?>">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <title>Forgot Password | MindCheck Administration</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/login.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="admin-login-page">
<main class="admin-login-shell">
    <section class="admin-login-card" aria-labelledby="recovery-heading">
        <div class="admin-brand" aria-label="MindCheck Administration">
            <img class="admin-brand-mark" src="<?= htmlspecialchars($appBasePath . '/assets/favicon/android-chrome-192x192.png', ENT_QUOTES, 'UTF-8') ?>" alt="">
            <span class="admin-brand-copy"><strong>MindCheck</strong><small>Administration</small></span>
        </div>
        <header class="admin-login-header">
            <p class="admin-login-eyebrow">Password recovery</p>
            <h1 id="recovery-heading">Forgot your password?</h1>
            <p>Enter your administrator email address to request a verification code.</p>
        </header>
        <?php if ($notice !== ''): ?>
            <div class="admin-login-alert admin-login-alert--info" role="status"><span aria-hidden="true">i</span><p><?= htmlspecialchars((string) $notice, ENT_QUOTES, 'UTF-8') ?></p></div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <div id="recovery-error" class="admin-login-alert" role="alert"><span aria-hidden="true">!</span><p><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p></div>
        <?php endif; ?>
        <?php if ($enabled): ?>
            <form class="admin-login-form" method="post" action="<?= htmlspecialchars(adminUrl('recovery/request.php'), ENT_QUOTES, 'UTF-8') ?>" novalidate data-admin-recovery-request-form>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <div class="admin-login-field">
                    <label for="admin-recovery-email">Email address</label>
                    <div class="admin-input-wrap"><span class="admin-input-icon" aria-hidden="true">@</span><input id="admin-recovery-email" name="email" type="email" maxlength="100" autocomplete="email" inputmode="email" required value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>" <?= $error !== '' ? 'aria-describedby="recovery-error" aria-invalid="true"' : '' ?>></div>
                </div>
                <button class="admin-login-button" type="submit"><span>Send Verification Code</span><span aria-hidden="true">&#8594;</span></button>
            </form>
        <?php else: ?>
            <div class="admin-login-alert admin-login-alert--info" role="status"><span aria-hidden="true">i</span><p>Email recovery is currently unavailable.</p></div>
        <?php endif; ?>
        <p class="admin-login-link-row"><a href="<?= htmlspecialchars(adminUrl('login.php'), ENT_QUOTES, 'UTF-8') ?>">Back to Admin Login</a></p>
        <footer class="admin-login-footer"><span class="privacy-mark" aria-hidden="true"></span><p><strong>Protected recovery</strong><small>Recovery access remains separate from student accounts.</small></p></footer>
    </section>
    <p class="admin-login-caption">MindCheck &middot; A calm space for responsible administration</p>
</main>
<div class="login-decoration login-decoration--top" aria-hidden="true"></div>
<div class="login-decoration login-decoration--bottom" aria-hidden="true"></div>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/recovery-request.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
