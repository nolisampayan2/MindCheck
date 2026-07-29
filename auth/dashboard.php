<?php

session_start();

require_once "../database/connection.php";


/* ==========================
   REMEMBER ME LOGIN
========================== */

if (!isset($_SESSION["user_id"]) && isset($_COOKIE["remember_token"])) {

    $token = $_COOKIE["remember_token"];

    $token_hash = hash(
        "sha256",
        $token
    );


    $sql = "
        SELECT
            remember_tokens.user_id,
            remember_tokens.expires_at,
            users.full_name,
            users.email

        FROM remember_tokens

        INNER JOIN users
            ON remember_tokens.user_id = users.user_id

        WHERE remember_tokens.token_hash = ?
    ";

    $stmt = $conn->prepare($sql);

    $stmt->bind_param(
        "s",
        $token_hash
    );

    $stmt->execute();

    $result = $stmt->get_result();


    if ($result->num_rows === 1) {

        $user = $result->fetch_assoc();


        if (strtotime($user["expires_at"]) > time()) {

            $_SESSION["user_id"] = $user["user_id"];
            $_SESSION["full_name"] = $user["full_name"];
            $_SESSION["email"] = $user["email"];

        } else {

            setcookie(
                "remember_token",
                "",
                time() - 3600,
                "/"
            );

        }

    }

    $stmt->close();
}


/* ==========================
   PROTECT DASHBOARD
========================== */

if (!isset($_SESSION["user_id"])) {

    header("Location: ../auth/login.php");

    exit;

}
/* ==========================
   GET PROFILE IMAGE
========================== */

$stmt = $conn->prepare(
    "SELECT profile_image
     FROM users
     WHERE user_id = ?"
);

$stmt->bind_param(
    "i",
    $_SESSION["user_id"]
);

$stmt->execute();

$result = $stmt->get_result();

$user = $result->fetch_assoc();

$stmt->close();

$profile_image = $user["profile_image"];

/* ==========================
   TIME-BASED GREETING
========================== */

date_default_timezone_set("Asia/Manila");

$currentHour = date("H");


if ($currentHour < 12) {

    $greeting = "Good morning";

} elseif ($currentHour < 18) {

    $greeting = "Good afternoon";

} else {

    $greeting = "Good evening";

}


/* ==========================
   MOOD SUMMARY
========================== */

$moodCounts = [];

$sql = "
SELECT mood, COUNT(*) AS total
FROM journal_entries
WHERE user_id = ?
GROUP BY mood
";

$stmt = $conn->prepare($sql);

$stmt->bind_param(
    "i",
    $_SESSION["user_id"]
);

$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {

    $moodCounts[$row["mood"]] = $row["total"];

}

$stmt->close();

/* ==========================
   EMOTIONAL GROWTH
========================== */

$topMood = "No Data";
$topMoodCount = 0;

if (!empty($moodCounts)) {

    $topMoodCount = max($moodCounts);

    $topMood = array_search($topMoodCount, $moodCounts);

}

$growthMessage = "";

switch ($topMood) {

    case "Happy":
        $growthMessage =
            "You've been experiencing more positive moments lately. Keep nurturing those feelings.";

        break;

    case "Calm":
        $growthMessage =
            "You've maintained a calm mindset. Keep taking time for yourself.";

        break;

    case "Sad":
        $growthMessage =
            "Some days are heavier than others. Remember that writing is already a step toward healing.";

        break;

    case "Angry":
        $growthMessage =
            "You've been expressing frustration through writing. Awareness is the first step toward growth.";

        break;

    case "Anxious":
        $growthMessage =
            "You've been feeling anxious lately. Continue reflecting and take things one step at a time.";

        break;

    default:
        $growthMessage =
            "Start journaling regularly to discover your emotional patterns.";

}

/* ==========================
   GET LATEST MOOD
========================== */

$currentMood = "No Mood Yet";
$currentEmoji = "😐";

$stmt = $conn->prepare("
SELECT mood
FROM journal_entries
WHERE user_id = ?
ORDER BY created_at DESC
LIMIT 1
");

$stmt->bind_param("i", $_SESSION["user_id"]);
$stmt->execute();

$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {

    if (!empty($row["mood"])) {

        $currentMood = $row["mood"];

        switch ($currentMood) {

            case "Happy":
                $currentEmoji = "😊";
                break;

            case "Sad":
                $currentEmoji = "😢";
                break;

            case "Anxious":
                $currentEmoji = "😰";
                break;

            case "Angry":
                $currentEmoji = "😠";
                break;

            case "Calm":
                $currentEmoji = "😌";
                break;

            default:
                $currentEmoji = "😐";
        }

    }

}

$stmt->close();

/* ==========================
   MOOD CALENDAR
========================== */

$currentMonth = date("n");
$currentYear  = date("Y");

$monthName = date("F");
$daysInMonth = date("t");

$calendarEntries = [];

$stmt = $conn->prepare("
SELECT
    DATE(created_at) AS journal_date,
    mood
FROM journal_entries
WHERE user_id = ?
AND MONTH(created_at)=?
AND YEAR(created_at)=?
");

$stmt->bind_param(
    "iii",
    $_SESSION["user_id"],
    $currentMonth,
    $currentYear
);

$stmt->execute();

$result = $stmt->get_result();

while($row = $result->fetch_assoc()){

    $calendarEntries[$row["journal_date"]] = $row["mood"];

}

$stmt->close();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard | MindCheck</title>

    <link rel="stylesheet" href="../assets/css/dashboard.css">

</head>

<body>

    <!-- ==========================
         NAVBAR
    ========================== -->

    <header class="dashboard-navbar">

        <div class="brand">

            <span class="brand-icon">🌿</span>

            <span>MindCheck</span>

        </div>


        <nav class="dashboard-nav">

            <a href="dashboard.php" class="active">
                Dashboard
            </a>

            <a href="journal/journal.php">
                Journal
            </a>

            <a href="history.php">
                History
            </a>

            <a href="profile.php" class="profile-menu">

    <?php if (!empty($profile_image)): ?>

        <img
            src="../<?php echo htmlspecialchars($profile_image); ?>"
            alt="Profile Avatar">

    <?php else: ?>

        <span class="default-profile-icon">
            🖼️
        </span>

    <?php endif; ?>

    <span>
        <?php echo htmlspecialchars($_SESSION["full_name"]); ?>
    </span>

</a>

        </nav>


        <a href="../auth/login.php" class="logout-btn">
            Log Out
        </a>

    </header>


    <!-- ==========================
         MAIN DASHBOARD
    ========================== -->

    <main class="dashboard-container">


        <!-- WELCOME SECTION -->

        <section class="welcome-section">

            <div>

                <p class="welcome-label">
                    🌱 Your personal wellness space
                </p>

                <h1>
    <?= $greeting ?>,
    <?= htmlspecialchars($_SESSION["full_name"]) ?> 👋
</h1>

                <p class="welcome-text">
                    Take a moment to check in with yourself today.
                </p>

            </div>


            <div class="welcome-icon">
                🌿
            </div>

        </section>


        <!-- ==========================
             TOP CARDS
        ========================== -->

        <section class="top-cards">


            <!-- JOURNAL CARD -->

            <div class="journal-card">

                <div class="card-icon">
                    📝
                </div>

                <h2>
                    Today's Reflection
                </h2>

                <p>
                    How are you feeling today?
                    Take a moment to express your thoughts.
                </p>

                <a href="journal/journal.php" class="primary-btn">
                    Start Journaling →
                </a>

            </div>


            <!-- MOOD CARD -->

            <div class="mood-card">

                <div class="card-icon">
                    🌱
                </div>

                <h2>
                    Your Current Mood
                </h2>

               <div class="mood-display">
    <?= $currentEmoji ?>
</div>

<h3>
    <?= htmlspecialchars($currentMood) ?>
</h3>

<p>
    Based on your latest journal entry
</p>
            </div>


        </section>


        <!-- ==========================
             STATISTICS
        ========================== -->

        <section class="statistics-section">

            <div class="section-heading">

                <p class="section-tag">
                    🌿 Your Progress
                </p>

                <h2>
                    A quick look at your journaling journey.
                </h2>

            </div>


            <div class="statistics-grid">


                <div class="stat-card">

                    <span class="stat-icon">
                        📔
                    </span>

                    <div>

                        <h3>
                            12
                        </h3>

                        <p>
                            Journal Entries
                        </p>

                    </div>

                </div>


                <div class="stat-card">

                    <span class="stat-icon">
                        🌱
                    </span>

                    <div>

                        <h3>
                            5
                        </h3>

                        <p>
                            This Month
                        </p>

                    </div>

                </div>


                <div class="stat-card">

                    <span class="stat-icon">
                        ✨
                    </span>

                    <div>

                        <h3>
                            3
                        </h3>

                        <p>
                            Reflections
                        </p>

                    </div>

                </div>


            </div>

        </section>


        <!-- ==========================
             BOTTOM CONTENT
        ========================== -->

        <section class="bottom-section">


            <!-- EMOTIONAL TREND -->

           <div class="growth-card">

    <p class="section-tag">
        🌱 Emotional Growth
    </p>

    <h2>
        Understanding Your Emotions
    </h2>

    <br>

   <p class="dominant-label">
    🌟 Dominant Emotion
</p>

<h3 class="dominant-mood">
    <?= htmlspecialchars($topMood) ?>
</h3>

<p class="growth-message">
    <?= htmlspecialchars($growthMessage) ?>
</p>

</div>

                <div class="emotion-bars">

<?php

$emotions = [
    "Happy" => "😊",
    "Calm" => "😌",
    "Sad" => "😢",
    "Anxious" => "😰",
    "Angry" => "😡"
];

foreach ($emotions as $emotion => $emoji):

    $count = $moodCounts[$emotion] ?? 0;

?>

    <div class="emotion-row">

        <div class="emotion-label">
            <?= $emoji ?> <?= $emotion ?>
        </div>

        <div class="bar-track">

            <div
                class="bar-fill <?= strtolower($emotion) ?>"
                style="width: <?= min($count * 20, 100) ?>%;">

            </div>

        </div>

        <span class="bar-count">
            <?= $count ?>
        </span>

    </div>

<?php endforeach; ?>

<div class="calendar-card">

    <p class="section-tag">
        📅 Mood Calendar
    </p>

  <h2>
    <?= $monthName ?> <?= $currentYear ?>
</h2>
 <div class="calendar-grid">

<?php

$firstDay = date("N", strtotime("$currentYear-$currentMonth-01"));

$weekdays = ["Mon","Tue","Wed","Thu","Fri","Sat","Sun"];

foreach($weekdays as $day){
    echo "<div class='weekday'>$day</div>";
}

/* Empty boxes before day 1 */

for($i=1; $i<$firstDay; $i++){
    echo "<div class='calendar-day empty'></div>";
}

/* Actual days */

for($day=1; $day<=$daysInMonth; $day++){

    $date = sprintf(
        "%04d-%02d-%02d",
        $currentYear,
        $currentMonth,
        $day
    );

    echo "<div class='calendar-day'>";

    echo "<span class='day-number'>$day</span>";

    if(isset($calendarEntries[$date])){

        switch($calendarEntries[$date]){

            case "Happy":
                echo "<div class='emoji'>😊</div>";
                break;

            case "Sad":
                echo "<div class='emoji'>😢</div>";
                break;

            case "Calm":
                echo "<div class='emoji'>😌</div>";
                break;

            case "Anxious":
                echo "<div class='emoji'>😰</div>";
                break;

            case "Angry":
                echo "<div class='emoji'>😡</div>";
                break;
        }

    }

    echo "</div>";

}
?>

</div>
</div>


            <!-- THOUGHT CARD -->

            <div class="thought-card">

                <span class="thought-icon">
                    💬
                </span>

                <p class="section-tag">
                    🌿 MindCheck Thought
                </p>

                <h2>
                    Every feeling is worth understanding.
                </h2>

                <p>
                    Taking a moment to reflect is already a step forward.
                </p>

            </div>


        </section>


    </main>

</body>

</html>