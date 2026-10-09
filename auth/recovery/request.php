<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/database/connection.php';
require_once dirname(__DIR__) . '/includes/email_recovery_flow.php';
require_once dirname(__DIR__) . '/includes/recovery_features.php';

passwordRecoveryEnsureSession();

$enabled = resendRecoveryEmailEnabled();
$legacyEnabled = legacySecurityRecoveryEnabled();
$error = '';
$notice = $_SESSION['email_recovery_notice'] ?? '';
unset($_SESSION['email_recovery_notice']);
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $timingWindow = $enabled ? beginEmailRecoveryRequestTimingWindow() : null;
    $redirectLocation = null;

    try {
        if (!$enabled) {
            clearPasswordRecoverySessionState();
            http_response_code(503);
            $error = $legacyEnabled
                ? 'Email recovery is currently unavailable. Please use the legacy recovery option.'
                : 'Email recovery is currently unavailable. Please try again later.';
        } elseif (!validatePasswordRecoveryCsrf('request', $_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            $error = 'Your recovery request could not be verified. Please try again.';
        } else {
            $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';

            try {
                normalizePasswordRecoveryEmail($email);
                requestEmailPasswordRecovery($conn, $email, $_SERVER);
                $_SESSION['email_recovery_notice'] = EMAIL_RECOVERY_GENERIC_NOTICE;
                $redirectLocation = 'verify.php';
            } catch (InvalidArgumentException) {
                $error = 'Enter a valid email address.';
            } catch (PasswordRecoveryThrottledException) {
                $_SESSION['email_recovery_notice'] = EMAIL_RECOVERY_GENERIC_NOTICE;
                $redirectLocation = 'request.php';
            } catch (Throwable) {
                $error = 'We could not process the recovery request right now. Please try again later.';
            }

            rotatePasswordRecoveryCsrf('request');
        }
    } finally {
        if ($timingWindow !== null) {
            completeEmailRecoveryRequestTimingWindow($timingWindow);
        }
    }

    if ($redirectLocation !== null) {
        header('Location: ' . $redirectLocation, true, 303);
        exit;
    }
}

$csrfToken = $enabled ? passwordRecoveryCsrfToken('request') : '';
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
    <title>Recover Password | MindCheck</title>
    <link rel="stylesheet" href="../../assets/css/recovery.css">
</head>
<body>
<main class="recovery-page">
    <section class="recovery-card" aria-labelledby="recovery-title">
        <a class="recovery-brand" href="../login.php" aria-label="MindCheck login">🌿 MindCheck</a>
        <ol class="recovery-steps" aria-label="Password recovery progress">
            <li class="is-current" aria-current="step"><span>1</span>Email</li>
            <li><span>2</span>Verify</li>
            <li><span>3</span>Password</li>
        </ol>

        <div class="recovery-heading">
            <p class="recovery-eyebrow">Password recovery</p>
            <h1 id="recovery-title">Find your account</h1>
            <p>Enter the email connected to your MindCheck account. We’ll send an eight-digit verification code when email recovery is available.</p>
        </div>

        <?php if ($notice !== ''): ?>
            <div class="recovery-message recovery-message--info" role="status"><?= htmlspecialchars((string) $notice, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <div id="recovery-error" class="recovery-message recovery-message--error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <?php if ($enabled): ?>
            <form method="post" class="recovery-form" novalidate>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <div class="recovery-field">
                    <label for="recovery-email">Email address</label>
                    <input id="recovery-email" name="email" type="email" maxlength="100" autocomplete="email"
                           inputmode="email" required value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                           <?= $error !== '' ? 'aria-describedby="recovery-error" aria-invalid="true"' : '' ?>>
                </div>
                <button class="recovery-primary" type="submit">Send Verification Code</button>
            </form>
        <?php else: ?>
            <div class="recovery-message recovery-message--info" role="status">
                Email recovery is currently unavailable. No recovery request has been created.
            </div>
        <?php endif; ?>

        <div class="recovery-links">
            <a href="verify.php">Already have a verification code?</a>
            <?php if ($legacyEnabled): ?>
                <a href="../forgot-password.php">Use security-question recovery</a>
            <?php endif; ?>
            <a href="../login.php">Back to Login</a>
        </div>
        <p class="recovery-privacy">🔒 To send your verification code, MindCheck shares your email address and verification email content with Resend, our email delivery provider. Passwords, security answers, and journal entries are not included in this email request.</p>
    </section>
</main>
</body>
</html>
