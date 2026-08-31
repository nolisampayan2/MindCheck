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
$emotionBuckets = $analytics['emotions']['displayable_buckets'];
$maxEmotionCount = max(1, ...array_column($emotionBuckets, 'count'));
$visibleActivityCounts = array_values(array_filter(
    array_column($analytics['activity_trend'], 'count'),
    'is_int'
));
$maxActivityCount = max(1, ...$visibleActivityCounts);
$privacyMessage = adminAggregateSuppressionMessage();
$reconstructionPrivacyMessage = adminReconstructionProtectionMessage();
$emotionWithholdingMessage = adminEmotionWithholdingMessage();
$emotionClassNames = [
    'Happy' => 'happy',
    'Sad' => 'sad',
    'Anxious' => 'anxious',
    'Angry' => 'angry',
    'Calm' => 'calm',
    'Neutral' => 'neutral',
];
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
    <title>Analytics | MindCheck Admin</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/dashboard.css', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/analytics.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="admin-analytics-page">
<a class="skip-link" href="#main-content">Skip to analytics content</a>

<div class="admin-shell">
    <div class="sidebar-backdrop" data-sidebar-backdrop hidden></div>
    <aside class="admin-sidebar" id="admin-sidebar" aria-label="Admin navigation">
        <div class="sidebar-brand">
            <img class="brand-mark" src="../assets/favicon/android-chrome-192x192.png" alt="">
            <span><strong>MindCheck</strong><small>Administration</small></span>
            <button class="sidebar-close" type="button" data-sidebar-close aria-label="Close navigation"><span aria-hidden="true">&times;</span></button>
        </div>
        <nav class="sidebar-nav" aria-label="Primary admin navigation">
            <p class="nav-label">Workspace</p>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('dashboard.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#8962;</span><span>Dashboard</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('users.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9817;</span><span>Users</span></a>
            <a class="nav-item is-active" href="<?= htmlspecialchars(adminUrl('analytics.php'), ENT_QUOTES, 'UTF-8') ?>" aria-current="page"><span class="nav-icon" aria-hidden="true">&#8961;</span><span>Analytics</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('announcements.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9671;</span><span>Announcements</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('content.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9644;</span><span>Content</span></a>
            <?php if (adminIsSuperAdmin($admin)): ?>
                <a class="nav-item" href="<?= htmlspecialchars(adminUrl('admins.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9881;</span><span>Admin Management</span></a>
            <?php endif; ?>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('reports.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9645;</span><span>Reports</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('profile.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9787;</span><span>Profile</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('account_security.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9919;</span><span>Account Security</span></a>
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

        <main class="dashboard-main analytics-main" id="main-content">
            <section class="admin-page-header analytics-hero" aria-labelledby="analytics-heading">
                <div>
                    <p class="eyebrow">Aggregate insights</p>
                    <h1 id="analytics-heading">Journal activity and recorded emotions</h1>
                    <p>Review privacy-preserving totals and trends without accessing individual student journals.</p>
                </div>
            </section>

            <section class="admin-toolbar analytics-filter-card" aria-labelledby="period-heading">
                <div class="admin-toolbar-heading analytics-filter-heading">
                    <div><p class="eyebrow">Reporting period</p><h2 id="period-heading">Choose a date range</h2></div>
                    <p><span aria-hidden="true">&#128197;</span> <?= htmlspecialchars((new DateTimeImmutable($analytics['period_start']))->format('M j, Y'), ENT_QUOTES, 'UTF-8') ?> &ndash; <?= htmlspecialchars((new DateTimeImmutable($analytics['period_end']))->format('M j, Y'), ENT_QUOTES, 'UTF-8') ?></p>
                </div>
                <form class="analytics-filter-form" method="GET" action="<?= htmlspecialchars(adminUrl('analytics.php'), ENT_QUOTES, 'UTF-8') ?>">
                    <div class="analytics-filter-field">
                        <label for="analytics-period">Reporting period</label>
                        <select id="analytics-period" name="period">
                            <?php foreach ($periods as $value => $label): ?>
                                <option value="<?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?>" <?= $selectedPeriod === $value ? 'selected' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit">Apply period</button>
                </form>
            </section>

            <section class="analytics-stats" aria-label="Analytics summary">
                <?php
                $summaryCards = [
                    ['Total Students', $analytics['total_students'], 'All time', 'all-time', '&#9817;', null],
                    ['Total Journals', $analytics['total_journals'], 'All time', 'all-time', '&#9644;', null],
                    ['Journals Today', $analytics['journals_today'], 'Current calendar day', 'period', '&#9675;', null],
                    ['Journals in Selected Period', $analytics['journals_in_period'], $analytics['period_label'], 'period', '&#9638;', $analytics['activity_reconstruction_protected'] ? $reconstructionPrivacyMessage : $privacyMessage],
                    ['Average Entries per Day', $analytics['average_journals_per_day'] === null ? null : number_format((float)$analytics['average_journals_per_day'], 2), 'Includes zero-activity days', 'period', '&#8764;', $analytics['activity_reconstruction_protected'] ? $reconstructionPrivacyMessage : $privacyMessage],
                ];
                if ($analytics['emotions']['is_complete_distribution']) {
                    $summaryCards[] = ['Dominant Recorded Emotion', $analytics['emotions']['dominant_emotion'] ?? 'No data', $analytics['period_label'], 'period', '&#9825;', null];
                } elseif ($analytics['emotions']['has_withheld_categories'] && $emotionBuckets !== []) {
                    $summaryCards[] = ['Top Displayed Emotion', $analytics['emotions']['most_frequent_displayed_emotion'] ?? 'No single most frequent displayed emotion', 'Among privacy-qualified displayed categories', 'period', '&#9825;', null];
                }
                foreach ($summaryCards as $index => [$label, $value, $note, $scope, $icon, $suppressionNote]):
                ?>
                    <article class="analytics-stat analytics-stat--<?= $scope ?>" style="--card-order: <?= $index ?>">
                        <span class="analytics-stat-icon" aria-hidden="true"><?= $icon ?></span>
                        <div><p><?= htmlspecialchars((string)$label, ENT_QUOTES, 'UTF-8') ?></p><strong><?= htmlspecialchars($value === null ? 'Not shown' : (string)$value, ENT_QUOTES, 'UTF-8') ?></strong><small><?= htmlspecialchars($value === null ? ($suppressionNote ?? $privacyMessage) : (string)$note, ENT_QUOTES, 'UTF-8') ?></small></div>
                    </article>
                <?php endforeach; ?>
            </section>

            <div class="analytics-grid">
                <section class="dashboard-card admin-panel analytics-emotion-card" aria-labelledby="analytics-emotions-heading">
                    <header class="card-header"><div><p class="eyebrow">Selected period</p><h2 id="analytics-emotions-heading">Aggregate Emotion Distribution</h2></div><span class="aggregate-badge">Aggregate only</span></header>
                    <?php if ($emotionBuckets === []): ?>
                    <p class="analytics-comparable" role="note"><?= htmlspecialchars($analytics['emotions']['has_withheld_categories'] ? $emotionWithholdingMessage : 'No recorded emotion data.', ENT_QUOTES, 'UTF-8') ?></p>
                    <?php else: ?>
                    <div class="analytics-emotions" role="list" aria-label="Privacy-qualified aggregate emotion counts">
                    <?php foreach ($emotionBuckets as $emotion => $values):
                        $count = $values['count'];
                        $emotionClass = $emotionClassNames[$emotion] ?? 'neutral';
                        $width = ((int)$count / $maxEmotionCount) * 100;
                    ?>
                        <div class="analytics-emotion-row" role="listitem">
                            <div class="analytics-emotion-label"><span class="analytics-emotion-dot analytics-emotion-dot--<?= $emotionClass ?>" aria-hidden="true"></span><span><?= htmlspecialchars($emotion, ENT_QUOTES, 'UTF-8') ?></span></div>
                            <strong><?= (int)$count ?></strong>
                            <div class="analytics-emotion-track" aria-hidden="true"><span class="analytics-emotion-fill analytics-emotion-fill--<?= $emotionClass ?>" style="--bar-size: <?= number_format($width, 2, '.', '') ?>%"></span></div>
                        </div>
                    <?php endforeach; ?>
                    </div>
                    <?php if ($analytics['emotions']['is_complete_distribution']): ?>
                    <p class="analytics-comparable">Comparable journal emotions: <strong><?= (int)$analytics['emotions']['comparable_emotion_total'] ?></strong></p>
                    <?php elseif ($analytics['emotions']['has_withheld_categories']): ?>
                    <p class="analytics-comparable" role="note"><?= htmlspecialchars($emotionWithholdingMessage, ENT_QUOTES, 'UTF-8') ?></p>
                    <?php endif; ?>
                    <?php endif; ?>
                </section>

                <section class="dashboard-card admin-panel analytics-activity-card" aria-labelledby="analytics-activity-heading">
                    <header class="card-header"><div><p class="eyebrow">Selected period</p><h2 id="analytics-activity-heading">Journal Activity</h2></div><span class="period-badge"><?= htmlspecialchars($analytics['period_label'], ENT_QUOTES, 'UTF-8') ?></span></header>
                    <p class="analytics-chart-intro">Daily aggregate journal counts. Zero-activity dates remain visible.</p>
                    <div class="analytics-activity analytics-activity--<?= htmlspecialchars($selectedPeriod, ENT_QUOTES, 'UTF-8') ?>" role="list" aria-label="Daily aggregate journal activity">
                    <?php foreach ($analytics['activity_trend'] as $activity):
                        $date = new DateTimeImmutable($activity['date']);
                        $height = $activity['count'] === null ? 0 : ((int)$activity['count'] / $maxActivityCount) * 100;
                        $activityLabel = $activity['count'] === null
                            ? $privacyMessage
                            : (int)$activity['count'] . ' journal entries';
                    ?>
                        <div class="analytics-day" role="listitem" aria-label="<?= htmlspecialchars($date->format('F j, Y') . ': ' . $activityLabel, ENT_QUOTES, 'UTF-8') ?>">
                            <strong><?= $activity['count'] === null ? 'Not shown' : (int)$activity['count'] ?></strong>
                            <div class="analytics-day-track" aria-hidden="true"><span style="--bar-size: <?= number_format($height, 2, '.', '') ?>%"></span></div>
                            <time datetime="<?= htmlspecialchars($activity['date'], ENT_QUOTES, 'UTF-8') ?>"><span><?= htmlspecialchars($date->format('M'), ENT_QUOTES, 'UTF-8') ?></span><?= htmlspecialchars($date->format('j'), ENT_QUOTES, 'UTF-8') ?></time>
                        </div>
                    <?php endforeach; ?>
                    </div>
                </section>
            </div>

            <section class="analytics-methodology" aria-label="Analytics privacy and methodology">
                <span aria-hidden="true">&#9672;</span>
                <p><strong>Privacy and methodology</strong> Analytics are aggregate, non-diagnostic summaries and do not provide access to individual journal entries. Sensitive values for groups smaller than five are not shown. Daily averages include zero-activity calendar days.</p>
            </section>

            <footer class="dashboard-footer"><p>MindCheck Admin &middot; Aggregate insights designed with student privacy in mind.</p></footer>
        </main>
    </div>
</div>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/dashboard.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
