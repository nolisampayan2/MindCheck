<?php

require_once __DIR__ . "/includes/auth_bootstrap.php";

$user_id = $_SESSION["user_id"];

$stmt = $conn->prepare(
    "SELECT full_name, student_id, email, contact_number, profile_image, created_at, gender, birth_year
     FROM users
     WHERE user_id = ?"
);

$stmt->bind_param("i", $user_id);

$stmt->execute();

$result = $stmt->get_result();

$user = $result->fetch_assoc();

$stmt->close();

/* ==========================
   ACHIEVEMENT PROGRESS
========================== */

$achievementStmt = $conn->prepare("
    SELECT
        COALESCE(SUM(BINARY entry_type = 'text'), 0) AS total_entries,
        COUNT(DISTINCT CASE
            WHEN BINARY entry_type = 'text'
            AND ai_analysis_status = 'complete'
            AND BINARY ai_emotion IN ('Happy', 'Sad', 'Anxious', 'Angry', 'Calm', 'Neutral')
            THEN ai_emotion
            WHEN BINARY entry_type = 'text'
            THEN mood
            ELSE NULL
        END) AS unique_moods
    FROM journal_entries
    WHERE user_id = ?
");

$achievementStmt->bind_param("i", $user_id);
$achievementStmt->execute();

$achievementResult = $achievementStmt->get_result();
$achievementData = $achievementResult->fetch_assoc();

$achievementStmt->close();

$total_entries = (int) $achievementData["total_entries"];
$unique_moods = (int) $achievementData["unique_moods"];


/* ==========================
   ACHIEVEMENT STATUS
========================== */

$first_entry_unlocked = $total_entries >= 1;
$getting_started_unlocked = $total_entries >= 5;
$growing_mind_unlocked = $total_entries >= 10;
$reflection_master_unlocked = $total_entries >= 25;

$emotional_explorer_unlocked = $unique_moods >= 5;

/* ==========================
   7 DAY STREAK ACHIEVEMENT
========================== */

$seven_day_streak_unlocked = false;

$stmt = $conn->prepare(
    "SELECT DISTINCT DATE(created_at) AS journal_date
     FROM journal_entries
     WHERE user_id = ?
     ORDER BY journal_date ASC"
);

$stmt->bind_param("i", $user_id);
$stmt->execute();

$result = $stmt->get_result();

$journal_dates = [];

while ($row = $result->fetch_assoc()) {
    $journal_dates[] = $row["journal_date"];
}

$stmt->close();


/* Check for 7 consecutive calendar days */

$streak = 1;

for ($i = 1; $i < count($journal_dates); $i++) {

    $previous = new DateTime($journal_dates[$i - 1]);
    $current = new DateTime($journal_dates[$i]);

    $difference = $previous->diff($current)->days;

    if ($difference === 1) {

        $streak++;

        if ($streak >= 7) {
            $seven_day_streak_unlocked = true;
            break;
        }

    } else {

        $streak = 1;
    }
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

    <title>Profile | MindCheck</title>

    <link rel="stylesheet" href="../assets/css/profile.css">
    <link rel="stylesheet" href="../assets/css/student-navbar.css">
    <link rel="stylesheet" href="../assets/css/student-onboarding.css">

</head>

<body>

<?php
$profile_image = $user["profile_image"];
$studentNavActive = "profile";
$studentNavAuthBase = "";
$studentNavRootBase = "../";
require __DIR__ . "/includes/student_navbar.php";
?>

    <main class="profile-container">

        <p class="section-tag">
            🌿 Your personal space
        </p>

        <h1>
            My Profile
        </h1>

        <section class="profile-card">

            <div class="profile-avatar">

                <?php if (!empty($user["profile_image"])): ?>

                    <img
                        src="avatar.php"
                        alt="Profile Avatar">

                <?php else: ?>

                    🌱

                <?php endif; ?>

            </div>

            <h2>
                <?php echo htmlspecialchars($user["full_name"]); ?>
            </h2>

            <p class="profile-role">
                MindCheck Student
            </p>

            <div class="profile-info">

                <div class="info-item">

                    <span>Full Name</span>

                    <strong>
                        <?php echo htmlspecialchars($user["full_name"]); ?>
                    </strong>
                    

                </div>

                <div class="info-item">

                    <span>Gender</span>

                    <strong>
                        <?php
                        $display_gender = $user["gender"] === "Prefer not to say"
                            ? "Not disclosed"
                            : ($user["gender"] ?? "Not provided");
                        echo htmlspecialchars($display_gender, ENT_QUOTES, 'UTF-8');
                        ?>
                    </strong>

                </div>

                <div class="info-item">

                    <span>Birth Year</span>

                    <strong>
                        <?php echo $user["birth_year"] === null
                            ? "Not provided"
                            : htmlspecialchars((string) $user["birth_year"], ENT_QUOTES, 'UTF-8'); ?>
                    </strong>

                </div>

                <div class="info-item">

                    <span>Student ID</span>

                    <strong>
                        <?php echo htmlspecialchars($user["student_id"]); ?>
                    </strong>

                </div>

                <div class="info-item">

                    <span>Email</span>

                    <strong>
                        <?php echo htmlspecialchars($user["email"]); ?>
                    </strong>

                </div>

                <div class="info-item">

                    <span>Contact Number</span>

                    <strong>
                        <?php echo $user["contact_number"] === null
                            ? "Not provided"
                            : htmlspecialchars((string) $user["contact_number"], ENT_QUOTES, 'UTF-8'); ?>
                    </strong>

                </div>

                <div class="info-item">

                    <span>Account Created</span>

                    <strong>
                        <?php echo date(
                            "F j, Y",
                            strtotime($user["created_at"])
                        ); ?>
                    </strong>

                </div>

            </div>
 <!-- EDIT PROFILE BUTTON -->

            <div class="student-profile-actions">
                <a href="edit_profile.php" class="edit-profile-btn">
                    Edit Profile
                </a>
                <a href="dashboard.php?tour=1" class="student-take-tour-btn">
                    Take the Tour Again
                </a>
            </div>
        </section>
    <!-- ==========================
         ACHIEVEMENTS
    ========================== -->

    <section class="achievements-section">

        <p class="section-tag">
            🏆 Your Achievements
        </p>

        <h2>
            Little steps, meaningful progress.
        </h2>

        <p class="achievements-intro">
            Keep journaling and reflecting to unlock new achievements.
        </p>


        <div class="achievements-grid">


            <!-- FIRST ENTRY -->

            <div class="achievement-card <?= $first_entry_unlocked ? 'unlocked' : 'locked' ?>">

                <div class="achievement-icon">
                    📝
                </div>

                <div class="achievement-content">

                    <h3>
                        First Entry
                    </h3>

                    <p>
                        Save your first written journal entry.
                    </p>

                    <?php if ($first_entry_unlocked): ?>

    <span class="achievement-status unlocked">
        ✓ Unlocked
    </span>

<?php else: ?>

    <span class="achievement-status locked">
        🔒 Locked
    </span>

<?php endif; ?>

                </div>

            </div>


            <!-- GETTING STARTED -->

            <div class="achievement-card <?= $getting_started_unlocked ? 'unlocked' : 'locked' ?>">

                <div class="achievement-icon">
                    🌱
                </div>

                <div class="achievement-content">

                    <h3>
                        Getting Started
                    </h3>

                    <p>
                        Complete 5 written journal entries.
                    </p>

                   <?php if ($getting_started_unlocked): ?>

    <span class="achievement-status unlocked">
        ✓ Unlocked
    </span>

<?php else: ?>

    <span class="achievement-status locked">
        🔒 Locked
    </span>

<?php endif; ?>

                </div>

            </div>


            <!-- GROWING MIND -->

           <div class="achievement-card <?= $growing_mind_unlocked ? 'unlocked' : 'locked' ?>">

                <div class="achievement-icon">
                    🌿
                </div>

                <div class="achievement-content">

                    <h3>
                        Growing Mind
                    </h3>

                    <p>
                        Complete 10 written journal entries.
                    </p>

                    <?php if ($growing_mind_unlocked): ?>

    <span class="achievement-status unlocked">
        ✓ Unlocked
    </span>

<?php else: ?>

    <span class="achievement-status locked">
        🔒 Locked
    </span>

<?php endif; ?>
                </div>

            </div>


            <!-- 7 DAY STREAK -->

            <div class="achievement-card <?php echo $seven_day_streak_unlocked ? 'unlocked' : 'locked'; ?>">

    <div class="achievement-icon">
        🔥
    </div>

    <div class="achievement-content">

        <h3>
            7 Day Streak
        </h3>

        <p>
            Journal for 7 consecutive days.
        </p>

        <?php if ($seven_day_streak_unlocked): ?>

            <span class="achievement-status unlocked">
                ✓ Unlocked
            </span>

        <?php else: ?>

            <span class="achievement-status locked">
                🔒 Locked
            </span>

        <?php endif; ?>

    </div>

</div>


            <!-- EMOTIONAL EXPLORER -->

            <div class="achievement-card <?= $emotional_explorer_unlocked ? 'unlocked' : 'locked' ?>">

                <div class="achievement-icon">
                    💭
                </div>

                <div class="achievement-content">

                    <h3>
                        Emotional Explorer
                    </h3>

                    <p>
                        Explore 5 different emotions.
                    </p>

                    <?php if ($emotional_explorer_unlocked): ?>

    <span class="achievement-status unlocked">
        ✓ Unlocked
    </span>

<?php else: ?>

    <span class="achievement-status locked">
        🔒 Locked
    </span>

<?php endif; ?>

                </div>

            </div>


            <!-- REFLECTION MASTER -->

            <div class="achievement-card <?= $reflection_master_unlocked ? 'unlocked' : 'locked' ?>">

                <div class="achievement-icon">
                    ⭐
                </div>

                <div class="achievement-content">

                    <h3>
                        Reflection Master
                    </h3>

                    <p>
                        Complete 25 written journal entries.
                    </p>

                    <?php if ($reflection_master_unlocked): ?>

    <span class="achievement-status unlocked">
        ✓ Unlocked
    </span>

<?php else: ?>

    <span class="achievement-status locked">
        🔒 Locked
    </span>

<?php endif; ?>

                </div>

            </div>


        </div>

    </section>
    </main>

    <script src="../assets/js/student-navbar.js"></script>

</body>

</html>
