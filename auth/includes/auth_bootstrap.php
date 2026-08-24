<?php

require_once __DIR__ . "/student_session.php";
startStudentSession();

require_once dirname(__DIR__, 2) . "/database/connection.php";
require_once __DIR__ . "/remember_me.php";

if (!isset($_SESSION["user_id"]) && isset($_COOKIE[REMEMBER_TOKEN_COOKIE])) {
    $token = $_COOKIE[REMEMBER_TOKEN_COOKIE];

    if (!is_string($token) || !isValidRememberToken($token)) {
        clearRememberTokenCookie();
    } else {
        $tokenHash = hashRememberToken($token);

        try {
            $conn->begin_transaction();

            $sql = "
                SELECT
                    remember_tokens.token_id,
                    remember_tokens.user_id,
                    remember_tokens.expires_at,
                    users.full_name,
                    users.email

                FROM remember_tokens

                INNER JOIN users
                    ON remember_tokens.user_id = users.user_id

                WHERE remember_tokens.token_hash = ?
                LIMIT 1
                FOR UPDATE
            ";

            $stmt = $conn->prepare($sql);
            $stmt->bind_param("s", $tokenHash);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows !== 1) {
                $stmt->close();
                $conn->rollback();
                clearRememberTokenCookie();
            } else {
                $user = $result->fetch_assoc();
                $stmt->close();

                $expiresTimestamp = strtotime($user["expires_at"]);

                if ($expiresTimestamp === false || $expiresTimestamp <= time()) {
                    $deleteStmt = $conn->prepare(
                        "DELETE FROM remember_tokens
                         WHERE token_id = ?"
                    );

                    $deleteStmt->bind_param("i", $user["token_id"]);
                    $deleteStmt->execute();
                    $deleteStmt->close();
                    $conn->commit();
                    clearRememberTokenCookie();
                } else {
                    $replacementToken = generateRememberToken();
                    $replacementHash = hashRememberToken($replacementToken);

                    $rotateStmt = $conn->prepare(
                        "UPDATE remember_tokens
                         SET token_hash = ?
                         WHERE token_id = ?
                         AND token_hash = ?"
                    );

                    $rotateStmt->bind_param(
                        "sis",
                        $replacementHash,
                        $user["token_id"],
                        $tokenHash
                    );

                    $rotationSucceeded =
                        $rotateStmt->execute() &&
                        $rotateStmt->affected_rows === 1;

                    $rotateStmt->close();

                    if (!$rotationSucceeded) {
                        $conn->rollback();
                        clearRememberTokenCookie();
                    } else {
                        $conn->commit();
                        setRememberTokenCookie($replacementToken, $expiresTimestamp);

                        session_regenerate_id(true);

                        $_SESSION["user_id"] = $user["user_id"];
                        $_SESSION["full_name"] = $user["full_name"];
                        $_SESSION["email"] = $user["email"];
                    }
                }
            }
        } catch (Throwable $exception) {
            $conn->rollback();
            clearRememberTokenCookie();
        }
    }
}

if (!isset($_SESSION["user_id"])) {
    $scriptName = str_replace("\\", "/", $_SERVER["SCRIPT_NAME"] ?? "");
    $authPosition = strpos($scriptName, "/auth/");
    $applicationPath = $authPosition === false
        ? ""
        : substr($scriptName, 0, $authPosition);

    header("Location: " . $applicationPath . "/auth/login.php");
    exit;
}
