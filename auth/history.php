<?php

session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

require_once "../database/connection.php";

$user_id = $_SESSION["user_id"];

$stmt = $conn->prepare(
    "SELECT prompt, journal_text, created_at
     FROM journal_entries
     WHERE user_id = ?
     ORDER BY created_at DESC"
);

$stmt->bind_param("i", $user_id);

$stmt->execute();

$result = $stmt->get_result();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>History | MindCheck</title>

    <link rel="stylesheet" href="../assets/css/history.css">

</head>

<body>

    <main class="history-container">

        <div class="history-header">
            <a href="dashboard.php" class="back-dashboard">
    ← Back to Dashboard
</a>
            <p class="section-tag">
                🌿 Your reflections
            </p>

            <h1>
                Journal History
            </h1>

            <p class="history-description">
                Look back on the thoughts and moments you've shared with yourself.
            </p>

        </div>


        <section class="journal-list">

            <?php if ($result->num_rows > 0): ?>

                <?php while ($row = $result->fetch_assoc()): ?>

                    <article class="journal-entry">

                        <div class="entry-header">

                            <span class="entry-label">
                                TODAY'S REFLECTION
                            </span>

                            <h2>
                                <?php echo htmlspecialchars($row["prompt"]); ?>
                            </h2>

                        </div>


                        <p class="journal-text">

                            <?php echo nl2br(
                                htmlspecialchars($row["journal_text"])
                            ); ?>

                        </p>


                        <small class="entry-date">

                            <?php echo date(
                                "F j, Y • g:i A",
                                strtotime($row["created_at"])
                            ); ?>

                        </small>

                    </article>

                <?php endwhile; ?>

            <?php else: ?>

                <div class="empty-history">

                    <div class="empty-icon">
                        🌱
                    </div>

                    <h2>
                        No journal entries yet
                    </h2>

                    <p>
                        Your reflections will appear here once you start journaling.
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