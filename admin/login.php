<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_session.php';
startAdminSession();
require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_login_security.php';
require_once dirname(__DIR__) . '/database/connection.php';
require_once __DIR__ . '/includes/admin_accounts.php';

if (isset($_SESSION['admin_id'])) {
    header('Location: ' . adminUrl('dashboard.php'));
    exit;
}

$message = '';
$passwordResetSucceeded = ($_SESSION['admin_password_reset_success'] ?? false) === true;
unset($_SESSION['admin_password_reset_success']);
$bootstrapSucceeded = ($_SESSION['admin_bootstrap_success'] ?? false) === true;
unset($_SESSION['admin_bootstrap_success']);
if ($bootstrapSucceeded) {
    $message = 'The initial Super Administrator was created. Sign in with the new account.';
} elseif ($passwordResetSucceeded) {
    $message = 'Your password has been reset. Sign in with your new password.';
}
$bootstrapAvailable = adminBootstrapIsAvailable($conn);
$email = '';
$invalidCredentialsMessage = 'Invalid email or password.';
$throttledMessage = 'Unable to sign in. Please wait and try again.';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? null;
    $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    if (!adminCsrfIsValid($submittedToken)) {
        http_response_code(403);
        $message = 'The login request could not be completed. Please try again.';
    } else {
        try {
            $fingerprints = adminLoginRequestFingerprints($email, $_SERVER);
            cleanupAdminLoginAttempts($conn);
            $throttle = fetchAdminLoginThrottleState(
                $conn,
                $fingerprints['email'],
                $fingerprints['ip']
            );

            if (
                $throttle['pair_blocked']
                || $throttle['email_blocked']
                || $throttle['ip_blocked']
            ) {
                performAdminLoginDummyPasswordCheck($password);
                http_response_code(429);
                $message = $throttledMessage;
            } elseif ($email === '' || $password === '') {
                performAdminLoginDummyPasswordCheck($password);
                recordAdminLoginFailure(
                    $conn,
                    $fingerprints['email'],
                    $fingerprints['ip']
                );
                $message = $invalidCredentialsMessage;
            } else {
                $statement = $conn->prepare(
                    "SELECT admin_id, full_name, email, password, account_status, auth_version
                     FROM admin_accounts
                     WHERE email = ?
                     LIMIT 1"
                );
                $statement->bind_param('s', $email);
                $statement->execute();
                $result = $statement->get_result();
                $admin = $result->fetch_assoc();
                $statement->close();

                $passwordMatches = false;
                if (is_array($admin) && is_string($admin['password'] ?? null)) {
                    $passwordMatches = password_verify($password, $admin['password']);
                } else {
                    performAdminLoginDummyPasswordCheck($password);
                }

                $authVersion = is_array($admin)
                    ? filter_var($admin['auth_version'] ?? null, FILTER_VALIDATE_INT, [
                        'options' => ['min_range' => 1],
                    ])
                    : false;

                $authenticated = is_array($admin)
                    && $admin['account_status'] === 'active'
                    && $passwordMatches
                    && $authVersion !== false;

                if (!$authenticated) {
                    recordAdminLoginFailure(
                        $conn,
                        $fingerprints['email'],
                        $fingerprints['ip']
                    );
                    $message = $invalidCredentialsMessage;
                } else {
                    clearAdminLoginEmailFailures($conn, $fingerprints['email']);
                    $now = time();
                    regenerateMindcheckSessionId();
                    $_SESSION['admin_id'] = (int)$admin['admin_id'];
                    $_SESSION['admin_name'] = $admin['full_name'];
                    $_SESSION['admin_email'] = $admin['email'];
                    $_SESSION['admin_auth_version'] = (int)$authVersion;
                    $_SESSION['admin_session_started_at'] = $now;
                    $_SESSION['admin_last_activity_at'] = $now;

                    $update = $conn->prepare(
                        'UPDATE admin_accounts SET last_login_at = NOW() WHERE admin_id = ?'
                    );
                    $update->bind_param('i', $_SESSION['admin_id']);
                    $update->execute();
                    $update->close();

                    header('Location: ' . adminUrl('dashboard.php'), true, 303);
                    exit;
                }
            }
        } catch (Throwable $exception) {
            error_log('MindCheck Admin login security processing failed.');
            http_response_code(503);
            $message = 'Sign in is temporarily unavailable. Please try again later.';
        }
    }
}

$csrfToken = adminCsrfToken();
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
    <title>MindCheck Administration | Sign In</title>
    <link rel="stylesheet" href="<?= htmlspecialchars(adminApplicationBasePath() . '/assets/css/admin/login.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="admin-login-page admin-login-page--signin">
<main class="admin-login-shell">
    <section class="admin-login-card" aria-labelledby="admin-login-heading">
        <div class="admin-brand" aria-label="MindCheck Administration">
            <img class="admin-brand-mark" src="../assets/favicon/android-chrome-192x192.png" alt="">
            <span class="admin-brand-copy">
                <strong>MindCheck</strong>
                <small>Administration</small>
            </span>
        </div>

        <header class="admin-login-header">
            <p class="admin-login-eyebrow">Secure admin portal</p>
            <h1 id="admin-login-heading">MindCheck Administration</h1>
            <p>Authorized administrators only</p>
        </header>

        <?php if ($message !== ''): ?>
            <div class="admin-login-alert<?= ($passwordResetSucceeded || $bootstrapSucceeded) ? ' admin-login-alert--info' : '' ?>" role="<?= ($passwordResetSucceeded || $bootstrapSucceeded) ? 'status' : 'alert' ?>">
                <span aria-hidden="true">!</span>
                <p><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p>
            </div>
        <?php endif; ?>

        <form class="admin-login-form" method="POST" action="<?= htmlspecialchars(adminUrl('login.php'), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

            <div class="admin-login-field">
                <label for="admin-email">Email address</label>
                <div class="admin-input-wrap">
                    <span class="admin-input-icon" aria-hidden="true">@</span>
                    <input id="admin-email" name="email" type="email" autocomplete="username" required
                           value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                           placeholder="admin@example.com">
                </div>
            </div>

            <div class="admin-login-field">
                <label for="admin-password">Password</label>
                <div class="admin-input-wrap">
                    <span class="admin-input-icon admin-input-icon--key" aria-hidden="true"></span>
                    <input id="admin-password" name="password" type="password" autocomplete="current-password" required
                           placeholder="Enter your password">
                </div>
            </div>

            <p class="admin-login-link-row"><a href="<?= htmlspecialchars(adminUrl('recovery/request.php'), ENT_QUOTES, 'UTF-8') ?>">Forgot password?</a></p>

            <?php if ($bootstrapAvailable): ?>
                <p class="admin-login-link-row"><a href="<?= htmlspecialchars(adminUrl('initial_setup.php'), ENT_QUOTES, 'UTF-8') ?>">Initial Administrator Setup</a></p>
            <?php endif; ?>

            <button class="admin-login-button" type="submit">
                <span>Sign In</span>
                <span aria-hidden="true">&#8594;</span>
            </button>
        </form>

        <footer class="admin-login-footer">
            <span class="privacy-mark" aria-hidden="true"></span>
            <p><strong>Protected access</strong><small>Your session is kept separate from student accounts.</small></p>
        </footer>
    </section>

    <p class="admin-login-caption">MindCheck &middot; A calm space for responsible administration</p>
</main>

<div class="login-decoration login-decoration--top" aria-hidden="true"></div>
<div class="login-decoration login-decoration--bottom" aria-hidden="true"></div>
</body>
</html>
