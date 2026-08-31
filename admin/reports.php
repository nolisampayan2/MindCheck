<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth_bootstrap.php';
require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_reports.php';

$csrfToken = adminCsrfToken();
try {
    $range = normalizeAdminReportRange($conn, $_GET);
    if (!$range['valid']) {
        http_response_code(422);
    }
    $report = $range['valid'] ? fetchAdminReport($conn, $range) : null;
} catch (Throwable $exception) {
    http_response_code(500);
    exit('The aggregate report could not be loaded.');
}
$periods = adminReportPeriods();
$emotionClassNames = [
    'Happy' => 'happy',
    'Sad' => 'sad',
    'Anxious' => 'anxious',
    'Angry' => 'angry',
    'Calm' => 'calm',
    'Neutral' => 'neutral',
];
$adminName = (string)$admin['full_name'];
$adminInitial = mb_strtoupper(mb_substr($adminName, 0, 1, 'UTF-8'), 'UTF-8');
$appBasePath = dirname(adminUrl());
$privacyMessage = adminAggregateSuppressionMessage();
$reconstructionPrivacyMessage = adminReconstructionProtectionMessage();
$emotionWithholdingMessage = adminEmotionWithholdingMessage();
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
    <title>Reports | MindCheck Admin</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/dashboard.css', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/reports.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="admin-reports-page">
<a class="skip-link" href="#main-content">Skip to reports</a>
<div class="admin-shell">
    <div class="sidebar-backdrop" data-sidebar-backdrop hidden></div>
    <aside class="admin-sidebar" id="admin-sidebar" aria-label="Admin navigation">
        <div class="sidebar-brand"><img class="brand-mark" src="../assets/favicon/android-chrome-192x192.png" alt=""><span><strong>MindCheck</strong><small>Administration</small></span><button class="sidebar-close" type="button" data-sidebar-close aria-label="Close navigation"><span aria-hidden="true">&times;</span></button></div>
        <nav class="sidebar-nav" aria-label="Primary admin navigation">
            <p class="nav-label">Workspace</p>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('dashboard.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#8962;</span><span>Dashboard</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('users.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9817;</span><span>Users</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('analytics.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#8961;</span><span>Analytics</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('announcements.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9671;</span><span>Announcements</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('content.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9636;</span><span>Content</span></a>
            <?php if (adminIsSuperAdmin($admin)): ?><a class="nav-item" href="<?= htmlspecialchars(adminUrl('admins.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9881;</span><span>Admin Management</span></a><?php endif; ?>
            <a class="nav-item is-active" href="<?= htmlspecialchars(adminUrl('reports.php'), ENT_QUOTES, 'UTF-8') ?>" aria-current="page"><span class="nav-icon" aria-hidden="true">&#9637;</span><span>Reports</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('profile.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9787;</span><span>Profile</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('account_security.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9919;</span><span>Account Security</span></a>
        </nav>
        <div class="sidebar-footer"><div class="privacy-note"><span aria-hidden="true">&#9672;</span><p><strong>Privacy protected</strong><small>Aggregate data only</small></p></div></div>
    </aside>

    <div class="admin-workspace">
        <header class="admin-header report-screen-only">
            <button class="menu-toggle" type="button" data-sidebar-toggle aria-controls="admin-sidebar" aria-expanded="false"><span class="menu-lines" aria-hidden="true"></span><span class="sr-only">Open navigation</span></button>
            <div class="header-title"><p>Administration</p><strong>Reports</strong></div>
            <div class="admin-identity"><span class="admin-avatar" aria-hidden="true"><?= htmlspecialchars($adminInitial, ENT_QUOTES, 'UTF-8') ?></span><span class="admin-details"><strong><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></strong><small><?= adminIsSuperAdmin($admin) ? 'Super Admin' : 'Administrator' ?></small></span><form method="POST" action="<?= htmlspecialchars(adminUrl('logout.php'), ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><button class="logout-button" type="submit" aria-label="Log out of MindCheck Admin">Log out</button></form></div>
        </header>

        <main class="dashboard-main reports-main" id="main-content">
            <section class="admin-page-header reports-hero" aria-labelledby="reports-heading"><div><p class="eyebrow">Institutional overview</p><h1 id="reports-heading">Aggregate Reports</h1><p>Privacy-preserving activity and participation summaries without access to individual student journals.</p></div><div class="admin-page-actions"><span class="reports-privacy-badge">Aggregate only</span></div></section>

            <section class="admin-toolbar reports-filter-card report-screen-only" aria-labelledby="reports-filter-heading">
                <header class="admin-toolbar-heading"><div><p class="eyebrow">Reporting period</p><h2 id="reports-filter-heading">Choose a date range</h2></div><?php if ($report !== null): ?><p><?= htmlspecialchars($report['period']['label'], ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?></header>
                <?php if ($range['errors'] !== []): ?><div class="reports-errors" role="alert"><strong>Correct the report filters:</strong><ul><?php foreach ($range['errors'] as $error): ?><li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li><?php endforeach; ?></ul></div><?php endif; ?>
                <form class="reports-filter-form" method="GET" action="<?= htmlspecialchars(adminUrl('reports.php'), ENT_QUOTES, 'UTF-8') ?>">
                    <div><label for="report-period">Reporting period</label><select id="report-period" name="period" <?= isset($range['errors']['period']) ? 'aria-invalid="true"' : '' ?>><?php foreach ($periods as $value => $label): ?><option value="<?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?>" <?= $range['period'] === $value ? 'selected' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
                    <div><label for="report-start">Custom start</label><input id="report-start" name="start_date" type="date" value="<?= htmlspecialchars($range['start_input'], ENT_QUOTES, 'UTF-8') ?>" <?= isset($range['errors']['start_date'], $range['errors']['date_range']) ? 'aria-invalid="true"' : '' ?>></div>
                    <div><label for="report-end">Custom end</label><input id="report-end" name="end_date" type="date" value="<?= htmlspecialchars($range['end_input'], ENT_QUOTES, 'UTF-8') ?>" <?= isset($range['errors']['end_date'], $range['errors']['date_range']) ? 'aria-invalid="true"' : '' ?>></div>
                    <button type="submit">Apply period</button>
                </form>
                <p class="reports-filter-help">Custom ranges include both selected dates and may cover up to 366 days.</p>
            </section>

            <?php if ($report !== null): ?>
                <div class="reports-print-heading"><p>MindCheck</p><h1>Aggregate Institutional Report</h1><p><?= htmlspecialchars($report['period']['label'], ENT_QUOTES, 'UTF-8') ?> &middot; Generated <?= htmlspecialchars((new DateTimeImmutable($report['generated_at']))->format('M j, Y g:i A'), ENT_QUOTES, 'UTF-8') ?></p></div>

                <div class="reports-actions admin-page-actions report-screen-only">
                    <form method="POST" action="<?= htmlspecialchars(adminUrl('report_export.php'), ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="period" value="<?= htmlspecialchars($range['period'], ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="start_date" value="<?= htmlspecialchars($range['start_input'], ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="end_date" value="<?= htmlspecialchars($range['end_input'], ENT_QUOTES, 'UTF-8') ?>"><button type="submit">Export CSV</button></form>
                    <button type="button" data-print-report>Print / Save as PDF</button>
                </div>

                <section class="report-section" aria-labelledby="summary-heading"><header class="report-section-heading"><div><p class="eyebrow">Overall System Summary</p><h2 id="summary-heading">Reporting overview</h2></div><span class="reports-period-badge"><?= htmlspecialchars($report['period']['label'], ENT_QUOTES, 'UTF-8') ?></span></header><div class="reports-summary-grid">
                    <?php $summaryCards = [
                        ['Registered Students', $report['overall']['eligible_students'] ?? 'Not shown', $report['overall']['eligible_students'] === null ? $reconstructionPrivacyMessage : 'Registered by period end'],
                        ['New Registrations', $report['overall']['new_registrations'] ?? 'Not shown', $report['overall']['new_registrations'] === null ? $privacyMessage : 'During selected period'],
                        ['Journal Entries', $report['overall']['journal_count'] ?? 'Not shown', $report['overall']['journal_count'] === null ? ($report['activity']['reconstruction_protected'] ? $reconstructionPrivacyMessage : $privacyMessage) : 'Aggregate total'],
                        ['Active Participants', $report['participation']['suppressed'] ? 'Not shown' : $report['participation']['active_participants'], $report['participation']['suppressed'] ? $privacyMessage : 'Distinct students'],
                        ['Average per Day', $report['overall']['average_per_day'] === null ? 'Not shown' : number_format($report['overall']['average_per_day'], 2), $report['overall']['average_per_day'] === null ? ($report['activity']['reconstruction_protected'] ? $reconstructionPrivacyMessage : $privacyMessage) : 'Includes zero-activity days'],
                    ]; if ($report['emotions']['is_complete_distribution']) { $summaryCards[] = ['Dominant Emotion', $report['overall']['dominant_emotion'] ?? 'No data', 'Aggregate category']; } elseif ($report['emotions']['has_withheld_categories'] && $report['emotions']['displayable_buckets'] !== []) { $summaryCards[] = ['Top Displayed Emotion', $report['emotions']['most_frequent_displayed_emotion'] ?? 'No single most frequent displayed emotion', 'Among privacy-qualified displayed categories']; } foreach ($summaryCards as [$label, $value, $note]): ?>
                        <article class="report-stat"><p><?= htmlspecialchars((string)$label, ENT_QUOTES, 'UTF-8') ?></p><strong><?= htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') ?></strong><small><?= htmlspecialchars((string)$note, ENT_QUOTES, 'UTF-8') ?></small></article>
                    <?php endforeach; ?>
                </div></section>

                <section class="report-section" aria-labelledby="activity-heading"><header class="report-section-heading"><div><p class="eyebrow">Journal Activity</p><h2 id="activity-heading">Daily aggregate entries</h2></div><span class="reports-aggregate-badge"><?= $report['overall']['journal_count'] === null ? 'Not shown' : (int)$report['overall']['journal_count'] . ' total' ?></span></header><div class="reports-inline-metrics"><p><strong><?= $report['overall']['average_per_day'] === null ? 'Not shown' : number_format($report['overall']['average_per_day'], 2) ?></strong><span><?= $report['overall']['average_per_day'] === null ? htmlspecialchars($report['activity']['reconstruction_protected'] ? $reconstructionPrivacyMessage : $privacyMessage, ENT_QUOTES, 'UTF-8') : 'Average per day' ?></span></p><p><strong><?= $report['activity']['peak_count'] === null ? 'Not shown' : (int)$report['activity']['peak_count'] ?></strong><span><?= $report['activity']['peak_count'] === null ? htmlspecialchars($reconstructionPrivacyMessage, ENT_QUOTES, 'UTF-8') : 'Peak visible count' . ($report['activity']['peak_date'] !== null ? ' on ' . htmlspecialchars((new DateTimeImmutable($report['activity']['peak_date']))->format('M j, Y'), ENT_QUOTES, 'UTF-8') : '') ?></span></p></div><div class="reports-table-wrap" tabindex="0" aria-label="Scrollable daily journal activity"><table class="reports-table"><thead><tr><th scope="col">Date</th><th scope="col">Journal entries</th></tr></thead><tbody><?php foreach ($report['activity']['daily'] as $day): ?><tr><td><time datetime="<?= htmlspecialchars($day['date'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((new DateTimeImmutable($day['date']))->format('M j, Y'), ENT_QUOTES, 'UTF-8') ?></time></td><td><?= $day['count'] === null ? htmlspecialchars($privacyMessage, ENT_QUOTES, 'UTF-8') : (int)$day['count'] ?></td></tr><?php endforeach; ?></tbody></table></div></section>

                <section class="report-section" aria-labelledby="emotions-heading"><header class="report-section-heading"><div><p class="eyebrow">Emotional Distribution</p><h2 id="emotions-heading">Aggregate recorded emotions</h2></div><span class="reports-aggregate-badge">Privacy threshold: <?= (int)$report['privacy_threshold'] ?></span></header><?php if ($report['emotions']['displayable_buckets'] === []): ?><div class="reports-suppressed" role="note"><strong><?= $report['emotions']['has_withheld_categories'] ? 'Additional categories withheld' : 'No recorded emotion data' ?></strong><?php if ($report['emotions']['has_withheld_categories']): ?><p><?= htmlspecialchars($emotionWithholdingMessage, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?></div><?php else: ?><?php if ($report['emotions']['is_complete_distribution']): ?><p class="reports-section-intro">Comparable emotion records: <strong><?= (int)$report['emotions']['comparable_emotion_total'] ?></strong>. Dominant category: <strong><?= htmlspecialchars($report['emotions']['dominant_emotion'] ?? 'No data', ENT_QUOTES, 'UTF-8') ?></strong>.</p><?php endif; ?><div class="reports-emotion-list"><?php foreach ($report['emotions']['displayable_buckets'] as $emotion => $values): ?><div><span><?= htmlspecialchars($emotion, ENT_QUOTES, 'UTF-8') ?></span><span class="reports-emotion-track" aria-hidden="true"><i class="reports-emotion-fill reports-emotion-fill--<?= $emotionClassNames[$emotion] ?? 'neutral' ?>" style="--report-bar: <?= number_format($report['emotions']['is_complete_distribution'] ? (float)$values['percentage'] : ((int)$values['count'] / max(1, ...array_column($report['emotions']['displayable_buckets'], 'count')) * 100), 2, '.', '') ?>%"></i></span><strong><?= (int)$values['count'] ?><?php if ($report['emotions']['is_complete_distribution']): ?> <small>(<?= number_format((float)$values['percentage'], 1) ?>%)</small><?php endif; ?></strong></div><?php endforeach; ?></div><?php if ($report['emotions']['has_withheld_categories']): ?><div class="reports-suppressed" role="note"><strong>Additional categories withheld</strong><p><?= htmlspecialchars($emotionWithholdingMessage, ENT_QUOTES, 'UTF-8') ?></p></div><?php endif; ?><?php endif; ?></section>

                <section class="report-section" aria-labelledby="participation-heading"><header class="report-section-heading"><div><p class="eyebrow">Student Participation</p><h2 id="participation-heading">Aggregate participation</h2></div><span class="reports-aggregate-badge">Distinct participants</span></header><div class="reports-participation-grid"><article><span>Eligible registered students</span><strong>Not shown</strong><small><?= htmlspecialchars($reconstructionPrivacyMessage, ENT_QUOTES, 'UTF-8') ?></small></article><article><span>New registrations</span><strong><?= $report['participation']['new_registrations'] === null ? 'Not shown' : (int)$report['participation']['new_registrations'] ?></strong><?php if ($report['participation']['new_registrations'] === null): ?><small><?= htmlspecialchars($privacyMessage, ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?></article><?php if ($report['participation']['suppressed']): ?><div class="reports-suppressed reports-suppressed--grid" role="note"><strong>Participation metrics not shown</strong><p><?= htmlspecialchars($privacyMessage, ENT_QUOTES, 'UTF-8') ?></p></div><?php else: ?><article><span>Active participants</span><strong><?= (int)$report['participation']['active_participants'] ?></strong></article><article><span>Participation rate</span><strong>Not shown</strong><small><?= htmlspecialchars($reconstructionPrivacyMessage, ENT_QUOTES, 'UTF-8') ?></small></article><article><span>Journals per participant</span><strong><?= number_format((float)$report['participation']['journals_per_participant'], 2) ?></strong></article><?php endif; ?></div></section>

                <aside class="reports-methodology" aria-label="Report privacy methodology"><span aria-hidden="true">&#9672;</span><p><strong>Privacy-preserving methodology</strong> This report contains institution-level aggregates only. Sensitive activity, registration, emotion, and participation values for groups smaller than five are not shown. It contains no journal text or student-identifying records.</p></aside>
            <?php endif; ?>
        </main>
    </div>
</div>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/dashboard.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/reports.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
