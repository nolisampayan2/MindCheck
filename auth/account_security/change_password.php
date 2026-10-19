<?php

require_once __DIR__ . "/../includes/auth_bootstrap.php";
require_once __DIR__ . "/../includes/password_policy.php";

$user_id = $_SESSION["user_id"];

$message = "";
$message_type = "";

if (
    !isset($_SESSION["change_password_csrf_token"]) ||
    !is_string($_SESSION["change_password_csrf_token"]) ||
    preg_match(
        '/\A[a-f0-9]{64}\z/D',
        $_SESSION["change_password_csrf_token"]
    ) !== 1
) {
    $_SESSION["change_password_csrf_token"] = bin2hex(random_bytes(32));
}

$change_password_csrf_token = $_SESSION["change_password_csrf_token"];

if (
    isset($_SESSION["change_password_flash"]) &&
    is_array($_SESSION["change_password_flash"])
) {
    $message = is_string($_SESSION["change_password_flash"]["message"] ?? null)
        ? $_SESSION["change_password_flash"]["message"]
        : "";

    $message_type = is_string($_SESSION["change_password_flash"]["type"] ?? null)
        ? $_SESSION["change_password_flash"]["type"]
        : "";

    unset($_SESSION["change_password_flash"]);
}

// ==========================
// HANDLE PASSWORD CHANGE
// ==========================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $submitted_csrf_token = $_POST["csrf_token"] ?? null;

    if (
        !is_string($submitted_csrf_token) ||
        !hash_equals($change_password_csrf_token, $submitted_csrf_token)
    ) {
        $message = "Unable to change your password. Refresh the page and try again.";
        $message_type = "error";
    } else {
        $current_password = is_string($_POST["current_password"] ?? null)
            ? $_POST["current_password"]
            : "";
        $new_password = is_string($_POST["new_password"] ?? null)
            ? $_POST["new_password"]
            : "";
        $confirm_password = is_string($_POST["confirm_password"] ?? null)
            ? $_POST["confirm_password"]
            : "";


    // ==========================
    // BASIC VALIDATION
    // ==========================

        if (
            $current_password === "" ||
            $new_password === "" ||
            $confirm_password === ""
        ) {

        $message = "Please fill in all password fields.";
        $message_type = "error";

        } elseif ($new_password !== $confirm_password) {

        $message = "New passwords do not match.";
        $message_type = "error";

        } elseif (strlen($new_password) < 8) {

        $message = "Your new password must be at least 8 characters.";
        $message_type = "error";

        } elseif (passwordExceedsMaximumBytes($new_password)) {

        $message = "Password must be 72 bytes or fewer. Some symbols and non-English characters use more than one byte.";
        $message_type = "error";

        } elseif ($current_password === $new_password) {

        $message = "Your new password must be different from your current password.";
        $message_type = "error";

        } else {

        // ==========================
        // GET CURRENT PASSWORD
        // ==========================

        $stmt = $conn->prepare(
            "SELECT password
             FROM users
             WHERE user_id = ?
             LIMIT 1"
        );

        $stmt->bind_param(
            "i",
            $user_id
        );

        $stmt->execute();

        $result = $stmt->get_result();

        $user = $result->fetch_assoc();

        $stmt->close();


        if (!$user) {

            $message = "Unable to find your account.";
            $message_type = "error";

        } else {

            // ==========================
            // VERIFY CURRENT PASSWORD
            // ==========================

            if (!password_verify(
                $current_password,
                $user["password"]
            )) {

                $message = "Your current password is incorrect.";
                $message_type = "error";

            } else {

                // ==========================
                // HASH NEW PASSWORD
                // ==========================

                $new_password_hash = password_hash(
                    $new_password,
                    PASSWORD_DEFAULT
                );


                // ==========================
                // UPDATE PASSWORD
                // ==========================

                $transactionActive = false;

                try {
                    if (!$conn->begin_transaction()) {
                        throw new RuntimeException(
                            "Unable to start password change transaction."
                        );
                    }

                    $transactionActive = true;

                    $stmt = $conn->prepare(
                        "UPDATE users
                         SET password = ?, auth_version = auth_version + 1
                         WHERE user_id = ?"
                    );

                    $stmt->bind_param(
                        "si",
                        $new_password_hash,
                        $user_id
                    );

                    $passwordUpdated =
                        $stmt->execute() &&
                        $stmt->affected_rows === 1;

                    $stmt->close();

                    $authVersionStmt = $conn->prepare(
                        "SELECT auth_version
                         FROM users
                         WHERE user_id = ?
                         LIMIT 1
                         FOR UPDATE"
                    );
                    $authVersionStmt->bind_param("i", $user_id);
                    $authVersionStmt->execute();
                    $authVersionRow = $authVersionStmt->get_result()->fetch_assoc();
                    $authVersionStmt->close();

                    $newAuthVersion = is_array($authVersionRow)
                        ? filter_var($authVersionRow["auth_version"] ?? null, FILTER_VALIDATE_INT, [
                            "options" => ["min_range" => 1],
                        ])
                        : false;


                    // ==========================
                    // INVALIDATE REMEMBER ME TOKENS
                    // ==========================

                    $tokensRevoked = false;

                    if ($passwordUpdated) {
                        $token_stmt = $conn->prepare(
                            "DELETE FROM remember_tokens
                             WHERE user_id = ?"
                        );

                        $token_stmt->bind_param(
                            "i",
                            $user_id
                        );

                        $tokensRevoked = $token_stmt->execute();
                        $token_stmt->close();
                    }

                    if (
                        !$passwordUpdated
                        || !$tokensRevoked
                        || $newAuthVersion === false
                    ) {
                        throw new RuntimeException(
                            "Password change transaction failed."
                        );
                    }

                    if (!$conn->commit()) {
                        throw new RuntimeException(
                            "Unable to commit password change transaction."
                        );
                    }

                    $transactionActive = false;

                    clearRememberTokenCookie();


                    // ==========================
                    // REFRESH SESSION ID
                    // ==========================

                    unset($_SESSION["change_password_csrf_token"]);
                    regenerateMindcheckSessionId();
                    $_SESSION["auth_version"] = (int)$newAuthVersion;

                    $_SESSION["change_password_flash"] = [
                        "message" => "Password changed successfully! 🌱",
                        "type" => "success"
                    ];

                    header("Location: change_password.php");
                    exit;

                } catch (Throwable $exception) {

                    if ($transactionActive) {
                        $conn->rollback();
                    }

                    $message =
                        "Something went wrong while changing your password.";

                    $message_type = "error";
        }
    }
}
        }
    }
}


// ==========================
// PAGE
// ==========================

$show_password_success_modal =
    $message_type === "success" &&
    $message === "Password changed successfully! 🌱";

?>

<!DOCTYPE html>
<html lang="en">

<head>
<link rel="icon" href="../../assets/favicon/favicon.ico" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="../../assets/favicon/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="../../assets/favicon/favicon-16x16.png">
<link rel="apple-touch-icon" sizes="180x180" href="../../assets/favicon/apple-touch-icon.png">
<link rel="manifest" href="../../assets/favicon/site.webmanifest">

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>Change Password | MindCheck</title>

    <link
        rel="stylesheet"
        href="../../assets/css/change_password.css">
    <link
        rel="stylesheet"
        href="../../assets/css/student-feedback.css">
    <link
        rel="stylesheet"
        href="../../assets/css/student-navbar.css">

</head>

<body>

    <?php
    $studentNavActive = "profile";
    $studentNavAuthBase = "../";
    $studentNavRootBase = "../../";
    require __DIR__ . "/../includes/student_navbar.php";
    ?>

    <main class="security-container">

        <a
            href="security.php"
            class="security-back">

            ← Back to Account Security

        </a>


        <p class="security-tag">
            🔐 Account Security
        </p>


        <h1>
            Change Password
        </h1>


        <p class="security-subtitle">

            Update your MindCheck password
            to help keep your account secure.

        </p>


        <section class="security-card">


            <?php if ($message !== "" && !$show_password_success_modal): ?>

                <div
                    class="security-message <?php echo htmlspecialchars($message_type); ?>">

                    <?php echo htmlspecialchars($message); ?>

                </div>

            <?php endif; ?>


            <form
                method="POST"
                action="change_password.php"
                class="security-form">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo htmlspecialchars($change_password_csrf_token, ENT_QUOTES, 'UTF-8'); ?>">


                <!-- CURRENT PASSWORD -->

                <div class="security-form-group">

                    <label for="current_password">
                        Current Password
                    </label>

                    <div class="password-input-wrap">
                        <input
                            type="password"
                            id="current_password"
                            name="current_password"
                            placeholder="Enter your current password"
                            autocomplete="current-password"
                            required>

                        <button
                            type="button"
                            class="password-visibility-toggle"
                            data-password-toggle="current_password"
                            aria-controls="current_password"
                            aria-pressed="false"
                            aria-label="Show current password">
                            Show
                        </button>
                    </div>

                </div>


                <!-- NEW PASSWORD -->

                <div class="security-form-group">

                    <label for="new_password">
                        New Password
                    </label>

                    <div class="password-input-wrap">
                        <input
                            type="password"
                            id="new_password"
                            name="new_password"
                            placeholder="Enter your new password"
                            autocomplete="new-password"
                            minlength="8"
                            maxlength="72"
                            required>

                        <button
                            type="button"
                            class="password-visibility-toggle"
                            data-password-toggle="new_password"
                            aria-controls="new_password"
                            aria-pressed="false"
                            aria-label="Show new password">
                            Show
                        </button>
                    </div>

                    <small>
                        Your new password must be at least 8 characters.
                    </small>

                </div>


                <!-- CONFIRM PASSWORD -->

                <div class="security-form-group">

                    <label for="confirm_password">
                        Confirm New Password
                    </label>

                    <div class="password-input-wrap">
                        <input
                            type="password"
                            id="confirm_password"
                            name="confirm_password"
                            placeholder="Enter your new password again"
                            autocomplete="new-password"
                            minlength="8"
                            maxlength="72"
                            required>

                        <button
                            type="button"
                            class="password-visibility-toggle"
                            data-password-toggle="confirm_password"
                            aria-controls="confirm_password"
                            aria-pressed="false"
                            aria-label="Show confirmed new password">
                            Show
                        </button>
                    </div>

                </div>


                <!-- BUTTONS -->

                <div class="security-actions">

                    <a
                        href="security.php"
                        class="security-cancel-btn">

                        Cancel

                    </a>


                    <button
                        type="submit"
                        class="security-save-btn">

                        Change Password

                    </button>

                </div>


            </form>

        </section>

    </main>

    <?php if ($show_password_success_modal): ?>
        <dialog
                class="student-feedback-dialog student-feedback-dialog--success"
                data-feedback-dialog
                data-feedback-auto-open
                aria-labelledby="passwordSuccessTitle"
                aria-describedby="passwordSuccessDescription">
                <div class="student-feedback-dialog__content">
                    <span class="student-feedback-dialog__icon student-feedback-dialog__icon--success" aria-hidden="true">🌱</span>
                    <div>
                        <p class="student-feedback-dialog__eyebrow student-feedback-dialog__eyebrow--success">Update complete</p>
                        <h2 id="passwordSuccessTitle">Password Updated!</h2>
                        <p id="passwordSuccessDescription">
                            Your MindCheck password has been changed successfully.
                        </p>
                    </div>
                </div>

                <div class="student-feedback-dialog__actions">
                    <a
                        href="security.php"
                        class="student-feedback-button student-feedback-button--secondary"
                        autofocus>
                        Back to Account Security
                    </a>

                    <a
                        href="../dashboard.php"
                        class="student-feedback-button student-feedback-button--primary">
                        Go to Dashboard
                    </a>
                </div>
        </dialog>
    <?php endif; ?>

    <script src="../../assets/js/student-navbar.js"></script>
    <script src="../../assets/js/change-password.js"></script>
    <script src="../../assets/js/student-feedback.js"></script>

</body>

</html>
