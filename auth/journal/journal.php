<?php

session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: ../login.php");
    exit;
}

require_once "../../database/connection.php";

$user_id = $_SESSION["user_id"];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $prompt = $_POST["prompt"] ?? "";
    $journal_text = trim($_POST["journal_text"] ?? "");

    if (empty($journal_text)) {

        echo "<script>
                alert('Please write something before saving.');
              </script>";

    } else {

        $stmt = $conn->prepare(
            "INSERT INTO journal_entries
            (user_id, prompt, journal_text)
            VALUES (?, ?, ?)"
        );

        $stmt->bind_param(
            "iss",
            $user_id,
            $prompt,
            $journal_text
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
    href="../../assets/css/journal.css">">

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
                    class="prompt-card"
                    data-prompt="How are you feeling today?">

                    <span class="prompt-card-icon">
                        💭
                    </span>

                    <span>
                        How are you feeling today?
                    </span>

                </button>


                <button
                    class="prompt-card"
                    data-prompt="What has been on your mind lately?">

                    <span class="prompt-card-icon">
                        🌿
                    </span>

                    <span>
                        What has been on your mind lately?
                    </span>

                </button>


                <button
                    class="prompt-card"
                    data-prompt="What is one thing you are grateful for?">

                    <span class="prompt-card-icon">
                        ✨
                    </span>

                    <span>
                        What is one thing you are grateful for?
                    </span>

                </button>


                <button
                    class="prompt-card"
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
                class="continue-btn"
                id="continueBtn">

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

        <!-- SELECTED PROMPT -->

        <input
            type="hidden"
            name="prompt"
            id="promptInput">


        <p class="section-tag">
            🌿 Your space to reflect
        </p>

        <h1>
            Take a moment for yourself
        </h1>


        <!-- SELECTED PROMPT DISPLAY -->

        <div class="selected-prompt">

            <span class="prompt-label">
                Today's Reflection
            </span>

            <h2 id="selectedPrompt">
                How are you feeling today?
            </h2>

        </div>


        <!-- JOURNAL FORM -->

<form method="POST">

    <input
        type="hidden"
        name="prompt"
        id="promptInput">

    <div class="journal-paper">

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

    <script>

        const promptCards =
            document.querySelectorAll(".prompt-card");

        const continueBtn =
            document.getElementById("continueBtn");

        const promptScreen =
            document.getElementById("promptScreen");

        const writingScreen =
            document.getElementById("writingScreen");

        const selectedPrompt =
            document.getElementById("selectedPrompt");


        let selectedPromptText = "";


        promptCards.forEach(card => {

            card.addEventListener("click", () => {

                promptCards.forEach(item => {

                    item.classList.remove("selected");

                });

                card.classList.add("selected");

                selectedPromptText =
                    card.dataset.prompt;

            });

        });


        continueBtn.addEventListener("click", () => {

            if (selectedPromptText === "") {

                alert("Please choose a reflection prompt first.");

                return;

            }

            selectedPrompt.textContent =
                selectedPromptText;

            promptScreen.style.display = "none";

            writingScreen.style.display = "block";

        });

    </script>
  <script src="../../assets/js/journal.js"></script>
</body>

</html>