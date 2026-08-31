<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth_bootstrap.php';
require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_analytics.php';

$csrfToken = adminCsrfToken();
$analytics = fetchAdminDashboardAnalytics($conn);
$emotionBuckets = $analytics['emotions']['displayable_buckets'];
$maxEmotionCount = max(1, ...array_column($emotionBuckets, 'count'));
$activityCounts = array_values(array_filter(
    array_column($analytics['activity_trend'], 'count'),
    'is_int'
));
$maxActivityCount = max(1, ...$activityCounts);
$privacyMessage = adminAggregateSuppressionMessage();
$reconstructionPrivacyMessage = adminReconstructionProtectionMessage();
$emotionWithholdingMessage = adminEmotionWithholdingMessage();
$adminName = (string)$_SESSION['admin_name'];
$adminInitial = mb_strtoupper(mb_substr($adminName, 0, 1, 'UTF-8'), 'UTF-8');
$appBasePath = dirname(adminUrl());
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
    <title>Admin Dashboard | MindCheck</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/dashboard.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body>
<a class="skip-link" href="#main-content">Skip to dashboard content</a>

<div class="admin-shell">
    <div class="sidebar-backdrop" data-sidebar-backdrop hidden></div>

    <aside class="admin-sidebar" id="admin-sidebar" aria-label="Admin navigation">
        <div class="sidebar-brand">
            <img class="brand-mark" src="../assets/favicon/android-chrome-192x192.png" alt="">
            <span>
                <strong>MindCheck</strong>
                <small>Administration</small>
            </span>
            <button class="sidebar-close" type="button" data-sidebar-close aria-label="Close navigation">
                <span aria-hidden="true">×</span>
            </button>
        </div>

        <nav class="sidebar-nav" aria-label="Primary admin navigation">
            <p class="nav-label">Workspace</p>
            <a class="nav-item is-active" href="<?= htmlspecialchars(adminUrl('dashboard.php'), ENT_QUOTES, 'UTF-8') ?>" aria-current="page">
                <span class="nav-icon" aria-hidden="true">⌂</span><span>Dashboard</span>
            </a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('users.php'), ENT_QUOTES, 'UTF-8') ?>">
                <span class="nav-icon" aria-hidden="true">♙</span><span>Users</span>
            </a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('analytics.php'), ENT_QUOTES, 'UTF-8') ?>">
                <span class="nav-icon" aria-hidden="true">⌁</span><span>Analytics</span>
            </a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('announcements.php'), ENT_QUOTES, 'UTF-8') ?>">
                <span class="nav-icon" aria-hidden="true">◇</span><span>Announcements</span>
            </a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('content.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">▤</span><span>Content</span></a>
            <?php if (adminIsSuperAdmin($admin)): ?>
                <a class="nav-item" href="<?= htmlspecialchars(adminUrl('admins.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9881;</span><span>Admin Management</span></a>
            <?php endif; ?>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('reports.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">▥</span><span>Reports</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('profile.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9787;</span><span>Profile</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('account_security.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9919;</span><span>Account Security</span></a>
        </nav>

        <div class="sidebar-footer">
            <div class="privacy-note">
                <span aria-hidden="true">◈</span>
                <p><strong>Privacy protected</strong><small>Aggregate data only</small></p>
            </div>
        </div>
    </aside>

    <div class="admin-workspace">
        <header class="admin-header">
            <button class="menu-toggle" type="button" data-sidebar-toggle aria-controls="admin-sidebar" aria-expanded="false">
                <span class="menu-lines" aria-hidden="true"></span>
                <span class="sr-only">Open navigation</span>
            </button>

            <div class="header-title">
                <p>Administration</p>
                <strong>Dashboard</strong>
            </div>

            <div class="admin-identity">
                <span class="admin-avatar" aria-hidden="true"><?= htmlspecialchars($adminInitial, ENT_QUOTES, 'UTF-8') ?></span>
                <span class="admin-details">
                    <strong><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></strong>
                    <small>Administrator</small>
                </span>
                <form method="POST" action="<?= htmlspecialchars(adminUrl('logout.php'), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <button class="logout-button" type="submit" aria-label="Log out of MindCheck Admin">Log out</button>
                </form>
            </div>
        </header>

        <main class="dashboard-main" id="main-content">
            <section class="dashboard-page-intro" aria-labelledby="dashboard-heading">
                <div>
                    <p class="eyebrow">MindCheck overview</p>
                    <h1 id="dashboard-heading">A calm view of your community</h1>
                    <p>Monitor student participation and overall emotional patterns through privacy-preserving aggregates.</p>
                </div>
            </section>

            <section class="dashboard-overview-strip" aria-label="Dashboard summary">
                <?php
                $statCards = [
                    ['label' => 'Total Students', 'value' => $analytics['total_students'], 'note' => 'Registered accounts', 'icon' => '♙', 'tone' => 'sage'],
                    ['label' => 'Total Journals', 'value' => $analytics['total_journals'], 'note' => 'All journal entries', 'icon' => '▤', 'tone' => 'clay'],
                    ['label' => 'This Week', 'value' => $analytics['journals_this_week'], 'note' => 'Calendar week', 'suppression_note' => $analytics['journals_this_week_reconstruction_protected'] ? $reconstructionPrivacyMessage : $privacyMessage, 'icon' => '◷', 'tone' => 'gold'],
                    ['label' => 'This Month', 'value' => $analytics['journals_this_month'], 'note' => 'Calendar month', 'suppression_note' => $analytics['journals_this_month_reconstruction_protected'] ? $reconstructionPrivacyMessage : $privacyMessage, 'icon' => '□', 'tone' => 'blue'],
                ];
                foreach ($statCards as $index => $card):
                ?>
                    <article class="dashboard-overview-metric" style="--card-order: <?= $index ?>">
                        <span class="stat-icon stat-icon--<?= $card['tone'] ?>" aria-hidden="true"><?= $card['icon'] ?></span>
                        <div>
                            <p><?= htmlspecialchars($card['label'], ENT_QUOTES, 'UTF-8') ?></p>
                            <strong><?= $card['value'] === null ? 'Not shown' : (int)$card['value'] ?></strong>
                            <small><?= htmlspecialchars($card['value'] === null ? ($card['suppression_note'] ?? $privacyMessage) : $card['note'], ENT_QUOTES, 'UTF-8') ?></small>
                        </div>
                    </article>
                <?php endforeach; ?>

                <?php if ($analytics['emotions']['is_complete_distribution']): ?>
                <article class="dashboard-overview-metric dashboard-overview-metric--emotion" style="--card-order: 4">
                    <span class="stat-icon stat-icon--rose" aria-hidden="true">♡</span>
                    <div>
                        <p>Dominant Emotion</p>
                        <strong class="emotion-name"><?= htmlspecialchars($analytics['emotions']['dominant_emotion'] ?? 'No data', ENT_QUOTES, 'UTF-8') ?></strong>
                        <small>Across all journals</small>
                    </div>
                </article>
                <?php elseif ($analytics['emotions']['has_withheld_categories'] && $emotionBuckets !== []): ?>
                <article class="dashboard-overview-metric dashboard-overview-metric--emotion" style="--card-order: 4">
                    <span class="stat-icon stat-icon--rose" aria-hidden="true">♡</span>
                    <div>
                        <p>Top Displayed Emotion</p>
                        <strong class="emotion-name"><?= htmlspecialchars($analytics['emotions']['most_frequent_displayed_emotion'] ?? 'No single most frequent displayed emotion', ENT_QUOTES, 'UTF-8') ?></strong>
                        <small>Among privacy-qualified displayed categories</small>
                    </div>
                </article>
                <?php endif; ?>
            </section>

            <div class="dashboard-analysis-grid">
                <section class="dashboard-analysis-panel emotion-card" aria-labelledby="emotion-distribution-heading">
                    <header class="dashboard-analysis-header">
                        <div>
                            <p class="eyebrow">Community pulse</p>
                            <h2 id="emotion-distribution-heading">Emotion Distribution</h2>
                        </div>
                        <span class="aggregate-badge">Aggregate only</span>
                    </header>

                    <?php if ($emotionBuckets === []): ?>
                        <p role="note"><?= htmlspecialchars($analytics['emotions']['has_withheld_categories'] ? $emotionWithholdingMessage : 'No recorded emotion data.', ENT_QUOTES, 'UTF-8') ?></p>
                    <?php else: ?>
                    <div class="emotion-chart" aria-label="Privacy-qualified aggregate journal emotion counts">
                        <?php foreach ($emotionBuckets as $emotion => $values):
                            $count = $values['count'];
                            $percentage = ($count / $maxEmotionCount) * 100;
                            $emotionClass = $emotionClassNames[$emotion] ?? 'neutral';
                        ?>
                            <div class="emotion-row">
                                <div class="emotion-label">
                                    <span class="emotion-dot emotion-dot--<?= $emotionClass ?>" aria-hidden="true"></span>
                                    <span><?= htmlspecialchars($emotion, ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                                <div class="emotion-track" aria-hidden="true">
                                    <span class="emotion-fill emotion-fill--<?= $emotionClass ?>" style="--bar-size: <?= number_format($percentage, 2, '.', '') ?>%"></span>
                                </div>
                                <strong><?= (int)$count ?></strong>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($analytics['emotions']['has_withheld_categories']): ?>
                        <p role="note"><?= htmlspecialchars($emotionWithholdingMessage, ENT_QUOTES, 'UTF-8') ?></p>
                    <?php endif; ?>
                    <?php endif; ?>
                </section>

                <section class="dashboard-analysis-panel activity-card" aria-labelledby="activity-trend-heading">
                    <header class="dashboard-analysis-header">
                        <div>
                            <p class="eyebrow">Recent participation</p>
                            <h2 id="activity-trend-heading">Seven-Day Journal Activity</h2>
                        </div>
                        <span class="period-badge">Last 7 days</span>
                    </header>

                    <div class="activity-chart" aria-label="Daily aggregate journal counts for the last seven days">
                        <?php foreach ($analytics['activity_trend'] as $activity):
                            $height = $activity['count'] === null ? 0 : ((int)$activity['count'] / $maxActivityCount) * 100;
                            $date = new DateTimeImmutable($activity['date']);
                        ?>
                            <div class="activity-column">
                                <span class="activity-count"><?= $activity['count'] === null ? 'Not shown' : (int)$activity['count'] ?></span>
                                <div class="activity-track" aria-hidden="true">
                                    <span class="activity-bar" style="--bar-size: <?= number_format($height, 2, '.', '') ?>%"></span>
                                </div>
                                <span class="activity-day"><?= htmlspecialchars($date->format('D'), ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="activity-date"><?= htmlspecialchars($date->format('M j'), ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            </div>

            <footer class="dashboard-footer">
                <p>MindCheck Admin · Aggregate insights designed with student privacy in mind.</p>
            </footer>
        </main>
    </div>
</div>

<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/dashboard.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
