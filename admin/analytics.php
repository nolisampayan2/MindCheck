<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth_bootstrap.php';
require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_analytics.php';

$csrfToken = adminCsrfToken();
$selectedPeriod = normalizeAdminAnalyticsPeriod($_GET);
$analytics = fetchAdminAnalytics($conn, $selectedPeriod);
$periods = adminAnalyticsPeriods();
$adminName = (string)$_SESSION['admin_name'];
$adminInitial = mb_strtoupper(mb_substr($adminName, 0, 1, 'UTF-8'), 'UTF-8');
$appBasePath = dirname(adminUrl());
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <title>Analytics | MindCheck Admin</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/dashboard.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body>
<a class="skip-link" href="#main-content">Skip to analytics content</a>

<div class="admin-shell">
    <div class="sidebar-backdrop" data-sidebar-backdrop hidden></div>
    <aside class="admin-sidebar" id="admin-sidebar" aria-label="Admin navigation">
        <div class="sidebar-brand">
            <span class="brand-mark" aria-hidden="true">M</span>
            <span><strong>MindCheck</strong><small>Administration</small></span>
            <button class="sidebar-close" type="button" data-sidebar-close aria-label="Close navigation"><span aria-hidden="true">&times;</span></button>
        </div>
        <nav class="sidebar-nav" aria-label="Primary admin navigation">
            <p class="nav-label">Workspace</p>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('dashboard.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#8962;</span><span>Dashboard</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('users.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9817;</span><span>Users</span></a>
            <a class="nav-item is-active" href="<?= htmlspecialchars(adminUrl('analytics.php'), ENT_QUOTES, 'UTF-8') ?>" aria-current="page"><span class="nav-icon" aria-hidden="true">&#8961;</span><span>Analytics</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('announcements.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9671;</span><span>Announcements</span></a>
            <?php foreach (['Content' => '&#9644;', 'Reports' => '&#9645;'] as $label => $icon): ?>
                <span class="nav-item is-placeholder" aria-disabled="true" title="Coming in a future admin batch"><span class="nav-icon" aria-hidden="true"><?= $icon ?></span><span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span><small>Soon</small></span>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-footer"><div class="privacy-note"><span aria-hidden="true">&#9672;</span><p><strong>Privacy protected</strong><small>Aggregate data only</small></p></div></div>
    </aside>

    <div class="admin-workspace">
        <header class="admin-header">
            <button class="menu-toggle" type="button" data-sidebar-toggle aria-controls="admin-sidebar" aria-expanded="false"><span class="menu-lines" aria-hidden="true"></span><span class="sr-only">Open navigation</span></button>
            <div class="header-title"><p>Administration</p><strong>Analytics</strong></div>
            <div class="admin-identity">
                <span class="admin-avatar" aria-hidden="true"><?= htmlspecialchars($adminInitial, ENT_QUOTES, 'UTF-8') ?></span>
                <span class="admin-details"><strong><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></strong><small>Administrator</small></span>
                <form method="POST" action="<?= htmlspecialchars(adminUrl('logout.php'), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <button class="logout-button" type="submit" aria-label="Log out of MindCheck Admin">Log out</button>
                </form>
            </div>
        </header>

        <main class="dashboard-main" id="main-content">
            <section class="welcome-panel" aria-labelledby="analytics-heading">
                <div>
                    <p class="eyebrow">Aggregate insights</p>
                    <h1 id="analytics-heading">Journal activity and recorded emotions</h1>
                    <p>Review privacy-preserving totals and trends without accessing individual student journals.</p>
                </div>
            </section>

            <section class="dashboard-card" aria-labelledby="period-heading">
                <header class="card-header">
                    <div><p class="eyebrow">Reporting period</p><h2 id="period-heading">Choose a date range</h2></div>
                </header>
                <form method="GET" action="<?= htmlspecialchars(adminUrl('analytics.php'), ENT_QUOTES, 'UTF-8') ?>">
                    <label for="analytics-period">Period</label>
                    <select id="analytics-period" name="period">
                        <?php foreach ($periods as $value => $label): ?>
                            <option value="<?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?>" <?= $selectedPeriod === $value ? 'selected' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit">Apply period</button>
                </form>
                <p><?= htmlspecialchars($analytics['period_start'], ENT_QUOTES, 'UTF-8') ?> through <?= htmlspecialchars($analytics['period_end'], ENT_QUOTES, 'UTF-8') ?></p>
            </section>

            <section class="stats-grid" aria-label="Analytics summary">
                <?php
                $summaryCards = [
                    ['Total Students', $analytics['total_students'], 'All time'],
                    ['Total Journals', $analytics['total_journals'], 'All time'],
                    ['Journals Today', $analytics['journals_today'], 'Current calendar day'],
                    ['Journals in Selected Period', $analytics['journals_in_period'], $analytics['period_label']],
                    ['Average Journal Entries per Day', number_format((float)$analytics['average_journals_per_day'], 2), 'Calendar-day average'],
                    ['Dominant Recorded Emotion', $analytics['dominant_emotion'] ?? 'No data', $analytics['period_label']],
                ];
                foreach ($summaryCards as $index => [$label, $value, $note]):
                ?>
                    <article class="stat-card" style="--card-order: <?= $index ?>">
                        <div><p><?= htmlspecialchars((string)$label, ENT_QUOTES, 'UTF-8') ?></p><strong><?= htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') ?></strong><small><?= htmlspecialchars((string)$note, ENT_QUOTES, 'UTF-8') ?></small></div>
                    </article>
                <?php endforeach; ?>
            </section>

            <div class="dashboard-grid">
                <section class="dashboard-card" aria-labelledby="analytics-emotions-heading">
                    <header class="card-header"><div><p class="eyebrow">Selected period</p><h2 id="analytics-emotions-heading">Aggregate Emotion Distribution</h2></div><span class="aggregate-badge">Aggregate only</span></header>
                    <table>
                        <thead><tr><th scope="col">Emotion</th><th scope="col">Journal count</th></tr></thead>
                        <tbody>
                        <?php foreach ($analytics['emotion_distribution'] as $emotion => $count): ?>
                            <tr><th scope="row"><?= htmlspecialchars($emotion, ENT_QUOTES, 'UTF-8') ?></th><td><?= (int)$count ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p>Comparable journal emotions: <?= (int)$analytics['comparable_emotion_count'] ?></p>
                </section>

                <section class="dashboard-card" aria-labelledby="analytics-activity-heading">
                    <header class="card-header"><div><p class="eyebrow">Selected period</p><h2 id="analytics-activity-heading">Journal Activity</h2></div><span class="period-badge"><?= htmlspecialchars($analytics['period_label'], ENT_QUOTES, 'UTF-8') ?></span></header>
                    <table>
                        <thead><tr><th scope="col">Date</th><th scope="col">Journal count</th></tr></thead>
                        <tbody>
                        <?php foreach ($analytics['activity_trend'] as $activity): ?>
                            <tr><th scope="row"><?= htmlspecialchars((new DateTimeImmutable($activity['date']))->format('M j, Y'), ENT_QUOTES, 'UTF-8') ?></th><td><?= (int)$activity['count'] ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </section>
            </div>

            <section class="dashboard-card" aria-label="Analytics privacy and methodology">
                <p><strong>Privacy and methodology:</strong> Analytics are aggregate, non-diagnostic summaries and do not provide access to individual journal entries. Daily averages include zero-activity calendar days.</p>
            </section>
        </main>
    </div>
</div>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/dashboard.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
