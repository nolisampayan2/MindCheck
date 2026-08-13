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
$appBasePath = dirname(adminUrl());

function adminUsersPageUrl(int $page, string $search, string $gender): string
{
    return adminUrl('users.php') . '?' . http_build_query([
        'search' => $search,
        'gender' => $gender,
        'page' => $page,
    ]);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <title>Student Accounts | MindCheck Admin</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/dashboard.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body>
<a class="skip-link" href="#main-content">Skip to student accounts</a>

<div class="admin-shell">
    <div class="sidebar-backdrop" data-sidebar-backdrop hidden></div>
    <aside class="admin-sidebar" id="admin-sidebar" aria-label="Admin navigation">
        <div class="sidebar-brand">
            <span class="brand-mark" aria-hidden="true">M</span>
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
            <?php foreach (['Analytics' => '⌁', 'Announcements' => '◇', 'Content' => '▤', 'Reports' => '▥'] as $label => $icon): ?>
                <span class="nav-item is-placeholder" aria-disabled="true" title="Coming in a future admin batch">
                    <span class="nav-icon" aria-hidden="true"><?= $icon ?></span><span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
                    <small>Soon</small>
                </span>
            <?php endforeach; ?>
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

        <main class="dashboard-main" id="main-content">
            <section class="welcome-panel" aria-labelledby="users-heading">
                <div>
                    <p class="eyebrow">Account directory</p>
                    <h1 id="users-heading">Student Accounts</h1>
                    <p>View and search registered student account information. Journals and emotional history are not available here.</p>
                </div>
            </section>

            <section class="dashboard-card" aria-labelledby="user-search-heading">
                <h2 id="user-search-heading">Find students</h2>
                <form method="GET" action="<?= htmlspecialchars(adminUrl('users.php'), ENT_QUOTES, 'UTF-8') ?>">
                    <div>
                        <label for="student-search">Name, student ID, or email</label>
                        <input
                            id="student-search"
                            name="search"
                            type="search"
                            maxlength="<?= ADMIN_USERS_MAX_SEARCH_LENGTH ?>"
                            value="<?= htmlspecialchars($parameters['search'], ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div>
                        <label for="gender-filter">Gender</label>
                        <select id="gender-filter" name="gender">
                            <?php foreach (adminUserGenderFilters() as $filter): ?>
                                <option value="<?= htmlspecialchars($filter, ENT_QUOTES, 'UTF-8') ?>" <?= $parameters['gender'] === $filter ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($filter, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit">Search</button>
                    <?php if ($parameters['search'] !== '' || $parameters['gender'] !== 'All'): ?>
                        <a href="<?= htmlspecialchars(adminUrl('users.php'), ENT_QUOTES, 'UTF-8') ?>">Clear</a>
                    <?php endif; ?>
                </form>
            </section>

            <section class="dashboard-card" aria-labelledby="student-list-heading">
                <header class="card-header">
                    <div>
                        <p class="eyebrow">Registered accounts</p>
                        <h2 id="student-list-heading">Students</h2>
                    </div>
                    <span class="aggregate-badge"><?= $userList['total'] ?> matching</span>
                </header>

                <?php if ($userList['total'] === 0): ?>
                    <?php if ($parameters['search'] === '' && $parameters['gender'] === 'All'): ?>
                        <p>No student accounts have been registered yet.</p>
                    <?php else: ?>
                        <p>No students match the current search and filters.</p>
                        <p><a href="<?= htmlspecialchars(adminUrl('users.php'), ENT_QUOTES, 'UTF-8') ?>">Clear search and filters</a></p>
                    <?php endif; ?>
                <?php else: ?>
                    <p>Showing <?= $userList['first_result'] ?>–<?= $userList['last_result'] ?> of <?= $userList['total'] ?> students.</p>
                    <div tabindex="0" aria-label="Scrollable student account table">
                        <table>
                            <thead>
                                <tr>
                                    <th scope="col">Full name</th>
                                    <th scope="col">Student ID</th>
                                    <th scope="col">Email</th>
                                    <th scope="col">Gender</th>
                                    <th scope="col">Birth year</th>
                                    <th scope="col">Joined</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($userList['users'] as $student): ?>
                                <tr>
                                    <td><?= htmlspecialchars($student['full_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($student['student_id'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($student['email'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars(adminUserGenderDisplay($student['gender']), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= $student['birth_year'] === null ? 'Not provided' : (int)$student['birth_year'] ?></td>
                                    <td><?= htmlspecialchars((new DateTimeImmutable($student['created_at']))->format('M j, Y'), ENT_QUOTES, 'UTF-8') ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($userList['total_pages'] > 1): ?>
                        <nav aria-label="Student account pages">
                            <?php if ($userList['page'] > 1): ?>
                                <a href="<?= htmlspecialchars(adminUsersPageUrl($userList['page'] - 1, $parameters['search'], $parameters['gender']), ENT_QUOTES, 'UTF-8') ?>">Previous</a>
                            <?php endif; ?>
                            <span>Page <?= $userList['page'] ?> of <?= $userList['total_pages'] ?></span>
                            <?php if ($userList['page'] < $userList['total_pages']): ?>
                                <a href="<?= htmlspecialchars(adminUsersPageUrl($userList['page'] + 1, $parameters['search'], $parameters['gender']), ENT_QUOTES, 'UTF-8') ?>">Next</a>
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
