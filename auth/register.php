<?php

require_once "../database/connection.php";

$message = "";
$registration_success = false;

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $full_name = trim($_POST["full_name"]);
    $student_id = trim($_POST["student_id"]);
    $email = trim($_POST["email"]);
$password = $_POST["password"];
$confirm_password = $_POST["confirm_password"];
$security_question = trim($_POST["security_question"]);
$security_answer = trim($_POST["security_answer"]);

    if ($password !== $confirm_password) {

        $message = "Passwords do not match.";

    } else {

        $hashed_password = password_hash(
    $password,
    PASSWORD_DEFAULT
);

$hashed_security_answer = password_hash(
    strtolower($security_answer),
    PASSWORD_DEFAULT
);
        

        $sql = "INSERT INTO users
        (full_name, student_id, email, password, security_question, security_answer)
        VALUES (?, ?, ?, ?, ?, ?)";

        $stmt = $conn->prepare($sql);

        $stmt->bind_param(
    "ssssss",
    $full_name,
    $student_id,
    $email,
    $hashed_password,
    $security_question,
    $hashed_security_answer
);

        if ($stmt->execute()) {

            $registration_success = true;

        } else {

            $message = "Error: " . $stmt->error;
        }

        $stmt->close();
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Register | MindCheck</title>

    <link rel="stylesheet" href="../assets/css/register.css">

</head>

<body>

<?php if ($registration_success): ?>

    <div class="success-overlay">

        <div class="success-modal">

            <div class="success-icon">
                🌿
            </div>

            <h2>Account Created!</h2>

            <p>
                Your MindCheck account has been created successfully.
            </p>

            <a
                href="login.php"
                class="success-btn">

                Go to Login

            </a>

        </div>

    </div>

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

                    <p style="margin-bottom: 20px;">
                        <?= htmlspecialchars($message) ?>
                    </p>

                <?php endif; ?>

                <!-- Register Form -->
                <form
                    class="register-form"
                    method="POST"
                    action="register.php">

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

                        <label for="password">
                            Password
                        </label>

                        <input
                            type="password"
                            id="password"
                            name="password"
                            placeholder="Create a password"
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
                        href="../index.html"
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

</body>

</html>