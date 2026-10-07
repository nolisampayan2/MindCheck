<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth_bootstrap.php';
require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_users.php';

$csrfToken = adminCsrfToken();
$parameters = normalizeAdminUserListParameters($_GET);
$userList = fetchAdminUsers(
    $conn,
    $parameters['search'],
    $parameters['gender'],
    $parameters['page']
);
$adminName = (string)$_SESSION['admin_name'];
$adminInitial = mb_strtoupper(mb_substr($adminName, 0, 1, 'UTF-8'), 'UTF-8');
$appBasePath = adminApplicationBasePath();

function adminUsersPageUrl(int $page, string $search, string $gender): string
{
    return adminUrl('users.php') . '?' . http_build_query([
        'search' => $search,
        'gender' => $gender,
        'page' => $page,
    ]);
}

function adminStudentDetailUrl(int $userId, array $parameters): string
{
    return adminUrl('user.php') . '?' . http_build_query([
        'id' => $userId,
        'search' => $parameters['search'],
        'gender' => $parameters['gender'],
        'page' => $parameters['page'],
    ]);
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
    <meta name="color-scheme" content="light">
    <title>Student Accounts | MindCheck Admin</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/dashboard.css', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/users.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="admin-users-page">
<a class="skip-link" href="#main-content">Skip to student accounts</a>

<div class="admin-shell">
    <div class="sidebar-backdrop" data-sidebar-backdrop hidden></div>
    <aside class="admin-sidebar" id="admin-sidebar" aria-label="Admin navigation">
        <div class="sidebar-brand">
            <img class="brand-mark" src="../assets/favicon/android-chrome-192x192.png" alt="">
            <span><strong>MindCheck</strong><small>Administration</small></span>
            <button class="sidebar-close" type="button" data-sidebar-close aria-label="Close navigation">
                <span aria-hidden="true">×</span>
            </button>
        </div>
        <nav class="sidebar-nav" aria-label="Primary admin navigation">
            <p class="nav-label">Workspace</p>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('dashboard.php'), ENT_QUOTES, 'UTF-8') ?>">
                <span class="nav-icon" aria-hidden="true">⌂</span><span>Dashboard</span>
            </a>
            <a class="nav-item is-active" href="<?= htmlspecialchars(adminUrl('users.php'), ENT_QUOTES, 'UTF-8') ?>" aria-current="page">
                <span class="nav-icon" aria-hidden="true">♙</span><span>Users</span>
            </a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('journals.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9636;</span><span>Journal Monitoring</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('analytics.php'), ENT_QUOTES, 'UTF-8') ?>">
                <span class="nav-icon" aria-hidden="true">⌁</span><span>Analytics</span>
            </a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('feedback.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9993;</span><span>Feedback</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('announcements.php'), ENT_QUOTES, 'UTF-8') ?>">
                <span class="nav-icon" aria-hidden="true">◇</span><span>Announcements</span>
            </a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('content.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">▤</span><span>Content</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('testing/index.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9998;</span><span>Student Testing Mode</span></a>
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
                <p><strong>Privacy protected</strong><small>Account data only</small></p>
            </div>
        </div>
    </aside>

    <div class="admin-workspace">
        <header class="admin-header">
            <button class="menu-toggle" type="button" data-sidebar-toggle aria-controls="admin-sidebar" aria-expanded="false">
                <span class="menu-lines" aria-hidden="true"></span>
                <span class="sr-only">Open navigation</span>
            </button>
            <div class="header-title"><p>Administration</p><strong>Users</strong></div>
            <div class="admin-identity">
                <span class="admin-avatar" aria-hidden="true"><?= htmlspecialchars($adminInitial, ENT_QUOTES, 'UTF-8') ?></span>
                <span class="admin-details"><strong><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></strong><small>Administrator</small></span>
                <form method="POST" action="<?= htmlspecialchars(adminUrl('logout.php'), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <button class="logout-button" type="submit" aria-label="Log out of MindCheck Admin">Log out</button>
                </form>
            </div>
        </header>

        <main class="dashboard-main users-main" id="main-content">
            <section class="admin-page-header users-hero" aria-labelledby="users-heading">
                <div>
                    <p class="eyebrow">Account directory</p>
                    <h1 id="users-heading">Student Accounts</h1>
                    <p>View and search registered student account information. Journals and emotional history are not available here.</p>
                </div>
            </section>

            <section class="admin-toolbar users-toolbar-card" aria-labelledby="user-search-heading">
                <div class="admin-toolbar-heading users-section-heading">
                    <div>
                        <p class="eyebrow">Directory tools</p>
                        <h2 id="user-search-heading">Find students</h2>
                    </div>
                    <p>Search account information without accessing private journals.</p>
                </div>
                <form class="users-search-form" method="GET" action="<?= htmlspecialchars(adminUrl('users.php'), ENT_QUOTES, 'UTF-8') ?>">
                    <div class="users-field users-field--search">
                        <label for="student-search">Name, student ID, or email</label>
                        <div class="users-search-input">
                            <span aria-hidden="true">⌕</span>
                            <input
                                id="student-search"
                                name="search"
                                type="search"
                                maxlength="<?= ADMIN_USERS_MAX_SEARCH_LENGTH ?>"
                                placeholder="Search student accounts"
                                value="<?= htmlspecialchars($parameters['search'], ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                    </div>
                    <div class="users-field users-field--filter">
                        <label for="gender-filter">Gender</label>
                        <select id="gender-filter" name="gender">
                            <?php foreach (adminUserGenderFilters() as $filter): ?>
                                <option value="<?= htmlspecialchars($filter, ENT_QUOTES, 'UTF-8') ?>" <?= $parameters['gender'] === $filter ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($filter, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button class="users-search-button" type="submit">Search</button>
                    <?php if ($parameters['search'] !== '' || $parameters['gender'] !== 'All'): ?>
                        <a class="users-clear-button" href="<?= htmlspecialchars(adminUrl('users.php'), ENT_QUOTES, 'UTF-8') ?>">Clear</a>
                    <?php endif; ?>
                </form>
            </section>

            <section class="dashboard-card admin-panel users-list-card" aria-labelledby="student-list-heading">
                <header class="admin-section-header card-header">
                    <div>
                        <p class="eyebrow">Registered accounts</p>
                        <h2 id="student-list-heading">Students</h2>
                    </div>
                    <span class="users-count-badge"><?= $userList['total'] ?> matching</span>
                </header>

                <?php if ($userList['total'] === 0): ?>
                    <div class="users-empty-state" role="status">
                        <span class="users-empty-icon" aria-hidden="true">♙</span>
                    <?php if ($parameters['search'] === '' && $parameters['gender'] === 'All'): ?>
                        <h3>No student accounts yet</h3>
                        <p>No student accounts have been registered yet.</p>
                    <?php else: ?>
                        <h3>No matching students</h3>
                        <p>No students match the current search and filters.</p>
                        <a class="users-empty-action" href="<?= htmlspecialchars(adminUrl('users.php'), ENT_QUOTES, 'UTF-8') ?>">Clear search and filters</a>
                    <?php endif; ?>
                    </div>
                <?php else: ?>
                    <p class="users-results-summary">Showing <strong><?= $userList['first_result'] ?>–<?= $userList['last_result'] ?></strong> of <strong><?= $userList['total'] ?></strong> students.</p>
                    <div class="users-table-wrap" tabindex="0" aria-label="Scrollable student account table">
                        <table class="users-table">
                            <thead>
                                <tr>
                                    <th scope="col">Full name</th>
                                    <th scope="col">Student ID</th>
                                    <th scope="col">Email</th>
                                    <th scope="col">Gender</th>
                                    <th scope="col">Birth year</th>
                                    <th scope="col">Joined</th>
                                    <th scope="col"><span class="sr-only">Account navigation</span></th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($userList['users'] as $student): ?>
                                <tr>
                                    <td><?= htmlspecialchars($student['full_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($student['student_id'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($student['email'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><span class="demographic-value <?= $student['gender'] === null || $student['gender'] === 'Prefer not to say' ? 'is-neutral' : '' ?>"><?= htmlspecialchars(adminUserGenderDisplay($student['gender']), ENT_QUOTES, 'UTF-8') ?></span></td>
                                    <td><span class="demographic-value <?= $student['birth_year'] === null ? 'is-neutral' : '' ?>"><?= $student['birth_year'] === null ? 'Not provided' : (int)$student['birth_year'] ?></span></td>
                                    <td><?= htmlspecialchars((new DateTimeImmutable($student['created_at']))->format('M j, Y'), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="users-account-action-cell">
                                        <a class="users-account-link" href="<?= htmlspecialchars(adminStudentDetailUrl($student['user_id'], $parameters), ENT_QUOTES, 'UTF-8') ?>">View account</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="users-mobile-list" aria-label="Student accounts">
                        <?php foreach ($userList['users'] as $index => $student): ?>
                            <article class="student-account-card" style="--student-order: <?= $index ?>">
                                <header>
                                    <span class="student-avatar" aria-hidden="true"><?= htmlspecialchars(mb_strtoupper(mb_substr($student['full_name'], 0, 1, 'UTF-8'), 'UTF-8'), ENT_QUOTES, 'UTF-8') ?></span>
                                    <div>
                                        <h3><?= htmlspecialchars($student['full_name'], ENT_QUOTES, 'UTF-8') ?></h3>
                                        <p><?= htmlspecialchars($student['student_id'], ENT_QUOTES, 'UTF-8') ?></p>
                                    </div>
                                </header>
                                <dl>
                                    <div><dt>Full Name</dt><dd><?= htmlspecialchars($student['full_name'], ENT_QUOTES, 'UTF-8') ?></dd></div>
                                    <div><dt>Student ID</dt><dd><?= htmlspecialchars($student['student_id'], ENT_QUOTES, 'UTF-8') ?></dd></div>
                                    <div class="student-email"><dt>Email</dt><dd><?= htmlspecialchars($student['email'], ENT_QUOTES, 'UTF-8') ?></dd></div>
                                    <div><dt>Gender</dt><dd class="<?= $student['gender'] === null || $student['gender'] === 'Prefer not to say' ? 'is-neutral' : '' ?>"><?= htmlspecialchars(adminUserGenderDisplay($student['gender']), ENT_QUOTES, 'UTF-8') ?></dd></div>
                                    <div><dt>Birth Year</dt><dd class="<?= $student['birth_year'] === null ? 'is-neutral' : '' ?>"><?= $student['birth_year'] === null ? 'Not provided' : (int)$student['birth_year'] ?></dd></div>
                                    <div><dt>Joined</dt><dd><?= htmlspecialchars((new DateTimeImmutable($student['created_at']))->format('M j, Y'), ENT_QUOTES, 'UTF-8') ?></dd></div>
                                </dl>
                                <a class="users-account-link users-account-link--mobile" href="<?= htmlspecialchars(adminStudentDetailUrl($student['user_id'], $parameters), ENT_QUOTES, 'UTF-8') ?>">View account</a>
                            </article>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($userList['total_pages'] > 1): ?>
                        <nav class="users-pagination" aria-label="Student account pages">
                            <?php if ($userList['page'] > 1): ?>
                                <a class="pagination-link" href="<?= htmlspecialchars(adminUsersPageUrl($userList['page'] - 1, $parameters['search'], $parameters['gender']), ENT_QUOTES, 'UTF-8') ?>">Previous</a>
                            <?php endif; ?>
                            <span class="pagination-status">Page <?= $userList['page'] ?> of <?= $userList['total_pages'] ?></span>
                            <?php if ($userList['page'] < $userList['total_pages']): ?>
                                <a class="pagination-link" href="<?= htmlspecialchars(adminUsersPageUrl($userList['page'] + 1, $parameters['search'], $parameters['gender']), ENT_QUOTES, 'UTF-8') ?>">Next</a>
                            <?php endif; ?>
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
