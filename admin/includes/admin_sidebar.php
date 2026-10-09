<?php
declare(strict_types=1);

$adminSidebarActive = isset($adminSidebarActive) ? (string)$adminSidebarActive : '';
$adminSidebarItems = [
    'workspace' => [
        ['key' => 'dashboard', 'route' => 'dashboard.php', 'icon' => '&#8962;', 'label' => 'Dashboard'],
    ],
    'student-management' => [
        ['key' => 'users', 'route' => 'users.php', 'icon' => '&#9817;', 'label' => 'Users'],
        ['key' => 'journals', 'route' => 'journals.php', 'icon' => '&#9636;', 'label' => 'Research Journal Review'],
        ['key' => 'analytics', 'route' => 'analytics.php', 'icon' => '&#8961;', 'label' => 'Analytics'],
        ['key' => 'feedback', 'route' => 'feedback.php', 'icon' => '&#9993;', 'label' => 'Feedback'],
        ['key' => 'reports', 'route' => 'reports.php', 'icon' => '&#9637;', 'label' => 'Reports'],
    ],
    'content-management' => [
        ['key' => 'announcements', 'route' => 'announcements.php', 'icon' => '&#9671;', 'label' => 'Announcements'],
        ['key' => 'content', 'route' => 'content.php', 'icon' => '&#9644;', 'label' => 'Content'],
    ],
    'tools' => [
        ['key' => 'testing', 'route' => 'testing/index.php', 'icon' => '&#9998;', 'label' => 'Student Testing Mode'],
    ],
    'administration' => [
        ['key' => 'admins', 'route' => 'admins.php', 'icon' => '&#9881;', 'label' => 'Admin Management', 'super_admin_only' => true],
    ],
    'account' => [
        ['key' => 'profile', 'route' => 'profile.php', 'icon' => '&#9787;', 'label' => 'Profile'],
        ['key' => 'account-security', 'route' => 'account_security.php', 'icon' => '&#9919;', 'label' => 'Account Security'],
    ],
];
$adminSidebarLabels = [
    'workspace' => 'Workspace',
    'student-management' => 'Student Management',
    'content-management' => 'Content Management',
    'tools' => 'Tools',
    'administration' => 'Administration',
    'account' => 'Account',
];
?>
<aside class="admin-sidebar" id="admin-sidebar" aria-label="Admin navigation">
    <div class="sidebar-brand">
        <img class="brand-mark" src="<?= htmlspecialchars($appBasePath . '/assets/favicon/android-chrome-192x192.png', ENT_QUOTES, 'UTF-8') ?>" alt="">
        <span><strong>MindCheck</strong><small>Administration</small></span>
        <button class="sidebar-close" type="button" data-sidebar-close aria-label="Close navigation"><span aria-hidden="true">&times;</span></button>
    </div>
    <nav class="sidebar-nav" aria-label="Primary admin navigation">
        <?php foreach ($adminSidebarItems as $groupKey => $items): ?>
            <?php
            $visibleItems = array_values(array_filter($items, static function (array $item) use ($admin): bool {
                return empty($item['super_admin_only']) || adminIsSuperAdmin($admin);
            }));
            if ($visibleItems === []) {
                continue;
            }
            ?>
            <div class="nav-group nav-group--<?= htmlspecialchars($groupKey, ENT_QUOTES, 'UTF-8') ?>">
                <p class="nav-label"><?= htmlspecialchars($adminSidebarLabels[$groupKey], ENT_QUOTES, 'UTF-8') ?></p>
                <?php foreach ($visibleItems as $item): ?>
                    <?php $isActive = $adminSidebarActive === $item['key']; ?>
                    <a class="nav-item<?= $isActive ? ' is-active' : '' ?>" href="<?= htmlspecialchars(adminUrl($item['route']), ENT_QUOTES, 'UTF-8') ?>"<?= $isActive ? ' aria-current="page"' : '' ?>>
                        <span class="nav-icon" aria-hidden="true"><?= $item['icon'] ?></span><span><?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </nav>
    <div class="sidebar-footer"><div class="privacy-note"><span aria-hidden="true">&#9678;</span><p><strong>Authorized project access</strong><small>Handle participant data responsibly</small></p></div></div>
</aside>
