<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth_bootstrap.php';
require_once __DIR__ . '/includes/announcements.php';

$requestedPage = normalizeStudentAnnouncementsPage($_GET['page'] ?? 1);
$announcementList = fetchPublishedStudentAnnouncements($conn, $requestedPage);

function studentAnnouncementsPageUrl(int $page): string
{
    return 'announcements.php?' . http_build_query(['page' => $page]);
}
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
    <title>Announcements | MindCheck</title>
    <link rel="stylesheet" href="../assets/css/announcements.css">
    <link rel="stylesheet" href="../assets/css/student-navbar.css">
</head>
<body class="student-announcements-page">
<?php
$studentNavActive = "announcements";
$studentNavAuthBase = "";
$studentNavRootBase = "../";
require __DIR__ . "/includes/student_navbar.php";
?>

<main class="announcements-container">
    <header class="announcements-hero">
        <div>
            <p class="announcements-eyebrow">Community updates</p>
            <h1>Announcements</h1>
            <p>Stay informed about wellness programs, guidance activities, workshops, and school events.</p>
        </div>
    </header>

    <?php if ($announcementList['total'] === 0): ?>
        <section class="announcements-empty" role="status" aria-labelledby="no-announcements-heading">
            <span class="announcements-empty-icon" aria-hidden="true">&#128226;</span>
            <h2 id="no-announcements-heading">No announcements are available right now.</h2>
            <p>Check back later for new MindCheck community updates.</p>
        </section>
    <?php else: ?>
        <section class="announcements-section" aria-labelledby="published-announcements-heading">
            <header class="announcements-section-header">
                <div>
                    <p class="announcements-eyebrow">Latest information</p>
                    <h2 id="published-announcements-heading">Published announcements</h2>
                </div>
                <span class="announcements-count">
                    <?= $announcementList['total'] ?> <?= $announcementList['total'] === 1 ? 'announcement' : 'announcements' ?>
                </span>
            </header>

            <p class="announcements-results">
                Showing <strong><?= $announcementList['first_result'] ?>&ndash;<?= $announcementList['last_result'] ?></strong>
                of <strong><?= $announcementList['total'] ?></strong> announcements.
            </p>

            <div class="announcement-list">
            <?php foreach ($announcementList['announcements'] as $index => $announcement): ?>
                <article class="announcement-card" style="--announcement-order: <?= $index ?>">
                    <span class="announcement-card-icon" aria-hidden="true">&#128226;</span>
                    <div class="announcement-card-content">
                    <header class="announcement-card-header">
                        <h3><?= htmlspecialchars($announcement['title'], ENT_QUOTES, 'UTF-8') ?></h3>
                        <p class="announcement-date">
                            <span>Published</span>
                            <time datetime="<?= htmlspecialchars((new DateTimeImmutable($announcement['published_at']))->format('Y-m-d\TH:i:s'), ENT_QUOTES, 'UTF-8') ?>">
                                <?= htmlspecialchars((new DateTimeImmutable($announcement['published_at']))->format('M j, Y'), ENT_QUOTES, 'UTF-8') ?>
                            </time>
                        </p>
                    </header>
                    <p class="announcement-body"><?= nl2br(htmlspecialchars($announcement['content'], ENT_QUOTES, 'UTF-8'), false) ?></p>
                    </div>
                </article>
            <?php endforeach; ?>
            </div>
        </section>

        <?php if ($announcementList['total_pages'] > 1): ?>
            <nav class="announcements-pagination" aria-label="Announcement pages">
                <?php if ($announcementList['page'] > 1): ?>
                    <a class="announcement-page-link" href="<?= htmlspecialchars(studentAnnouncementsPageUrl($announcementList['page'] - 1), ENT_QUOTES, 'UTF-8') ?>">Previous</a>
                <?php endif; ?>
                <span class="announcement-page-status">Page <?= $announcementList['page'] ?> of <?= $announcementList['total_pages'] ?></span>
                <?php if ($announcementList['page'] < $announcementList['total_pages']): ?>
                    <a class="announcement-page-link" href="<?= htmlspecialchars(studentAnnouncementsPageUrl($announcementList['page'] + 1), ENT_QUOTES, 'UTF-8') ?>">Next</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>

    <footer class="announcements-footer">
        <p>MindCheck &middot; Supporting a caring and informed school community.</p>
    </footer>
</main>
<script src="../assets/js/student-navbar.js"></script>
</body>
</html>
