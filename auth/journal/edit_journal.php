<?php

require_once __DIR__ . "/../includes/auth_bootstrap.php";

$user_id = $_SESSION["user_id"];

const EDIT_JOURNAL_MAX_CHARACTERS = 5000;

if (!isset($_SESSION["csrf_token"]) || !is_string($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION["csrf_token"];
$formError = null;

if (!isset($_GET["id"])) {
    header("Location: ../history.php");
    exit;
}

$journal_id = intval($_GET["id"]);

$stmt = $conn->prepare("
SELECT
    id,
    entry_type,
    prompt,
    journal_text,
    mood,
    theme,
    ai_analysis_status,
    ai_emotion,
    ai_summary,
    ai_reflection,
    ai_analyzed_at,
    ai_model,
    ai_prompt_version,
    updated_at
FROM journal_entries
WHERE id = ?
AND user_id = ?
");

$stmt->bind_param("ii", $journal_id, $user_id);

$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows == 0) {
    header("Location: ../history.php");
    exit;
}

$journal = $result->fetch_assoc();
$stmt->close();

if (($journal["entry_type"] ?? "text") !== "text") {
    header("Location: ../history.php");
    exit;
}

$showEditSuccess = false;
if ($_SERVER["REQUEST_METHOD"] !== "POST" && isset($_SESSION["journal_edit_success_id"])) {
    $showEditSuccess = is_int($_SESSION["journal_edit_success_id"])
        && $_SESSION["journal_edit_success_id"] === $journal_id;
    unset($_SESSION["journal_edit_success_id"]);
}

require_once __DIR__ . "/../includes/journal_ai_service.php";
/*MOOD DETECTION*/
function detectMood($text)
{
    $text = strtolower($text);

    $moods = [

        "Happy" => [
            "happy",
            "joy",
            "excited",
            "great",
            "good",
            "awesome",
            "wonderful",
            "amazing",
            "love",
            "smile",
            "grateful",
            "thankful",
            "blessed"
        ],

        "Sad" => [
            "sad",
            "cry",
            "lonely",
            "depressed",
            "heartbroken",
            "unhappy",
            "miserable",
            "down"
        ],

        "Anxious" => [
            "anxious",
            "nervous",
            "worried",
            "fear",
            "afraid",
            "panic",
            "overthinking",
            "stress"
        ],

        "Angry" => [
            "angry",
            "mad",
            "furious",
            "annoyed",
            "hate",
            "irritated",
            "upset"
        ],

        "Calm" => [
            "calm",
            "peaceful",
            "relaxed",
            "content",
            "comfortable"
        ]

    ];

    foreach ($moods as $mood => $keywords) {

        foreach ($keywords as $word) {

            if (strpos($text, $word) !== false) {
                return $mood;
            }

        }

    }

    return "Neutral";
}
/* ==========================
   UPDATE JOURNAL
========================== */

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $submittedCsrf = $_POST["csrf_token"] ?? null;
    $submittedText = is_string($_POST["journal_text"] ?? null)
        ? trim($_POST["journal_text"])
        : "";

    if (!is_string($submittedCsrf) || !hash_equals($csrfToken, $submittedCsrf)) {
        http_response_code(403);
        $formError = "Your session token was invalid. Please try again.";
    } elseif ($submittedText === "") {
        $formError = "Please write something before saving.";
    } elseif (mb_strlen($submittedText) > EDIT_JOURNAL_MAX_CHARACTERS) {
        $formError = "Your journal entry must be 5,000 characters or fewer.";
    } elseif ($submittedText === $journal["journal_text"]) {
        header("Location: ../history.php", true, 303);
        exit;
    } else {
        $previousText = $journal["journal_text"];
        $mood = detectMood($submittedText);
        $aiEnabled = isJournalAiEnabled();
        $analysisStatus = $aiEnabled ? "pending" : "disabled";
        $editSaved = false;

        try {
            $update = $conn->prepare(
                "UPDATE journal_entries
                 SET journal_text = ?,
                     mood = ?,
                     ai_analysis_status = ?,
                     updated_at = NOW()
                 WHERE id = ?
                 AND user_id = ?
                 AND journal_text = ?"
            );

            if ($update !== false) {
                $update->bind_param(
                    "sssiis",
                    $submittedText,
                    $mood,
                    $analysisStatus,
                    $journal_id,
                    $user_id,
                    $previousText
                );
                $editSaved = $update->execute() && $update->affected_rows === 1;
                $update->close();
            }
        } catch (Throwable $exception) {
            $editSaved = false;
        }

        if (!$editSaved) {
            $formError = "Your journal changes could not be saved. Please try again.";
        } else {
            if ($aiEnabled) {
                $analysis = analyzeJournalText($submittedText);
                $analysisStored = false;

                if ($analysis["ok"] === true) {
                    try {
                        $aiEmotion = $analysis["data"]["emotion"];
                        $aiSummary = $analysis["data"]["summary"];
                        $aiReflection = $analysis["data"]["reflection"];
                        $aiModel = $analysis["model"];
                        $aiPromptVersion = $analysis["prompt_version"];
                        $analysisUpdate = $conn->prepare(
                            "UPDATE journal_entries
                             SET ai_emotion = ?,
                                 ai_summary = ?,
                                 ai_reflection = ?,
                                 ai_analysis_status = 'complete',
                                 ai_analyzed_at = NOW(),
                                 ai_model = ?,
                                 ai_prompt_version = ?
                             WHERE id = ?
                             AND user_id = ?
                             AND journal_text = ?
                             AND ai_analysis_status = 'pending'"
                        );

                        if ($analysisUpdate !== false) {
                            $analysisUpdate->bind_param(
                                "sssssiis",
                                $aiEmotion,
                                $aiSummary,
                                $aiReflection,
                                $aiModel,
                                $aiPromptVersion,
                                $journal_id,
                                $user_id,
                                $submittedText
                            );
                            $analysisStored =
                                $analysisUpdate->execute() &&
                                $analysisUpdate->affected_rows === 1;
                            $analysisUpdate->close();
                        }
                    } catch (Throwable $exception) {
                        $analysisStored = false;
                    }
                }

                if (!$analysisStored) {
                    try {
                        $failedUpdate = $conn->prepare(
                            "UPDATE journal_entries
                             SET ai_analysis_status = 'failed'
                             WHERE id = ?
                             AND user_id = ?
                             AND journal_text = ?
                             AND ai_analysis_status = 'pending'"
                        );

                        if ($failedUpdate !== false) {
                            $failedUpdate->bind_param(
                                "iis",
                                $journal_id,
                                $user_id,
                                $submittedText
                            );
                            $failedUpdate->execute();
                            $failedUpdate->close();
                        }
                    } catch (Throwable $exception) {
                        // The edited journal is already safe; preserve its non-complete state.
                    }
                }
            }

            $_SESSION["journal_edit_success_id"] = $journal_id;
            header("Location: edit_journal.php?id=" . $journal_id, true, 303);
            exit;
        }
    }

    $journal["journal_text"] = $submittedText;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Journal</title>
    <link rel="stylesheet" href="../../assets/css/edit_journal.css">
    <link rel="stylesheet" href="../../assets/css/student-feedback.css">
    <link rel="stylesheet" href="../../assets/css/student-navbar.css">
</head>

<body class="<?= htmlspecialchars($journal['theme']) ?>">

<?php
$studentNavActive = "history";
$studentNavAuthBase = "../";
$studentNavRootBase = "../../";
require __DIR__ . "/../includes/student_navbar.php";
?>

<div class="edit-container">

    <h1>Continue Your Reflection 🌿</h1>

    <p class="subtitle">
        Your previous thoughts are waiting.
    </p>

    <form method="POST">

        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">

        <?php if ($formError !== null): ?>
            <p class="form-error" role="alert"><?= htmlspecialchars($formError) ?></p>
        <?php endif; ?>

        <label>Prompt</label>

      <div class="journal-info">

    <span class="prompt-badge">
        📝 <?php echo htmlspecialchars($journal["prompt"]); ?>
    </span>

</div>

        <label>Mood</label>

        <span class="mood-badge">

<?php
switch ($journal["mood"]) {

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

<hr class="journal-divider">

</span>

<div class="reflection-guide">

    <div class="reflection-guide-title">
        🌿 Reflection Guide
    </div>

    <p>
        Take a moment to think about what this experience means to you
        before continuing your reflection.
    </p>

    <div class="reflection-question">
        💭 What is one thing you would like to remember about this moment?
    </div>

</div>


        <textarea
            name="journal_text"
            maxlength="<?= EDIT_JOURNAL_MAX_CHARACTERS ?>"><?php echo htmlspecialchars($journal["journal_text"]); ?></textarea>

        <div class="button-group">

            <a href="../history.php" class="cancel-btn">
                Cancel
            </a>

            <button class="save-btn" type="submit">
                💾 Save Changes
            </button>   

        </div>

    </form>

</div>

<?php if ($showEditSuccess): ?>
    <dialog
        class="student-feedback-dialog student-feedback-dialog--success"
        data-feedback-dialog
        data-feedback-auto-open
        aria-labelledby="journal-updated-dialog-title"
        aria-describedby="journal-updated-dialog-description">

        <div class="student-feedback-dialog__content">
            <span class="student-feedback-dialog__icon student-feedback-dialog__icon--success" aria-hidden="true">🌱</span>

            <div>
                <p class="student-feedback-dialog__eyebrow student-feedback-dialog__eyebrow--success">Reflection updated</p>
                <h2 id="journal-updated-dialog-title">Journal Updated Successfully</h2>
                <p id="journal-updated-dialog-description">
                    Your changes have been saved safely to your private journal.
                </p>
            </div>
        </div>

        <div class="student-feedback-dialog__actions">
            <a
                href="../view_journal.php?id=<?= (int)$journal_id ?>"
                class="student-feedback-button student-feedback-button--primary"
                autofocus>
                View Journal Entry
            </a>

            <a
                href="../history.php"
                class="student-feedback-button student-feedback-button--secondary">
                Back to History
            </a>
        </div>

    </dialog>
<?php endif; ?>

<script src="../../assets/js/student-feedback.js"></script>
<script src="../../assets/js/student-navbar.js"></script>

</body>
</html>
