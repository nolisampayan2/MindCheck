<?php

session_start();

if (!isset($_SESSION["user_id"])) {

    header("Location: login.php");
    exit;

}

require_once "../../database/connection.php";
$user_id = $_SESSION["user_id"];

$journal_id = (int)($_GET["id"] ?? 0);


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

header("Location: ../history.php");

exit;

?>