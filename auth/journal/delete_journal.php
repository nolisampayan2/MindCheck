<?php

session_start();

if (!isset($_SESSION["user_id"])) {

    header("Location: login.php");
    exit;

}

require_once "../../database/connection.php";
$user_id = $_SESSION["user_id"];

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    header("Allow: POST");
    exit("Method Not Allowed");
}

$submittedToken = $_POST["csrf_token"] ?? null;
$sessionToken = $_SESSION["csrf_token"] ?? null;

if (
    !is_string($submittedToken) ||
    !is_string($sessionToken) ||
    !hash_equals($sessionToken, $submittedToken)
) {
    http_response_code(403);
    exit("Invalid request token");
}

$journal_id = (int)($_POST["journal_id"] ?? 0);


$stmt = $conn->prepare(

    "DELETE FROM journal_entries
     WHERE id = ?
     AND user_id = ?"

);

$stmt->bind_param(

    "ii",
    $journal_id,
    $user_id

);

$stmt->execute();

$stmt->close();

$allowedMoods = [
    "All",
    "Happy",
    "Sad",
    "Anxious",
    "Calm",
    "Angry"
];

$returnPage = isset($_POST["return_page"])
    ? max(1, (int)$_POST["return_page"])
    : 1;

$returnMood = isset($_POST["return_mood"]) && is_string($_POST["return_mood"])
    ? $_POST["return_mood"]
    : "All";

if (!in_array($returnMood, $allowedMoods, true)) {
    $returnMood = "All";
}

$returnSearch = isset($_POST["return_search"]) && is_string($_POST["return_search"])
    ? trim($_POST["return_search"])
    : "";

$historyQuery = http_build_query(
    [
        "page" => $returnPage,
        "mood" => $returnMood,
        "search" => $returnSearch
    ],
    "",
    "&",
    PHP_QUERY_RFC3986
);

header("Location: ../history.php?" . $historyQuery);

exit;

?>
