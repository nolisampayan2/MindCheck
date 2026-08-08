<?php

$themeClass = strtolower($journal["theme"] ?? "default");

session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: ../auth/login.php");
    exit;
}

require_once "../database/connection.php";

$user_id = $_SESSION["user_id"];


/* ==========================
   GET JOURNAL ID
========================== */

if (!isset($_GET["id"]) || !is_numeric($_GET["id"])) {
    header("Location: history.php");
    exit;
}

$journal_id = (int) $_GET["id"];


/* ==========================
   GET JOUR=NAL ENTRY
========================= */

$stmt = $conn->prepare("
    SELECT
        id,
        prompt,
        journal_text,
        mood,
        theme,
        created_at
    FROM journal_entries
    WHERE id = ?
    AND user_id = ?
    LIMIT 1
");

$stmt->bind_param(
    "ii",
    $journal_id,
    $user_id
);

$stmt->execute();

$result = $stmt->get_result();


/* ==========================
   CHECK IF ENTRY EXISTS
========================== */

if ($result->num_rows !== 1) {

    $stmt->close();

    header("Location: history.php");
    exit;

}

$journal = $result->fetch_assoc();

$stmt->close();


/* ==========================
   MOOD DISPLAY
========================== */

$moodEmoji = "😐";

switch ($journal["mood"]) {

    case "Happy":
        $moodEmoji = "😊";
        break;

    case "Sad":
        $moodEmoji = "😢";
        break;

    case "Anxious":
        $moodEmoji = "😰";
        break;

    case "Calm":
        $moodEmoji = "😌";
        break;

    case "Angry":
        $moodEmoji = "😡";
        break;

}


/* ==========================
   THEME CLASS
========================== */

$themeClass = strtolower(
    $journal["theme"] ?? "default"
);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        View Journal | MindCheck
    </title>

    <link
        rel="stylesheet"
        href="../assets/css/view_journal.css"
    >

</head>

<body>

<main class="view-journal-container">


    <!-- ==========================
         BACK BUTTON
    ========================== -->

    <a
        href="history.php"
        class="back-history"
    >
        ← Back to History
    </a>


    <!-- ==========================
         JOURNAL CARD
    ========================== -->

    <article
        class="journal-card <?= htmlspecialchars($themeClass) ?>"
    >


        <!-- MOOD -->

        <div class="journal-mood">

            <?= $moodEmoji ?>

            <?= htmlspecialchars($journal["mood"] ?? "Neutral") ?>

        </div>


        <!-- PROMPT -->

        <h1>

            <?= htmlspecialchars($journal["prompt"]) ?>

        </h1>


        <!-- DATE -->

        <p class="journal-date">

            <?= date(
                "F j, Y • g:i A",
                strtotime($journal["created_at"])
            ) ?>

        </p>


        <!-- JOURNAL TEXT -->

        <div class="journal-content">

            <?= nl2br(
                htmlspecialchars($journal["journal_text"])
            ) ?>

        </div>


        <!-- ==========================
             ACTION BUTTONS
        ========================== -->

        <div class="journal-actions">

            <a
                href="journal/edit_journal.php?id=<?= $journal["id"] ?>"
                class="edit-btn"
            >
                ✏️ Edit Journal
            </a>


            <a
                href="journal/delete_journal.php?id=<?= $journal["id"] ?>"
                class="delete-btn"
                onclick="return confirm('Are you sure you want to permanently delete this journal entry?');"
            >
                🗑 Delete
            </a>

        </div>


    </article>


    <!-- ==========================
         AI REFLECTION
         COMING SOON
    ========================== -->

    <section class="reflection-card">

        <p class="section-tag">
            🌿 MindCheck Reflection
        </p>

        <h2>
            Your reflection will appear here.
        </h2>

        <p>
            We're going to add a supportive AI reflection
            to your journal entries next.
        </p>

    </section>


</main>

</body>

</html>