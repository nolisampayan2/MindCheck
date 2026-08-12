<?php

session_start();

require_once "../database/connection.php";
require_once __DIR__ . "/includes/remember_me.php";


// ==========================
// REVOKE REMEMBER ME TOKEN
// ==========================

if (isset($_COOKIE[REMEMBER_TOKEN_COOKIE])) {

    $token = $_COOKIE[REMEMBER_TOKEN_COOKIE];

    if (is_string($token) && isValidRememberToken($token)) {
        $token_hash = hashRememberToken($token);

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
}


// ==========================
// CLEAR REMEMBER ME COOKIE
// ==========================

clearRememberTokenCookie();


// ==========================
// KEEP remember_email COOKIE
// ==========================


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
