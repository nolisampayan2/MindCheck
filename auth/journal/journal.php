<?php

require_once __DIR__ . "/../includes/auth_bootstrap.php";
require_once __DIR__ . "/../includes/journal_ai_service.php";
require_once __DIR__ . "/../includes/journal_prompts.php";
require_once __DIR__ . "/../includes/journal_safety_service.php";
require_once __DIR__ . "/../includes/journal_safety_lifecycle.php";

$user_id = $_SESSION["user_id"];

const JOURNAL_MAX_CHARACTERS = 5000;

$allowedThemes = ["default", "ocean", "blossom", "dark", "sunny"];
$activePrompts = fetchActiveJournalPrompts($conn);
$selectedCatalogPrompt = null;
$submittedPromptId = null;

if (!isset($_SESSION["csrf_token"]) || !is_string($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}
if ($_SERVER["REQUEST_METHOD"] !== "POST" && (!isset($_SESSION["journal_submission_nonce"]) || !is_string($_SESSION["journal_submission_nonce"]))) {
    $_SESSION["journal_submission_nonce"] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION["csrf_token"];
$formError = null;
$savedJournalId = null;

if ($_SERVER["REQUEST_METHOD"] !== "POST" && isset($_SESSION["journal_save_success_id"])) {
    $savedJournalId = is_int($_SESSION["journal_save_success_id"])
        && $_SESSION["journal_save_success_id"] > 0
        ? $_SESSION["journal_save_success_id"]
        : null;
    unset($_SESSION["journal_save_success_id"]);
}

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

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $submittedCsrf = $_POST["csrf_token"] ?? null;
    $submittedNonce = $_POST["submission_nonce"] ?? null;
    $sessionNonce = $_SESSION["journal_submission_nonce"] ?? null;
    $submittedPromptId = parseJournalPromptId($_POST["prompt_id"] ?? null);
    if ($submittedPromptId !== null) {
        $selectedCatalogPrompt = findActiveJournalPrompt($conn, $submittedPromptId);
    }
    $journal_text = is_string($_POST["journal_text"] ?? null) ? trim($_POST["journal_text"]) : "";
    $theme = is_string($_POST["theme"] ?? null) ? $_POST["theme"] : "";

    if (!is_string($submittedCsrf) || !hash_equals($csrfToken, $submittedCsrf)) {
        http_response_code(403);
        $formError = "Your session token was invalid. Please try again.";
    } elseif (!is_string($submittedNonce) || !is_string($sessionNonce) || !hash_equals($sessionNonce, $submittedNonce)) {
        http_response_code(409);
        $formError = "This journal submission has already been used. Please submit again.";
        $_SESSION["journal_submission_nonce"] = bin2hex(random_bytes(32));
    } elseif ($journal_text === "") {
        $formError = "Please write something before saving.";
    } elseif (mb_strlen($journal_text) > JOURNAL_MAX_CHARACTERS) {
        $formError = "Your journal entry must be 5,000 characters or fewer.";
    } elseif ($submittedPromptId === null || $selectedCatalogPrompt === null) {
        $formError = "Please choose one of the available reflection prompts.";
    } elseif (!in_array($theme, $allowedThemes, true)) {
        $formError = "Please choose one of the available journal themes.";
    } else {
        unset($_SESSION["journal_submission_nonce"]);
        $mood = detectMood($journal_text);
        $aiEnabled = isJournalAiEnabled();
        $analysisStatus = $aiEnabled ? "pending" : "disabled";
        $safetyEnabled = isJournalSafetyEnabled();
        $safetyTextHash = journalSafetyTextHash($journal_text);
        $safetyPendingEstablished = false;
        $journalId = 0;
        $journalSaved = false;
        $promptUnavailableAtInsert = false;
        $transactionStarted = false;

        try {
            if (!$conn->begin_transaction()) {
                throw new RuntimeException("Journal transaction could not be started.");
            }
            $transactionStarted = true;

            $stmt = $conn->prepare(
                "INSERT INTO journal_entries
                    (user_id, prompt_id, prompt, journal_text, mood, theme, ai_analysis_status)
                 SELECT ?, prompt_id, prompt_text, ?, ?, ?, ?
                 FROM journal_prompts
                 WHERE prompt_id = ? AND BINARY status = 'active'"
            );
            if ($stmt !== false) {
                $stmt->bind_param("issssi", $user_id, $journal_text, $mood, $theme, $analysisStatus, $submittedPromptId);
                $insertExecuted = $stmt->execute();
                $journalSaved = $insertExecuted && $stmt->affected_rows === 1;
                $promptUnavailableAtInsert = $insertExecuted && $stmt->affected_rows === 0;
                if ($journalSaved) {
                    $journalId = mysqli_insert_id($conn);
                }
                $stmt->close();
            }

            if (!$journalSaved || $journalId <= 0) {
                if (!$conn->rollback()) {
                    throw new RuntimeException("Journal transaction could not be rolled back.");
                }
                $transactionStarted = false;
            } else {
                if (!$conn->query("SAVEPOINT journal_inserted")) {
                    throw new RuntimeException("Journal savepoint could not be created.");
                }

                $safetyInitialization = establishJournalSafetyState(
                    $conn,
                    $journalId,
                    $user_id,
                    $journal_text,
                    $safetyEnabled
                );

                if ($safetyInitialization["ok"] === true) {
                    $safetyPendingEstablished = $safetyEnabled;
                } else {
                    if (!$conn->query("ROLLBACK TO SAVEPOINT journal_inserted")) {
                        throw new RuntimeException("Safety initialization could not be isolated.");
                    }
                    $safetyPendingEstablished = false;
                }

                if (!$conn->commit()) {
                    throw new RuntimeException("Journal transaction could not be committed.");
                }
                $transactionStarted = false;
            }
        } catch (Throwable $exception) {
            if ($transactionStarted) {
                $conn->rollback();
            }
            $journalSaved = false;
            $safetyPendingEstablished = false;
        }

        if (!$journalSaved || $journalId <= 0) {
            $_SESSION["journal_submission_nonce"] = bin2hex(random_bytes(32));
            $selectedCatalogPrompt = null;
            $submittedPromptId = null;
            $formError = $promptUnavailableAtInsert
                ? "That reflection prompt is no longer available. Please choose another prompt and try again."
                : "Your journal could not be saved. Please try again.";
        } else {
            if ($aiEnabled) {
                $analysis = analyzeJournalText($journal_text);
                $analysisStored = false;

                if ($analysis["ok"] === true) {
                    try {
                        $aiEmotion = $analysis["data"]["emotion"];
                        $aiSummary = $analysis["data"]["summary"];
                        $aiReflection = $analysis["data"]["reflection"];
                        $aiModel = $analysis["model"];
                        $aiPromptVersion = $analysis["prompt_version"];
                        $analysisStmt = $conn->prepare(
                            "UPDATE journal_entries
                             SET ai_emotion = ?, ai_summary = ?, ai_reflection = ?,
                                 ai_analysis_status = 'complete', ai_analyzed_at = NOW(),
                                 ai_model = ?, ai_prompt_version = ?
                             WHERE id = ?
                             AND user_id = ?
                             AND journal_text = ?
                             AND ai_analysis_status = 'pending'"
                        );
                        if ($analysisStmt !== false) {
                            $analysisStmt->bind_param(
                                "sssssiis",
                                $aiEmotion,
                                $aiSummary,
                                $aiReflection,
                                $aiModel,
                                $aiPromptVersion,
                                $journalId,
                                $user_id,
                                $journal_text
                            );
                            $analysisStored = $analysisStmt->execute() && $analysisStmt->affected_rows === 1;
                            $analysisStmt->close();
                        }
                    } catch (Throwable $exception) {
                        $analysisStored = false;
                    }
                }

                if (!$analysisStored) {
                    try {
                        $failedStmt = $conn->prepare(
                            "UPDATE journal_entries SET ai_analysis_status = 'failed'
                             WHERE id = ?
                             AND user_id = ?
                             AND journal_text = ?
                             AND ai_analysis_status = 'pending'"
                        );
                        if ($failedStmt !== false) {
                            $failedStmt->bind_param("iis", $journalId, $user_id, $journal_text);
                            $failedStmt->execute();
                            $failedStmt->close();
                        }
                    } catch (Throwable $exception) {
                        // The journal is already saved; leave its non-complete state intact.
                    }
                }
            }

            if ($safetyPendingEstablished) {
                try {
                    $safetyAnalysis = screenJournalSafety($journal_text);
                } catch (Throwable $exception) {
                    $safetyAnalysis = journalSafetyFailure(
                        "PROVIDER_ERROR",
                        journalSafetyModel()
                    );
                }

                if ($safetyAnalysis["ok"] === true) {
                    persistJournalSafetySuccess(
                        $conn,
                        $journalId,
                        $user_id,
                        $journal_text,
                        $safetyTextHash,
                        $safetyAnalysis["data"]["classification"],
                        $safetyAnalysis["model"],
                        $safetyAnalysis["prompt_version"]
                    );
                } else {
                    $safetyErrorCode = is_string($safetyAnalysis["error_code"] ?? null)
                        ? $safetyAnalysis["error_code"]
                        : "PROVIDER_ERROR";
                    $safetyModel = is_string($safetyAnalysis["model"] ?? null)
                        ? $safetyAnalysis["model"]
                        : null;
                    $safetyPromptVersion = is_string($safetyAnalysis["prompt_version"] ?? null)
                        ? $safetyAnalysis["prompt_version"]
                        : null;

                    persistJournalSafetyFailure(
                        $conn,
                        $journalId,
                        $user_id,
                        $journal_text,
                        $safetyTextHash,
                        $safetyErrorCode,
                        $safetyModel,
                        $safetyPromptVersion
                    );
                }
            }

            unset($_SESSION["journal_save_success_id"]);
            header("Location: ../view_journal.php?id=" . $journalId, true, 303);
            exit;
        }
    }
}

if (!isset($_SESSION["journal_submission_nonce"]) || !is_string($_SESSION["journal_submission_nonce"])) {
    $_SESSION["journal_submission_nonce"] = bin2hex(random_bytes(32));
}
$submissionNonce = $_SESSION["journal_submission_nonce"];

$presentedTheme = isset($theme) && in_array($theme, $allowedThemes, true)
    ? $theme
    : "default";
?>

<!DOCTYPE html>
<html lang="en">

<head>
<link rel="icon" href="../../assets/favicon/favicon.ico" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="../../assets/favicon/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="../../assets/favicon/favicon-16x16.png">
<link rel="apple-touch-icon" sizes="180x180" href="../../assets/favicon/apple-touch-icon.png">
<link rel="manifest" href="../../assets/favicon/site.webmanifest">

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Journal | MindCheck</title>

    <link rel="stylesheet"
    href="../../assets/css/journal.css">

    <link rel="stylesheet"
    href="../../assets/css/student-navbar.css">

    <link rel="stylesheet"
    href="../../assets/css/student-feedback.css">

</head>

<body>

    <?php
    $studentNavActive = "journal";
    $studentNavAuthBase = "../";
    $studentNavRootBase = "../../";
    require __DIR__ . "/../includes/student_navbar.php";
    ?>


    <!-- ==========================
         JOURNAL MAIN
    ========================== -->

    <main class="journal-container">


        <!-- ==========================
             PROMPT SCREEN
        ========================== -->

        <section class="prompt-section" id="promptScreen"<?= $formError !== null && $selectedCatalogPrompt !== null ? ' style="display: none;"' : '' ?>>

            <?php if ($formError !== null && $selectedCatalogPrompt === null): ?>
                <p class="form-error" role="alert"><?= htmlspecialchars($formError) ?></p>
            <?php endif; ?>

            <div class="prompt-icon">
                🌱
            </div>

            <p class="section-tag">
                A moment for yourself
            </p>

            <h1 id="promptSelectionHeading">
                What would you like to reflect on today?
            </h1>

            <p class="prompt-description">
                Choose a prompt that feels right for you.
                There is no right or wrong answer.
            </p>

            <p class="prompt-selection-error form-error" id="promptSelectionError" role="alert" hidden>
                Choose a reflection prompt before continuing.
            </p>


            <!-- PROMPT OPTIONS -->

            <?php if ($activePrompts === []): ?>
                <p class="form-error" role="status">
                    Reflection prompts are temporarily unavailable. Please try again later.
                </p>
            <?php endif; ?>

            <div
                class="prompt-grid"
                id="promptSelectionGroup"
                role="group"
                aria-labelledby="promptSelectionHeading"
                aria-describedby="promptSelectionError">
                <?php if ($activePrompts !== []): ?>
                    <?php foreach ($activePrompts as $catalogPrompt): ?>
                        <button
                            type="button"
                            class="prompt-card"
                            aria-pressed="false"
                            data-prompt-id="<?= htmlspecialchars((string) $catalogPrompt["prompt_id"], ENT_QUOTES, "UTF-8") ?>"
                            data-prompt-text="<?= htmlspecialchars((string) $catalogPrompt["prompt_text"], ENT_QUOTES, "UTF-8") ?>">
                            <span class="prompt-card-icon">
                                <?= htmlspecialchars((string) $catalogPrompt["icon"], ENT_QUOTES, "UTF-8") ?>
                            </span>
                            <span>
                                <strong><?= htmlspecialchars((string) $catalogPrompt["title"], ENT_QUOTES, "UTF-8") ?></strong><br>
                                <?= htmlspecialchars((string) $catalogPrompt["prompt_text"], ENT_QUOTES, "UTF-8") ?>
                            </span>
                        </button>
                    <?php endforeach; ?>
                <?php endif; ?>

                <a class="creative-prompt-card" href="draw_journal.php">
                    <span class="prompt-card-icon" aria-hidden="true">🎨</span>
                    <span class="creative-prompt-copy">
                        <strong>Express Yourself</strong>
                        <span>Draw, doodle, and express yourself creatively.</span>
                        <span class="creative-prompt-action">Start Drawing →</span>
                    </span>
                </a>
            </div>

            <?php if ($activePrompts !== []): ?>
                <button
                    type="button"
                    class="continue-btn"
                    id="continueBtn">
                    Continue →
                </button>
            <?php endif; ?>

        </section>


        <!-- ==========================
             WRITING SCREEN
        ========================== -->

       <section
    class="writing-section"
    id="writingScreen"
    data-theme="<?= htmlspecialchars($presentedTheme, ENT_QUOTES, "UTF-8") ?>"<?= $formError !== null && $selectedCatalogPrompt !== null ? ' style="display: block;"' : '' ?>>

    <form method="POST">

        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
        <input type="hidden" name="submission_nonce" value="<?= htmlspecialchars($submissionNonce) ?>">

        <?php if ($formError !== null): ?>
            <p class="form-error" role="alert"><?= htmlspecialchars($formError) ?></p>
        <?php endif; ?>

        <!-- Hidden Prompt -->

        <input
            type="hidden"
            name="prompt_id"
            id="promptInput"
            value="<?= htmlspecialchars($submittedPromptId === null ? '' : (string) $submittedPromptId) ?>">

            <input
    type="hidden"
    name="theme"
    id="themeInput"
    value="<?= htmlspecialchars($presentedTheme, ENT_QUOTES, "UTF-8") ?>">

        <header class="writing-intro">
            <p class="section-tag">🌿 Your private reflection space</p>
            <h1 id="writingTitle" tabindex="-1">Let your thoughts unfold</h1>
            <p>Take your time. There is no perfect way to begin.</p>
        </header>

        <div class="journal-paper">

    <header class="journal-paper-header">
        <div class="selected-prompt">
            <span class="prompt-label">A thought to begin with</span>
            <h2 id="selectedPrompt">
                <?= htmlspecialchars($selectedCatalogPrompt === null ? "Choose a reflection prompt" : (string) $selectedCatalogPrompt["prompt_text"]) ?>
            </h2>
        </div>

        <div class="theme-switcher" aria-labelledby="theme-title">

        <div class="theme-heading">
            <p class="theme-title" id="theme-title">Choose your journal style</p>
            <span aria-hidden="true">✦</span>
        </div>

        <div class="theme-buttons">

            <button
                type="button"
                class="theme-btn<?= $presentedTheme === "default" ? " active" : "" ?>"
                aria-pressed="<?= $presentedTheme === "default" ? "true" : "false" ?>"
                data-theme="default">
                🌿 Calm
            </button>

            <button
                type="button"
                class="theme-btn<?= $presentedTheme === "ocean" ? " active" : "" ?>"
                aria-pressed="<?= $presentedTheme === "ocean" ? "true" : "false" ?>"
                data-theme="ocean">
                🌊 Ocean
            </button>

            <button
                type="button"
                class="theme-btn<?= $presentedTheme === "blossom" ? " active" : "" ?>"
                aria-pressed="<?= $presentedTheme === "blossom" ? "true" : "false" ?>"
                data-theme="blossom">
                🌸 Blossom
            </button>

            <button
                type="button"
                class="theme-btn<?= $presentedTheme === "dark" ? " active" : "" ?>"
                aria-pressed="<?= $presentedTheme === "dark" ? "true" : "false" ?>"
                data-theme="dark">
                🌙 Dark
            </button>

            <button
                type="button"
                class="theme-btn<?= $presentedTheme === "sunny" ? " active" : "" ?>"
                aria-pressed="<?= $presentedTheme === "sunny" ? "true" : "false" ?>"
                data-theme="sunny">
                ☀️ Sunny
            </button>

        </div>

        </div>
    </header>

    <div class="writing-canvas">
        <label class="visually-hidden" for="journalText">Write your journal reflection</label>
        <textarea
            id="journalText"
            name="journal_text"
            maxlength="<?= JOURNAL_MAX_CHARACTERS ?>"
            aria-describedby="writingPrivacyNote journalCharacterCount"
            placeholder="Begin wherever feels natural..."><?= htmlspecialchars($journal_text ?? '') ?></textarea>
        <div class="writing-status">
            <p class="writing-note" id="writingPrivacyNote">Your reflection stays private to your MindCheck account.</p>
            <output
                class="character-counter"
                id="journalCharacterCount"
                for="journalText"><?= mb_strlen($journal_text ?? "") ?> / <?= JOURNAL_MAX_CHARACTERS ?></output>
        </div>
    </div>

</div>

        <div class="reflection-actions">
            <button type="submit" class="save-journal-btn">
                Finish Reflection <span aria-hidden="true">→</span>
            </button>
        </div>

    </form>

</section>


    </main>

    <?php if ($savedJournalId !== null): ?>
        <dialog
            class="student-feedback-dialog student-feedback-dialog--success"
            data-feedback-dialog
            data-feedback-auto-open
            aria-labelledby="journal-saved-dialog-title"
            aria-describedby="journal-saved-dialog-description">

            <div class="student-feedback-dialog__content">
                <span class="student-feedback-dialog__icon student-feedback-dialog__icon--success" aria-hidden="true">🌱</span>

                <div>
                    <p class="student-feedback-dialog__eyebrow student-feedback-dialog__eyebrow--success">Reflection complete</p>
                    <h2 id="journal-saved-dialog-title">Journal Saved Successfully</h2>
                    <p id="journal-saved-dialog-description">
                        Your reflection has been saved safely to your private journal.
                    </p>
                </div>
            </div>

            <div class="student-feedback-dialog__actions">
                <a
                    href="../view_journal.php?id=<?= (int)$savedJournalId ?>"
                    class="student-feedback-button student-feedback-button--primary"
                    autofocus>
                    View Journal Entry
                </a>

                <a
                    href="journal.php"
                    class="student-feedback-button student-feedback-button--secondary">
                    Write Another
                </a>
            </div>

        </dialog>
    <?php endif; ?>


    <!-- ==========================
         JAVASCRIPT
    ========================== -->
  <script src="../../assets/js/journal.js"></script>
  <script src="../../assets/js/student-feedback.js"></script>
  <script src="../../assets/js/student-navbar.js"></script>
</body>

</html>
