<?php

require_once __DIR__ . "/includes/auth_bootstrap.php";
require_once __DIR__ . "/includes/mindful_garden.php";

/* ==========================
   GET PROFILE IMAGE
========================== */

$stmt = $conn->prepare(
    "SELECT profile_image, student_onboarding_version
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
$studentOnboardingVersion = (int) ($user["student_onboarding_version"] ?? 0);
$studentOnboardingManualReplay = isset($_GET["tour"]) && $_GET["tour"] === "1";
$studentOnboardingShouldOpen = $studentOnboardingVersion === 0 || $studentOnboardingManualReplay;

if (
    !isset($_SESSION["student_onboarding_csrf_token"])
    || !is_string($_SESSION["student_onboarding_csrf_token"])
    || preg_match('/\A[a-f0-9]{64}\z/D', $_SESSION["student_onboarding_csrf_token"]) !== 1
) {
    $_SESSION["student_onboarding_csrf_token"] = bin2hex(random_bytes(32));
}

$studentOnboardingCsrfToken = $_SESSION["student_onboarding_csrf_token"];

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

$effectiveEmotionSQL = "
    CASE
        WHEN ai_analysis_status = 'complete'
        AND BINARY ai_emotion IN ('Happy', 'Sad', 'Anxious', 'Angry', 'Calm', 'Neutral')
        THEN ai_emotion
        ELSE mood
    END
";

$moodCounts = [];

$sql = "
SELECT ($effectiveEmotionSQL) AS effective_emotion, COUNT(*) AS total
FROM journal_entries
WHERE user_id = ?
AND BINARY entry_type = 'text'
GROUP BY effective_emotion
";

$stmt = $conn->prepare($sql);

$stmt->bind_param(
    "i",
    $_SESSION["user_id"]
);

$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {

    $moodCounts[$row["effective_emotion"]] = $row["total"];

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

    case "Neutral":
        $growthMessage =
            "Your recent entries often reflect a neutral state. Keep writing whenever you want to notice patterns over time.";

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
SELECT ($effectiveEmotionSQL) AS effective_emotion
FROM journal_entries
WHERE user_id = ?
AND BINARY entry_type = 'text'
ORDER BY created_at DESC
LIMIT 1
");

$stmt->bind_param("i", $_SESSION["user_id"]);
$stmt->execute();

$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {

    if (!empty($row["effective_emotion"])) {

        $currentMood = $row["effective_emotion"];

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
   MOOD CALENDAR + STREAK DATA
========================== */

// Get requested calendar month/year
$calendarMonth = isset($_GET["month"])
    ? (int) $_GET["month"]
    : (int) date("n");

$calendarYear = isset($_GET["year"])
    ? (int) $_GET["year"]
    : (int) date("Y");


// Make sure the month is valid
if ($calendarMonth < 1 || $calendarMonth > 12) {
    $calendarMonth = (int) date("n");
}

if ($calendarYear < 2000 || $calendarYear > 2100) {
    $calendarYear = (int) date("Y");
}


// Create the selected calendar date
$calendarDate = new DateTime(
    sprintf(
        "%04d-%02d-01",
        $calendarYear,
        $calendarMonth
    )
);


// Calendar information
$currentMonth = (int) $calendarDate->format("n");
$currentYear  = (int) $calendarDate->format("Y");
$daysInMonth  = (int) $calendarDate->format("t");


// First weekday of selected month
$firstDay = (int) $calendarDate->format("N");


// Previous and next month
$previousMonth = clone $calendarDate;
$previousMonth->modify("-1 month");

$nextMonth = clone $calendarDate;
$nextMonth->modify("+1 month");


$calendarEntries = [];
$journalDates = [];


// ==========================
// GET JOURNAL DATES
// ==========================

$stmt = $conn->prepare(
    "SELECT DISTINCT DATE(created_at) AS journal_date
     FROM journal_entries
     WHERE user_id = ?
     AND BINARY entry_type IN ('text', 'drawing')
     ORDER BY journal_date DESC"
);

$stmt->bind_param(
    "i",
    $_SESSION["user_id"]
);

$stmt->execute();

$result = $stmt->get_result();


while ($row = $result->fetch_assoc()) {

    $journalDates[] = $row["journal_date"];
}

$stmt->close();

$stmt = $conn->prepare("
    SELECT
        DATE(created_at) AS journal_date,
        ($effectiveEmotionSQL) AS effective_emotion
    FROM journal_entries
    WHERE user_id = ?
    AND BINARY entry_type = 'text'
    ORDER BY created_at DESC
");

$stmt->bind_param("i", $_SESSION["user_id"]);
$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {


    // Only place entries belonging to the
    // currently selected calendar month
    if (
        date("n", strtotime($row["journal_date"])) == $currentMonth &&
        date("Y", strtotime($row["journal_date"])) == $currentYear
    ) {

        // If multiple journals exist on the same day,
        // keep the first/latest one.
        if (!isset($calendarEntries[$row["journal_date"]])) {

            $calendarEntries[$row["journal_date"]] = $row["effective_emotion"];

        }

    }

}


$stmt->close();


/* ==========================
   MOTIVATIONAL QUOTES
========================== */

$quotes = [

[
    "title" => "Every feeling is worth understanding.",
    "text" => "Taking a moment to reflect is already a step forward."
],

[
    "title" => "Small progress is still progress.",
    "text" => "Celebrate every step toward becoming healthier."
],

[
    "title" => "Healing takes time.",
    "text" => "Be patient with yourself. Growth doesn't happen overnight."
],

[
    "title" => "Your emotions matter.",
    "text" => "Listening to yourself is an act of self-care."
],

[
    "title" => "You are stronger than you think.",
    "text" => "Even difficult days help you grow."
],

[
    "title" => "Take one step at a time.",
    "text" => "You don't have to solve everything today."
],

[
    "title" => "Be kind to yourself.",
    "text" => "Treat yourself with the same compassion you give others."
],

[
    "title" => "Every journal entry matters.",
    "text" => "Your thoughts today can help your future self."
]

];

$randomQuote = $quotes[array_rand($quotes)];

/* ==========================
   TOTAL JOURNAL ENTRIES
========================== */

$stmt = $conn->prepare("
SELECT COUNT(*) AS total
FROM journal_entries
WHERE user_id = ?
AND BINARY entry_type = 'text'
");

$stmt->bind_param("i", $_SESSION["user_id"]);
$stmt->execute();

$result = $stmt->get_result();
$row = $result->fetch_assoc();

$totalEntries = $row["total"];

$stmt->close();

/* ==========================
   ENTRIES THIS MONTH
========================== */

$stmt = $conn->prepare("
SELECT COUNT(*) AS total
FROM journal_entries
WHERE user_id = ?
AND BINARY entry_type = 'text'
AND MONTH(created_at)=MONTH(CURRENT_DATE())
AND YEAR(created_at)=YEAR(CURRENT_DATE())
");

$stmt->bind_param("i", $_SESSION["user_id"]);
$stmt->execute();

$result = $stmt->get_result();
$row = $result->fetch_assoc();

$thisMonthEntries = $row["total"];

$stmt->close();

/* ==========================
   CURRENT STREAK
========================== */

$mindfulGarden = deriveMindfulGarden(
    $journalDates,
    new DateTimeImmutable('today', new DateTimeZone('Asia/Manila'))
);
$mindfulGardenArtwork = mindfulGardenArtwork($mindfulGarden);
$currentStreak = $mindfulGarden['current_streak'];

/* ==========================
   EMOTIONAL TIMELINE
========================== */

$moodTimeline = [];

$stmt = $conn->prepare("
    SELECT
        DATE(created_at) AS journal_date,
        ($effectiveEmotionSQL) AS effective_emotion
    FROM journal_entries
    WHERE user_id = ?
    AND BINARY entry_type = 'text'
    ORDER BY created_at DESC
    LIMIT 30
");

$stmt->bind_param(
    "i",
    $_SESSION["user_id"]
);

$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {

    // Keep only the latest mood for each date
    if (!isset($moodTimeline[$row["journal_date"]])) {

        $moodTimeline[$row["journal_date"]] = $row["effective_emotion"];

    }

}

$stmt->close();

$moodTimeline = array_reverse($moodTimeline);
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

    <title>Dashboard | MindCheck</title>

    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/student-navbar.css">
    <link rel="stylesheet" href="../assets/css/student-onboarding.css">

</head>

<body>

    <!-- ==========================
         NAVBAR
    ========================== -->

    <?php
    $studentNavActive = "dashboard";
    $studentNavAuthBase = "";
    $studentNavRootBase = "../";
    require __DIR__ . "/includes/student_navbar.php";
    ?>


    <!-- ==========================
         MAIN DASHBOARD
    ========================== -->

    <main class="dashboard-container">


        <!-- WELCOME AND JOURNALING HERO -->

        <section class="dashboard-hero" aria-labelledby="dashboard-welcome-title">

            <div class="dashboard-hero-main">

                <p class="welcome-label">
                    🌱 Your personal wellness space
                </p>

                <h1 id="dashboard-welcome-title">
                    <?= $greeting ?>,
                    <?= htmlspecialchars($_SESSION["full_name"]) ?> 👋
                </h1>

                <p class="welcome-text">
                    Take a moment to check in with yourself today.
                </p>

                <div class="dashboard-hero-prompt">
                    <span class="dashboard-hero-prompt-icon" aria-hidden="true">📝</span>
                    <div>
                        <h2>Today's Reflection</h2>
                        <p>How are you feeling today? Take a moment to express your thoughts.</p>
                    </div>
                </div>

                <a href="journal/journal.php" class="primary-btn">
                    Start Journaling <span aria-hidden="true">→</span>
                </a>

            </div>

            <div class="dashboard-hero-side">

                <aside class="mindful-garden-card mindful-garden-condition-<?= htmlspecialchars($mindfulGarden['condition'], ENT_QUOTES, 'UTF-8') ?>" aria-labelledby="mindful-garden-title">
                    <div class="mindful-garden-overview">
                        <div class="mindful-garden-information">
                            <div class="mindful-garden-heading">
                                <p class="mindful-garden-kicker">Personal journaling growth</p>
                                <h2 id="mindful-garden-title">Your Mindful Garden</h2>
                            </div>

                            <div class="mindful-garden-stage-row">
                                <div>
                                    <span class="mindful-garden-label">Current plant stage</span>
                                    <strong><?= htmlspecialchars($mindfulGarden['stage'], ENT_QUOTES, 'UTF-8') ?></strong>
                                </div>
                                <span class="mindful-garden-condition"><?= htmlspecialchars($mindfulGarden['condition_label'], ENT_QUOTES, 'UTF-8') ?></span>
                            </div>

                            <?php if ($mindfulGardenArtwork['is_empty']): ?>
                                <p class="mindful-garden-status mindful-garden-empty-status">
                                    <strong>Your journaling journey starts here.</strong>
                                    <span>Write your first reflection to begin growing your plant.</span>
                                </p>
                            <?php else: ?>
                                <p class="mindful-garden-status"><?= htmlspecialchars($mindfulGarden['status_text'], ENT_QUOTES, 'UTF-8') ?></p>
                            <?php endif; ?>
                        </div>

                        <div class="mindful-garden-artwork">
                            <span class="mindful-garden-artwork-glow" aria-hidden="true"></span>
                            <img
                                class="mindful-garden-artwork-image<?= $mindfulGardenArtwork['is_empty'] ? ' mindful-garden-artwork-image-empty' : '' ?>"
                                src="../assets/images/mindful-garden/<?= htmlspecialchars($mindfulGardenArtwork['file'], ENT_QUOTES, 'UTF-8') ?>"
                                alt="<?= htmlspecialchars($mindfulGardenArtwork['alt'], ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                    </div>

                    <?php if ($mindfulGarden['next_stage'] !== null): ?>
                        <div class="mindful-garden-progress-copy">
                            <span><strong><?= (int) $mindfulGarden['days_to_next_stage'] ?> more <?= (int) $mindfulGarden['days_to_next_stage'] === 1 ? 'day' : 'days' ?></strong> to <?= htmlspecialchars($mindfulGarden['next_stage'], ENT_QUOTES, 'UTF-8') ?></span>
                            <span><?= (int) $mindfulGarden['progress_percent'] ?>% toward next stage</span>
                        </div>
                        <div
                            class="mindful-garden-progress"
                            role="progressbar"
                            aria-label="Progress toward <?= htmlspecialchars($mindfulGarden['next_stage'], ENT_QUOTES, 'UTF-8') ?>"
                            aria-valuemin="0"
                            aria-valuemax="100"
                            aria-valuenow="<?= (int) $mindfulGarden['progress_percent'] ?>">
                            <span style="--garden-progress: <?= (int) $mindfulGarden['progress_percent'] ?>%"></span>
                        </div>
                    <?php else: ?>
                        <p class="mindful-garden-progress-copy">Your plant has reached its flourishing stage.</p>
                    <?php endif; ?>

                    <dl class="mindful-garden-stats">
                        <div>
                            <dt>Current streak</dt>
                            <dd><?= (int) $mindfulGarden['current_streak'] ?> <?= (int) $mindfulGarden['current_streak'] === 1 ? 'day' : 'days' ?></dd>
                        </div>
                        <div>
                            <dt>Lifetime growth</dt>
                            <dd><?= (int) $mindfulGarden['lifetime_days'] ?> <?= (int) $mindfulGarden['lifetime_days'] === 1 ? 'day' : 'days' ?></dd>
                        </div>
                    </dl>

                    <div class="mindful-garden-journey">
                        <p class="mindful-garden-journey-title">Your growth journey</p>
                        <ol class="mindful-garden-stage-list" aria-label="Mindful Garden plant stages">
                            <?php foreach ($mindfulGarden['stage_progression'] as $index => $gardenStage): ?>
                                <li class="mindful-garden-stage mindful-garden-stage-<?= htmlspecialchars($gardenStage['status'], ENT_QUOTES, 'UTF-8') ?>"<?= $gardenStage['status'] === 'current' ? ' aria-current="step"' : '' ?>>
                                    <span class="mindful-garden-stage-marker" aria-hidden="true"><?= $gardenStage['status'] === 'completed' ? '✓' : (int) $index + 1 ?></span>
                                    <span class="mindful-garden-stage-name"><?= htmlspecialchars($gardenStage['name'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <span class="mindful-garden-stage-status"><?= $gardenStage['status'] === 'completed' ? 'Completed' : ($gardenStage['status'] === 'current' ? 'Current stage' : 'Future stage') ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    </div>
                </aside>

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

                       <h3><?= $totalEntries ?></h3>

                        <p>
                            Written Entries
                        </p>

                    </div>

                </div>


                <div class="stat-card">

                    <span class="stat-icon">
                        🌱
                    </span>

                    <div>

                       <h3><?= $thisMonthEntries ?></h3>
                        <p>
                            Written This Month
                        </p>

                    </div>

                </div>


                <div class="stat-card">

                    <span class="stat-icon">
                        🔥
                    </span>

                    <div>

                       <h3>
    <?= $currentStreak ?>
</h3>

<p>
     Current Streak
</p>

                    </div>

                </div>

                <div class="stat-card" aria-label="Latest Emotion: <?= htmlspecialchars($currentMood, ENT_QUOTES, 'UTF-8') ?>">

                    <span class="stat-icon" aria-hidden="true">
                        <?= $currentEmoji ?>
                    </span>

                    <div>

                        <h3><?= htmlspecialchars($currentMood, ENT_QUOTES, 'UTF-8') ?></h3>

                        <p>
                            Latest Emotion
                        </p>

                    </div>

                </div>


            </div>

        </section>


      <!-- ==========================
     BOTTOM CONTENT
========================== -->

<section class="bottom-section">

    <!-- ==========================
         LEFT COLUMN
    ========================== -->

    <div class="left-column">

        <div class="reflection-patterns-heading">
            <p class="section-tag">🌿 Your Reflection Patterns</p>
            <h2>A gentle look at what you have recorded.</h2>
            <p>These patterns summarize your journal activity and are not clinical measurements.</p>
        </div>

        <!-- Emotional Growth -->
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
<div class="mood-timeline">

    <p class="timeline-title">
        📈 Your Emotional Pattern
    </p>

    <?php if (!empty($moodTimeline)): ?>

        <div class="emotion-chart-container">
            <canvas
                id="emotion-pattern-chart"
                role="img"
                aria-label="Line chart of your recent emotions by date">
                Your recent emotional pattern is listed as text below.
            </canvas>
        </div>

        <p class="emotion-chart-note">
            Chart positions only connect emotion categories over time; they are not scores, severity levels, or clinical measurements.
        </p>

        <script type="application/json" id="emotion-pattern-data"><?= json_encode(
            $moodTimeline,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        ) ?></script>

        <details class="emotion-text-summary">
            <summary>View emotion history as text</summary>

            <ol class="timeline">

        <?php foreach ($moodTimeline as $date => $mood): ?>

            <?php

            $emoji = "😐";

            switch ($mood) {

                case "Happy":
                    $emoji = "😊";
                    break;

                case "Calm":
                    $emoji = "😌";
                    break;

                case "Sad":
                    $emoji = "😢";
                    break;

                case "Anxious":
                    $emoji = "😰";
                    break;

                case "Angry":
                    $emoji = "😡";
                    break;

                case "Neutral":
                    $emoji = "😐";
                    break;
            }

            ?>

            <li class="timeline-item">

                <div class="timeline-dot">
                    <span aria-hidden="true"><?= $emoji ?></span>
                </div>

                <div class="timeline-date">
                    <?= date("M j", strtotime($date)) ?>
                </div>

                <span class="timeline-mood">
                    <?= htmlspecialchars($mood) ?>
                </span>

            </li>

        <?php endforeach; ?>

            </ol>
        </details>

    <?php else: ?>

        <p class="emotion-empty-state">
            Your emotional pattern will appear here after you save journal entries with an emotion.
        </p>

    <?php endif; ?>

</div>
        </div>

        <!-- Mood Distribution -->
        <div class="mood-distribution">

            <p class="section-tag">
                📊 Mood Distribution
            </p>

            <?php

            $emotions = [
                "Happy" => "😊",
                "Calm" => "😌",
                "Sad" => "😢",
                "Anxious" => "😰",
                "Angry" => "😡",
                "Neutral" => "😐"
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

        </div>

    </div>


    <!-- ==========================
         RIGHT COLUMN
    ========================== -->

    <div class="right-column">

        <!-- Mood Calendar -->
        <div class="calendar-card" id="mood-calendar">

            <p class="section-tag">
                📅 Mood Calendar
            </p>

            <div class="calendar-header">

                <a
                    href="?month=<?= $previousMonth->format("n") ?>&year=<?= $previousMonth->format("Y") ?>#mood-calendar"
                    class="calendar-nav-btn"
                    aria-label="Previous month">
                    ←
                </a>

                <h2>
                    <?= $calendarDate->format("F Y") ?>
                </h2>

                <a
                    href="?month=<?= $nextMonth->format("n") ?>&year=<?= $nextMonth->format("Y") ?>#mood-calendar"
                    class="calendar-nav-btn"
                    aria-label="Next month">
                    →
                </a>

            </div>


            <div class="calendar-grid">

                <?php

                $firstDay = date(
                    "N",
                    strtotime("$currentYear-$currentMonth-01")
                );

                $weekdays = [
                    "Mon",
                    "Tue",
                    "Wed",
                    "Thu",
                    "Fri",
                    "Sat",
                    "Sun"
                ];

                foreach ($weekdays as $day) {

                    echo "<div class='weekday'>$day</div>";

                }


                for ($i = 1; $i < $firstDay; $i++) {

                    echo "<div class='calendar-day empty'></div>";

                }


                for ($day = 1; $day <= $daysInMonth; $day++) {

                    $date = sprintf(
                        "%04d-%02d-%02d",
                        $currentYear,
                        $currentMonth,
                        $day
                    );

                    echo "<div class='calendar-day'>";

                    echo "<span class='day-number'>$day</span>";


                    if (isset($calendarEntries[$date])) {

                        switch ($calendarEntries[$date]) {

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

                            case "Neutral":
                                echo "<div class='emoji'>😐</div>";
                                break;
                        }

                    }

                    echo "</div>";

                }

                ?>

            </div>

        </div>


        <!-- MindCheck Thought -->
        <div class="thought-card">

            <p class="section-tag">
                <span class="thought-tag-icon" aria-hidden="true">💬</span>
                MindCheck Thought
            </p>

            <h2>
                <?= htmlspecialchars($randomQuote["title"]) ?>
            </h2>

            <p>
                <?= htmlspecialchars($randomQuote["text"]) ?>
            </p>

        </div>

    </div>

</section>


    </main>

    <dialog
        class="student-onboarding-dialog"
        data-student-onboarding
        data-auto-open="<?= $studentOnboardingShouldOpen ? "true" : "false" ?>"
        data-update-url="onboarding/update.php"
        data-csrf-token="<?= htmlspecialchars($studentOnboardingCsrfToken, ENT_QUOTES, "UTF-8") ?>"
        aria-labelledby="student-onboarding-title"
        aria-describedby="student-onboarding-description">
        <div class="student-onboarding-shell">
            <header class="student-onboarding-header">
                <div>
                    <p class="student-onboarding-kicker">MindCheck guided tour</p>
                    <p class="student-onboarding-progress" data-onboarding-progress aria-live="polite">Step 1 of 8</p>
                </div>
                <button type="button" class="student-onboarding-skip" data-onboarding-skip>Skip tour</button>
            </header>

            <div class="student-onboarding-content">
                <section class="student-onboarding-step" data-onboarding-step>
                    <span class="student-onboarding-icon" aria-hidden="true">🌿</span>
                    <h2 id="student-onboarding-title" tabindex="-1" data-onboarding-heading>Welcome to MindCheck</h2>
                    <p id="student-onboarding-description">Here is a short introduction to your private space for journaling and personal reflection.</p>
                </section>

                <section class="student-onboarding-step" data-onboarding-step hidden>
                    <span class="student-onboarding-icon" aria-hidden="true">🏡</span>
                    <h2 id="student-onboarding-dashboard-title" tabindex="-1" data-onboarding-heading>Your Dashboard</h2>
                    <p id="student-onboarding-dashboard-description">See an overview of your journaling activity. Patterns and summaries develop as you save entries over time.</p>
                </section>

                <section class="student-onboarding-step" data-onboarding-step hidden>
                    <span class="student-onboarding-icon" aria-hidden="true">📝</span>
                    <h2 id="student-onboarding-journal-title" tabindex="-1" data-onboarding-heading>Guided Journaling</h2>
                    <p id="student-onboarding-journal-description">Choose a reflection prompt, pick a journal style, and write what is on your mind. Your finished entry is saved to your History.</p>
                </section>

                <section class="student-onboarding-step" data-onboarding-step hidden>
                    <span class="student-onboarding-icon" aria-hidden="true">🎨</span>
                    <h2 id="student-onboarding-creative-title" tabindex="-1" data-onboarding-heading>Creative Journal</h2>
                    <p id="student-onboarding-creative-description">Prefer to draw? Use creative tools to make an artwork and save it alongside your other journal entries.</p>
                </section>

                <section class="student-onboarding-step" data-onboarding-step hidden>
                    <span class="student-onboarding-icon" aria-hidden="true">🌱</span>
                    <h2 id="student-onboarding-garden-title" tabindex="-1" data-onboarding-heading>Your Mindful Garden</h2>
                    <p id="student-onboarding-garden-description">Your plant grows as you journal on different days. It shows your journaling streak and saved activity—not a score or assessment.</p>
                </section>

                <section class="student-onboarding-step" data-onboarding-step hidden>
                    <span class="student-onboarding-icon" aria-hidden="true">📚</span>
                    <h2 id="student-onboarding-history-title" tabindex="-1" data-onboarding-heading>Review your History</h2>
                    <p id="student-onboarding-history-description">Return to your written entries and drawings, use filters to find them, and manage them when you are ready.</p>
                </section>

                <section class="student-onboarding-step" data-onboarding-step hidden>
                    <span class="student-onboarding-icon" aria-hidden="true">✨</span>
                    <h2 id="student-onboarding-ai-title" tabindex="-1" data-onboarding-heading>AI Reflection</h2>
                    <p id="student-onboarding-ai-description">Eligible written entries may receive a supportive reflection. It is not clinical or diagnostic, is not guaranteed, and may not appear immediately.</p>
                </section>

                <section class="student-onboarding-step" data-onboarding-step hidden>
                    <span class="student-onboarding-icon" aria-hidden="true">🌱</span>
                    <h2 id="student-onboarding-finish-title" tabindex="-1" data-onboarding-heading>You are ready</h2>
                    <p id="student-onboarding-finish-description">Explore at your own pace. You can take this tour again at any time from your Profile.</p>
                </section>

                <p class="student-onboarding-error" data-onboarding-error role="alert" hidden></p>
            </div>

            <footer class="student-onboarding-actions">
                <button type="button" class="student-onboarding-button student-onboarding-button--secondary" data-onboarding-back hidden>Back</button>
                <button type="button" class="student-onboarding-button student-onboarding-button--primary" data-onboarding-next>Next</button>
                <button type="button" class="student-onboarding-button student-onboarding-button--primary" data-onboarding-finish hidden>Finish</button>
            </footer>
        </div>
    </dialog>

    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.5.1/dist/chart.umd.min.js"></script>
    <script src="../assets/js/student-navbar.js"></script>
    <script src="../assets/js/dashboard.js"></script>
    <script src="../assets/js/student-onboarding.js"></script>

</body>

</html>
