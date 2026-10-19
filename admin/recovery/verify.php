<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/admin_password_recovery.php';
require_once dirname(__DIR__, 2) . '/database/connection.php';

adminPasswordRecoveryEnsureSession();
if (getValidAdminPasswordRecoveryAttemptSelector() === null) {
    clearAdminPasswordRecoverySessionState();
    header('Location: ' . adminUrl('recovery/request.php'), true, 303);
    exit;
}

$error = '';
$notice = $_SESSION['admin_email_recovery_notice'] ?? '';
unset($_SESSION['admin_email_recovery_notice']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateAdminPasswordRecoveryCsrf('verify', $_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $error = 'Your verification request could not be verified. Please try again.';
    } elseif (isset($_POST['cancel_recovery'])) {
        clearAdminPasswordRecoverySessionState();
        regenerateMindcheckSessionId();
        header('Location: ' . adminUrl('login.php'), true, 303);
        exit;
    } else {
        $code = $_POST['verification_code'] ?? null;
        if (!is_string($code) || preg_match('/\A[0-9]{8}\z/D', $code) !== 1) {
            $error = 'Enter the complete eight-digit verification code.';
        } else {
            try {
                $result = verifyAdminPasswordRecoveryAttempt($conn, $code);
                if ($result['verified'] && $result['reset_authorized']) {
                    header('Location: ' . adminUrl('recovery/reset.php'), true, 303);
                    exit;
                }
                $error = $result['attempts_remaining'] > 0
                    ? 'The verification code is invalid or has expired.'
                    : 'This verification attempt is no longer available. Start a new recovery request.';
            } catch (Throwable) {
                $error = 'We could not verify the code right now. Please try again later.';
            }
        }
    }
}
$csrfToken = adminPasswordRecoveryCsrfToken('verify');
$appBasePath = adminApplicationBasePath();
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="icon" href="<?= htmlspecialchars($appBasePath . '/assets/favicon/favicon.ico', ENT_QUOTES, 'UTF-8') ?>" sizes="any"><link rel="icon" type="image/png" sizes="32x32" href="<?= htmlspecialchars($appBasePath . '/assets/favicon/favicon-32x32.png', ENT_QUOTES, 'UTF-8') ?>"><link rel="icon" type="image/png" sizes="16x16" href="<?= htmlspecialchars($appBasePath . '/assets/favicon/favicon-16x16.png', ENT_QUOTES, 'UTF-8') ?>"><link rel="apple-touch-icon" sizes="180x180" href="<?= htmlspecialchars($appBasePath . '/assets/favicon/apple-touch-icon.png', ENT_QUOTES, 'UTF-8') ?>"><link rel="manifest" href="<?= htmlspecialchars($appBasePath . '/assets/favicon/site.webmanifest', ENT_QUOTES, 'UTF-8') ?>"><title>Verify Recovery Code | MindCheck Administration</title><link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/login.css', ENT_QUOTES, 'UTF-8') ?>"></head>
<body class="admin-login-page"><main class="admin-login-shell"><section class="admin-login-card" aria-labelledby="verify-heading"><div class="admin-brand" aria-label="MindCheck Administration"><span class="admin-brand-mark" aria-hidden="true"><span class="brand-leaf brand-leaf--left"></span><span class="brand-leaf brand-leaf--right"></span><span class="brand-stem"></span></span><span class="admin-brand-copy"><strong>MindCheck</strong><small>Administration</small></span></div><header class="admin-login-header"><p class="admin-login-eyebrow">Password recovery</p><h1 id="verify-heading">Verify your code</h1><p>Enter the eight-digit verification code from your email. Codes expire after ten minutes.</p></header><?php if ($notice !== ''): ?><div class="admin-login-alert admin-login-alert--info" role="status"><span aria-hidden="true">i</span><p><?= htmlspecialchars((string) $notice, ENT_QUOTES, 'UTF-8') ?></p></div><?php endif; ?><?php if ($error !== ''): ?><div id="verify-error" class="admin-login-alert" role="alert"><span aria-hidden="true">!</span><p><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p></div><?php endif; ?><form class="admin-login-form" method="post" novalidate data-admin-recovery-verify-form data-busy-label="Verifying…"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><div class="admin-login-field"><label for="verification-code">Verification code</label><div class="admin-input-wrap"><input id="verification-code" name="verification_code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="8" pattern="[0-9]{8}" required <?= $error !== '' ? 'aria-describedby="verify-error" aria-invalid="true"' : '' ?>></div></div><button class="admin-login-button" type="submit"><span>Verify Code</span><span aria-hidden="true">&#8594;</span></button></form><form method="post" class="admin-login-link-row"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><button type="submit" name="cancel_recovery" value="1" class="admin-recovery-link-button">Cancel and return to Admin Login</button></form><p class="admin-login-link-row"><a href="<?= htmlspecialchars(adminUrl('recovery/request.php'), ENT_QUOTES, 'UTF-8') ?>">Start recovery again</a></p></section><p class="admin-login-caption">MindCheck &middot; A calm space for responsible administration</p></main><div class="login-decoration login-decoration--top" aria-hidden="true"></div><div class="login-decoration login-decoration--bottom" aria-hidden="true"></div><script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/recovery-request.js', ENT_QUOTES, 'UTF-8') ?>" defer></script></body></html>
