<?php

require_once __DIR__ . "/includes/auth_bootstrap.php";

$user_id = $_SESSION["user_id"];

if (!isset($_SESSION["csrf_token"]) || !is_string($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION["csrf_token"];

$allowedReturnMoods = ["All", "Happy", "Sad", "Anxious", "Calm", "Angry", "Neutral"];
$allowedReturnTypes = ["all", "text", "drawing"];
$returnPage = isset($_GET["page"]) ? max(1, (int)$_GET["page"]) : 1;
$returnType = isset($_GET["type"]) && is_string($_GET["type"])
    ? strtolower($_GET["type"])
    : "all";
$returnMood = isset($_GET["mood"]) && is_string($_GET["mood"])
    ? $_GET["mood"]
    : "All";
$returnSearch = isset($_GET["search"]) && is_string($_GET["search"])
    ? trim($_GET["search"])
    : "";

if (!in_array($returnMood, $allowedReturnMoods, true)) {
    $returnMood = "All";
}

if (!in_array($returnType, $allowedReturnTypes, true)) {
    $returnType = "all";
}

if ($returnType === "drawing") {
    $returnMood = "All";
    $returnSearch = "";
}

$historyReturnUrl = "history.php?" . http_build_query([
    "type" => $returnType,
    "mood" => $returnMood,
    "search" => $returnSearch,
    "page" => $returnPage
], "", "&", PHP_QUERY_RFC3986);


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
        journal_entries.id,
        journal_entries.entry_type,
        journal_entries.prompt,
        journal_entries.journal_text,
        journal_entries.mood,
        journal_entries.theme,
        journal_entries.created_at,
        journal_entries.ai_emotion,
        journal_entries.ai_summary,
        journal_entries.ai_reflection,
        journal_entries.ai_analysis_status,
        journal_entries.ai_analyzed_at,
        journal_entries.ai_model,
        journal_entries.ai_prompt_version,
        journal_drawings.journal_id AS drawing_journal_id
    FROM journal_entries
    LEFT JOIN journal_drawings
        ON journal_drawings.journal_id = journal_entries.id
    WHERE journal_entries.id = ?
    AND journal_entries.user_id = ?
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

$isDrawing = ($journal["entry_type"] ?? "text") === "drawing";
if ($isDrawing && $journal["drawing_journal_id"] === null) {
    header("Location: history.php");
    exit;
}


/* ==========================
   MOOD DISPLAY
========================== */

$allowedEmotions = ["Happy", "Sad", "Anxious", "Angry", "Calm", "Neutral"];
$hasCompleteAiAnalysis = !$isDrawing
    && ($journal["ai_analysis_status"] ?? "not_analyzed") === "complete"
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

$allowedThemeClasses = ["default", "calm", "ocean", "blossom", "dark", "sunny"];
$storedTheme = is_string($journal["theme"] ?? null)
    ? strtolower($journal["theme"])
    : "default";
$themeClass = $isDrawing
    ? "creative"
    : (in_array($storedTheme, $allowedThemeClasses, true) ? $storedTheme : "default");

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

    <link
        rel="stylesheet"
        href="../assets/css/student-feedback.css"
    >
    <link
        rel="stylesheet"
        href="../assets/css/student-navbar.css"
    >

</head>

<body>

<?php
$studentNavActive = "history";
$studentNavAuthBase = "";
$studentNavRootBase = "../";
require __DIR__ . "/includes/student_navbar.php";
?>

<main class="view-journal-container">


    <!-- ==========================
         BACK BUTTON
    ========================== -->

    <a
        href="<?= htmlspecialchars($historyReturnUrl, ENT_QUOTES, "UTF-8") ?>"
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


        <?php if ($isDrawing): ?>

            <div class="creative-journal-label">🎨 Creative Journal</div>

            <h1>Creative Journal</h1>

            <p class="journal-date">
                <?= date("F j, Y • g:i A", strtotime($journal["created_at"])) ?>
            </p>

            <div class="creative-artwork">
                <img
                    src="journal/drawing_image.php?journal_id=<?= (int)$journal["id"] ?>"
                    alt="Your saved creative journal artwork"
                >
            </div>

        <?php else: ?>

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

        <?php endif; ?>


        <!-- ==========================
             ACTION BUTTONS
        ========================== -->

        <div class="journal-actions">

            <?php if (!$isDrawing): ?>
            <a
                href="journal/edit_journal.php?id=<?= $journal["id"] ?>"
                class="edit-btn"
            >
                ✏️ Edit Journal
            </a>
            <?php endif; ?>


            <form
                method="POST"
                action="journal/delete_journal.php"
                class="delete-form"
                data-feedback-confirm
            >
                <input type="hidden" name="journal_id" value="<?= (int)$journal["id"] ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <input type="hidden" name="return_page" value="<?= $returnPage ?>">
                <input type="hidden" name="return_type" value="<?= htmlspecialchars($returnType, ENT_QUOTES, "UTF-8") ?>">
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

    <?php if (!$isDrawing): ?>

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

    <?php endif; ?>


</main>

<dialog
    class="student-feedback-dialog"
    data-feedback-dialog
    aria-labelledby="delete-journal-dialog-title"
    aria-describedby="delete-journal-dialog-description">

    <div class="student-feedback-dialog__content">
        <span class="student-feedback-dialog__icon" aria-hidden="true">🗑️</span>

        <div>
            <p class="student-feedback-dialog__eyebrow">Delete journal</p>
            <h2 id="delete-journal-dialog-title">Delete this journal?</h2>
            <p id="delete-journal-dialog-description">
                This journal will be permanently deleted and cannot be undone.
            </p>
        </div>
    </div>

    <div class="student-feedback-dialog__actions">
        <button
            type="button"
            class="student-feedback-button student-feedback-button--cancel"
            data-feedback-cancel
            autofocus>
            Cancel
        </button>

        <button
            type="button"
            class="student-feedback-button student-feedback-button--danger"
            data-feedback-confirm-action>
            Delete Journal
        </button>
    </div>

</dialog>

<script src="../assets/js/student-feedback.js"></script>
<script src="../assets/js/student-navbar.js"></script>

</body>

</html>
