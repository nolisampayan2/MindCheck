<?php

session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

require_once "../database/connection.php";

$user_id = $_SESSION["user_id"];

$selectedMood = $_GET["mood"] ?? "All";


/* ==========================
   GET JOURNAL ENTRIES
========================== */

if ($selectedMood == "All") {

    $stmt = $conn->prepare(

        "SELECT
            id,
            prompt,
            journal_text,
            mood,
            theme,
            created_at
         FROM journal_entries
         WHERE user_id = ?
         ORDER BY created_at DESC
         LIMIT 10"

    );

    $stmt->bind_param("i", $user_id);

} else {

    $stmt = $conn->prepare(

        "SELECT
            id,
            prompt,
            journal_text,
            mood,
            theme,
            created_at
         FROM journal_entries
         WHERE user_id = ?
         AND mood = ?
         ORDER BY created_at DESC
         LIMIT 10"

    );

    $stmt->bind_param(
        "is",
        $user_id,
        $selectedMood
    );

}

$stmt->execute();

$result = $stmt->get_result();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Every thought you've written, all in one place.</title>

    <link rel="stylesheet"
          href="../assets/css/history.css">

</head>

<body>

<main class="history-container">

    <!-- ==========================
         HEADER
    ========================== -->

    <div class="history-header">

        <a href="dashboard.php"
           class="back-dashboard">

            ← Back to Dashboard

        </a>

        <p class="section-tag">
            🌿 Your reflections
        </p>

        <h1>
            Your Emotional Journey
        </h1>

        <p class="history-description">
            Look back on the thoughts and moments you've shared with yourself.
        </p>

    </div>


    <!-- ==========================
         MOOD FILTER
    ========================== -->

    <div class="mood-filter">

        <a
            href="?mood=All"
            class="<?= $selectedMood == 'All' ? 'active-filter' : '' ?>">
            🌈 All
        </a>

        <a
            href="?mood=Happy"
            class="<?= $selectedMood == 'Happy' ? 'active-filter' : '' ?>">
            😊 Happy
        </a>

        <a
            href="?mood=Sad"
            class="<?= $selectedMood == 'Sad' ? 'active-filter' : '' ?>">
            😢 Sad
        </a>

        <a
            href="?mood=Anxious"
            class="<?= $selectedMood == 'Anxious' ? 'active-filter' : '' ?>">
            😰 Anxious
        </a>

        <a
            href="?mood=Calm"
            class="<?= $selectedMood == 'Calm' ? 'active-filter' : '' ?>">
            😌 Calm
        </a>

        <a
            href="?mood=Angry"
            class="<?= $selectedMood == 'Angry' ? 'active-filter' : '' ?>">
            😡 Angry
        </a>

    </div>


    <!-- ==========================
         JOURNAL LIST
    ========================== -->

    <section class="journal-list">

    <?php if ($result->num_rows > 0): ?>

        <?php while ($row = $result->fetch_assoc()): ?>

            <?php

            $borderClass = strtolower($row["mood"] ?? "neutral");
$themeClass = strtolower($row["theme"] ?? "default");

            ?>

            <article class="journal-entry <?= $borderClass ?> <?= $themeClass ?>">

                <div class="entry-header">

                    <span class="entry-label">

                        <?php

                        switch ($row["mood"]) {

                            case "Happy":
                                echo "😊 Happy";
                                break;

                            case "Sad":
                                echo "😢 Sad";
                                break;

                            case "Anxious":
                                echo "😰 Anxious";
                                break;

                            case "Calm":
                                echo "😌 Calm";
                                break;

                            case "Angry":
                                echo "😡 Angry";
                                break;

                            default:
                                echo "😐 Neutral";

                        }

                        ?>

                    </span>

                   <div class="prompt-row">

    <h2>
        <?php echo htmlspecialchars($row["prompt"]); ?>
    </h2>
<div class="action-buttons">
        <a  href="journal/edit_journal.php?id=<?php echo $row["id"]; ?>"
    class="edit-btn">

    ✏️ Edit</a>
    <a
        href="journal/delete_journal.php?id=<?php echo $row["id"]; ?>"
        class="delete-btn"
        onclick="return confirm('Are you sure you want to permanently delete this journal entry?');">

        🗑 Delete

    </a>

    </div>

</div>


                <p class="journal-text">

                    <?php

                    echo nl2br(
                        htmlspecialchars($row["journal_text"])
                    );

                    ?>

                </p>


                <small class="entry-date">

                    <?php

                    echo date(
                        "F j, Y • g:i A",
                        strtotime($row["created_at"])
                    );

                    ?>

                </small>

            </article>

        <?php endwhile; ?>

    <?php else: ?>

        <div class="empty-history">

            <div class="empty-icon">
                🌱
            </div>

            <h2>
                Your story starts with your first reflection.
            </h2>

            <p>
                Take a moment today to write what's on your mind.
            </p>

        </div>

    <?php endif; ?>

    </section>

</main>

</body>

</html>

<?php

$stmt->close();

?>