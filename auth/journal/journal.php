<?php

session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: ../login.php");
    exit;
}

require_once "../../database/connection.php";

$user_id = $_SESSION["user_id"];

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

    $prompt = $_POST["prompt"] ?? "";
    $journal_text = trim($_POST["journal_text"] ?? "");
    $mood = detectMood($journal_text);
    $theme = $_POST["theme"] ?? "default";

    if (empty($journal_text)) {

        echo "<script>
                alert('Please write something before saving.');
              </script>";

    } else {

        $stmt = $conn->prepare(
"INSERT INTO journal_entries
(user_id, prompt, journal_text, mood, theme)
VALUES (?, ?, ?, ?, ?)"
);

        $stmt->bind_param(
"issss",
$user_id,
$prompt,
$journal_text,
$mood,
$theme
);

        if ($stmt->execute()) {

            echo "<script>
                    alert('Journal entry saved successfully! 💚');
                    window.location.href = 'journal.php';
                  </script>";

        } else {

            echo "Error saving journal entry.";

        }

        $stmt->close();

    }

}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Journal | MindCheck</title>

    <link rel="stylesheet"
    href="../../assets/css/journal.css">

</head>

<body>

    <!-- ==========================
         NAVBAR
    ========================== -->

    <header class="journal-navbar">

        <div class="brand">
            🌿 MindCheck
        </div>

        <a href="../dashboard.php" class="back-dashboard">
            ← Dashboard
        </a>

    </header>


    <!-- ==========================
         JOURNAL MAIN
    ========================== -->

    <main class="journal-container">


        <!-- ==========================
             PROMPT SCREEN
        ========================== -->

        <section class="prompt-section" id="promptScreen">

            <div class="prompt-icon">
                🌱
            </div>

            <p class="section-tag">
                A moment for yourself
            </p>

            <h1>
                What would you like to reflect on today?
            </h1>

            <p class="prompt-description">
                Choose a prompt that feels right for you.
                There is no right or wrong answer.
            </p>


            <!-- PROMPT OPTIONS -->

            <div class="prompt-grid">

                <button
                    type="button"
                    class="prompt-card"
                    aria-pressed="false"
                    data-prompt="How are you feeling today?">

                    <span class="prompt-card-icon">
                        💭
                    </span>

                    <span>
                        How are you feeling today?
                    </span>

                </button>


                <button
                    type="button"
                    class="prompt-card"
                    aria-pressed="false"
                    data-prompt="What has been on your mind lately?">

                    <span class="prompt-card-icon">
                        🌿
                    </span>

                    <span>
                        What has been on your mind lately?
                    </span>

                </button>


                <button
                    type="button"
                    class="prompt-card"
                    aria-pressed="false"
                    data-prompt="What is one thing you are grateful for?">

                    <span class="prompt-card-icon">
                        ✨
                    </span>

                    <span>
                        What is one thing you are grateful for?
                    </span>

                </button>


                <button
                    type="button"
                    class="prompt-card"
                    aria-pressed="false"
                    data-prompt="Write freely">

                    <span class="prompt-card-icon">
                        📝
                    </span>

                    <span>
                        Write freely
                    </span>

                </button>

            </div>


            <button
                type="button"
                class="continue-btn"
                id="continueBtn"
                disabled>

                Continue →

            </button>

        </section>


        <!-- ==========================
             WRITING SCREEN
        ========================== -->

       <section
    class="writing-section"
    id="writingScreen">

    <form method="POST">

        <!-- Hidden Prompt -->

        <input
            type="hidden"
            name="prompt"
            id="promptInput">

            <input
    type="hidden"
    name="theme"
    id="themeInput"
    value="default">

        <p class="section-tag">
            🌿 Your space to reflect
        </p>

        <h1>
            Take a moment for yourself
        </h1>

        <!-- Selected Prompt -->

        <div class="selected-prompt">

            <span class="prompt-label">
                Today's Reflection
            </span>

            <h2 id="selectedPrompt">
                How are you feeling today?
            </h2>

        </div>

        <!-- Journal -->

        <div class="journal-paper">

    <div class="theme-switcher">

        <p class="theme-title">
            🎨 Choose your writing theme
        </p>

        <div class="theme-buttons">

            <button
                type="button"
                class="theme-btn active"
                aria-pressed="true"
                data-theme="default">
                🌿 Calm
            </button>

            <button
                type="button"
                class="theme-btn"
                aria-pressed="false"
                data-theme="ocean">
                🌊 Ocean
            </button>

            <button
                type="button"
                class="theme-btn"
                aria-pressed="false"
                data-theme="blossom">
                🌸 Blossom
            </button>

            <button
                type="button"
                class="theme-btn"
                aria-pressed="false"
                data-theme="dark">
                🌙 Dark
            </button>

            <button
                type="button"
                class="theme-btn"
                aria-pressed="false"
                data-theme="sunny">
                ☀️ Sunny
            </button>

        </div>

    </div>

    <textarea
        id="journalText"
        name="journal_text"
        placeholder="Start writing your thoughts here..."></textarea>

</div>

        <button
            type="submit"
            class="save-journal-btn">

            Save Journal Entry 💾

        </button>

    </form>

</section>


    </main>


    <!-- ==========================
         JAVASCRIPT
    ========================== -->
  <script src="../../assets/js/journal.js"></script>
</body>

</html>
