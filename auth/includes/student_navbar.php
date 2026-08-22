<?php
$studentNavScope = get_defined_vars();

if (!array_key_exists("profile_image", $studentNavScope)) {
    $profile_image = null;
    $studentNavAvatarStatement = $conn->prepare(
        "SELECT profile_image
         FROM users
         WHERE user_id = ?"
    );
    $studentNavAvatarStatement->bind_param("i", $_SESSION["user_id"]);
    $studentNavAvatarStatement->execute();
    $studentNavAvatarResult = $studentNavAvatarStatement->get_result();
    $studentNavAvatarUser = $studentNavAvatarResult->fetch_assoc();
    $studentNavAvatarStatement->close();

    $profile_image = $studentNavAvatarUser["profile_image"] ?? null;
}

$studentNavActive = isset($studentNavActive) && is_string($studentNavActive)
    ? $studentNavActive
    : "";
$studentNavAuthBase = isset($studentNavAuthBase) && is_string($studentNavAuthBase)
    ? $studentNavAuthBase
    : "";
$studentNavRootBase = isset($studentNavRootBase) && is_string($studentNavRootBase)
    ? $studentNavRootBase
    : "../";
$studentNavItems = [
    "dashboard" => ["label" => "Dashboard", "href" => $studentNavAuthBase . "dashboard.php"],
    "journal" => ["label" => "Journal", "href" => $studentNavAuthBase . "journal/journal.php"],
    "history" => ["label" => "History", "href" => $studentNavAuthBase . "history.php"],
    "announcements" => ["label" => "Announcements", "href" => $studentNavAuthBase . "announcements.php"],
];
?>
<header class="dashboard-navbar student-navbar">
    <div class="brand student-navbar__brand">
        <span class="brand-icon" aria-hidden="true">🌿</span>
        <span>MindCheck</span>
    </div>

    <button
        type="button"
        class="dashboard-nav-toggle"
        aria-expanded="false"
        aria-controls="dashboard-menu"
        aria-label="Open dashboard navigation">
        <span></span>
        <span></span>
        <span></span>
    </button>

    <div class="dashboard-menu" id="dashboard-menu">
        <nav class="dashboard-nav" aria-label="Student navigation">
            <?php foreach ($studentNavItems as $key => $item): ?>
                <a
                    href="<?= htmlspecialchars($item["href"], ENT_QUOTES, "UTF-8") ?>"
                    <?= $studentNavActive === $key ? 'class="active" aria-current="page"' : "" ?>>
                    <?= htmlspecialchars($item["label"], ENT_QUOTES, "UTF-8") ?>
                </a>
            <?php endforeach; ?>

            <a href="<?= htmlspecialchars($studentNavAuthBase . "profile.php", ENT_QUOTES, "UTF-8") ?>" class="profile-menu">
                <?php if (!empty($profile_image)): ?>
                    <img
                        src="<?= htmlspecialchars($studentNavRootBase . $profile_image, ENT_QUOTES, "UTF-8") ?>"
                        alt="Profile Avatar">
                <?php else: ?>
                    <span class="default-profile-icon" aria-hidden="true">🖼️</span>
                <?php endif; ?>
                <span><?= htmlspecialchars($_SESSION["full_name"] ?? "Student", ENT_QUOTES, "UTF-8") ?></span>
            </a>
        </nav>

        <a href="<?= htmlspecialchars($studentNavAuthBase . "logout.php", ENT_QUOTES, "UTF-8") ?>" class="logout-btn">
            Log Out
        </a>
    </div>
</header>
