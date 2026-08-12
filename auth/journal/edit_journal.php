<?php

session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: ../login.php");
    exit;
}

require_once "../../database/connection.php";

$user_id = $_SESSION["user_id"];

if (!isset($_GET["id"])) {
    header("Location: ../history.php");
    exit;
}

$journal_id = intval($_GET["id"]);

$stmt = $conn->prepare("
SELECT
    id,
    prompt,
    journal_text,
    mood,
    theme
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

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $journal_text = trim($_POST["journal_text"]);

$mood = detectMood($journal_text);

    if (!empty($journal_text)) {

       $update = $conn->prepare("
UPDATE journal_entries
SET
    journal_text = ?,
    mood = ?
WHERE id = ?
AND user_id = ?
");

        $update->bind_param(
    "ssii",
    $journal_text,
    $mood,
    $journal_id,
    $user_id
);

        $update->execute();

        header("Location: ../history.php");
        exit;

    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Edit Journal</title>
    <link rel="stylesheet" href="../../assets/css/edit_journal.css">
</head>

<body class="<?= htmlspecialchars($journal['theme']) ?>">

<div class="edit-container">

    <h1>Continue Your Reflection 🌿</h1>

    <p class="subtitle">
        Your previous thoughts are waiting.
    </p>

    <form method="POST">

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
            name="journal_text"><?php echo htmlspecialchars($journal["journal_text"]); ?></textarea>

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

</body>
</html>