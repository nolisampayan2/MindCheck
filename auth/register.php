<?php

require_once __DIR__ . "/includes/student_session.php";
require_once __DIR__ . "/includes/password_policy.php";
startStudentSession();

require_once "../database/connection.php";

function registrationPostString(string $field, bool $trim = true): string
{
    $value = $_POST[$field] ?? null;

    if (!is_string($value)) {
        return "";
    }

    return $trim ? trim($value) : $value;
}

const REGISTRATION_TERMS_IDENTIFIER = "terms_of_service";
const REGISTRATION_TERMS_VERSION = "1.0";
const REGISTRATION_TERMS_EFFECTIVE_DATE = "2026-10-09";
const REGISTRATION_TERMS_ACTION = "accepted";
const REGISTRATION_PRIVACY_IDENTIFIER = "privacy_policy";
const REGISTRATION_PRIVACY_VERSION = "2.0";
const REGISTRATION_PRIVACY_EFFECTIVE_DATE = "2026-10-09";
const REGISTRATION_PRIVACY_ACTION = "acknowledged";
const REGISTRATION_ACCEPTANCE_CONTEXT = "registration";

/** @return array{student_id_exists: bool, email_exists: bool}|null */
function registrationExistingAccountConflicts(
    mysqli $conn,
    string $studentId,
    string $email
): ?array {
    $statement = $conn->prepare(
        "SELECT student_id, email
         FROM users
         WHERE student_id = ? OR email = ?"
    );

    if (!$statement instanceof mysqli_stmt) {
        return null;
    }

    try {
        if (!$statement->bind_param("ss", $studentId, $email) || !$statement->execute()) {
            return null;
        }

        $result = $statement->get_result();
        if (!$result instanceof mysqli_result) {
            return null;
        }

        $studentIdExists = false;
        $emailExists = false;

        while ($user = $result->fetch_assoc()) {
            if ($user["student_id"] === $studentId) {
                $studentIdExists = true;
            }
            if (strcasecmp($user["email"], $email) === 0) {
                $emailExists = true;
            }
        }

        return [
            "student_id_exists" => $studentIdExists,
            "email_exists" => $emailExists,
        ];
    } finally {
        $statement->close();
    }
}

if (
    !isset($_SESSION["registration_csrf_token"]) ||
    !is_string($_SESSION["registration_csrf_token"]) ||
    preg_match('/\A[a-f0-9]{64}\z/D', $_SESSION["registration_csrf_token"]) !== 1
) {
    $_SESSION["registration_csrf_token"] = bin2hex(random_bytes(32));
}

$registration_csrf_token = $_SESSION["registration_csrf_token"];

$message = "";
$registration_success = false;
$allowed_genders = ["Male", "Female", "Non-binary", "Prefer not to say"];
$allowed_security_questions = [
    "mother_maiden",
    "first_school",
    "first_pet",
    "childhood_nickname",
];
$current_year = (int) date("Y");
$minimum_birth_year = $current_year - 100;
$maximum_birth_year = $current_year - 10;
$gender_input = "";
$birth_year_input = "";
$terms_accepted = false;
$privacy_acknowledged = false;
$acceptance_validation_failed = false;

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $submitted_csrf_token = $_POST["csrf_token"] ?? null;

    if (
        !is_string($submitted_csrf_token) ||
        !hash_equals($registration_csrf_token, $submitted_csrf_token)
    ) {
        $message = "Unable to create your account. Refresh the page and try again.";
    } else {

    $full_name = registrationPostString("full_name");
    $student_id = registrationPostString("student_id");
    $email = registrationPostString("email");
    $password = registrationPostString("password", false);
    $confirm_password = registrationPostString("confirm_password", false);
    $security_question = registrationPostString("security_question");
    $security_answer = registrationPostString("security_answer");
    $gender_input = registrationPostString("gender");
    $birth_year_input = registrationPostString("birth_year");
    $terms_accepted = is_string($_POST["terms_accepted"] ?? null)
        && $_POST["terms_accepted"] === "1";
    $privacy_acknowledged = is_string($_POST["privacy_acknowledged"] ?? null)
        && $_POST["privacy_acknowledged"] === "1";

    $gender = null;
    $birth_year = null;
    $demographic_error = "";
    $validation_error = "";
    $email_error = "";
    $acceptance_error = "";

    if ($full_name === "") {
        $validation_error = "Please enter your full name.";
    } elseif (strlen($full_name) > 100) {
        $validation_error = "Full name must be 100 characters or fewer.";
    } elseif ($student_id === "") {
        $validation_error = "Please enter your Student ID.";
    } elseif (strlen($student_id) > 30) {
        $validation_error = "Student ID must be 30 characters or fewer.";
    } elseif ($password === "" || $confirm_password === "") {
        $validation_error = "Please fill in both password fields.";
    } elseif ($security_question === "") {
        $validation_error = "Please choose a security question.";
    } elseif (!in_array($security_question, $allowed_security_questions, true)) {
        $validation_error = "Please choose a valid security question.";
    } elseif ($security_answer === "") {
        $validation_error = "Please enter your security answer.";
    } elseif (strlen($security_answer) > 255) {
        $validation_error = "Security answer must be 255 characters or fewer.";
    }

    if (
        $email === "" ||
        strlen($email) > 100 ||
        filter_var($email, FILTER_VALIDATE_EMAIL) === false
    ) {
        $email_error = "Please enter a valid email address.";
    }

    if ($gender_input !== "") {
        if (!in_array($gender_input, $allowed_genders, true)) {
            $demographic_error = "Please select a valid gender option.";
        } else {
            $gender = $gender_input;
        }
    }

    if ($demographic_error === "" && $birth_year_input !== "") {
        if (preg_match('/^\d{4}$/D', $birth_year_input) !== 1) {
            $demographic_error = "Birth year must contain exactly four digits.";
        } else {
            $birth_year = (int) $birth_year_input;

            if ($birth_year < $minimum_birth_year || $birth_year > $maximum_birth_year) {
                $demographic_error = "Birth year must be between {$minimum_birth_year} and {$maximum_birth_year}.";
            }
        }
    }

    if (!$terms_accepted && !$privacy_acknowledged) {
        $acceptance_error = "Please agree to the Terms of Service and acknowledge the Privacy Policy to create an account.";
    } elseif (!$terms_accepted) {
        $acceptance_error = "Please agree to the Terms of Service to create an account.";
    } elseif (!$privacy_acknowledged) {
        $acceptance_error = "Please acknowledge the Privacy Policy to create an account.";
    }


    /* ==========================
       CHECK PASSWORD
    ========================== */

    if ($validation_error !== "") {

        $message = $validation_error;

    } elseif ($demographic_error !== "") {

        $message = $demographic_error;

    } elseif ($email_error !== "") {

        $message = $email_error;

    } elseif ($acceptance_error !== "") {

        $message = $acceptance_error;
        $acceptance_validation_failed = true;

    } elseif ($password !== $confirm_password) {

        $message = "Passwords do not match.";

    } elseif (strlen($password) < 8) {

        $message = "Password must be at least 8 characters.";

    } elseif (passwordExceedsMaximumBytes($password)) {

        $message = "Password must be 72 bytes or fewer. Some symbols and non-English characters use more than one byte.";

    } else {


        /* ==========================
           CHECK STUDENT ID AND EMAIL
        ========================== */

        $existing_account_conflicts = registrationExistingAccountConflicts(
            $conn,
            $student_id,
            $email
        );

        if ($existing_account_conflicts === null) {
            $message = "Something went wrong while creating your account. Please try again.";
            error_log("MindCheck registration duplicate check failed.");
        } else {
            $student_id_exists = $existing_account_conflicts["student_id_exists"];
            $email_exists = $existing_account_conflicts["email_exists"];


        /* ==========================
           SMART VALIDATION MESSAGE
        ========================== */

        if ($student_id_exists && $email_exists) {

            $message = "This Student ID and email are already linked to a MindCheck account.";

        } elseif ($student_id_exists) {

            $message = "This Student ID is already registered. Please check your Student ID or log in to your existing account.";

        } elseif ($email_exists) {

            $message = "This email is already linked to a MindCheck account. Please use another email or log in to your existing account.";

        } else {


            /* ==========================
               HASH PASSWORDS
            ========================== */

            $hashed_password = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            $hashed_security_answer = password_hash(
                strtolower($security_answer),
                PASSWORD_DEFAULT
            );


            /* ==========================
               INSERT USER AND ACCEPTANCES
            ========================== */

            if (!is_string($hashed_password) || !is_string($hashed_security_answer)) {
                $message = "Something went wrong while creating your account. Please try again.";
                error_log("MindCheck registration credential hashing failed.");
            } else {
                $transaction_started = false;
                $duplicate_registration = false;
                $user_stmt = null;
                $acceptance_stmt = null;

                try {
                    if (!$conn->begin_transaction()) {
                        throw new RuntimeException("Registration transaction could not start.");
                    }
                    $transaction_started = true;

                    $sql = "INSERT INTO users
                    (full_name, student_id, email, password, security_question, security_answer, gender, birth_year)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)";

                    $user_stmt = $conn->prepare($sql);
                    if (!$user_stmt instanceof mysqli_stmt) {
                        throw new RuntimeException("Registration account statement could not be prepared.");
                    }

                    if (!$user_stmt->bind_param(
                        "sssssssi",
                        $full_name,
                        $student_id,
                        $email,
                        $hashed_password,
                        $security_question,
                        $hashed_security_answer,
                        $gender,
                        $birth_year
                    )) {
                        throw new RuntimeException("Registration account values could not be bound.");
                    }

                    if (!$user_stmt->execute()) {
                        $duplicate_registration = $user_stmt->errno === 1062;
                        throw new RuntimeException("Registration account insert failed.");
                    }

                    $new_user_id = (int) $conn->insert_id;
                    if ($new_user_id < 1) {
                        throw new RuntimeException("Registration account identifier was unavailable.");
                    }

                    $acceptance_sql = "INSERT INTO policy_acceptances
                    (user_id, policy_identifier, policy_version, policy_effective_date, acceptance_action, acceptance_context)
                    VALUES (?, ?, ?, ?, ?, ?)";

                    $acceptance_stmt = $conn->prepare($acceptance_sql);
                    if (!$acceptance_stmt instanceof mysqli_stmt) {
                        throw new RuntimeException("Registration acceptance statement could not be prepared.");
                    }

                    $policy_identifier = REGISTRATION_TERMS_IDENTIFIER;
                    $policy_version = REGISTRATION_TERMS_VERSION;
                    $policy_effective_date = REGISTRATION_TERMS_EFFECTIVE_DATE;
                    $acceptance_action = REGISTRATION_TERMS_ACTION;
                    $acceptance_context = REGISTRATION_ACCEPTANCE_CONTEXT;

                    if (!$acceptance_stmt->bind_param(
                        "isssss",
                        $new_user_id,
                        $policy_identifier,
                        $policy_version,
                        $policy_effective_date,
                        $acceptance_action,
                        $acceptance_context
                    )) {
                        throw new RuntimeException("Registration acceptance values could not be bound.");
                    }

                    if (!$acceptance_stmt->execute()) {
                        throw new RuntimeException("Terms acceptance insert failed.");
                    }

                    $policy_identifier = REGISTRATION_PRIVACY_IDENTIFIER;
                    $policy_version = REGISTRATION_PRIVACY_VERSION;
                    $policy_effective_date = REGISTRATION_PRIVACY_EFFECTIVE_DATE;
                    $acceptance_action = REGISTRATION_PRIVACY_ACTION;

                    if (!$acceptance_stmt->execute()) {
                        throw new RuntimeException("Privacy acknowledgment insert failed.");
                    }

                    if (!$conn->commit()) {
                        throw new RuntimeException("Registration transaction could not commit.");
                    }

                    $transaction_started = false;
                    $registration_success = true;
                } catch (Throwable $exception) {
                    if ($transaction_started && !$conn->rollback()) {
                        error_log("MindCheck registration transaction rollback failed.");
                    }

                    $message = $duplicate_registration
                        ? "This Student ID or email is already linked to a MindCheck account. Please check your details or log in to your existing account."
                        : "Something went wrong while creating your account. Please try again.";
                    error_log("MindCheck registration transaction failed.");
                } finally {
                    if ($acceptance_stmt instanceof mysqli_stmt) {
                        $acceptance_stmt->close();
                    }
                    if ($user_stmt instanceof mysqli_stmt) {
                        $user_stmt->close();
                    }
                }
            }

        }

        }

    }

    }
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

    <title>Register | MindCheck</title>

    <link rel="stylesheet" href="../assets/css/register.css">
    <link rel="stylesheet" href="../assets/css/student-feedback.css">

</head>

<body>

<?php if ($registration_success): ?>
    <dialog
        class="student-feedback-dialog student-feedback-dialog--success"
        data-feedback-dialog
        data-feedback-auto-open
        aria-labelledby="registrationSuccessTitle"
        aria-describedby="registrationSuccessDescription">
        <div class="student-feedback-dialog__content">
            <span class="student-feedback-dialog__icon student-feedback-dialog__icon--success" aria-hidden="true">🌿</span>
            <div>
                <p class="student-feedback-dialog__eyebrow student-feedback-dialog__eyebrow--success">Registration complete</p>
                <h2 id="registrationSuccessTitle">Account Created!</h2>
                <p id="registrationSuccessDescription">
                    Your MindCheck account has been created successfully.
                </p>
            </div>
        </div>
        <div class="student-feedback-dialog__actions">
            <a
                href="login.php"
                class="student-feedback-button student-feedback-button--primary"
                autofocus>
                Go to Login
            </a>
        </div>
    </dialog>
<?php endif; ?>

    <main class="register-page">

        <!-- LEFT SIDE -->
        <div class="register-container">

            <div class="register-card">

                <!-- Logo -->
                <div class="logo">
                    🌿 MindCheck
                </div>

                <!-- Header -->
                <div class="register-header">

                    <h1>Create Account</h1>

                    <p>
                        Start your guided journaling journey
                        and take a step toward better well-being.
                    </p>

                </div>

                <!-- Message -->
                <?php if (!empty($message)): ?>

    <div class="form-message">
        <?= htmlspecialchars($message) ?>
    </div>

<?php endif; ?>

                <!-- Register Form -->
                <form
                    class="register-form"
                    method="POST"
                    action="register.php">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($registration_csrf_token, ENT_QUOTES, 'UTF-8') ?>">

                    <!-- Full Name -->
                    <div class="input-group">

                        <label for="fullname">
                            Full Name
                        </label>

                        <input
                            type="text"
                            id="fullname"
                            name="full_name"
                            placeholder="Enter your full name"
                            required>

                    </div>

                    <!-- Student ID -->
                    <div class="input-group">

                        <label for="student-id">
                            Student ID
                        </label>

                        <input
                            type="text"
                            id="student-id"
                            name="student_id"
                            placeholder="Enter your student ID"
                            required>

                    </div>

                    <!-- Email -->
                    <div class="input-group">

                        <label for="email">
                            Email Address
                        </label>

                        <input
                            type="email"
                            id="email"
                            name="email"
                            placeholder="Enter your email"
                            required>

                    </div>

                    <!-- Password -->
                    <div class="input-group">

                        <label for="gender">
                            Gender <span class="optional-label">Optional</span>
                        </label>

                        <div class="select-wrapper">

                            <select id="gender" name="gender">
                                <option value="">Select an option</option>
                                <?php foreach ($allowed_genders as $gender_option): ?>
                                    <option
                                        value="<?= htmlspecialchars($gender_option, ENT_QUOTES, 'UTF-8') ?>"
                                        <?= $gender_input === $gender_option ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($gender_option, ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <span class="select-arrow" aria-hidden="true">▼</span>

                        </div>

                    </div>

                    <div class="input-group">

                        <label for="birth-year">
                            Birth Year <span class="optional-label">Optional</span>
                        </label>

                        <input
                            type="text"
                            id="birth-year"
                            name="birth_year"
                            value="<?= htmlspecialchars($birth_year_input, ENT_QUOTES, 'UTF-8') ?>"
                            inputmode="numeric"
                            pattern="[0-9]{4}"
                            maxlength="4"
                            placeholder="<?= $minimum_birth_year ?>–<?= $maximum_birth_year ?>"
                            aria-describedby="birth-year-help">

                        <small id="birth-year-help">
                            Enter a year from <?= $minimum_birth_year ?> to <?= $maximum_birth_year ?>, or leave blank.
                        </small>

                    </div>

                    <!-- Password -->
                    <div class="input-group">

                        <label for="password">
                            Password
                        </label>

                        <input
                            type="password"
                            id="password"
                            name="password"
                            placeholder="Create a password"
                            minlength="8"
                            maxlength="72"
                            required>

                    </div>

                    <!-- Confirm Password -->
                    <div class="input-group">

                        <label for="confirm-password">
                            Confirm Password
                        </label>

                        <input
                            type="password"
                            id="confirm-password"
                            name="confirm_password"
                            placeholder="Confirm your password"
                            minlength="8"
                            maxlength="72"
                            required>

                    </div>

                    <!-- Security Question -->
<div class="input-group">

    <label for="security-question">
        Security Question
    </label>

    <div class="select-wrapper">

        <select
            id="security-question"
            name="security_question"
            required>

            <option value="">
                Choose a security question
            </option>

            <option value="mother_maiden">
                What is your mother's maiden name?
            </option>

            <option value="first_school">
                What is the name of your first school?
            </option>

            <option value="first_pet">
                What was the name of your first pet?
            </option>

            <option value="childhood_nickname">
                What is your favorite childhood nickname?
            </option>

        </select>

        <span class="select-arrow">▼</span>

    </div>

</div>
<!-- Security Answer -->
<div class="input-group">

    <label for="security-answer">
        Security Answer
    </label>

    <input
        type="text"
        id="security-answer"
        name="security_answer"
        placeholder="Enter your answer"
        required>

</div>

                    <fieldset
                        class="legal-acceptance"
                        <?= $acceptance_validation_failed ? 'aria-invalid="true"' : '' ?>>
                        <legend>Legal acknowledgments</legend>

                        <div class="legal-acceptance__control">
                            <input
                                type="checkbox"
                                id="terms-accepted"
                                name="terms_accepted"
                                value="1"
                                aria-labelledby="terms-acceptance-label terms-policy-link"
                                aria-describedby="legal-acceptance-help"
                                <?= $terms_accepted ? 'checked' : '' ?>
                                required>
                            <div>
                                <label id="terms-acceptance-label" for="terms-accepted">I have read and agree to the</label>
                                <a id="terms-policy-link" href="../terms.php">Terms of Service</a><span aria-hidden="true">.</span>
                            </div>
                        </div>

                        <div class="legal-acceptance__control">
                            <input
                                type="checkbox"
                                id="privacy-acknowledged"
                                name="privacy_acknowledged"
                                value="1"
                                aria-labelledby="privacy-acceptance-label privacy-policy-link privacy-acceptance-details"
                                aria-describedby="legal-acceptance-help"
                                <?= $privacy_acknowledged ? 'checked' : '' ?>
                                required>
                            <div>
                                <label id="privacy-acceptance-label" for="privacy-acknowledged">I acknowledge that I have had the opportunity to review the</label>
                                <a id="privacy-policy-link" href="../privacy.php">Privacy Policy</a><span id="privacy-acceptance-details">, including how MindCheck processes journal information and permits authorized administrator access.</span>
                            </div>
                        </div>

                        <p id="legal-acceptance-help" class="legal-acceptance__help">
                            These acknowledgments are separate from consent to participate in academic research.
                        </p>
                    </fieldset>

                    <!-- Register Button -->
                    <button
                        type="submit"
                        class="register-btn">

                        Create Account

                    </button>

                    <!-- Login -->
                    <p class="login-link">

                        Already have an account?

                        <a href="login.php">
                            Login
                        </a>

                    </p>

                    <nav class="auth-page-links" aria-label="Registration page links">
                        <a href="../privacy.php">Privacy Policy</a>
                        <span aria-hidden="true">•</span>
                        <a href="../terms.php">Terms of Service</a>
                        <span aria-hidden="true">•</span>
                        <a href="../index.php">← Back to Home</a>
                    </nav>

                </form>

            </div>

        </div>

        <!-- RIGHT SIDE -->
        <div class="register-image">

            <img
                src="../assets/images/register-bg.svg"
                alt="MindCheck Illustration"
                class="register-illustration">

            <div class="illustration-text">

                <h2>
                    A Safe Space for Every Thought 🌿
                </h2>

                <p>
                    Your thoughts matter.
                    Start your journey toward understanding
                    yourself and building a healthier mind.
                </p>

            </div>

        </div>

    </main>

    <script>
    (() => {
        "use strict";

        const registrationForm = document.querySelector(".register-form");
        const registrationSubmit = registrationForm
            ? registrationForm.querySelector(".register-btn")
            : null;
        const registrationSubmitIdleContent = registrationSubmit instanceof HTMLButtonElement
            ? registrationSubmit.innerHTML
            : "";
        let isRegistering = false;

        const setRegistering = submitting => {
            if (!(registrationForm instanceof HTMLFormElement)
                || !(registrationSubmit instanceof HTMLButtonElement)) {
                return;
            }

            isRegistering = submitting;
            registrationSubmit.disabled = submitting;
            registrationForm.setAttribute("aria-busy", String(submitting));
            if (submitting) {
                registrationSubmit.textContent = "Creating Account...";
            } else {
                registrationSubmit.innerHTML = registrationSubmitIdleContent;
            }
        };

        if (registrationForm instanceof HTMLFormElement
            && registrationSubmit instanceof HTMLButtonElement) {
            registrationForm.addEventListener("submit", event => {
                if (isRegistering) {
                    event.preventDefault();
                    return;
                }

                if (event.defaultPrevented || !registrationForm.checkValidity()) {
                    setRegistering(false);
                    return;
                }

                setRegistering(true);

                window.queueMicrotask(() => {
                    if (event.defaultPrevented) {
                        setRegistering(false);
                    }
                });
            });
        }
    })();
    </script>
    <script src="../assets/js/student-feedback.js"></script>

</body>

</html>
