<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth_bootstrap.php';
require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_analytics.php';

$csrfToken = adminCsrfToken();
$analytics = fetchAdminDashboardAnalytics($conn);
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

    <section aria-labelledby="dashboard-summary-heading">
        <h2 id="dashboard-summary-heading">Aggregate overview</h2>
        <dl>
            <dt>Registered students</dt>
            <dd><?= $analytics['total_students'] ?></dd>
            <dt>Total journal entries</dt>
            <dd><?= $analytics['total_journals'] ?></dd>
            <dt>Journals this week</dt>
            <dd><?= $analytics['journals_this_week'] ?></dd>
            <dt>Journals this month</dt>
            <dd><?= $analytics['journals_this_month'] ?></dd>
            <dt>Dominant aggregate emotion</dt>
            <dd><?= htmlspecialchars($analytics['dominant_emotion'] ?? 'No data', ENT_QUOTES, 'UTF-8') ?></dd>
        </dl>
    </section>

    <section aria-labelledby="emotion-distribution-heading">
        <h2 id="emotion-distribution-heading">Aggregate emotion distribution</h2>
        <table>
            <thead><tr><th scope="col">Emotion</th><th scope="col">Count</th></tr></thead>
            <tbody>
            <?php foreach ($analytics['emotion_distribution'] as $emotion => $count): ?>
                <tr>
                    <th scope="row"><?= htmlspecialchars($emotion, ENT_QUOTES, 'UTF-8') ?></th>
                    <td><?= $count ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <section aria-labelledby="activity-trend-heading">
        <h2 id="activity-trend-heading">Journal activity — last 7 days</h2>
        <table>
            <thead><tr><th scope="col">Date</th><th scope="col">Journal count</th></tr></thead>
            <tbody>
            <?php foreach ($analytics['activity_trend'] as $activity): ?>
                <tr>
                    <th scope="row"><?= htmlspecialchars($activity['date'], ENT_QUOTES, 'UTF-8') ?></th>
                    <td><?= $activity['count'] ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <form method="POST" action="<?= htmlspecialchars(adminUrl('logout.php'), ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
        <button type="submit">Log out</button>
    </form>
</main>
</body>
</html>
