<?php

session_start();

require_once "../database/connection.php";

$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["email"]);
    $password = $_POST["password"];

    $remember_me = isset($_POST["remember_me"]);

    $sql = "SELECT * FROM users WHERE email = ?";

    $stmt = $conn->prepare($sql);

    $stmt->bind_param(
        "s",
        $email
    );

    $stmt->execute();

    $result = $stmt->get_result();

    if ($result->num_rows === 1) {

        $user = $result->fetch_assoc();

        if (password_verify($password, $user["password"])) {

            $_SESSION["user_id"] = $user["user_id"];
$_SESSION["full_name"] = $user["full_name"];
$_SESSION["email"] = $user["email"];


/* ==========================
   REMEMBER ME
========================== */

if ($remember_me) {

    $token = bin2hex(random_bytes(32));

    $token_hash = hash(
        "sha256",
        $token
    );

    $expires_at = date(
        "Y-m-d H:i:s",
        time() + (30 * 24 * 60 * 60)
    );

    $token_sql = "
        INSERT INTO remember_tokens
        (user_id, token_hash, expires_at)
        VALUES (?, ?, ?)
    ";

    $token_stmt = $conn->prepare($token_sql);

    $token_stmt->bind_param(
        "iss",
        $user["user_id"],
        $token_hash,
        $expires_at
    );

    $token_stmt->execute();

    $token_stmt->close();


    setcookie(
        "remember_token",
        $token,
        time() + (30 * 24 * 60 * 60),
        "/",
        "",
        false,
        true
    );
}


header("Location: ../auth/dashboard.php");
exit;

        } else {

            $message = "Invalid email or password. Please check your credentials and try again.";

        }

    } else {

    $message = "Invalid email or password. Please check your credentials and try again.";

}

    $stmt->close();
}

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <link rel="stylesheet" href="../assets/css/login.css">
</head>

<body>

    <main class="login-page">

        <!-- Left Side -->
        <div class="login-container">

            <div class="login-card">

                <!-- Logo -->
                <div class="logo">
                    🌿 MindCheck
                </div>

                <!-- Welcome Text -->
                <div class="login-header">
                    <h1>Welcome Back!</h1>
                    <p>
                        Continue your guided journaling journey and
                        take another step toward better well-being.
                    </p>
                </div>

                <!-- Login Form -->
                 <?php if (!empty($message)): ?>

    <p class="login-message">
        <?= htmlspecialchars($message) ?>
    </p>

<?php endif; ?>

                <form
    class="login-form"
    method="POST"
    action="login.php">

                    <!-- Email -->
                    <div class="input-group">
                        <label for="email">Email Address</label>

                        <input
                             type="email"
    id="email"
    name="email"
    placeholder="Enter your email"
    required>
                    </div>

                    <!-- Password -->
                    <div class="input-group">

                        <label for="password">Password</label>

                        <div class="password-box">

                            <input
                               type="password"
    id="password"
    name="password"
    placeholder="Enter your password"
    required>

                            <button
                                type="button"
                                class="toggle-password">
                                👁
                            </button>

                        </div>

                    </div>

                    <!-- Options -->
                    <div class="login-options">

                        <label class="remember-me">
                            <input  type="checkbox"

                    name="remember_me"

    value="1">
                            Remember Me
                        </label>

                        <a href="forgot-password.php">
                            Forgot Password?
                        </a>

                    </div>

                    <!-- Login Button -->
                    <button type="submit" class="login-btn">
                        Login
                    </button>

                    <!-- Register -->
                    <p class="register-link">
                        Don't have an account?
                        <a href="register.php">
                            Register
                        </a>
                    </p>

                    <!-- Back Home -->
                    <a href="../index.html" class="back-home">
                        ← Back to Home
                    </a>

                </form>

            </div> <!-- login-card -->

        </div> <!-- login-container -->

        <!-- Right Side -->
       <!-- ==========================
     RIGHT SIDE
========================== -->

<div class="login-image">

    <img
        src="../assets/images/login-bg.svg"
        alt="MindCheck Illustration"
        class="login-illustration">

    <div class="illustration-text">

        <h2>Your Journey Starts Here 🌿</h2>

        <p>
            Every journal entry is another step toward
            understanding yourself, managing emotions,
            and building a healthier mind.
        </p>

    </div>

</div>
    </main>

    <script src="../assets/js/login.js"></script>

</body>
</html>