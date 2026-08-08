<?php

session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: ../login.php");
    exit;
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Account Security | MindCheck</title>

    <link
        rel="stylesheet"
        href="../../assets/css/security.css"
    >

</head>

<body>

    <main class="security-container">

        <!-- ==========================
             BACK TO PROFILE
        ========================== -->

        <a
            href="../profile.php"
            class="back-profile"
        >
            ← Back to Profile
        </a>


        <!-- ==========================
             PAGE HEADER
        ========================== -->

        <section class="security-header">

            <div class="security-icon">
                🔐
            </div>

            <p class="section-tag">
                🛡️ Keep your account protected
            </p>

            <h1>
                Account Security
            </h1>

            <p class="security-description">
                Manage your password and security question
                to help keep your MindCheck account safe.
            </p>

        </section>


        <!-- ==========================
             SECURITY OPTIONS
        ========================== -->

        <section class="security-options">


            <!-- ==========================
                 PASSWORD
            ========================== -->

            <article class="security-card">

                <div class="security-card-icon">
                    🔑
                </div>

                <div class="security-card-content">

                    <h2>
                        Password
                    </h2>

                    <p>
                        Change your current account password
                        whenever you need to.
                    </p>

                    <a
                        href="change_password.php"
                        class="security-btn"
                    >
                        Change Password
                    </a>

                </div>

            </article>


            <!-- ==========================
                 SECURITY QUESTION
            ========================== -->

            <article class="security-card">

                <div class="security-card-icon">
                    🛡️
                </div>

                <div class="security-card-content">

                    <h2>
                        Security Question
                    </h2>

                    <p>
                        Manage your account recovery question
                        and answer.
                    </p>

                    <a
                        href="security_question.php"
                        class="security-btn"
                    >
                        Change Security Question
                    </a>

                </div>

            </article>


        </section>

    </main>

</body>

</html>