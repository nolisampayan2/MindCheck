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
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Announcements | MindCheck</title>
</head>
<body>
<main>
    <header>
        <a href="dashboard.php">&larr; Back to Dashboard</a>
        <p>MindCheck community information</p>
        <h1>Announcements</h1>
        <p>Stay informed about wellness programs, guidance activities, workshops, and school events.</p>
    </header>

    <?php if ($announcementList['total'] === 0): ?>
        <section role="status" aria-labelledby="no-announcements-heading">
            <h2 id="no-announcements-heading">No announcements available</h2>
            <p>There are no published announcements at this time.</p>
        </section>
    <?php else: ?>
        <section aria-labelledby="published-announcements-heading">
            <h2 id="published-announcements-heading">Published announcements</h2>
            <p>
                Showing <?= $announcementList['first_result'] ?>&ndash;<?= $announcementList['last_result'] ?>
                of <?= $announcementList['total'] ?> announcements.
            </p>

            <?php foreach ($announcementList['announcements'] as $announcement): ?>
                <article>
                    <header>
                        <h3><?= htmlspecialchars($announcement['title'], ENT_QUOTES, 'UTF-8') ?></h3>
                        <p>
                            Published
                            <time datetime="<?= htmlspecialchars((new DateTimeImmutable($announcement['published_at']))->format('Y-m-d\TH:i:s'), ENT_QUOTES, 'UTF-8') ?>">
                                <?= htmlspecialchars((new DateTimeImmutable($announcement['published_at']))->format('M j, Y'), ENT_QUOTES, 'UTF-8') ?>
                            </time>
                        </p>
                    </header>
                    <p><?= nl2br(htmlspecialchars($announcement['content'], ENT_QUOTES, 'UTF-8'), false) ?></p>
                </article>
            <?php endforeach; ?>
        </section>

        <?php if ($announcementList['total_pages'] > 1): ?>
            <nav aria-label="Announcement pages">
                <?php if ($announcementList['page'] > 1): ?>
                    <a href="<?= htmlspecialchars(studentAnnouncementsPageUrl($announcementList['page'] - 1), ENT_QUOTES, 'UTF-8') ?>">Previous</a>
                <?php endif; ?>
                <span>Page <?= $announcementList['page'] ?> of <?= $announcementList['total_pages'] ?></span>
                <?php if ($announcementList['page'] < $announcementList['total_pages']): ?>
                    <a href="<?= htmlspecialchars(studentAnnouncementsPageUrl($announcementList['page'] + 1), ENT_QUOTES, 'UTF-8') ?>">Next</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
