<?php

session_start();

require_once "../database/connection.php";


// ==========================
// REVOKE REMEMBER ME TOKEN
// ==========================

if (isset($_COOKIE["remember_token"])) {

    $token = $_COOKIE["remember_token"];

    $token_hash = hash(
        "sha256",
        $token
    );

    $stmt = $conn->prepare(
        "DELETE FROM remember_tokens
         WHERE token_hash = ?"
    );

    $stmt->bind_param(
        "s",
        $token_hash
    );

    $stmt->execute();

    $stmt->close();
}


// ==========================
// CLEAR REMEMBER ME COOKIE
// ==========================

setcookie(
    "remember_token",
    "",
    [
        "expires" => time() - 3600,
        "path" => "/",
        "secure" => false,
        "httponly" => true,
        "samesite" => "Lax"
    ]
);


// ==========================
// CLEAR REMEMBER EMAIL COOKIE
// ==========================

setcookie(
    "remember_email",
    "",
    [
        "expires" => time() - 3600,
        "path" => "/"
    ]
);


// ==========================
// LOG OUT CURRENT SESSION
// ==========================

$_SESSION = [];

session_destroy();


// ==========================
// RETURN TO LOGIN
// ==========================

header("Location: login.php");
exit;

?>