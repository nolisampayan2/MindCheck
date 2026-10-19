<?php

require_once __DIR__ . "/includes/recovery_features.php";
require_once __DIR__ . "/includes/password_policy.php";
require_once __DIR__ . "/includes/student_account_status.php";

if (!legacySecurityRecoveryEnabled()) {
    header("Location: recovery/request.php", true, 303);
    exit;
}

require_once __DIR__ . "/includes/student_session.php";
startStudentSession();

require_once "../database/connection.php";
require_once __DIR__ . "/includes/remember_me.php";

$message = "";
$security_question = "";
$email = "";

$show_reset_form = false;

$questions = [

    "mother_maiden" => "What is your mother's maiden name?",

    "first_school" => "What is the name of your first school?",

    "first_pet" => "What was the name of your first pet?",

    "childhood_nickname" => "What is your favorite childhood nickname?"

];

$resetAuthorizationLifetime = 15 * 60;

function clearPasswordResetAuthorization(): void
{
    unset($_SESSION["password_reset"]);
}

function getValidPasswordResetAuthorization(): ?array
{
    $authorization = $_SESSION["password_reset"] ?? null;

    if (
        !is_array($authorization) ||
        !isset(
            $authorization["user_id"],
            $authorization["email"],
            $authorization["security_question"],
            $authorization["expires_at"],
            $authorization["csrf_token"]
        ) ||
        !is_int($authorization["user_id"]) ||
        $authorization["user_id"] < 1 ||
        !is_string($authorization["email"]) ||
        !is_string($authorization["security_question"]) ||
        !is_int($authorization["expires_at"]) ||
        !is_string($authorization["csrf_token"]) ||
        $authorization["expires_at"] <= time()
    ) {
        clearPasswordResetAuthorization();
        return null;
    }

    return $authorization;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = isset($_POST["email"]) && is_string($_POST["email"])
        ? trim($_POST["email"])
        : "";

    if (isset($_POST["cancel_password_reset"])) {
        $authorization = getValidPasswordResetAuthorization();
        $submittedCsrfToken = $_POST["csrf_token"] ?? null;

        if ($authorization === null) {
            clearPasswordResetAuthorization();
            regenerateMindcheckSessionId();
            header("Location: login.php");
            exit;
        }

        if (
            !is_string($submittedCsrfToken) ||
            !hash_equals($authorization["csrf_token"], $submittedCsrfToken)
        ) {
            http_response_code(403);
            exit("Invalid request token");
        }

        clearPasswordResetAuthorization();
        regenerateMindcheckSessionId();
        header("Location: login.php");
        exit;
    }


    // STEP 1: FIND ACCOUNT
    if (isset($_POST["find_account"])) {

        clearPasswordResetAuthorization();

        $sql = "SELECT security_question
                FROM users
                WHERE email = ?
                  AND BINARY account_status = 'active'
                  AND BINARY security_recovery_status = 'configured'";

        $stmt = $conn->prepare($sql);

        $stmt->bind_param("s", $email);

        $stmt->execute();

        $result = $stmt->get_result();

        if ($result->num_rows === 1) {

            $user = $result->fetch_assoc();

            $security_question = $user["security_question"];

        } else {

            $message = "Account not found.";

        }

        $stmt->close();

    }


    // STEP 2: VERIFY SECURITY ANSWER
    if (isset($_POST["verify_answer"])) {

        clearPasswordResetAuthorization();

        $security_answer = isset($_POST["security_answer"]) && is_string($_POST["security_answer"])
            ? trim($_POST["security_answer"])
            : "";

        $sql = "SELECT user_id, email, security_question, security_answer
                FROM users
                WHERE email = ?
                  AND BINARY account_status = 'active'
                  AND BINARY security_recovery_status = 'configured'";

        $stmt = $conn->prepare($sql);

        $stmt->bind_param("s", $email);

        $stmt->execute();

        $result = $stmt->get_result();

        if ($result->num_rows === 1) {

            $user = $result->fetch_assoc();

            $security_question = $user["security_question"];

            $security_answer_hash = $user["security_answer"];

            if (password_verify(
                $security_answer,
                $security_answer_hash
            )) {

                regenerateMindcheckSessionId();

                $_SESSION["password_reset"] = [
                    "user_id" => (int)$user["user_id"],
                    "email" => $user["email"],
                    "security_question" => $user["security_question"],
                    "expires_at" => time() + $resetAuthorizationLifetime,
                    "csrf_token" => bin2hex(random_bytes(32))
                ];

                $message = "Security answer verified successfully!";

                $show_reset_form = true;

                $email = $user["email"];

            } else {

                $message = "Incorrect security answer.";

            }

        } else {

            $message = "Account not found.";

        }

        $stmt->close();

    }


    // STEP 3: RESET PASSWORD
    if (isset($_POST["reset_password"])) {

        $authorization = getValidPasswordResetAuthorization();

        $submittedCsrfToken = $_POST["csrf_token"] ?? null;

        if (
            $authorization === null ||
            !is_string($submittedCsrfToken) ||
            !hash_equals($authorization["csrf_token"], $submittedCsrfToken)
        ) {
            clearPasswordResetAuthorization();
            $message = "Your password reset session is invalid or has expired. Please start again.";
        } else {

            $email = $authorization["email"];
            $security_question = $authorization["security_question"];
            $show_reset_form = true;

            $new_password = isset($_POST["new_password"]) && is_string($_POST["new_password"])
                ? $_POST["new_password"]
                : "";

            $confirm_password = isset($_POST["confirm_password"]) && is_string($_POST["confirm_password"])
                ? $_POST["confirm_password"]
                : "";


            if ($new_password !== $confirm_password) {

                $message = "Passwords do not match.";

            } elseif (strlen($new_password) < 8) {

                $message = "Password must be at least 8 characters.";

            } elseif (passwordExceedsMaximumBytes($new_password)) {

                $message = "Password must be 72 bytes or fewer. Some symbols and non-English characters use more than one byte.";

            } else {

                $hashed_password = password_hash(
                    $new_password,
                    PASSWORD_DEFAULT
                );

                $conn->begin_transaction();

                $passwordUpdated = false;
                $tokensRevoked = false;

                // Lock and recheck eligibility immediately before the legacy
                // credential change. This feature remains fail-closed unless
                // the exact active/configured states are present.
                $eligibilityStmt = $conn->prepare(
                    "SELECT account_status, security_recovery_status, auth_version
                     FROM users
                     WHERE user_id = ?
                     LIMIT 1
                     FOR UPDATE"
                );
                $eligibilityStmt->bind_param("i", $authorization["user_id"]);
                $eligibilityStmt->execute();
                $eligibility = $eligibilityStmt->get_result()->fetch_assoc();
                $eligibilityStmt->close();

                $authVersion = is_array($eligibility)
                    ? filter_var($eligibility["auth_version"] ?? null, FILTER_VALIDATE_INT, [
                        "options" => ["min_range" => 1],
                    ])
                    : false;
                $eligible = studentAccountRecordIsActive($eligibility)
                    && studentSecurityRecoveryRecordIsConfigured($eligibility)
                    && $authVersion !== false
                    && $authVersion < 4294967295;

                $sql = "UPDATE users
                        SET password = ?, auth_version = auth_version + 1
                        WHERE user_id = ?
                          AND BINARY account_status = 'active'
                          AND BINARY security_recovery_status = 'configured'
                          AND auth_version < 4294967295";

                $stmt = $conn->prepare($sql);

                $stmt->bind_param(
                    "si",
                    $hashed_password,
                    $authorization["user_id"]
                );

                $passwordUpdated = $eligible
                    && $stmt->execute()
                    && $stmt->affected_rows === 1;
                $stmt->close();

                if ($passwordUpdated) {
                    $tokenStmt = $conn->prepare(
                        "DELETE FROM remember_tokens
                         WHERE user_id = ?"
                    );

                    $tokenStmt->bind_param(
                        "i",
                        $authorization["user_id"]
                    );

                    $tokensRevoked = $tokenStmt->execute();
                    $tokenStmt->close();
                }

                if ($passwordUpdated && $tokensRevoked) {
                    $conn->commit();

                    clearPasswordResetAuthorization();
                    regenerateMindcheckSessionId();

                    clearRememberTokenCookie();

                    $message = "Password reset successfully! You can now login.";
                    $security_question = "";
                    $email = "";
                    $show_reset_form = false;
                } else {
                    $conn->rollback();
                    clearPasswordResetAuthorization();
                    $security_question = "";
                    $email = "";
                    $show_reset_form = false;
                    $message = "Something went wrong. Please start the password reset again.";
                }

            }
        }

    }

}

$activeResetAuthorization = getValidPasswordResetAuthorization();

if ($activeResetAuthorization !== null && $message !== "Password reset successfully! You can now login.") {
    $email = $activeResetAuthorization["email"];
    $security_question = $activeResetAuthorization["security_question"];
    $show_reset_form = true;
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
<link rel="icon" href="../assets/favicon/favicon.ico" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="../assets/favicon/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="../assets/favicon/favicon-16x16.png">
<link rel="apple-touch-icon" sizes="180x180" href="../assets/favicon/apple-touch-icon.png">
<link rel="manifest" href="../assets/favicon/site.webmanifest">

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Forgot Password | MindCheck</title>

    <link rel="stylesheet" href="../assets/css/forgot-password.css">

</head>

<body>

    <main class="forgot-page">


        <!-- LEFT SIDE -->

        <div class="forgot-container">

            <div class="forgot-card">


                <!-- LOGO -->

                <div class="logo">

                    🌿 MindCheck

                </div>


                <!-- HEADER -->

                <div class="forgot-header">

                    <h1>Forgot Password?</h1>

                    <p>

                        Don't worry. We'll help you securely
                        recover your MindCheck account.

                    </p>

                </div>


                <!-- MESSAGE -->

                <?php if ($message): ?>

                    <div class="message">

                        <?php echo htmlspecialchars($message); ?>

                    </div>

                <?php endif; ?>


                <!-- EMAIL FORM -->

                <form method="POST" class="forgot-form">

                    <div class="input-group">

                        <label for="email">

                            Email Address

                        </label>

                        <input
                            type="email"
                            name="email"
                            id="email"
                            placeholder="Enter your email"
                            value="<?php echo htmlspecialchars($email); ?>"
                            required>

                    </div>


                    <button
                        type="submit"
                        name="find_account"
                        class="forgot-btn">

                        Continue

                    </button>

                </form>


                <!-- SECURITY QUESTION -->

                <?php if (!empty($security_question)): ?>

                    <div class="recovery-section">

                        <h3>Security Question 🔐</h3>

                        <p class="security-question">

                            <?php

                            echo htmlspecialchars(
                                $questions[$security_question]
                                ?? $security_question
                            );

                            ?>

                        </p>


                        <?php if (!$show_reset_form): ?>

                            <form
                                method="POST"
                                class="forgot-form">

                                <input
                                    type="hidden"
                                    name="email"
                                    value="<?php echo htmlspecialchars($email); ?>">


                                <div class="input-group">

                                    <label for="security_answer">

                                        Security Answer

                                    </label>

                                    <input
                                        type="text"
                                        name="security_answer"
                                        id="security_answer"
                                        placeholder="Enter your answer"
                                        required>

                                </div>


                                <button
                                    type="submit"
                                    name="verify_answer"
                                    class="forgot-btn">

                                    Verify Answer

                                </button>

                            </form>

                        <?php endif; ?>


                        <!-- RESET PASSWORD -->

                        <?php if ($show_reset_form): ?>

                            <div class="reset-section">

                                <h3>Create New Password 🔑</h3>

                                <form
                                    method="POST"
                                    class="forgot-form">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?php echo htmlspecialchars($activeResetAuthorization["csrf_token"] ?? ""); ?>">


                                    <div class="input-group">

                                        <label for="new_password">

                                            New Password

                                        </label>

                                        <input
                                            type="password"
                                            name="new_password"
                                            id="new_password"
                                            placeholder="Enter new password"
                                            minlength="8"
                                            maxlength="72"
                                            required>

                                    </div>


                                    <div class="input-group">

                                        <label for="confirm_password">

                                            Confirm New Password

                                        </label>

                                        <input
                                            type="password"
                                            name="confirm_password"
                                            id="confirm_password"
                                            placeholder="Confirm your new password"
                                            minlength="8"
                                            maxlength="72"
                                            required>

                                    </div>


                                    <button
                                        type="submit"
                                        name="reset_password"
                                        class="forgot-btn">

                                        Reset Password

                                    </button>

                                </form>

                            </div>

                        <?php endif; ?>

                    </div>

                <?php endif; ?>


                <!-- BACK TO LOGIN -->

                <?php if ($activeResetAuthorization !== null): ?>

                    <form method="POST" class="cancel-reset-form">
                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?php echo htmlspecialchars($activeResetAuthorization["csrf_token"]); ?>">

                        <button
                            type="submit"
                            name="cancel_password_reset"
                            class="back-login">
                            ← Back to Login
                        </button>
                    </form>

                <?php else: ?>

                    <a
                        href="login.php"
                        class="back-login">

                        ← Back to Login

                    </a>

                <?php endif; ?>

            </div>

        </div>


        <!-- RIGHT SIDE -->

        <div class="forgot-image">

            <img
                src="../assets/images/forgot-bg.svg"
                alt="Password Recovery Illustration"
                class="forgot-illustration">


            <div class="illustration-text">

                <h2>

                    We've Got You Covered 🔐

                </h2>

                <p>

                    Securely recover your account
                    and continue your MindCheck journey.

                </p>

            </div>

        </div>

    </main>

</body>

</html>
