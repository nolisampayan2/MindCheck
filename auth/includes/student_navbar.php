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
    "feedback" => ["label" => "Feedback", "href" => $studentNavAuthBase . "feedback.php"],
];
$studentNavProfileName = $_SESSION["full_name"] ?? "Student";
$studentLogoutCsrfToken = studentLogoutCsrfToken();
?>
<header class="student-navbar">
    <a
        href="<?= htmlspecialchars($studentNavAuthBase . "dashboard.php", ENT_QUOTES, "UTF-8") ?>"
        class="student-navbar__brand"
        aria-label="MindCheck Student Dashboard">
        <span class="brand-icon" aria-hidden="true">🌿</span>
        <span>MindCheck</span>
    </a>

    <button
        type="button"
        class="student-navbar__toggle"
        aria-expanded="false"
        aria-controls="student-application-menu"
        aria-label="Open Student navigation">
        <span></span>
        <span></span>
        <span></span>
    </button>

    <div class="student-navbar__menu" id="student-application-menu">
        <nav class="student-navbar__nav" aria-label="Student navigation">
            <?php foreach ($studentNavItems as $key => $item): ?>
                <a
                    href="<?= htmlspecialchars($item["href"], ENT_QUOTES, "UTF-8") ?>"
                    <?= $studentNavActive === $key ? 'class="active" aria-current="page"' : "" ?>>
                    <?= htmlspecialchars($item["label"], ENT_QUOTES, "UTF-8") ?>
                </a>
            <?php endforeach; ?>

            <a
                href="<?= htmlspecialchars($studentNavAuthBase . "profile.php", ENT_QUOTES, "UTF-8") ?>"
                class="student-navbar__profile<?= $studentNavActive === "profile" ? " active" : "" ?>"
                aria-label="Profile: <?= htmlspecialchars($studentNavProfileName, ENT_QUOTES, "UTF-8") ?>"
                <?= $studentNavActive === "profile" ? 'aria-current="page"' : "" ?>>
                <?php if (!empty($profile_image)): ?>
                    <img
                        src="<?= htmlspecialchars($studentNavAuthBase . "avatar.php", ENT_QUOTES, "UTF-8") ?>"
                        alt="Profile Avatar">
                <?php else: ?>
                    <span class="default-profile-icon" aria-hidden="true">🖼️</span>
                <?php endif; ?>
                <span class="student-navbar__profile-name"><?= htmlspecialchars($studentNavProfileName, ENT_QUOTES, "UTF-8") ?></span>
            </a>
        </nav>

        <form
            method="post"
            action="<?= htmlspecialchars($studentNavAuthBase . "logout.php", ENT_QUOTES, "UTF-8") ?>"
            class="student-navbar__logout-form">
            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($studentLogoutCsrfToken, ENT_QUOTES, "UTF-8") ?>">
            <button type="submit" class="student-navbar__logout">Log Out</button>
        </form>
    </div>
</header>
