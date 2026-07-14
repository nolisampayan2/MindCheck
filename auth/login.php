<!DOCTYPE html>
<html lang="en">

<head>
    ...
    <link rel="stylesheet" href="../assets/css/login.css">
</head>

<body>

   <main class="login-page">

    <!-- Left Side -->
    <div class="login-container">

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

            <button type="button" class="toggle-password">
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

    <!-- Back -->
    <a href="../index.html" class="back-home">
        ← Back to Home
    </a>

</form>

    </div>

    <!-- Right Side -->
    <div class="login-image">

    </div>

</main>


    <script src="../assets/js/login.js"></script>
</body>

</html>