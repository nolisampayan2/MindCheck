<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_session.php';
startAdminSession();
require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_accounts.php';
require_once dirname(__DIR__) . '/database/connection.php';

header('Cache-Control: no-store');

function redirectUnavailableAdminBootstrap(): never
{
    header('Location: ' . adminUrl('login.php'), true, 303);
    exit;
}

if (configuredAdminBootstrapToken() === null) {
    redirectUnavailableAdminBootstrap();
}

try {
    if (adminAccountExists($conn)) {
        redirectUnavailableAdminBootstrap();
    }
} catch (Throwable $exception) {
    error_log('MindCheck Admin bootstrap route availability check failed.');
    http_response_code(503);
    exit('MindCheck is temporarily unavailable.');
}

$errors = [];
$fullName = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidAdminCsrf($_POST['csrf_token'] ?? null);

    if (array_key_exists('role', $_POST)) {
        http_response_code(400);
        exit('The setup request could not be completed.');
    }

    $validation = validateAdminAccountCreationInput(
        $_POST['full_name'] ?? null,
        $_POST['email'] ?? null,
        ADMIN_ROLE_SUPER_ADMIN,
        $_POST['password'] ?? null,
        $_POST['confirm_password'] ?? null
    );
    $fullName = $validation['full_name'];
    $email = $validation['email'];
    $errors = $validation['errors'];

    if (!adminBootstrapTokenIsValid($_POST['bootstrap_token'] ?? null)) {
        $errors['bootstrap_token'] = 'The setup authorization could not be verified.';
        http_response_code(403);
    }

    if ($errors === []) {
        $result = createInitialAdminAccount(
            $conn,
            $fullName,
            $email,
            (string)$_POST['password'],
            $_POST['bootstrap_token'] ?? null
        );

        if ($result['success']) {
            rotateAdminCsrfToken();
            $_SESSION['admin_bootstrap_success'] = true;
            header('Location: ' . adminUrl('login.php'), true, 303);
            exit;
        }

        if ($result['code'] === 'ALREADY_INITIALIZED') {
            redirectUnavailableAdminBootstrap();
        }

        if ($result['code'] === 'UNAUTHORIZED') {
            $errors['bootstrap_token'] = 'The setup authorization could not be verified.';
            http_response_code(403);
        } else {
            $errors['form'] = 'Initial Administrator setup is temporarily unavailable. Please try again.';
            http_response_code(503);
        }
    } elseif (http_response_code() === 200) {
        http_response_code(422);
    }
} elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Method not allowed.');
}

$csrfToken = adminCsrfToken();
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
    <title>Initial Administrator Setup | MindCheck</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/login.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="admin-login-page admin-setup-page">
<main class="admin-login-shell">
    <section class="admin-login-card" aria-labelledby="admin-setup-heading">
        <div class="admin-brand" aria-label="MindCheck Administration">
            <img class="admin-brand-mark" src="../assets/favicon/android-chrome-192x192.png" alt="">
            <span class="admin-brand-copy"><strong>MindCheck</strong><small>Administration</small></span>
        </div>

        <header class="admin-login-header">
            <p class="admin-login-eyebrow">One-time initialization</p>
            <h1 id="admin-setup-heading">Initial Administrator Setup</h1>
            <p>Create the first Super Administrator. Setup closes permanently after any administrator account exists.</p>
        </header>

        <?php if (isset($errors['form'])): ?>
            <div class="admin-login-alert" role="alert"><span aria-hidden="true">!</span><p><?= htmlspecialchars($errors['form'], ENT_QUOTES, 'UTF-8') ?></p></div>
        <?php endif; ?>

        <form class="admin-login-form" method="POST" action="<?= htmlspecialchars(adminUrl('initial_setup.php'), ENT_QUOTES, 'UTF-8') ?>" novalidate>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

            <?php
            $fields = [
                ['full_name', 'Full name', 'text', 'name', $fullName, ADMIN_ACCOUNT_NAME_MAX_LENGTH],
                ['email', 'Email address', 'email', 'email', $email, ADMIN_ACCOUNT_EMAIL_MAX_LENGTH],
                ['bootstrap_token', 'Deployment bootstrap token', 'password', 'off', '', null],
                ['password', 'Password', 'password', 'new-password', '', ADMIN_ACCOUNT_PASSWORD_MAX_LENGTH],
                ['confirm_password', 'Confirm password', 'password', 'new-password', '', ADMIN_ACCOUNT_PASSWORD_MAX_LENGTH],
            ];
            foreach ($fields as [$name, $label, $type, $autocomplete, $value, $maxLength]):
                $errorId = $name . '-error';
            ?>
                <div class="admin-login-field">
                    <label for="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></label>
                    <div class="admin-input-wrap admin-input-wrap--plain">
                        <input id="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>" name="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>" type="<?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?>" autocomplete="<?= htmlspecialchars($autocomplete, ENT_QUOTES, 'UTF-8') ?>" required<?= $maxLength !== null ? ' maxlength="' . (int)$maxLength . '"' : '' ?><?= $name === 'password' || $name === 'confirm_password' ? ' minlength="' . ADMIN_ACCOUNT_PASSWORD_MIN_LENGTH . '"' : '' ?> value="<?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?>"<?= isset($errors[$name]) ? ' aria-invalid="true" aria-describedby="' . $errorId . '"' : '' ?>>
                    </div>
                    <?php if (isset($errors[$name])): ?><small class="admin-field-error" id="<?= htmlspecialchars($errorId, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($errors[$name], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?>
                </div>
            <?php endforeach; ?>

            <button class="admin-login-button" type="submit"><span>Create Super Administrator</span><span aria-hidden="true">&#8594;</span></button>
        </form>

        <p class="admin-login-link-row"><a href="<?= htmlspecialchars(adminUrl('login.php'), ENT_QUOTES, 'UTF-8') ?>">Return to Admin Login</a></p>
    </section>
    <p class="admin-login-caption">MindCheck &middot; Secure one-time administration setup</p>
</main>
</body>
</html>
