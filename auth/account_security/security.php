<?php

require_once __DIR__ . "/../includes/auth_bootstrap.php";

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
        content="width=device-width, initial-scale=1.0"
    >

    <title>Account Security | MindCheck</title>

    <link
        rel="stylesheet"
        href="../../assets/css/security.css"
    >
    <link
        rel="stylesheet"
        href="../../assets/css/student-navbar.css"
    >

</head>

<body>

    <?php
    $studentNavActive = "profile";
    $studentNavAuthBase = "../";
    $studentNavRootBase = "../../";
    require __DIR__ . "/../includes/student_navbar.php";
    ?>

    <main class="security-container">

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

    <script src="../../assets/js/student-navbar.js"></script>

</body>

</html>
