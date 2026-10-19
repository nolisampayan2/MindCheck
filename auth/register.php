<?php

require_once __DIR__ . "/includes/student_session.php";
require_once __DIR__ . "/includes/password_policy.php";
require_once __DIR__ . "/includes/contact_number.php";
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
$contact_number_input = "";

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
    $contact_number_input = registrationPostString("contact_number");
    $password = registrationPostString("password", false);
    $confirm_password = registrationPostString("confirm_password", false);
    $security_question = registrationPostString("security_question");
    $security_answer = registrationPostString("security_answer");
    $gender_input = registrationPostString("gender");
    $birth_year_input = registrationPostString("birth_year");

    $gender = null;
    $birth_year = null;
    $demographic_error = "";
    $validation_error = "";
    $email_error = "";
    $contact_number_error = "";
    $contact_number = null;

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

    $contact_number_result = normalizeStudentContactNumber($contact_number_input);
    if (!$contact_number_result["valid"]) {
        $contact_number_error =
            "Enter a valid Philippine mobile number in 09XXXXXXXXX or +639XXXXXXXXX format.";
    } else {
        $contact_number = $contact_number_result["value"];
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


    /* ==========================
       CHECK PASSWORD
    ========================== */

    if ($validation_error !== "") {

        $message = $validation_error;

    } elseif ($demographic_error !== "") {

        $message = $demographic_error;

    } elseif ($email_error !== "") {

        $message = $email_error;

    } elseif ($contact_number_error !== "") {

        $message = $contact_number_error;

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

        $check_user = $conn->prepare(
            "SELECT student_id, email
             FROM users
             WHERE student_id = ? OR email = ?"
        );

        $check_user->bind_param(
            "ss",
            $student_id,
            $email
        );

        $check_user->execute();

        $result = $check_user->get_result();

        $student_id_exists = false;
        $email_exists = false;


        while ($user = $result->fetch_assoc()) {

            if ($user["student_id"] === $student_id) {

                $student_id_exists = true;

            }

            if (strcasecmp($user["email"], $email) === 0) {

                $email_exists = true;

            }

        }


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
               INSERT USER
            ========================== */

            $sql = "INSERT INTO users
            (full_name, student_id, email, contact_number, password, security_question, security_answer, gender, birth_year)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";

            $stmt = $conn->prepare($sql);

            $stmt->bind_param(
                "ssssssssi",
                $full_name,
                $student_id,
                $email,
                $contact_number,
                $hashed_password,
                $security_question,
                $hashed_security_answer,
                $gender,
                $birth_year
            );


            if ($stmt->execute()) {

                $registration_success = true;

            } else {

                $message = "Something went wrong while creating your account. Please try again.";

            }

            $stmt->close();

        }

        $check_user->close();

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

                    <!-- Contact Number -->
                    <div class="input-group">

                        <label for="contact-number">
                            Contact Number <span class="optional-label">Optional</span>
                        </label>

                        <input
                            type="text"
                            id="contact-number"
                            name="contact_number"
                            value="<?= htmlspecialchars($contact_number_input, ENT_QUOTES, 'UTF-8') ?>"
                            inputmode="tel"
                            autocomplete="tel"
                            maxlength="13"
                            pattern="(?:09[0-9]{9}|\+639[0-9]{9})"
                            placeholder="09XXXXXXXXX or +639XXXXXXXXX"
                            aria-describedby="contact-number-help">

                        <small id="contact-number-help">
                            Optional. Enter a Philippine mobile number without spaces or punctuation.
                        </small>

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

                    <!-- Back Home -->
                    <a
                        href="../index.php"
                        class="back-home">

                        ← Back to Home

                    </a>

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
