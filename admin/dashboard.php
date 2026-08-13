<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth_bootstrap.php';
require_once __DIR__ . '/includes/admin_csrf.php';

$csrfToken = adminCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MindCheck Admin</title>
</head>
<body>
<main>
    <h1>MindCheck Admin</h1>
    <p>Signed in as <?= htmlspecialchars($_SESSION['admin_name'], ENT_QUOTES, 'UTF-8') ?>.</p>

    <form method="POST" action="<?= htmlspecialchars(adminUrl('logout.php'), ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
        <button type="submit">Log out</button>
    </form>
</main>
</body>
</html>
