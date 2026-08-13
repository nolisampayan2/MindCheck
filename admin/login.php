<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_session.php';
startAdminSession();
require_once __DIR__ . '/includes/admin_csrf.php';
require_once dirname(__DIR__) . '/database/connection.php';

const ADMIN_LOGIN_MAX_FAILURES = 5;
const ADMIN_LOGIN_WINDOW_SECONDS = 10 * 60;

if (isset($_SESSION['admin_id'])) {
    header('Location: ' . adminUrl('dashboard.php'));
    exit;
}

$message = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? null;
    $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    if (!adminCsrfIsValid($submittedToken)) {
        http_response_code(403);
        $message = 'The login request could not be completed. Please try again.';
    } else {
        $now = time();
        $failures = is_array($_SESSION['admin_login_failures'] ?? null)
            ? $_SESSION['admin_login_failures']
            : [];
        $failures = array_values(array_filter(
            $failures,
            static fn ($timestamp): bool => is_int($timestamp) && ($now - $timestamp) < ADMIN_LOGIN_WINDOW_SECONDS
        ));

        if (count($failures) >= ADMIN_LOGIN_MAX_FAILURES) {
            $_SESSION['admin_login_failures'] = $failures;
            http_response_code(429);
            $message = 'Unable to sign in. Please wait and try again.';
        } elseif ($email === '' || $password === '') {
            $failures[] = $now;
            $_SESSION['admin_login_failures'] = $failures;
            $message = 'Invalid email or password.';
        } else {
            $stmt = $conn->prepare(
                "SELECT admin_id, full_name, email, password, account_status
                 FROM admin_accounts
                 WHERE email = ?
                 LIMIT 1"
            );
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $result = $stmt->get_result();
            $admin = $result->fetch_assoc();
            $stmt->close();

            $authenticated = $admin
                && $admin['account_status'] === 'active'
                && password_verify($password, $admin['password']);

            if (!$authenticated) {
                $failures[] = $now;
                $_SESSION['admin_login_failures'] = $failures;
                $message = 'Invalid email or password.';
            } else {
                session_regenerate_id(true);
                $_SESSION['admin_id'] = (int)$admin['admin_id'];
                $_SESSION['admin_name'] = $admin['full_name'];
                $_SESSION['admin_email'] = $admin['email'];
                $_SESSION['admin_session_started_at'] = $now;
                $_SESSION['admin_last_activity_at'] = $now;
                unset($_SESSION['admin_login_failures']);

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
    }
}

$csrfToken = adminCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MindCheck Admin Login</title>
</head>
<body>
<main>
    <h1>MindCheck Admin</h1>
    <p>Authorized administrators only.</p>

    <?php if ($message !== ''): ?>
        <p role="alert"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>

    <form method="POST" action="<?= htmlspecialchars(adminUrl('login.php'), ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

        <label for="admin-email">Email</label>
        <input id="admin-email" name="email" type="email" autocomplete="username" required
               value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>">

        <label for="admin-password">Password</label>
        <input id="admin-password" name="password" type="password" autocomplete="current-password" required>

        <button type="submit">Sign in</button>
    </form>
</main>
</body>
</html>
