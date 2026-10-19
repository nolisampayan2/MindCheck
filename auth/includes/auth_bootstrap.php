<?php

require_once __DIR__ . "/student_session.php";
startStudentSession();

require_once dirname(__DIR__, 2) . "/database/connection.php";
require_once __DIR__ . "/remember_me.php";
require_once __DIR__ . "/student_account_status.php";

if (!isset($_SESSION["user_id"]) && isset($_COOKIE[REMEMBER_TOKEN_COOKIE])) {
    $token = $_COOKIE[REMEMBER_TOKEN_COOKIE];

    if (!is_string($token) || !isValidRememberToken($token)) {
        clearRememberTokenCookie();
    } else {
        $tokenHash = hashRememberToken($token);

        try {
            $lookup = $conn->prepare(
                "SELECT token_id, user_id
                 FROM remember_tokens
                 WHERE token_hash = ?
                 LIMIT 1"
            );
            $lookup->bind_param("s", $tokenHash);
            $lookup->execute();
            $tokenReference = $lookup->get_result()->fetch_assoc();
            $lookup->close();

            if (!is_array($tokenReference)) {
                clearRememberTokenCookie();
            } else {
                $conn->begin_transaction();

                // Account-security lock order: users, then remember_tokens.
                $userStmt = $conn->prepare(
                    "SELECT user_id, full_name, email, auth_version, account_status
                     FROM users
                     WHERE user_id = ?
                     LIMIT 1
                     FOR UPDATE"
                );
                $userStmt->bind_param("i", $tokenReference["user_id"]);
                $userStmt->execute();
                $user = $userStmt->get_result()->fetch_assoc();
                $userStmt->close();

                $stmt = $conn->prepare(
                    "SELECT token_id, user_id, expires_at
                     FROM remember_tokens
                     WHERE token_id = ?
                       AND user_id = ?
                       AND token_hash = ?
                     LIMIT 1
                     FOR UPDATE"
                );
                $stmt->bind_param(
                    "iis",
                    $tokenReference["token_id"],
                    $tokenReference["user_id"],
                    $tokenHash
                );
                $stmt->execute();
                $result = $stmt->get_result();

                if ($result->num_rows !== 1) {
                    $stmt->close();
                    $conn->rollback();
                    clearRememberTokenCookie();
                } else {
                    $tokenRow = $result->fetch_assoc();
                    $stmt->close();

                    $expiresTimestamp = strtotime($tokenRow["expires_at"]);
                    $authVersion = is_array($user)
                        ? filter_var($user["auth_version"] ?? null, FILTER_VALIDATE_INT, [
                            "options" => ["min_range" => 1],
                        ])
                        : false;

                    if (
                        !is_array($user)
                        || !studentAccountRecordIsActive($user)
                        || $expiresTimestamp === false
                        || $expiresTimestamp <= time()
                        || $authVersion === false
                    ) {
                        $deleteStmt = $conn->prepare(
                            "DELETE FROM remember_tokens
                             WHERE token_id = ?"
                        );

                        $deleteStmt->bind_param("i", $tokenRow["token_id"]);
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
                            $tokenRow["token_id"],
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

                            regenerateMindcheckSessionId();

                            $_SESSION["user_id"] = $user["user_id"];
                            $_SESSION["full_name"] = $user["full_name"];
                            $_SESSION["email"] = $user["email"];
                            $_SESSION["auth_version"] = (int)$authVersion;
                        }
                    }
                }
            }
        } catch (Throwable $exception) {
            try {
                $conn->rollback();
            } catch (Throwable) {
            }
            clearRememberTokenCookie();
        }
    }
}

function redirectToStudentLogin(mysqli $conn): never
{
    $token = $_COOKIE[REMEMBER_TOKEN_COOKIE] ?? null;

    if (is_string($token) && isValidRememberToken($token)) {
        try {
            $tokenHash = hashRememberToken($token);
            $statement = $conn->prepare(
                "DELETE FROM remember_tokens
                 WHERE token_hash = ?"
            );
            $statement->bind_param("s", $tokenHash);
            $statement->execute();
            $statement->close();
        } catch (Throwable $exception) {
            // The browser cookie is still cleared below; do not preserve a
            // stale authenticated session if token revocation is unavailable.
        }
    }

    clearRememberTokenCookie();
    $_SESSION = [];
    regenerateMindcheckSessionId();

    $scriptName = str_replace("\\", "/", $_SERVER["SCRIPT_NAME"] ?? "");
    $authPosition = strpos($scriptName, "/auth/");
    $applicationPath = $authPosition === false
        ? ""
        : substr($scriptName, 0, $authPosition);

    header("Location: " . $applicationPath . "/auth/login.php", true, 303);
    exit;
}

$sessionUserId = filter_var($_SESSION["user_id"] ?? null, FILTER_VALIDATE_INT, [
    "options" => ["min_range" => 1],
]);
$sessionAuthVersion = $_SESSION["auth_version"] ?? null;

if (
    $sessionUserId === false
    || !is_int($sessionAuthVersion)
    || $sessionAuthVersion < 1
) {
    redirectToStudentLogin($conn);
}

try {
    $statement = $conn->prepare(
        "SELECT user_id, full_name, email, auth_version, account_status
         FROM users
         WHERE user_id = ?
         LIMIT 1"
    );
    $statement->bind_param("i", $sessionUserId);
    $statement->execute();
    $user = $statement->get_result()->fetch_assoc();
    $statement->close();
} catch (Throwable $exception) {
    redirectToStudentLogin($conn);
}

$databaseAuthVersion = is_array($user ?? null)
    ? filter_var($user["auth_version"] ?? null, FILTER_VALIDATE_INT, [
        "options" => ["min_range" => 1],
    ])
    : false;

if (
    !is_array($user ?? null)
    || !studentAccountRecordIsActive($user)
    || $databaseAuthVersion === false
    || (int)$databaseAuthVersion !== (int)$sessionAuthVersion
) {
    redirectToStudentLogin($conn);
}

$_SESSION["user_id"] = (int)$user["user_id"];
$_SESSION["full_name"] = $user["full_name"];
$_SESSION["email"] = $user["email"];
$_SESSION["auth_version"] = (int)$databaseAuthVersion;
