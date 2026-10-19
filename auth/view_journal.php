<?php

require_once __DIR__ . "/includes/auth_bootstrap.php";
require_once __DIR__ . "/includes/journal_safety_lifecycle.php";
require_once __DIR__ . "/includes/journal_safety_support.php";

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
        journal_safety_screenings.screening_status AS safety_screening_status,
        journal_safety_screenings.classification AS safety_classification,
        journal_safety_screenings.text_hash AS safety_text_hash,
        journal_drawings.journal_id AS drawing_journal_id
    FROM journal_entries
    LEFT JOIN journal_drawings
        ON journal_drawings.journal_id = journal_entries.id
    LEFT JOIN journal_safety_current_generations
        ON journal_safety_current_generations.journal_id = journal_entries.id
        AND BINARY journal_entries.entry_type = 'text'
    LEFT JOIN journal_safety_screenings
        ON journal_safety_screenings.journal_id = journal_safety_current_generations.journal_id
        AND journal_safety_screenings.screening_id = journal_safety_current_generations.screening_id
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

$isText = ($journal["entry_type"] ?? null) === "text";
$isDrawing = ($journal["entry_type"] ?? "text") === "drawing";
if ($isDrawing && $journal["drawing_journal_id"] === null) {
    header("Location: history.php");
    exit;
}

$supportPresentation = null;
$safetyStatus = $journal["safety_screening_status"] ?? null;
$safetyClassification = $journal["safety_classification"] ?? null;
$safetyTextHash = $journal["safety_text_hash"] ?? null;
$currentJournalText = is_string($journal["journal_text"] ?? null)
    ? $journal["journal_text"]
    : "";
$targetedSafetyClassifications = ["potential_distress", "potential_self_harm"];

if (
    $isText
    && $safetyStatus === "complete"
    && is_string($safetyClassification)
    && in_array($safetyClassification, $targetedSafetyClassifications, true)
    && is_string($safetyTextHash)
    && preg_match('/\A[a-f0-9]{64}\z/D', $safetyTextHash) === 1
    && hash_equals($safetyTextHash, journalSafetyTextHash($currentJournalText))
) {
    $supportPresentation = journalSafetySupportPresentation($safetyClassification);
}


/* ==========================
   MOOD DISPLAY
========================== */

$allowedEmotions = ["Happy", "Sad", "Anxious", "Angry", "Calm", "Neutral"];
$hasCompleteAiAnalysis = journalAiReflectionIsDisplayable($journal);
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
$showAiReflectionCallout = $hasCompleteAiAnalysis
    && (
        trim((string) ($journal["ai_summary"] ?? "")) !== ""
        || trim((string) ($journal["ai_reflection"] ?? "")) !== ""
    );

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

<main
    class="view-journal-container"
    data-theme="<?= htmlspecialchars($themeClass, ENT_QUOTES, "UTF-8") ?>"
    data-entry-type="<?= $isDrawing ? "drawing" : "text" ?>">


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

            <header class="journal-entry-header creative-entry-header">
                <div class="creative-journal-label"><span aria-hidden="true">🎨</span> Creative Journal</div>

                <h1>Creative Journal</h1>

                <time
                    class="journal-date"
                    datetime="<?= htmlspecialchars(date("c", strtotime($journal["created_at"])), ENT_QUOTES, "UTF-8") ?>">
                    <?= date("F j, Y • g:i A", strtotime($journal["created_at"])) ?>
                </time>
            </header>

            <div class="creative-artwork">
                <img
                    src="journal/drawing_image.php?journal_id=<?= (int)$journal["id"] ?>"
                    alt="Your saved creative journal artwork"
                >
            </div>

        <?php else: ?>

        <header class="journal-entry-header">
            <p class="prompt-label">Reflection Prompt</p>

            <h1>
                <?= htmlspecialchars($journal["prompt"]) ?>
            </h1>

            <div class="journal-meta">
                <time
                    class="journal-date"
                    datetime="<?= htmlspecialchars(date("c", strtotime($journal["created_at"])), ENT_QUOTES, "UTF-8") ?>">
                    <?= date(
                        "F j, Y • g:i A",
                        strtotime($journal["created_at"])
                    ) ?>
                </time>

                <div class="journal-mood">
                    <span aria-hidden="true"><?= $moodEmoji ?></span>
                    <span><?= htmlspecialchars($effectiveEmotion, ENT_QUOTES, "UTF-8") ?></span>
                </div>
            </div>
        </header>

        <?php if ($showAiReflectionCallout): ?>
            <aside class="reflection-ready" aria-labelledby="reflection-ready-title">
                <span class="reflection-ready-icon" aria-hidden="true">✨</span>
                <div class="reflection-ready-copy">
                    <h2 id="reflection-ready-title">Your reflection is ready</h2>
                    <p>MindCheck created a short reflection from this journal.</p>
                </div>
                <a href="#journal-reflection" class="reflection-ready-link">View Reflection <span aria-hidden="true">↓</span></a>
            </aside>
        <?php endif; ?>


        <!-- JOURNAL TEXT -->

        <div class="journal-content" aria-label="Your journal reflection">

            <?= nl2br(
                htmlspecialchars($journal["journal_text"])
            ) ?>

        </div>

        <?php if ($supportPresentation !== null): ?>
            <section class="support-guidance" aria-labelledby="support-guidance-title">
                <p class="support-guidance-label">Support is available</p>
                <h2 id="support-guidance-title">
                    <?= htmlspecialchars($supportPresentation["heading"], ENT_QUOTES, "UTF-8") ?>
                </h2>
                <p class="support-guidance-message">
                    <?= htmlspecialchars($supportPresentation["message"], ENT_QUOTES, "UTF-8") ?>
                </p>

                <?php if ($supportPresentation["show_resources"] && $supportPresentation["resources"] !== []): ?>
                    <div class="support-resources" aria-label="Support services">
                        <?php foreach ($supportPresentation["resources"] as $resource): ?>
                            <article class="support-resource">
                                <h3><?= htmlspecialchars($resource["display_name"], ENT_QUOTES, "UTF-8") ?></h3>
                                <p><?= htmlspecialchars($resource["purpose"], ENT_QUOTES, "UTF-8") ?></p>
                                <ul>
                                    <?php foreach ($resource["contacts"] as $contact): ?>
                                        <li>
                                            <span><?= htmlspecialchars($contact["label"], ENT_QUOTES, "UTF-8") ?>:</span>
                                            <strong><?= htmlspecialchars($contact["value"], ENT_QUOTES, "UTF-8") ?></strong>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>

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
                <span aria-hidden="true">✏️</span> Edit Journal
            </a>
            <?php else: ?>
            <a
                href="journal/drawing_image.php?journal_id=<?= (int)$journal["id"] ?>&amp;download=1"
                class="download-btn"
            >
                Download Drawing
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
                    <span aria-hidden="true">🗑</span> Delete
                </button>
            </form>

        </div>


    </article>


    <!-- ==========================
         SAVED AI REFLECTION
    ========================== -->

    <?php if (!$isDrawing): ?>

    <section
        class="reflection-card"
        id="journal-reflection"
        aria-labelledby="journal-reflection-title">

        <p class="section-tag">
            <span aria-hidden="true">🌿</span> MindCheck Reflection
        </p>

        <h2 id="journal-reflection-title">Your Reflection</h2>

        <?php if ($hasCompleteAiAnalysis): ?>

            <div class="analysis-block">
                <h3>Summary</h3>
                <p><?= htmlspecialchars($journal["ai_summary"] ?? "", ENT_QUOTES, "UTF-8") ?></p>
            </div>

            <div class="analysis-block">
                <h3>Supportive reflection</h3>
                <p><?= htmlspecialchars($journal["ai_reflection"] ?? "", ENT_QUOTES, "UTF-8") ?></p>
            </div>

            <div class="ai-reflection-context" aria-label="About this AI-generated reflection">
                <p class="ai-reflection-disclaimer">
                    <?= htmlspecialchars(journalAiDisclaimerText(), ENT_QUOTES, "UTF-8") ?>
                </p>
                <div class="ai-general-support">
                    <h3>Support for difficult feelings</h3>
                    <p><?= htmlspecialchars(journalAiGeneralSupportMessage(), ENT_QUOTES, "UTF-8") ?></p>
                </div>
            </div>

        <?php else: ?>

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
