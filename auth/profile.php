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

    </main>

</body>

</html>