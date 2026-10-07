<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth_bootstrap.php';
require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_users.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit('Method not allowed.');
}

$directoryParameters = normalizeAdminUserListParameters($_GET);
$directoryUrl = adminUrl('users.php') . '?' . http_build_query($directoryParameters);
$userId = parseAdminStudentUserId($_GET['id'] ?? null);
$student = $userId === null ? null : fetchAdminStudentAccountDetail($conn, $userId);
$controlFlash = $_SESSION['student_account_control_flash'] ?? null;
unset($_SESSION['student_account_control_flash']);
$controlNotice = match ($controlFlash) {
    'disabled' => ['tone' => 'success', 'message' => 'Student account disabled.'],
    'reactivated' => ['tone' => 'success', 'message' => 'Student account reactivated.'],
    'revoked' => ['tone' => 'success', 'message' => 'Student sessions revoked.'],
    'recovery_initiated' => ['tone' => 'success', 'message' => "Password recovery was initiated for the student's registered email."],
    'recovery_limited' => ['tone' => 'error', 'message' => 'Password recovery was requested too recently. Wait before trying again.'],
    'recovery_failed' => ['tone' => 'error', 'message' => 'Password recovery could not be initiated. No usable recovery request was left active.'],
    'email_corrected' => ['tone' => 'success', 'message' => 'Student registered email updated. Existing sessions and recovery requests were invalidated.'],
    'invalid_email' => ['tone' => 'error', 'message' => 'Enter a valid email address.'],
    'duplicate_email' => ['tone' => 'error', 'message' => 'This email cannot be used for this Student account.'],
    'unchanged_email' => ['tone' => 'error', 'message' => 'Enter a different registered email address.'],
    'security_recovery_reset' => ['tone' => 'success', 'message' => 'Student security-question recovery was reset. Secure email recovery remains available.'],
    'security_recovery_already_reset' => ['tone' => 'error', 'message' => 'Security-question recovery is already marked as reset required.'],
    'stale' => ['tone' => 'error', 'message' => 'The account changed since this page was loaded. Review the current account state and try again.'],
    'not_found' => ['tone' => 'error', 'message' => 'The requested student account is unavailable.'],
    'failed' => ['tone' => 'error', 'message' => 'The account action could not be completed. No changes were saved.'],
    default => null,
};

if ($student === null) {
    http_response_code(404);
}

$accountStatus = adminStudentAccountStatusPresentation(
    $student['account_status'] ?? null
);
$recoveryStatus = adminStudentRecoveryStatusPresentation(
    $student['security_recovery_status'] ?? null
);
$joinedDate = $student === null
    ? ''
    : (new DateTimeImmutable($student['created_at']))->format('F j, Y');
$csrfToken = adminCsrfToken();
$adminName = (string)$_SESSION['admin_name'];
$adminInitial = mb_strtoupper(mb_substr($adminName, 0, 1, 'UTF-8'), 'UTF-8');
$appBasePath = adminApplicationBasePath();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <title><?= $student === null ? 'Account Not Found' : 'Student Account' ?> | MindCheck Admin</title>
    <link rel="icon" href="../assets/favicon/favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="../assets/favicon/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="../assets/favicon/favicon-16x16.png">
    <link rel="apple-touch-icon" sizes="180x180" href="../assets/favicon/apple-touch-icon.png">
    <link rel="manifest" href="../assets/favicon/site.webmanifest">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/dashboard.css', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/user.css', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/student-feedback.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="admin-user-detail-page">
<a class="skip-link" href="#main-content">Skip to student account</a>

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
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('dashboard.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">⌂</span><span>Dashboard</span></a>
            <a class="nav-item is-active" href="<?= htmlspecialchars(adminUrl('users.php'), ENT_QUOTES, 'UTF-8') ?>" aria-current="page"><span class="nav-icon" aria-hidden="true">♙</span><span>Users</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('journals.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9636;</span><span>Journal Monitoring</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('analytics.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">⌁</span><span>Analytics</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('feedback.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">&#9993;</span><span>Feedback</span></a>
            <a class="nav-item" href="<?= htmlspecialchars(adminUrl('announcements.php'), ENT_QUOTES, 'UTF-8') ?>"><span class="nav-icon" aria-hidden="true">◇</span><span>Announcements</span></a>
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
            <div class="privacy-note"><span aria-hidden="true">◈</span><p><strong>Privacy protected</strong><small>Account data only</small></p></div>
        </div>
    </aside>

    <div class="admin-workspace">
        <header class="admin-header">
            <button class="menu-toggle" type="button" data-sidebar-toggle aria-controls="admin-sidebar" aria-expanded="false"><span class="menu-lines" aria-hidden="true"></span><span class="sr-only">Open navigation</span></button>
            <div class="header-title"><p>Administration</p><strong>Student account</strong></div>
            <div class="admin-identity">
                <span class="admin-avatar" aria-hidden="true"><?= htmlspecialchars($adminInitial, ENT_QUOTES, 'UTF-8') ?></span>
                <span class="admin-details"><strong><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></strong><small><?= adminIsSuperAdmin($admin) ? 'Super Admin' : 'Administrator' ?></small></span>
                <form method="POST" action="<?= htmlspecialchars(adminUrl('logout.php'), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <button class="logout-button" type="submit" aria-label="Log out of MindCheck Admin">Log out</button>
                </form>
            </div>
        </header>

        <main class="dashboard-main user-detail-main" id="main-content">
            <a class="user-detail-back" href="<?= htmlspecialchars($directoryUrl, ENT_QUOTES, 'UTF-8') ?>"><span aria-hidden="true">←</span> Back to student accounts</a>

            <?php if ($student === null): ?>
                <section class="dashboard-card user-detail-not-found" aria-labelledby="not-found-heading">
                    <span class="user-detail-not-found-icon" aria-hidden="true">?</span>
                    <p class="eyebrow">Student accounts</p>
                    <h1 id="not-found-heading">Account not found</h1>
                    <p>The requested student account is unavailable.</p>
                </section>
            <?php else: ?>
                <?php if ($controlNotice !== null): ?>
                    <div class="user-control-notice user-control-notice--<?= htmlspecialchars($controlNotice['tone'], ENT_QUOTES, 'UTF-8') ?>" role="<?= $controlNotice['tone'] === 'success' ? 'status' : 'alert' ?>"><?= htmlspecialchars($controlNotice['message'], ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>
                <section class="admin-page-header user-detail-hero" aria-labelledby="student-heading">
                    <div class="user-detail-heading">
                        <span class="user-detail-avatar" aria-hidden="true"><?= htmlspecialchars(mb_strtoupper(mb_substr($student['full_name'], 0, 1, 'UTF-8'), 'UTF-8'), ENT_QUOTES, 'UTF-8') ?></span>
                        <div>
                            <p class="eyebrow">Student account</p>
                            <h1 id="student-heading"><?= htmlspecialchars($student['full_name'], ENT_QUOTES, 'UTF-8') ?></h1>
                            <p>Identity and account-security information.</p>
                        </div>
                    </div>
                </section>

                <div class="user-detail-grid">
                    <section class="dashboard-card user-detail-card" aria-labelledby="identity-heading">
                        <header class="user-detail-card-header">
                            <span class="user-detail-card-icon" aria-hidden="true">ID</span>
                            <div><p class="eyebrow">Account record</p><h2 id="identity-heading">Student identity</h2></div>
                        </header>
                        <dl class="user-detail-list">
                            <div><dt>Full name</dt><dd><?= htmlspecialchars($student['full_name'], ENT_QUOTES, 'UTF-8') ?></dd></div>
                            <div><dt>Student ID</dt><dd><?= htmlspecialchars($student['student_id'], ENT_QUOTES, 'UTF-8') ?></dd></div>
                            <div class="user-detail-email"><dt>Registered email</dt><dd><?= htmlspecialchars($student['email'], ENT_QUOTES, 'UTF-8') ?></dd></div>
                            <div><dt>Registration date</dt><dd><time datetime="<?= htmlspecialchars($student['created_at'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($joinedDate, ENT_QUOTES, 'UTF-8') ?></time></dd></div>
                        </dl>
                    </section>

                    <section class="dashboard-card user-detail-card" aria-labelledby="security-heading">
                        <header class="user-detail-card-header">
                            <span class="user-detail-card-icon user-detail-card-icon--security" aria-hidden="true">✓</span>
                            <div><p class="eyebrow">Access posture</p><h2 id="security-heading">Account security</h2></div>
                        </header>
                        <dl class="user-detail-list user-detail-security-list">
                            <div>
                                <dt>Account status</dt>
                                <dd><span class="user-state-badge user-state-badge--<?= htmlspecialchars($accountStatus['tone'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($accountStatus['label'], ENT_QUOTES, 'UTF-8') ?></span></dd>
                            </div>
                            <div>
                                <dt>Recovery setup</dt>
                                <dd><span class="user-state-badge user-state-badge--<?= htmlspecialchars($recoveryStatus['tone'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($recoveryStatus['label'], ENT_QUOTES, 'UTF-8') ?></span></dd>
                            </div>
                        </dl>
                        <p class="user-detail-privacy-note">Only account-management status is shown here. Credentials and private student content are never displayed.</p>
                    </section>
                </div>

                <section class="dashboard-card user-control-card" aria-labelledby="account-controls-heading">
                    <header class="user-detail-card-header">
                        <span class="user-detail-card-icon user-control-card-icon" aria-hidden="true">&#9881;</span>
                        <div><p class="eyebrow">Authorized administration</p><h2 id="account-controls-heading">Account controls</h2></div>
                    </header>
                    <?php if (adminIsSuperAdmin($admin) && $accountStatus['available']): ?>
                        <p class="user-control-intro">These actions take effect immediately and are recorded in the administrative audit log.</p>
                        <div class="user-control-actions">
                            <?php if ($student['account_status'] === 'active'): ?>
                                <form method="POST" action="<?= htmlspecialchars(adminUrl('student_account_action.php'), ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="target_user_id" value="<?= $student['user_id'] ?>">
                                    <input type="hidden" name="account_control_version" value="<?= $student['account_control_version'] ?>">
                                    <input type="hidden" name="search" value="<?= htmlspecialchars($directoryParameters['search'], ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="gender" value="<?= htmlspecialchars($directoryParameters['gender'], ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="page" value="<?= $directoryParameters['page'] ?>">
                                    <button class="user-control-button user-control-button--warning" type="submit" name="action" value="disable" data-admin-confirm data-confirm-title="Disable this student account?" data-confirm-description="The student will no longer be able to sign in or complete password recovery until the account is reactivated." data-confirm-label="Disable account">Disable account</button>
                                </form>
                                <form method="POST" action="<?= htmlspecialchars(adminUrl('student_account_action.php'), ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="target_user_id" value="<?= $student['user_id'] ?>">
                                    <input type="hidden" name="account_control_version" value="<?= $student['account_control_version'] ?>">
                                    <input type="hidden" name="search" value="<?= htmlspecialchars($directoryParameters['search'], ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="gender" value="<?= htmlspecialchars($directoryParameters['gender'], ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="page" value="<?= $directoryParameters['page'] ?>">
                                    <button class="user-control-button user-control-button--neutral" type="submit" name="action" value="revoke_sessions" data-admin-confirm data-confirm-title="Revoke this student's sessions?" data-confirm-description="The student will need to sign in again. Their account and password-recovery requests will remain available." data-confirm-label="Revoke sessions">Revoke sessions</button>
                                </form>
                                <form method="POST" action="<?= htmlspecialchars(adminUrl('student_account_action.php'), ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="target_user_id" value="<?= $student['user_id'] ?>">
                                    <input type="hidden" name="account_control_version" value="<?= $student['account_control_version'] ?>">
                                    <input type="hidden" name="search" value="<?= htmlspecialchars($directoryParameters['search'], ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="gender" value="<?= htmlspecialchars($directoryParameters['gender'], ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="page" value="<?= $directoryParameters['page'] ?>">
                                    <button class="user-control-button user-control-button--positive" type="submit" name="action" value="initiate_recovery" data-admin-confirm data-confirm-title="Send password recovery?" data-confirm-description="A code will be sent to the student's registered email. The student will verify it and choose their own new password; administrators cannot view or set it." data-confirm-label="Send recovery code">Send password recovery</button>
                                </form>
                            <?php else: ?>
                                <form method="POST" action="<?= htmlspecialchars(adminUrl('student_account_action.php'), ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="target_user_id" value="<?= $student['user_id'] ?>">
                                    <input type="hidden" name="account_control_version" value="<?= $student['account_control_version'] ?>">
                                    <input type="hidden" name="search" value="<?= htmlspecialchars($directoryParameters['search'], ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="gender" value="<?= htmlspecialchars($directoryParameters['gender'], ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="page" value="<?= $directoryParameters['page'] ?>">
                                    <button class="user-control-button user-control-button--positive" type="submit" name="action" value="reactivate" data-admin-confirm data-confirm-title="Reactivate this student account?" data-confirm-description="The student may sign in normally using their existing password. Previous sessions and tokens will not be restored." data-confirm-label="Reactivate account">Reactivate account</button>
                                </form>
                            <?php endif; ?>
                        </div>
                        <details class="user-email-correction">
                            <summary>Correct registered email</summary>
                            <div class="user-email-correction-panel">
                                <p><strong>Institutional verification required.</strong> Only correct a student's registered email after their identity has been verified through the institution's approved process.</p>
                                <p>Changing the registered email changes where future password-recovery codes are sent. Existing Student sessions and outstanding recovery requests will be invalidated. No recovery email is sent automatically.</p>
                                <p>Current registered email: <strong><?= htmlspecialchars($student['email'], ENT_QUOTES, 'UTF-8') ?></strong></p>
                                <form method="POST" action="<?= htmlspecialchars(adminUrl('student_account_action.php'), ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="target_user_id" value="<?= $student['user_id'] ?>">
                                    <input type="hidden" name="account_control_version" value="<?= $student['account_control_version'] ?>">
                                    <input type="hidden" name="search" value="<?= htmlspecialchars($directoryParameters['search'], ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="gender" value="<?= htmlspecialchars($directoryParameters['gender'], ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="page" value="<?= $directoryParameters['page'] ?>">
                                    <label for="replacement-email">New registered email</label>
                                    <input id="replacement-email" name="replacement_email" type="email" maxlength="100" autocomplete="off" required>
                                    <button class="user-control-button user-control-button--warning" type="submit" name="action" value="correct_email" data-admin-confirm data-confirm-title="Correct this student's registered email?" data-confirm-description="Continue only after institutional identity verification. Existing sessions and recovery requests will be invalidated; the password and account status will not change." data-confirm-label="Update registered email">Update registered email</button>
                                </form>
                            </div>
                        </details>
                        <div class="user-security-recovery-control">
                            <h3>Security-question recovery</h3>
                            <p>This resets only the student's legacy security-question recovery setup. Administrators cannot view the existing answer. The password, registered email, account status, and secure email recovery remain unchanged.</p>
                            <?php if ($student['security_recovery_status'] === 'configured'): ?>
                                <form method="POST" action="<?= htmlspecialchars(adminUrl('student_account_action.php'), ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="target_user_id" value="<?= $student['user_id'] ?>">
                                    <input type="hidden" name="account_control_version" value="<?= $student['account_control_version'] ?>">
                                    <input type="hidden" name="search" value="<?= htmlspecialchars($directoryParameters['search'], ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="gender" value="<?= htmlspecialchars($directoryParameters['gender'], ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="page" value="<?= $directoryParameters['page'] ?>">
                                    <button class="user-control-button user-control-button--neutral" type="submit" name="action" value="reset_security_recovery" data-admin-confirm data-confirm-title="Reset security-question recovery?" data-confirm-description="The existing answer cannot be viewed and will no longer authorize legacy recovery. The student's password, email, sessions, and secure email recovery remain unchanged." data-confirm-label="Reset security recovery">Reset security recovery</button>
                                </form>
                            <?php else: ?>
                                <p class="user-control-unavailable">Security-question recovery is already marked as reset required.</p>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <p class="user-control-readonly">Account controls are available to authorized Super Administrators.</p>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        </main>
    </div>
</div>

<?php if ($student !== null && adminIsSuperAdmin($admin) && $accountStatus['available']): ?>
    <?php require __DIR__ . '/includes/admin_confirmation_dialog.php'; ?>
<?php endif; ?>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/dashboard.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/admin-confirmation.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
