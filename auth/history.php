<?php

require_once __DIR__ . "/includes/auth_bootstrap.php";

$user_id = $_SESSION["user_id"];

if (!isset($_SESSION["csrf_token"]) || !is_string($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION["csrf_token"];

/* ==========================
   SEARCH + FILTERS
========================== */

$selectedMood = isset($_GET["mood"]) && is_string($_GET["mood"])
    ? $_GET["mood"]
    : "All";
$search = isset($_GET["search"]) && is_string($_GET["search"])
    ? trim($_GET["search"])
    : "";
$selectedType = isset($_GET["type"]) && is_string($_GET["type"])
    ? strtolower($_GET["type"])
    : "all";


/* ==========================
   PAGINATION
========================== */

$entriesPerPage = 10;

$currentPage = isset($_GET["page"])
    ? max(1, (int)$_GET["page"])
    : 1;


/* ==========================
   ALLOWED MOODS
========================== */

$allowedMoods = [
    "All",
    "Happy",
    "Sad",
    "Anxious",
    "Calm",
    "Angry",
    "Neutral"
];

$legacyDrawingStmt = $conn->prepare(
    "SELECT 1
     FROM journal_entries
     WHERE user_id = ?
       AND BINARY entry_type = 'drawing'
     LIMIT 1"
);
$legacyDrawingStmt->bind_param("i", $user_id);
$legacyDrawingStmt->execute();
$hasLegacyDrawings = $legacyDrawingStmt->get_result()->num_rows === 1;
$legacyDrawingStmt->close();

$allowedTypes = $hasLegacyDrawings
    ? ["all", "text", "drawing"]
    : ["all"];

if (!in_array($selectedMood, $allowedMoods, true)) {
    $selectedMood = "All";
}

if (!$hasLegacyDrawings && in_array($selectedType, ["text", "drawing"], true)) {
    $selectedType = "all";
}

if (!in_array($selectedType, $allowedTypes, true)) {
    $selectedType = "all";
}

if ($selectedType === "drawing") {
    $selectedMood = "All";
    $search = "";
}

function historyPageUrl(
    string $type,
    string $mood,
    string $search,
    ?int $page = null
): string {
    $query = [
        "type" => $type,
        "mood" => $mood,
        "search" => $search
    ];

    if ($page !== null) {
        $query["page"] = max(1, $page);
    }

    return "?" . http_build_query($query, "", "&", PHP_QUERY_RFC3986);
}


/* ==========================
   BUILD SEARCH CONDITIONS
========================== */

$effectiveEmotionSQL = "
    CASE
        WHEN BINARY entry_type = 'text' THEN
            CASE
                WHEN ai_analysis_status = 'complete'
                AND BINARY ai_emotion IN ('Happy', 'Sad', 'Anxious', 'Angry', 'Calm', 'Neutral')
                THEN ai_emotion
                ELSE mood
            END
        ELSE NULL
    END
";

$conditions = [
    "user_id = ?"
];

$types = "i";
$params = [$user_id];

if ($selectedType !== "all") {
    $conditions[] = "BINARY entry_type = ?";
    $types .= "s";
    $params[] = $selectedType;
}


/* ==========================
   SEARCH JOURNAL CONTENT
========================== */

if ($search !== "") {

    $conditions[] = "
        (
            BINARY entry_type = 'text'
            AND (
                journal_text LIKE ?
                OR prompt LIKE ?
            )
        )
    ";

    $searchTerm = "%" . $search . "%";

    $types .= "ss";

    $params[] = $searchTerm;
    $params[] = $searchTerm;
}


/* ==========================
   MOOD FILTER
========================== */

if ($selectedMood !== "All") {

    $conditions[] = "BINARY entry_type = 'text' AND ($effectiveEmotionSQL) = ?";

    $types .= "s";

    $params[] = $selectedMood;
}


$whereSQL = implode(" AND ", $conditions);


/* ==========================
   COUNT MATCHING ENTRIES
========================== */

$countSQL = "
    SELECT COUNT(*) AS total
    FROM journal_entries
    WHERE $whereSQL
";

$countStmt = $conn->prepare($countSQL);

$countStmt->bind_param(
    $types,
    ...$params
);

$countStmt->execute();

$countResult = $countStmt->get_result();

$countRow = $countResult->fetch_assoc();

$totalEntries = (int)$countRow["total"];

$countStmt->close();


/* ==========================
   CALCULATE PAGINATION
========================== */

$totalPages = max(
    1,
    (int)ceil($totalEntries / $entriesPerPage)
);


/*
   Prevent invalid page numbers
*/

if ($currentPage > $totalPages) {
    $currentPage = $totalPages;
}


$offset = ($currentPage - 1) * $entriesPerPage;


/* ==========================
   GET JOURNAL ENTRIES
========================== */

$sql = "
    SELECT
        id,
        entry_type,
        prompt,
        journal_text,
        mood,
        theme,
        created_at,
        ai_emotion,
        ai_analysis_status,
        ($effectiveEmotionSQL) AS effective_emotion

    FROM journal_entries

    WHERE $whereSQL

    ORDER BY created_at DESC

    LIMIT ? OFFSET ?
";


$stmt = $conn->prepare($sql);


/*
   Add LIMIT and OFFSET parameters
*/

$finalTypes = $types . "ii";

$finalParams = $params;

$finalParams[] = $entriesPerPage;
$finalParams[] = $offset;


$stmt->bind_param(
    $finalTypes,
    ...$finalParams
);


$stmt->execute();

$result = $stmt->get_result();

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

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Every thought you've written, all in one place.</title>

    <link rel="stylesheet"
          href="../assets/css/history.css">

    <link rel="stylesheet"
          href="../assets/css/student-navbar.css">

    <link rel="stylesheet"
          href="../assets/css/student-feedback.css">

</head>

<body>

<?php
$studentNavActive = "history";
$studentNavAuthBase = "";
$studentNavRootBase = "../";
require __DIR__ . "/includes/student_navbar.php";
?>

<main class="history-container">

    <!-- ==========================
         HEADER
    ========================== -->

    <div class="history-header">

        <p class="section-tag">
            🌿 Your reflections
        </p>

        <h1>
            Your Emotional Journey
        </h1>

        <p class="history-description">
            Look back on the thoughts and moments you've shared with yourself.
        </p>

    </div>

    <?php if ($hasLegacyDrawings): ?>
        <section class="entry-type-filter" aria-labelledby="entry-type-filter-title">
            <p id="entry-type-filter-title" class="filter-label">Entry type</p>
            <div class="entry-type-options">
                <a
                    href="<?= htmlspecialchars(historyPageUrl("all", $selectedMood, $search), ENT_QUOTES, "UTF-8") ?>"
                    class="<?= $selectedType === "all" ? "active-type" : "" ?>"
                    <?= $selectedType === "all" ? 'aria-current="true"' : "" ?>>
                    All Entries
                </a>
                <a
                    href="<?= htmlspecialchars(historyPageUrl("text", $selectedMood, $search), ENT_QUOTES, "UTF-8") ?>"
                    class="<?= $selectedType === "text" ? "active-type" : "" ?>"
                    <?= $selectedType === "text" ? 'aria-current="true"' : "" ?>>
                    📝 Text Journals
                </a>
                <a
                    href="<?= htmlspecialchars(historyPageUrl("drawing", "All", ""), ENT_QUOTES, "UTF-8") ?>"
                    class="<?= $selectedType === "drawing" ? "active-type" : "" ?>"
                    <?= $selectedType === "drawing" ? 'aria-current="true"' : "" ?>>
                    🎨 Drawings
                </a>
            </div>
        </section>
    <?php endif; ?>

    <!-- ==========================
     JOURNAL SEARCH
========================== -->

<form method="GET" class="history-search">

    <input
        type="hidden"
        name="type"
        value="<?= $selectedType === "drawing" ? "text" : htmlspecialchars($selectedType, ENT_QUOTES, "UTF-8") ?>"
    >

    <div class="search-box">

        <label for="history-search-input" class="visually-hidden">
            Search journal entries
        </label>

        <span class="search-icon" aria-hidden="true">🔍</span>

        <input
            id="history-search-input"
            type="text"
            name="search"
            placeholder="Search your journal entries..."
            value="<?= htmlspecialchars($search) ?>"
        >

    </div>

    <?php if ($selectedMood !== "All"): ?>

        <input
            type="hidden"
            name="mood"
            value="<?= htmlspecialchars($selectedMood) ?>"
        >

    <?php endif; ?>

    <button type="submit" class="search-btn">
        Search
    </button>

</form>


    <!-- ==========================
         MOOD FILTER
    ========================== -->

    <section class="emotion-filter-group" aria-labelledby="emotion-filter-title">
    <p id="emotion-filter-title" class="filter-label">Emotion</p>
    <div class="mood-filter">

        <a
    href="<?= htmlspecialchars(historyPageUrl($selectedType, "All", $search), ENT_QUOTES, "UTF-8") ?>"
    class="<?= $selectedMood == 'All' ? 'active-filter' : '' ?>"
    <?= $selectedMood == 'All' ? 'aria-current="true"' : '' ?>>
    🌈 All
</a>

<a
    href="<?= htmlspecialchars(historyPageUrl($selectedType === "drawing" ? "text" : $selectedType, "Happy", $search), ENT_QUOTES, "UTF-8") ?>"
    class="<?= $selectedMood == 'Happy' ? 'active-filter' : '' ?>"
    <?= $selectedMood == 'Happy' ? 'aria-current="true"' : '' ?>>
    😊 Happy
</a>

<a
    href="<?= htmlspecialchars(historyPageUrl($selectedType === "drawing" ? "text" : $selectedType, "Sad", $search), ENT_QUOTES, "UTF-8") ?>"
    class="<?= $selectedMood == 'Sad' ? 'active-filter' : '' ?>"
    <?= $selectedMood == 'Sad' ? 'aria-current="true"' : '' ?>>
    😢 Sad
</a>

<a
    href="<?= htmlspecialchars(historyPageUrl($selectedType === "drawing" ? "text" : $selectedType, "Anxious", $search), ENT_QUOTES, "UTF-8") ?>"
    class="<?= $selectedMood == 'Anxious' ? 'active-filter' : '' ?>"
    <?= $selectedMood == 'Anxious' ? 'aria-current="true"' : '' ?>>
    😰 Anxious
</a>

<a
    href="<?= htmlspecialchars(historyPageUrl($selectedType === "drawing" ? "text" : $selectedType, "Calm", $search), ENT_QUOTES, "UTF-8") ?>"
    class="<?= $selectedMood == 'Calm' ? 'active-filter' : '' ?>"
    <?= $selectedMood == 'Calm' ? 'aria-current="true"' : '' ?>>
    😌 Calm
</a>

<a
    href="<?= htmlspecialchars(historyPageUrl($selectedType === "drawing" ? "text" : $selectedType, "Angry", $search), ENT_QUOTES, "UTF-8") ?>"
    class="<?= $selectedMood == 'Angry' ? 'active-filter' : '' ?>"
    <?= $selectedMood == 'Angry' ? 'aria-current="true"' : '' ?>>
    😡 Angry
</a>

<a
    href="<?= htmlspecialchars(historyPageUrl($selectedType === "drawing" ? "text" : $selectedType, "Neutral", $search), ENT_QUOTES, "UTF-8") ?>"
    class="<?= $selectedMood == 'Neutral' ? 'active-filter' : '' ?>"
    <?= $selectedMood == 'Neutral' ? 'aria-current="true"' : '' ?>>
    😐 Neutral
</a>

    </div>


    <!-- ==========================
         JOURNAL LIST
    ========================== -->

    <section class="journal-list">

    <?php if ($result->num_rows > 0): ?>

        <?php while ($row = $result->fetch_assoc()): ?>

            <?php

            $isDrawing = ($row["entry_type"] ?? "text") === "drawing";
            $effectiveEmotion = !$isDrawing && in_array(
                $row["effective_emotion"] ?? "",
                array_slice($allowedMoods, 1),
                true
            )
                ? $row["effective_emotion"]
                : "Neutral";
            $emotionClass = strtolower($effectiveEmotion);

            $allowedThemeClasses = [
                "default",
                "calm",
                "ocean",
                "blossom",
                "dark",
                "sunny"
            ];
            $storedTheme = is_string($row["theme"] ?? null)
                ? $row["theme"]
                : "";
            $themeClass = $isDrawing
                ? "creative"
                : (in_array($storedTheme, $allowedThemeClasses, true)
                    ? $storedTheme
                    : "default");
            $themeDisplay = [
                "default" => "🌿 Calm",
                "calm" => "🌿 Calm",
                "ocean" => "🌊 Ocean",
                "blossom" => "🌸 Blossom",
                "dark" => "🌙 Dark",
                "sunny" => "☀️ Sunny"
            ][$themeClass] ?? "";

            ?>

            <article class="journal-entry <?= htmlspecialchars($themeClass, ENT_QUOTES, "UTF-8") ?>">

                <?php if ($isDrawing): ?>

                    <div class="entry-meta">
                        <span class="creative-label">🎨 Creative Journal</span>
                    </div>

                    <h2>Creative Journal</h2>

                    <p class="creative-preview">
                        A private visual reflection created in MindCheck.
                    </p>

                <?php else: ?>

                <div class="entry-meta">

    <span class="entry-label emotion-<?= htmlspecialchars($emotionClass) ?>">

        <?php

        switch ($effectiveEmotion) {

            case "Happy":
                echo "😊 Happy";
                break;

            case "Sad":
                echo "😢 Sad";
                break;

            case "Anxious":
                echo "😰 Anxious";
                break;

            case "Calm":
                echo "😌 Calm";
                break;

            case "Angry":
                echo "😡 Angry";
                break;

            default:
                echo "😐 Neutral";

        }

        ?>

    </span>

    <span class="theme-label">
        <?= htmlspecialchars($themeDisplay) ?>
    </span>

                </div>

<h2>
    <?php echo htmlspecialchars($row["prompt"]); ?>
</h2>


                <p class="journal-text">

                    <?php

                    echo nl2br(
                        htmlspecialchars($row["journal_text"])
                    );

                    ?>

                </p>

                <?php endif; ?>


                <div class="entry-footer">

                    <time
                        class="entry-date"
                        datetime="<?= htmlspecialchars(date("c", strtotime($row["created_at"]))) ?>">

                    <?php

                    echo date(
                        "F j, Y • g:i A",
                        strtotime($row["created_at"])
                    );

                    ?>

                    </time>

                    <div class="action-buttons">
                        <a
                            href="view_journal.php?<?= htmlspecialchars(http_build_query([
                                "id" => $row["id"],
                                "page" => $currentPage,
                                "type" => $selectedType,
                                "mood" => $selectedMood,
                                "search" => $search
                            ], "", "&", PHP_QUERY_RFC3986)) ?>"
                            class="view-btn">
                            👁️ View
                        </a>

                        <?php if (!$isDrawing): ?>
                            <a href="journal/edit_journal.php?id=<?= (int)$row["id"] ?>" class="edit-btn">
                                ✏️ Edit
                            </a>
                        <?php endif; ?>

                        <form
                            method="POST"
                            action="journal/delete_journal.php"
                            class="delete-form"
                            data-feedback-confirm>

                            <input type="hidden" name="journal_id" value="<?= (int)$row["id"] ?>">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                            <input type="hidden" name="return_page" value="<?= $currentPage ?>">
                            <input type="hidden" name="return_type" value="<?= htmlspecialchars($selectedType, ENT_QUOTES, "UTF-8") ?>">
                            <input type="hidden" name="return_mood" value="<?= htmlspecialchars($selectedMood) ?>">
                            <input type="hidden" name="return_search" value="<?= htmlspecialchars($search) ?>">

                            <button type="submit" class="delete-btn">
                                🗑 Delete
                            </button>

                        </form>
                    </div>

                </div>

            </article>

        <?php endwhile; ?>

    <?php else: ?>

        <div class="empty-history">

            <div class="empty-icon">
                🌱
            </div>

            <h2>
                Your story starts with your first reflection.
            </h2>

            <p>
                Take a moment today to write what's on your mind.
            </p>

        </div>

    <?php endif; ?>

    </section>

    <!-- ==========================
     PAGINATION
========================== -->

<?php if ($totalEntries > 0): ?>

    <nav class="history-pagination" aria-label="Journal history pagination">

        <p class="pagination-info">

            Showing
            <?= (($currentPage - 1) * $entriesPerPage) + 1 ?>
            -
            <?= min($currentPage * $entriesPerPage, $totalEntries) ?>

            of
            <?= $totalEntries ?>
            <?= ['all' => 'items', 'text' => 'written entries', 'drawing' => 'drawings'][$selectedType] ?>

        </p>


        <?php if ($totalPages > 1): ?>

            <div class="pagination-buttons">

                <!-- Previous -->
                <?php if ($currentPage > 1): ?>

                    <a
                        href="<?= htmlspecialchars(historyPageUrl($selectedType, $selectedMood, $search, $currentPage - 1), ENT_QUOTES, "UTF-8") ?>"
                        class="page-btn">

                        ← Previous

                    </a>

                <?php endif; ?>


                <!-- Page Numbers -->
                <?php for ($page = 1; $page <= $totalPages; $page++): ?>

                    <a
                        href="<?= htmlspecialchars(historyPageUrl($selectedType, $selectedMood, $search, $page), ENT_QUOTES, "UTF-8") ?>"
                        class="page-btn <?= $page == $currentPage ? 'active-page' : '' ?>"
                        <?= $page == $currentPage ? 'aria-current="page"' : '' ?>>

                        <?= $page ?>

                    </a>

                <?php endfor; ?>


                <!-- Next -->
                <?php if ($currentPage < $totalPages): ?>

                    <a
                        href="<?= htmlspecialchars(historyPageUrl($selectedType, $selectedMood, $search, $currentPage + 1), ENT_QUOTES, "UTF-8") ?>"
                        class="page-btn">

                        Next →

                    </a>

                <?php endif; ?>

            </div>

        <?php endif; ?>

    </nav>

<?php endif; ?>
</main>

<dialog
    class="student-feedback-dialog"
    data-feedback-dialog
    aria-labelledby="delete-journal-dialog-title"
    aria-describedby="delete-journal-dialog-description">

    <div class="student-feedback-dialog__content">
        <span class="student-feedback-dialog__icon" aria-hidden="true">🗑️</span>

        <div>
            <p class="student-feedback-dialog__eyebrow">Delete journal</p>
            <h2 id="delete-journal-dialog-title">Delete this journal?</h2>
            <p id="delete-journal-dialog-description">
                This journal will be permanently deleted and cannot be undone.
            </p>
        </div>
    </div>
    </section>

    <div class="student-feedback-dialog__actions">
        <button
            type="button"
            class="student-feedback-button student-feedback-button--cancel"
            data-feedback-cancel
            autofocus>
            Cancel
        </button>

        <button
            type="button"
            class="student-feedback-button student-feedback-button--danger"
            data-feedback-confirm-action>
            Delete Journal
        </button>
    </div>

</dialog>

<script src="../assets/js/student-feedback.js"></script>
<script src="../assets/js/student-navbar.js"></script>

</body>

</html>

<?php

$stmt->close();

?>
