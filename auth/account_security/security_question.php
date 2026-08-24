<?php

require_once __DIR__ . "/../includes/auth_bootstrap.php";

$user_id = $_SESSION["user_id"];

$message = "";
$message_type = "";

$questions = [
    "mother_maiden" => "What is your mother's maiden name?",
    "first_school" => "What is the name of your first school?",
    "first_pet" => "What was the name of your first pet?",
    "childhood_nickname" => "What is your favorite childhood nickname?"
];

if (
    !isset($_SESSION["security_question_csrf_token"]) ||
    !is_string($_SESSION["security_question_csrf_token"]) ||
    preg_match(
        '/\A[a-f0-9]{64}\z/D',
        $_SESSION["security_question_csrf_token"]
    ) !== 1
) {
    $_SESSION["security_question_csrf_token"] = bin2hex(random_bytes(32));
}

$security_question_csrf_token =
    $_SESSION["security_question_csrf_token"];
$csrf_validation_failed = false;
$show_security_question_success_modal = false;

if (
    $_SERVER["REQUEST_METHOD"] === "GET" &&
    isset($_SESSION["security_question_flash"])
) {
    $security_question_flash_status =
        is_array($_SESSION["security_question_flash"])
            ? ($_SESSION["security_question_flash"]["status"] ?? null)
            : null;

    $show_security_question_success_modal =
        is_string($security_question_flash_status) &&
        $security_question_flash_status === "updated";

    unset($_SESSION["security_question_flash"]);
}


// ==========================
// HANDLE SECURITY QUESTION UPDATE
// ==========================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $submitted_csrf_token = $_POST["csrf_token"] ?? null;

    if (
        !is_string($submitted_csrf_token) ||
        !hash_equals(
            $security_question_csrf_token,
            $submitted_csrf_token
        )
    ) {
        $message =
            "Unable to update your security question. Refresh the page and try again.";
        $message_type = "error";
        $csrf_validation_failed = true;
    } else {
        $current_password = $_POST["current_password"] ?? "";
        $current_answer = trim($_POST["current_answer"] ?? "");

        $new_question = $_POST["new_question"] ?? "";
        $new_answer = trim($_POST["new_answer"] ?? "");
        $confirm_answer = trim($_POST["confirm_answer"] ?? "");


    // ==========================
    // BASIC VALIDATION
    // ==========================

    if ($current_password === "") {

        $message = "Please enter your current password.";
        $message_type = "error";

    } elseif ($current_answer === "") {

        $message = "Please enter your current security answer.";
        $message_type = "error";

    } elseif (!isset($questions[$new_question])) {

        $message = "Please select a valid security question.";
        $message_type = "error";

    } elseif ($new_answer === "") {

        $message = "Please enter your new security answer.";
        $message_type = "error";

    } elseif ($new_answer !== $confirm_answer) {

        $message = "New security answers do not match.";
        $message_type = "error";

    } else {

        // ==========================
        // GET CURRENT ACCOUNT DATA
        // ==========================

        $stmt = $conn->prepare(
            "SELECT password, security_question, security_answer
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

        if ($result->num_rows !== 1) {

            $message = "Unable to find your account.";
            $message_type = "error";

            $stmt->close();

        } else {

            $user = $result->fetch_assoc();

            $stmt->close();


            // ==========================
            // VERIFY CURRENT PASSWORD
            // ==========================

            if (!password_verify(
                $current_password,
                $user["password"]
            )) {

                $message = "Your current password is incorrect.";
                $message_type = "error";

            }

            // ==========================
            // VERIFY CURRENT ANSWER
            // ==========================

            elseif (
                empty($user["security_answer"]) ||
                !password_verify(
                    $current_answer,
                    $user["security_answer"]
                )
            ) {

                $message = "Your current security answer is incorrect.";
                $message_type = "error";

            }

            // ==========================
            // EVERYTHING VERIFIED
            // ==========================

            else {

                $new_answer_hash = password_hash(
                    $new_answer,
                    PASSWORD_DEFAULT
                );


                // ==========================
                // UPDATE SECURITY QUESTION
                // ==========================

                $stmt = $conn->prepare(
                    "UPDATE users
                     SET security_question = ?,
                         security_answer = ?
                     WHERE user_id = ?"
                );

                $stmt->bind_param(
                    "ssi",
                    $new_question,
                    $new_answer_hash,
                    $user_id
                );


                if ($stmt->execute()) {

                    $_SESSION["security_question_csrf_token"] =
                        bin2hex(random_bytes(32));
                    $security_question_csrf_token =
                        $_SESSION["security_question_csrf_token"];

                    $_SESSION["security_question_flash"] = [
                        "status" => "updated"
                    ];

                    header("Location: security_question.php", true, 303);
                    exit;

                } else {

                    $message =
                        "Something went wrong. Please try again.";

                    $message_type = "error";
                }

                $stmt->close();
            }
        }
    }
    }
}


// ==========================
// GET CURRENT SECURITY QUESTION
// ==========================

$current_question = "";

if (!$csrf_validation_failed) {
    $stmt = $conn->prepare(
        "SELECT security_question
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

    $current_question =
        $user["security_question"] ?? "";
}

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

    <title>Change Security Question | MindCheck</title>

    <link
        rel="stylesheet"
        href="../../assets/css/security_question.css">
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

<main class="security-question-page">

    <a
        href="security.php"
        class="security-back">
        ← Back to Account Security
    </a>


    <p class="security-tag">
        🛡️ Account Security
    </p>


    <h1>
        Change Security Question
    </h1>


    <p class="security-subtitle">
        Update your recovery question and answer
        to help keep your MindCheck account secure.
    </p>


    <?php if ($message !== ""): ?>

        <div
            class="security-message <?= htmlspecialchars($message_type) ?>">

            <?= htmlspecialchars($message) ?>

        </div>

    <?php endif; ?>


    <section class="security-card">


        <!-- ==========================
             CURRENT SECURITY
        ========================== -->

        <div class="security-section">

            <div class="security-section-icon">
                🔐
            </div>

            <div>

                <h2>
                    Verify Your Identity
                </h2>

                <p>
                    Before changing your security question,
                    confirm your current password and
                    security answer.
                </p>

            </div>

        </div>


        <form
            method="POST"
            action="security_question.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars(
                    $security_question_csrf_token,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>">


            <!-- CURRENT PASSWORD -->

            <div class="security-form-group">

                <label for="current_password">
                    Current Password
                </label>

                <div class="security-sensitive-input">
                    <input
                        type="password"
                        id="current_password"
                        name="current_password"
                        placeholder="Enter your current password"
                        required>

                    <button
                        type="button"
                        class="security-visibility-toggle"
                        data-security-visibility-toggle="current_password"
                        data-security-field-label="current password"
                        aria-controls="current_password"
                        aria-pressed="false"
                        aria-label="Show current password">
                        Show
                    </button>
                </div>

            </div>


            <!-- CURRENT QUESTION -->

            <div class="security-form-group">

                <label>
                    Current Security Question
                </label>

                <div class="current-question">

                    <?= htmlspecialchars(
                        $questions[$current_question]
                        ?? "No security question set."
                    ) ?>

                </div>

            </div>


            <!-- CURRENT ANSWER -->

            <div class="security-form-group">

                <label for="current_answer">
                    Current Security Answer
                </label>

                <div class="security-sensitive-input">
                    <input
                        type="password"
                        id="current_answer"
                        name="current_answer"
                        placeholder="Enter your current answer"
                        required>

                    <button
                        type="button"
                        class="security-visibility-toggle"
                        data-security-visibility-toggle="current_answer"
                        data-security-field-label="current security answer"
                        aria-controls="current_answer"
                        aria-pressed="false"
                        aria-label="Show current security answer">
                        Show
                    </button>
                </div>

            </div>


            <div class="security-divider"></div>


            <!-- ==========================
                 NEW SECURITY QUESTION
            ========================== -->

            <div class="security-section">

                <div class="security-section-icon">
                    🛡️
                </div>

                <div>

                    <h2>
                        Choose New Recovery Details
                    </h2>

                    <p>
                        Choose a new question and create
                        a new answer.
                    </p>

                </div>

            </div>


            <!-- NEW QUESTION -->

            <div class="security-form-group">

                <label for="new_question">
                    New Security Question
                </label>

                <select
                    id="new_question"
                    name="new_question"
                    required>

                    <option value="">
                        Select a security question
                    </option>

                    <?php foreach (
                        $questions as $key => $question
                    ): ?>

                        <option
                            value="<?= htmlspecialchars($key) ?>">

                            <?= htmlspecialchars($question) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <!-- NEW ANSWER -->

            <div class="security-form-group">

                <label for="new_answer">
                    New Security Answer
                </label>

                <div class="security-sensitive-input">
                    <input
                        type="password"
                        id="new_answer"
                        name="new_answer"
                        placeholder="Enter your new answer"
                        required>

                    <button
                        type="button"
                        class="security-visibility-toggle"
                        data-security-visibility-toggle="new_answer"
                        data-security-field-label="new security answer"
                        aria-controls="new_answer"
                        aria-pressed="false"
                        aria-label="Show new security answer">
                        Show
                    </button>
                </div>

            </div>


            <!-- CONFIRM ANSWER -->

            <div class="security-form-group">

                <label for="confirm_answer">
                    Confirm New Answer
                </label>

                <div class="security-sensitive-input">
                    <input
                        type="password"
                        id="confirm_answer"
                        name="confirm_answer"
                        placeholder="Enter your new answer again"
                        required>

                    <button
                        type="button"
                        class="security-visibility-toggle"
                        data-security-visibility-toggle="confirm_answer"
                        data-security-field-label="confirmed new security answer"
                        aria-controls="confirm_answer"
                        aria-pressed="false"
                        aria-label="Show confirmed new security answer">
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

                    🛡️ Change Security Question

                </button>

            </div>


        </form>

    </section>

</main>

<?php if ($show_security_question_success_modal): ?>
    <dialog
            class="student-feedback-dialog student-feedback-dialog--success"
            data-feedback-dialog
            data-feedback-auto-open
            aria-labelledby="securityQuestionSuccessTitle"
            aria-describedby="securityQuestionSuccessDescription">
            <div class="student-feedback-dialog__content">
                <span class="student-feedback-dialog__icon student-feedback-dialog__icon--success" aria-hidden="true">🌱</span>
                <div>
                    <p class="student-feedback-dialog__eyebrow student-feedback-dialog__eyebrow--success">Update complete</p>
                    <h2 id="securityQuestionSuccessTitle">Security Question Updated!</h2>
                    <p id="securityQuestionSuccessDescription">
                        Your account recovery question and answer have been updated successfully.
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
<script src="../../assets/js/security-question.js"></script>
<script src="../../assets/js/student-feedback.js"></script>

</body>

</html>
