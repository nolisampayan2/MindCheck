<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth_bootstrap.php';
require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_feedback.php';

const ADMIN_FEEDBACK_FLASH_SESSION_KEY = 'admin_feedback_flash';

$parameters = normalizeAdminFeedbackListParameters($_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidAdminCsrf($_POST['csrf_token'] ?? null);

    $feedbackId = parseAdminFeedbackId($_POST['feedback_id'] ?? null);
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    if ($feedbackId === null || !in_array($action, ['approve', 'reject'], true)) {
        http_response_code(400);
        exit('The feedback moderation request could not be completed.');
    }

    try {
        $moderationResult = moderateAdminFeedback($conn, $feedbackId, $action, (int) $admin['admin_id']);
        $_SESSION[ADMIN_FEEDBACK_FLASH_SESSION_KEY] = $moderationResult['success']
            ? ($action === 'approve' ? 'approved' : 'rejected')
            : 'stale';
    } catch (Throwable $exception) {
        error_log('MindCheck Admin feedback moderation failed.');
        $_SESSION[ADMIN_FEEDBACK_FLASH_SESSION_KEY] = 'error';
    }

    header(
        'Location: ' . adminUrl('feedback.php') . '?' . http_build_query(['status' => $parameters['status']]),
        true,
        303
    );
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Method not allowed.');
}

$flashCode = is_string($_SESSION[ADMIN_FEEDBACK_FLASH_SESSION_KEY] ?? null)
    ? $_SESSION[ADMIN_FEEDBACK_FLASH_SESSION_KEY]
    : '';
unset($_SESSION[ADMIN_FEEDBACK_FLASH_SESSION_KEY]);
$flash = [
    'approved' => ['type' => 'success', 'message' => 'The feedback was approved for future public display.'],
    'rejected' => ['type' => 'success', 'message' => 'The feedback was rejected.'],
    'stale' => ['type' => 'info', 'message' => 'The feedback changed or is no longer eligible for moderation. No action was taken.'],
    'error' => ['type' => 'error', 'message' => 'The moderation request could not be completed. Please try again.'],
][$flashCode] ?? null;

$loadError = false;
try {
    $feedbackList = fetchAdminFeedback($conn, $parameters['status'], $parameters['page']);
} catch (Throwable $exception) {
    error_log('MindCheck Admin feedback list failed.');
    $loadError = true;
    $feedbackList = [
        'feedback' => [], 'total' => 0, 'page' => 1, 'per_page' => ADMIN_FEEDBACK_PER_PAGE,
        'total_pages' => 1, 'first_result' => 0, 'last_result' => 0,
    ];
}

$csrfToken = adminCsrfToken();
$adminName = (string) $_SESSION['admin_name'];
$adminInitial = mb_strtoupper(mb_substr($adminName, 0, 1, 'UTF-8'), 'UTF-8');
$appBasePath = adminApplicationBasePath();

function adminFeedbackDate(?string $value): string
{
    return $value === null ? 'Not yet moderated' : (new DateTimeImmutable($value))->format('M j, Y g:i A');
}

function adminFeedbackPageUrl(int $page, string $status): string
{
    return adminUrl('feedback.php') . '?' . http_build_query(['status' => $status, 'page' => $page]);
}

function adminFeedbackEmptyMessage(string $status): string
{
    return match ($status) {
        'approved' => 'No approved feedback.',
        'rejected' => 'No rejected feedback.',
        'all' => 'No consented feedback to review.',
        default => 'No pending feedback to review.',
    };
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <link rel="icon" href="../assets/favicon/favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="../assets/favicon/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="../assets/favicon/favicon-16x16.png">
    <link rel="apple-touch-icon" sizes="180x180" href="../assets/favicon/apple-touch-icon.png">
    <link rel="manifest" href="../assets/favicon/site.webmanifest">
    <title>Feedback Moderation | MindCheck Admin</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/dashboard.css', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/feedback.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="admin-feedback-page">
<a class="skip-link" href="#main-content">Skip to feedback moderation</a>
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
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('journals.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9636;</span><span>Journal Monitoring</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('analytics.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#8961;</span><span>Analytics</span></a>
            <a class="nav-item is-active" href="<?= htmlspecialchars(adminUrl('feedback.php'), ENT_QUOTES, 'UTF-8') ?>" aria-current="page"><span class="nav-icon" aria-hidden="true">&#9993;</span><span>Feedback</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('announcements.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9671;</span><span>Announcements</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('content.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9644;</span><span>Content</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('testing/index.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9998;</span><span>Student Testing Mode</span></a>
            <?php if (adminIsSuperAdmin($admin)): ?>
                <a class="nav-item" href="<?= htmlspecialchars(adminUrl('admins.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9881;</span><span>Admin Management</span></a>
            <?php endif; ?>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('reports.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9637;</span><span>Reports</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('profile.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9787;</span><span>Profile</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('account_security.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9919;</span><span>Account Security</span></a>
        </nav>
        <div class="sidebar-footer"><div class="privacy-note"><span aria-hidden="true">&#9672;</span><p><strong>Privacy protected</strong><small>Consented feedback only</small></p></div></div>
    </aside>

    <div class="admin-workspace">
        <header class="admin-header">
            <button class="menu-toggle" type="button" data-sidebar-toggle aria-controls="admin-sidebar" aria-expanded="false"><span class="menu-lines" aria-hidden="true"></span><span class="sr-only">Open navigation</span></button>
            <div class="header-title"><p>Administration</p><strong>Feedback Moderation</strong></div>
            <div class="admin-identity">
                <span class="admin-avatar" aria-hidden="true"><?= htmlspecialchars($adminInitial, ENT_QUOTES, 'UTF-8') ?></span>
                <span class="admin-details"><strong><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></strong><small><?= adminIsSuperAdmin($admin) ? 'Super Admin' : 'Administrator' ?></small></span>
                <form method="POST" action="<?= htmlspecialchars(adminUrl('logout.php'), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <button class="logout-button" type="submit" aria-label="Log out of MindCheck Admin">Log out</button>
                </form>
            </div>
        </header>

        <main class="dashboard-main feedback-main" id="main-content">
            <section class="admin-page-header feedback-hero" aria-labelledby="feedback-heading">
                <div><p class="eyebrow">Public review consent</p><h1 id="feedback-heading">Feedback Moderation</h1><p>Review anonymous student feedback that has explicit consent for future public display.</p></div>
            </section>

            <?php if ($flash !== null): ?>
                <div class="feedback-notice feedback-notice--<?= htmlspecialchars($flash['type'], ENT_QUOTES, 'UTF-8') ?>" role="<?= $flash['type'] === 'error' ? 'alert' : 'status' ?>">
                    <?= htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>
            <?php if ($loadError): ?>
                <div class="feedback-notice feedback-notice--error" role="alert">Feedback could not be loaded right now. Please try again later.</div>
            <?php endif; ?>

            <nav class="feedback-filters" aria-label="Feedback moderation status">
                <?php foreach (adminFeedbackStatusFilters() as $filter): ?>
                    <a class="feedback-filter<?= $parameters['status'] === $filter ? ' is-active' : '' ?>" href="<?= htmlspecialchars(adminFeedbackPageUrl(1, $filter), ENT_QUOTES, 'UTF-8') ?>"<?= $parameters['status'] === $filter ? ' aria-current="page"' : '' ?>><?= htmlspecialchars(ucfirst($filter), ENT_QUOTES, 'UTF-8') ?></a>
                <?php endforeach; ?>
            </nav>

            <section class="dashboard-card feedback-list-panel" aria-labelledby="feedback-list-heading">
                <header class="feedback-list-header">
                    <div><p class="eyebrow">Moderation queue</p><h2 id="feedback-list-heading"><?= htmlspecialchars(ucfirst($parameters['status']), ENT_QUOTES, 'UTF-8') ?> feedback</h2></div>
                    <p><?= $feedbackList['total'] ?> <?= $feedbackList['total'] === 1 ? 'record' : 'records' ?></p>
                </header>

                <?php if (!$loadError && $feedbackList['total'] === 0): ?>
                    <div class="feedback-empty" role="status"><span aria-hidden="true">&#9993;</span><p><?= htmlspecialchars(adminFeedbackEmptyMessage($parameters['status']), ENT_QUOTES, 'UTF-8') ?></p></div>
                <?php elseif (!$loadError): ?>
                    <p class="feedback-results">Showing <strong><?= $feedbackList['first_result'] ?>&ndash;<?= $feedbackList['last_result'] ?></strong> of <strong><?= $feedbackList['total'] ?></strong>.</p>
                    <div class="feedback-cards">
                        <?php foreach ($feedbackList['feedback'] as $index => $feedback): ?>
                            <article class="feedback-card" style="--feedback-order: <?= $index ?>">
                                <header class="feedback-card-header">
                                    <div><p class="feedback-author">MindCheck Student</p><p class="feedback-rating" aria-label="Rated <?= $feedback['rating'] ?> out of 5"><span aria-hidden="true"><?= str_repeat('&#9733;', $feedback['rating']) ?><?= str_repeat('&#9734;', 5 - $feedback['rating']) ?></span></p></div>
                                    <span class="feedback-status feedback-status--<?= htmlspecialchars($feedback['moderation_status'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(ucfirst($feedback['moderation_status']), ENT_QUOTES, 'UTF-8') ?></span>
                                </header>
                                <p class="feedback-text"><?= nl2br(htmlspecialchars($feedback['feedback_text'], ENT_QUOTES, 'UTF-8')) ?></p>
                                <dl class="feedback-meta">
                                    <div><dt>Consent</dt><dd>Public display allowed</dd></div>
                                    <div><dt>Submitted</dt><dd><?= htmlspecialchars(adminFeedbackDate($feedback['created_at']), ENT_QUOTES, 'UTF-8') ?></dd></div>
                                    <div><dt>Last updated</dt><dd><?= htmlspecialchars(adminFeedbackDate($feedback['updated_at']), ENT_QUOTES, 'UTF-8') ?></dd></div>
                                    <?php if ($feedback['moderated_at'] !== null): ?><div><dt>Moderated</dt><dd><?= htmlspecialchars(adminFeedbackDate($feedback['moderated_at']), ENT_QUOTES, 'UTF-8') ?></dd></div><?php endif; ?>
                                </dl>
                                <?php if ($feedback['moderation_status'] === 'pending'): ?>
                                    <div class="feedback-actions" aria-label="Moderation actions">
                                        <form method="POST" action="<?= htmlspecialchars(adminUrl('feedback.php'), ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="feedback_id" value="<?= $feedback['feedback_id'] ?>">
                                            <input type="hidden" name="status" value="<?= htmlspecialchars($parameters['status'], ENT_QUOTES, 'UTF-8') ?>">
                                            <button class="feedback-action feedback-action--approve" type="submit" name="action" value="approve" aria-label="Approve feedback from MindCheck Student">Approve</button>
                                        </form>
                                        <form method="POST" action="<?= htmlspecialchars(adminUrl('feedback.php'), ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="feedback_id" value="<?= $feedback['feedback_id'] ?>">
                                            <input type="hidden" name="status" value="<?= htmlspecialchars($parameters['status'], ENT_QUOTES, 'UTF-8') ?>">
                                            <button class="feedback-action feedback-action--reject" type="submit" name="action" value="reject" aria-label="Reject feedback from MindCheck Student">Reject</button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($feedbackList['total_pages'] > 1): ?>
                        <nav class="feedback-pagination" aria-label="Feedback pages">
                            <?php if ($feedbackList['page'] > 1): ?><a href="<?= htmlspecialchars(adminFeedbackPageUrl($feedbackList['page'] - 1, $parameters['status']), ENT_QUOTES, 'UTF-8') ?>">Previous</a><?php endif; ?>
                            <span>Page <?= $feedbackList['page'] ?> of <?= $feedbackList['total_pages'] ?></span>
                            <?php if ($feedbackList['page'] < $feedbackList['total_pages']): ?><a href="<?= htmlspecialchars(adminFeedbackPageUrl($feedbackList['page'] + 1, $parameters['status']), ENT_QUOTES, 'UTF-8') ?>">Next</a><?php endif; ?>
                        </nav>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        </main>
    </div>
</div>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/dashboard.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
