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
                <form class="login-form">

                    <!-- Email -->
                    <div class="input-group">
                        <label for="email">Email Address</label>

                        <input
                            type="email"
                            id="email"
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
                            <input type="checkbox">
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