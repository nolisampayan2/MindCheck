<?php

session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

require_once "../database/connection.php";

$user_id = $_SESSION["user_id"];

$stmt = $conn->prepare(
    "SELECT full_name, student_id, email, profile_image, created_at
     FROM users
     WHERE user_id = ?"
);

$stmt->bind_param("i", $user_id);

$stmt->execute();

$result = $stmt->get_result();

$user = $result->fetch_assoc();

$stmt->close();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Profile | MindCheck</title>

    <link rel="stylesheet" href="../assets/css/profile.css">

</head>

<body>

    <main class="profile-container">

        <a href="dashboard.php" class="back-dashboard">
            ← Back to Dashboard
        </a>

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
                        src="../<?php echo htmlspecialchars($user["profile_image"]); ?>"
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

            <a href="edit_profile.php" class="edit-profile-btn">
                Edit Profile
            </a>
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

            <div class="achievement-card unlocked">

                <div class="achievement-icon">
                    📝
                </div>

                <div class="achievement-content">

                    <h3>
                        First Entry
                    </h3>

                    <p>
                        Write your first journal entry.
                    </p>

                    <span class="achievement-status">
                        ✓ Unlocked
                    </span>

                </div>

            </div>


            <!-- GETTING STARTED -->

            <div class="achievement-card unlocked">

                <div class="achievement-icon">
                    🌱
                </div>

                <div class="achievement-content">

                    <h3>
                        Getting Started
                    </h3>

                    <p>
                        Complete 5 journal entries.
                    </p>

                    <span class="achievement-status">
                        ✓ Unlocked
                    </span>

                </div>

            </div>


            <!-- GROWING MIND -->

            <div class="achievement-card locked">

                <div class="achievement-icon">
                    🌿
                </div>

                <div class="achievement-content">

                    <h3>
                        Growing Mind
                    </h3>

                    <p>
                        Complete 10 journal entries.
                    </p>

                    <span class="achievement-status">
                        🔒 Locked
                    </span>

                </div>

            </div>


            <!-- 7 DAY STREAK -->

            <div class="achievement-card locked">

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

                    <span class="achievement-status">
                        🔒 Locked
                    </span>

                </div>

            </div>


            <!-- EMOTIONAL EXPLORER -->

            <div class="achievement-card locked">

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

                    <span class="achievement-status">
                        🔒 Locked
                    </span>

                </div>

            </div>


            <!-- REFLECTION MASTER -->

            <div class="achievement-card locked">

                <div class="achievement-icon">
                    ⭐
                </div>

                <div class="achievement-content">

                    <h3>
                        Reflection Master
                    </h3>

                    <p>
                        Complete 25 journal entries.
                    </p>

                    <span class="achievement-status">
                        🔒 Locked
                    </span>

                </div>

            </div>


        </div>

    </section>
    </main>

</body>

</html>