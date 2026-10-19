<?php
declare(strict_types=1);

require_once __DIR__ . "/includes/student_session.php";
require_once __DIR__ . "/includes/remember_me.php";
startStudentSession();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Allow: POST");
    http_response_code(405);
    exit("Method Not Allowed");
}

if (!validateStudentLogoutCsrf($_POST["csrf_token"] ?? null)) {
    http_response_code(403);
    exit("The logout request could not be completed.");
}

require_once __DIR__ . "/../database/connection.php";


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

clearStudentSession();


// ==========================
// RETURN TO LOGIN
// ==========================

header("Location: login.php");
exit;
