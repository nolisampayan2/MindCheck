<?php

require_once "../database/connection.php";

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

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["email"]);


    // STEP 1: FIND ACCOUNT
    if (isset($_POST["find_account"])) {

        $sql = "SELECT security_question
                FROM users
                WHERE email = ?";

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

        $security_answer = trim($_POST["security_answer"]);

        $sql = "SELECT security_question, security_answer
                FROM users
                WHERE email = ?";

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

                $message = "Security answer verified successfully!";

                $show_reset_form = true;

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

        $new_password = $_POST["new_password"];

        $confirm_password = $_POST["confirm_password"];


        if ($new_password !== $confirm_password) {

            $message = "Passwords do not match.";

            $show_reset_form = true;

        } elseif (strlen($new_password) < 8) {

            $message = "Password must be at least 8 characters.";

            $show_reset_form = true;

        } else {

            $hashed_password = password_hash(
                $new_password,
                PASSWORD_DEFAULT
            );

            $sql = "UPDATE users
                    SET password = ?
                    WHERE email = ?";

            $stmt = $conn->prepare($sql);

            $stmt->bind_param(
                "ss",
                $hashed_password,
                $email
            );

            if ($stmt->execute()) {

                $message = "Password reset successfully! You can now login.";

                $security_question = "";

                $show_reset_form = false;

            } else {

                $message = "Something went wrong. Please try again.";

            }

            $stmt->close();

        }

    }

}

?>

<!DOCTYPE html>
<html lang="en">

<head>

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
                                        name="email"
                                        value="<?php echo htmlspecialchars($email); ?>">


                                    <div class="input-group">

                                        <label for="new_password">

                                            New Password

                                        </label>

                                        <input
                                            type="password"
                                            name="new_password"
                                            id="new_password"
                                            placeholder="Enter new password"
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

                <a
                    href="login.php"
                    class="back-login">

                    ← Back to Login

                </a>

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