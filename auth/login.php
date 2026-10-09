<?php

require_once __DIR__ . "/includes/student_session.php";
startStudentSession();

require_once "../database/connection.php";
require_once __DIR__ . "/includes/remember_me.php";
require_once __DIR__ . "/includes/login_security.php";
require_once __DIR__ . "/includes/student_account_status.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    if (isset($_SESSION["user_id"]) || isset($_COOKIE[REMEMBER_TOKEN_COOKIE])) {
        header("Location: dashboard.php");
        exit;
    }
}

$passwordResetSucceeded = ($_SESSION['email_password_reset_success'] ?? false) === true;
unset($_SESSION['email_password_reset_success']);
$message = $passwordResetSucceeded
    ? "Your password has been reset. You can now sign in with your new password."
    : "";
$remembered_email = $_COOKIE["remember_email"] ?? "";
$loginCsrfToken = studentLoginCsrfToken();
$invalidCredentialsMessage =
    "Invalid email or password. Please check your credentials and try again.";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $emailInput = $_POST["email"] ?? "";
    $passwordInput = $_POST["password"] ?? "";
    $email = is_string($emailInput) ? trim($emailInput) : "";
    $password = is_string($passwordInput) ? $passwordInput : "";

    $remember_me = isset($_POST["remember_me"]);

    if (!validateStudentLoginCsrf($_POST["csrf_token"] ?? null)) {
        $message = "Unable to sign in. Refresh the page and try again.";
    } else {
        try {
            $fingerprints = studentLoginRequestFingerprints($email, $_SERVER);
            cleanupStudentLoginAttempts($conn);
            $throttle = fetchStudentLoginThrottleState(
                $conn,
                $fingerprints["email"],
                $fingerprints["ip"]
            );
            applyStudentLoginEmailDelay($throttle["email_delay"]);

            if ($throttle["pair_blocked"] || $throttle["ip_blocked"]) {
                performStudentLoginDummyPasswordCheck($password);
                $message = $invalidCredentialsMessage;
            } else {
                $stmt = $conn->prepare(
                    "SELECT user_id, full_name, email, password, auth_version, account_status
                     FROM users
                     WHERE email = ?
                     LIMIT 1"
                );
                $stmt->bind_param("s", $email);
                $stmt->execute();
                $result = $stmt->get_result();
                $user = $result->num_rows === 1 ? $result->fetch_assoc() : null;
                $stmt->close();

                $passwordHash = is_array($user) ? $user["password"] : null;
                $passwordMatches = is_string($passwordHash)
                    ? password_verify($password, $passwordHash)
                    : false;

                $authVersion = is_array($user)
                    ? filter_var($user["auth_version"] ?? null, FILTER_VALIDATE_INT, [
                        "options" => ["min_range" => 1],
                    ])
                    : false;

                if (!is_array($user)) {
                    performStudentLoginDummyPasswordCheck($password);
                }

                if ($passwordMatches
                    && $authVersion !== false
                    && studentAccountRecordIsActive($user)) {
                    clearStudentLoginPairFailures(
                        $conn,
                        $fingerprints["email"],
                        $fingerprints["ip"]
                    );


            // ==========================
            // REGENERATE SESSION ID
            // ==========================

            unset($_SESSION[LOGIN_CSRF_SESSION_KEY]);
            session_regenerate_id(true);


            $_SESSION["user_id"] = $user["user_id"];
            $_SESSION["full_name"] = $user["full_name"];
            $_SESSION["email"] = $user["email"];
            $_SESSION["auth_version"] = (int)$authVersion;


            // ==========================
            // REMEMBER ME
            // ==========================

            $currentRememberToken = $_COOKIE[REMEMBER_TOKEN_COOKIE] ?? null;

            if (
                is_string($currentRememberToken) &&
                isValidRememberToken($currentRememberToken)
            ) {
                $currentTokenHash = hashRememberToken($currentRememberToken);

                $revokeStmt = $conn->prepare(
                    "DELETE FROM remember_tokens
                     WHERE token_hash = ?"
                );

                $revokeStmt->bind_param("s", $currentTokenHash);
                $revokeStmt->execute();
                $revokeStmt->close();
            }

            if ($remember_me) {

                // Generate random token
                $token = generateRememberToken();


                // Store only the hash in database
                $token_hash = hashRememberToken($token);


                // Token expires after 30 days
                $cookieExpires = time() + REMEMBER_TOKEN_LIFETIME;

                $expires_at = date(
                    "Y-m-d H:i:s",
                    $cookieExpires
                );


                // ==========================
                // SAVE TOKEN TO DATABASE
                // ==========================

                $token_sql = "
                    INSERT INTO remember_tokens
                    (user_id, token_hash, expires_at)
                    VALUES (?, ?, ?)
                ";


                $token_stmt = $conn->prepare(
                    $token_sql
                );


                $token_stmt->bind_param(
                    "iss",
                    $user["user_id"],
                    $token_hash,
                    $expires_at
                );


                $tokenSaved = $token_stmt->execute();

                $token_stmt->close();


                // ==========================
                // SAVE TOKEN IN COOKIE
                // ==========================

                if ($tokenSaved) {
                    setRememberTokenCookie($token, $cookieExpires);
                } else {
                    clearRememberTokenCookie();
                }


                // ==========================
                // REMEMBER EMAIL
                // ==========================

                setcookie(
                    "remember_email",
                    $email,
                    studentPersistentCookieOptions(time() + (30 * 24 * 60 * 60), true)
                );

            } else {

                clearRememberTokenCookie();

                // ==========================
                // REMOVE SAVED EMAIL
                // ==========================

                setcookie(
                    "remember_email",
                    "",
                    studentPersistentCookieOptions(time() - 3600, true)
                );
            }


            // ==========================
            // GO TO DASHBOARD
            // ==========================

            header("Location: ../auth/dashboard.php");
            exit;

                } else {
                    recordStudentLoginFailure(
                        $conn,
                        $fingerprints["email"],
                        $fingerprints["ip"]
                    );
                    $message = $invalidCredentialsMessage;
                }
            }
        } catch (Throwable $exception) {
            unset(
                $_SESSION["user_id"],
                $_SESSION["full_name"],
                $_SESSION["email"],
                $_SESSION["auth_version"]
            );
            clearRememberTokenCookie();
            $message = "Sign in is temporarily unavailable. Please try again later.";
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | MindCheck</title>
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

    <p class="login-message" role="<?= $passwordResetSucceeded ? 'status' : 'alert' ?>">
        <?= htmlspecialchars($message) ?>
    </p>

<?php endif; ?>

                <form
    class="login-form"
    method="POST"
    action="login.php">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($loginCsrfToken, ENT_QUOTES, 'UTF-8') ?>">

                    <!-- Email -->
                    <div class="input-group">
                        <label for="email">Email Address</label>

                        <input
    type="email"
    id="email"
    name="email"
    placeholder="Enter your email"
    value="<?= htmlspecialchars($remembered_email) ?>"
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
    <input
        type="checkbox"
        name="remember_me"
        value="1">
    Remember me on this device
</label>

                        <a href="recovery/request.php">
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

                    <nav class="auth-page-links" aria-label="Login page links">
                        <a href="../privacy.php">Privacy Policy</a>
                        <span aria-hidden="true">•</span>
                        <a href="../terms.php">Terms of Service</a>
                        <span aria-hidden="true">•</span>
                        <a href="../index.php">← Back to Home</a>
                    </nav>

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
