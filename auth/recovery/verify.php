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

$attemptState = $_SESSION[PASSWORD_RECOVERY_SESSION_ATTEMPT_KEY] ?? null;
$requiresEmail = !is_array($attemptState);

$error = '';
$notice = $_SESSION['email_recovery_notice'] ?? EMAIL_RECOVERY_GENERIC_NOTICE;
unset($_SESSION['email_recovery_notice']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validatePasswordRecoveryCsrf('verify', $_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $error = 'Your verification request could not be verified. Please try again.';
    } elseif (isset($_POST['cancel_recovery'])) {
        clearPasswordRecoverySessionState();
        regenerateMindcheckSessionId();
        header('Location: ../login.php', true, 303);
        exit;
    } else {
        $code = $_POST['verification_code'] ?? null;
        $email = $_POST['email'] ?? null;
        if ($requiresEmail
            && (!is_string($email)
                || filter_var(strtolower(trim($email)), FILTER_VALIDATE_EMAIL) === false)) {
            $error = 'Enter the registered email address and complete eight-digit verification code.';
        } elseif (!is_string($code) || preg_match('/\A[0-9]{8}\z/D', $code) !== 1) {
            $error = 'Enter the complete eight-digit verification code.';
        } else {
            try {
                $result = $requiresEmail
                    ? verifyPasswordRecoveryAttemptByEmail($conn, $email, $code)
                    : verifyPasswordRecoveryAttempt($conn, $code);
                if ($result['verified'] && $result['reset_authorized']) {
                    header('Location: reset.php', true, 303);
                    exit;
                }
                $error = $requiresEmail
                    ? 'That verification code is invalid or has expired. Please try again.'
                    : ($result['attempts_remaining'] > 0
                        ? 'That verification code is invalid or has expired. Please try again.'
                        : 'This verification attempt is no longer available. Start a new recovery request.');
            } catch (Throwable) {
                $error = 'We could not verify the code right now. Please try again later.';
            }
        }
    }
}

$csrfToken = passwordRecoveryCsrfToken('verify');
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
    <title>Verify Recovery Code | MindCheck</title>
    <link rel="stylesheet" href="../../assets/css/recovery.css?v=20261015-1">
</head>
<body>
<main class="recovery-page">
    <section class="recovery-card" aria-labelledby="recovery-title">
        <a class="recovery-brand" href="../login.php" aria-label="MindCheck login">🌿 MindCheck</a>
        <ol class="recovery-steps" aria-label="Password recovery progress">
            <li class="is-complete"><span>1</span>Email</li>
            <li class="is-current" aria-current="step"><span>2</span>Verify</li>
            <li><span>3</span>Password</li>
        </ol>
        <div class="recovery-heading">
            <p class="recovery-eyebrow">Check your email</p>
            <h1 id="recovery-title">Enter your code</h1>
            <p>Enter the eight-digit verification code. Codes expire after ten minutes.</p>
        </div>
        <?php if ($notice !== ''): ?>
            <div class="recovery-message recovery-message--info" role="status"><?= htmlspecialchars((string) $notice, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <div id="verification-error" class="recovery-message recovery-message--error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <form method="post" class="recovery-form" novalidate>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <?php if ($requiresEmail): ?>
                <div class="recovery-field">
                    <label for="recovery-email">Registered email address</label>
                    <input id="recovery-email" name="email" type="email" maxlength="100" autocomplete="email" inputmode="email" required <?= $error !== '' ? 'aria-describedby="verification-error" aria-invalid="true"' : '' ?>>
                </div>
            <?php endif; ?>
            <div class="recovery-field">
                <label for="verification-code">Verification code</label>
                <input class="recovery-code" id="verification-code" name="verification_code" type="text"
                       inputmode="numeric" autocomplete="one-time-code" maxlength="8" pattern="[0-9]{8}" required
                       aria-describedby="code-help<?= $error !== '' ? ' verification-error' : '' ?>"
                       <?= $error !== '' ? 'aria-invalid="true"' : '' ?>>
                <small id="code-help">Eight digits, including any leading zero.</small>
            </div>
            <button class="recovery-primary" type="submit">Verify Code</button>
        </form>
        <form method="post" class="recovery-cancel-form">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <button class="recovery-link-button" type="submit" name="cancel_recovery" value="1">Cancel and return to Login</button>
        </form>
        <p class="recovery-note">Need another code? Return to the email step. Request limits still apply.</p>
        <a class="recovery-secondary" href="request.php">Back to Email</a>
    </section>
</main>
</body>
</html>
