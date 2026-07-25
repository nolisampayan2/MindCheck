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
    mood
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
/* ==========================
   UPDATE JOURNAL
========================== */

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $journal_text = trim($_POST["journal_text"]);

    if (!empty($journal_text)) {

        $update = $conn->prepare("
            UPDATE journal_entries
            SET journal_text = ?
            WHERE id = ?
            AND user_id = ?
        ");

        $update->bind_param(
            "sii",
            $journal_text,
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
</head>

<body>

<h1>Edit Journal</h1>

<form method="POST">

    <p><strong>Prompt:</strong></p>

    <input
        type="text"
        value="<?php echo htmlspecialchars($journal["prompt"]); ?>"
        readonly>

    <br><br>

    <p><strong>Mood:</strong></p>

    <input
        type="text"
        value="<?php echo htmlspecialchars($journal["mood"]); ?>"
        readonly>

    <br><br>

    <p><strong>Your Journal</strong></p>

    <textarea
        name="journal_text"
        rows="10"
        cols="60"><?php echo htmlspecialchars($journal["journal_text"]); ?></textarea>

    <br><br>

    <button type="submit">
        Save Changes
    </button>

</form>

</body>
</html>