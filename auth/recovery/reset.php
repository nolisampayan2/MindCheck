<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/database/connection.php';
require_once dirname(__DIR__) . '/includes/email_recovery_flow.php';

passwordRecoveryEnsureSession();

if (!resendRecoveryEmailEnabled()) {
    clearPasswordRecoverySessionState();
    header('Location: request.php', true, 303);
    exit;
}

$authorization = getValidPasswordRecoveryAuthorization();
if ($authorization === null) {
    header('Location: request.php', true, 303);
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validatePasswordRecoveryResetCsrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $error = 'Your password reset request could not be verified. Please try again.';
    } elseif (isset($_POST['cancel_recovery'])) {
        clearPasswordRecoverySessionState();
        regenerateMindcheckSessionId();
        header('Location: ../login.php', true, 303);
        exit;
    } else {
        $newPassword = $_POST['new_password'] ?? null;
        $confirmation = $_POST['confirm_password'] ?? null;

        if (!is_string($newPassword) || !is_string($confirmation)) {
            $error = 'Enter and confirm your new password.';
        } elseif ($newPassword !== $confirmation) {
            $error = 'The passwords do not match.';
        } elseif (strlen($newPassword) < 8) {
            $error = 'Password must be at least 8 characters long.';
        } elseif (passwordExceedsMaximumBytes($newPassword)) {
            $error = 'Password must be 72 bytes or fewer. Some symbols and non-English characters use more than one byte.';
        } else {
            try {
                if (resetPasswordWithRecoveryAuthorization($conn, $newPassword, $_POST['csrf_token'] ?? null)) {
                    $_SESSION['email_password_reset_success'] = true;
                    header('Location: ../login.php', true, 303);
                    exit;
                }
                $error = 'This password reset is no longer available. Start a new recovery request.';
            } catch (Throwable) {
                $error = 'We could not reset your password right now. Please try again later.';
            }
        }
    }
}

$authorization = getValidPasswordRecoveryAuthorization();
if ($authorization === null) {
    header('Location: request.php', true, 303);
    exit;
}
$csrfToken = $authorization['csrf_token'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<link rel="icon" href="../../assets/favicon/favicon.ico" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="../../assets/favicon/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="../../assets/favicon/favicon-16x16.png">
<link rel="apple-touch-icon" sizes="180x180" href="../../assets/favicon/apple-touch-icon.png">
<link rel="manifest" href="../../assets/favicon/site.webmanifest">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Choose a New Password | MindCheck</title>
    <link rel="stylesheet" href="../../assets/css/recovery.css?v=20261015-1">
</head>
<body>
<main class="recovery-page">
    <section class="recovery-card" aria-labelledby="recovery-title">
        <a class="recovery-brand" href="../login.php" aria-label="MindCheck login">🌿 MindCheck</a>
        <ol class="recovery-steps" aria-label="Password recovery progress">
            <li class="is-complete"><span>1</span>Email</li>
            <li class="is-complete"><span>2</span>Verify</li>
            <li class="is-current" aria-current="step"><span>3</span>Password</li>
        </ol>
        <div class="recovery-heading">
            <p class="recovery-eyebrow">Secure your account</p>
            <h1 id="recovery-title">Create a new password</h1>
            <p>Choose a password with at least eight characters. You’ll return to Login when the reset is complete.</p>
        </div>
        <?php if ($error !== ''): ?>
            <div id="reset-error" class="recovery-message recovery-message--error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <form method="post" class="recovery-form" novalidate>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <div class="recovery-field">
                <label for="new-password">New password</label>
                <input id="new-password" name="new_password" type="password" minlength="8"
                       maxlength="72" autocomplete="new-password" required
                       <?= $error !== '' ? 'aria-describedby="reset-error" aria-invalid="true"' : '' ?>>
            </div>
            <div class="recovery-field">
                <label for="confirm-password">Confirm new password</label>
                <input id="confirm-password" name="confirm_password" type="password" minlength="8"
                       maxlength="72" autocomplete="new-password" required
                       <?= $error !== '' ? 'aria-describedby="reset-error" aria-invalid="true"' : '' ?>>
            </div>
            <button class="recovery-primary" type="submit">Reset Password</button>
        </form>
        <form method="post" class="recovery-cancel-form">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <button class="recovery-link-button" type="submit" name="cancel_recovery" value="1">Cancel and return to Login</button>
        </form>
    </section>
</main>
</body>
</html>
