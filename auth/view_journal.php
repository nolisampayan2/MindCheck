<?php

$themeClass = strtolower($journal["theme"] ?? "default");

require_once __DIR__ . "/includes/auth_bootstrap.php";

$user_id = $_SESSION["user_id"];

if (!isset($_SESSION["csrf_token"]) || !is_string($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION["csrf_token"];

$allowedReturnMoods = ["All", "Happy", "Sad", "Anxious", "Calm", "Angry"];
$returnPage = isset($_GET["page"]) ? max(1, (int)$_GET["page"]) : 1;
$returnMood = isset($_GET["mood"]) && is_string($_GET["mood"])
    ? $_GET["mood"]
    : "All";
$returnSearch = isset($_GET["search"]) && is_string($_GET["search"])
    ? trim($_GET["search"])
    : "";

if (!in_array($returnMood, $allowedReturnMoods, true)) {
    $returnMood = "All";
}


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
        created_at,
        ai_emotion,
        ai_summary,
        ai_reflection,
        ai_analysis_status,
        ai_analyzed_at,
        ai_model,
        ai_prompt_version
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

$allowedEmotions = ["Happy", "Sad", "Anxious", "Angry", "Calm", "Neutral"];
$hasCompleteAiAnalysis = ($journal["ai_analysis_status"] ?? "not_analyzed") === "complete"
    && in_array($journal["ai_emotion"] ?? "", $allowedEmotions, true);
$effectiveEmotion = $hasCompleteAiAnalysis
    ? $journal["ai_emotion"]
    : ($journal["mood"] ?? "Neutral");

if (!in_array($effectiveEmotion, $allowedEmotions, true)) {
    $effectiveEmotion = "Neutral";
}

$analysisStatus = $journal["ai_analysis_status"] ?? "not_analyzed";
$analysisUnavailableMessage = match ($analysisStatus) {
    "pending" => "Analysis is still unavailable.",
    "failed" => "A supportive reflection is temporarily unavailable.",
    default => "No AI reflection is available for this journal.",
};

$moodEmoji = "😐";

switch ($effectiveEmotion) {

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

            <?= htmlspecialchars($effectiveEmotion, ENT_QUOTES, "UTF-8") ?>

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


            <form
                method="POST"
                action="journal/delete_journal.php"
                class="delete-form"
                onsubmit="return confirm('Are you sure you want to permanently delete this journal entry?');"
            >
                <input type="hidden" name="journal_id" value="<?= (int)$journal["id"] ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <input type="hidden" name="return_page" value="<?= $returnPage ?>">
                <input type="hidden" name="return_mood" value="<?= htmlspecialchars($returnMood) ?>">
                <input type="hidden" name="return_search" value="<?= htmlspecialchars($returnSearch) ?>">

                <button type="submit" class="delete-btn">
                    🗑 Delete
                </button>
            </form>

        </div>


    </article>


    <!-- ==========================
         SAVED AI REFLECTION
    ========================== -->

    <section class="reflection-card">

        <p class="section-tag">
            🌿 MindCheck Reflection
        </p>

        <?php if ($hasCompleteAiAnalysis): ?>

            <div class="analysis-block">
                <h2>Summary</h2>
                <p><?= htmlspecialchars($journal["ai_summary"] ?? "", ENT_QUOTES, "UTF-8") ?></p>
            </div>

            <div class="analysis-block">
                <h2>Supportive reflection</h2>
                <p><?= htmlspecialchars($journal["ai_reflection"] ?? "", ENT_QUOTES, "UTF-8") ?></p>
            </div>

        <?php else: ?>

            <h2>Supportive reflection</h2>
            <p class="reflection-placeholder">
                <?= htmlspecialchars($analysisUnavailableMessage, ENT_QUOTES, "UTF-8") ?>
            </p>

        <?php endif; ?>

    </section>


</main>

</body>

</html>
