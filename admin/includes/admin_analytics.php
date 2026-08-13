<?php
declare(strict_types=1);

/** @return list<string> */
function adminCanonicalEmotions(): array
{
    return ['Happy', 'Sad', 'Anxious', 'Angry', 'Calm', 'Neutral'];
}

function adminEffectiveEmotionSql(string $tableAlias = 'journal_entries'): string
{
    if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $tableAlias) !== 1) {
        throw new InvalidArgumentException('Invalid SQL table alias.');
    }

    $prefix = '`' . $tableAlias . '`.';

    return "CASE
        WHEN {$prefix}`ai_analysis_status` = 'complete'
         AND BINARY {$prefix}`ai_emotion` IN ('Happy', 'Sad', 'Anxious', 'Angry', 'Calm', 'Neutral')
        THEN {$prefix}`ai_emotion`
        ELSE {$prefix}`mood`
    END";
}

/**
 * Returns aggregate-only dashboard analytics. No journal identifiers, content,
 * student identifiers, AI text, or provider metadata are selected.
 *
 * @return array{
 *   total_students:int,
 *   total_journals:int,
 *   journals_this_week:int,
 *   journals_this_month:int,
 *   emotion_distribution:array<string,int>,
 *   dominant_emotion:?string,
 *   activity_trend:list<array{date:string,count:int}>
 * }
 */
function fetchAdminDashboardAnalytics(mysqli $conn): array
{
    $studentResult = $conn->query('SELECT COUNT(*) AS total_students FROM users');
    $studentRow = $studentResult->fetch_assoc();

    $journalResult = $conn->query(
        "SELECT
            COUNT(*) AS total_journals,
            CURDATE() AS database_today,
            COALESCE(SUM(`created_at` >= DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY)), 0)
                AS journals_this_week,
            COALESCE(SUM(`created_at` >= DATE_FORMAT(CURDATE(), '%Y-%m-01')), 0)
                AS journals_this_month
         FROM journal_entries"
    );
    $journalRow = $journalResult->fetch_assoc();

    $distribution = array_fill_keys(adminCanonicalEmotions(), 0);
    $effectiveEmotion = adminEffectiveEmotionSql('journal_entries');
    $emotionResult = $conn->query(
        "SELECT effective_emotion, COUNT(*) AS emotion_count
         FROM (
            SELECT {$effectiveEmotion} AS effective_emotion
            FROM journal_entries
         ) AS aggregate_emotions
         WHERE BINARY effective_emotion IN ('Happy', 'Sad', 'Anxious', 'Angry', 'Calm', 'Neutral')
         GROUP BY effective_emotion"
    );

    while ($emotionRow = $emotionResult->fetch_assoc()) {
        $label = (string)$emotionRow['effective_emotion'];
        if (array_key_exists($label, $distribution)) {
            $distribution[$label] = (int)$emotionRow['emotion_count'];
        }
    }

    $dominantEmotion = null;
    $dominantCount = 0;
    foreach ($distribution as $label => $count) {
        if ($count > $dominantCount) {
            $dominantEmotion = $label;
            $dominantCount = $count;
        }
    }

    $trendByDate = [];
    $trendResult = $conn->query(
        "SELECT DATE(`created_at`) AS activity_date, COUNT(*) AS journal_count
         FROM journal_entries
         WHERE `created_at` >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
           AND `created_at` < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
         GROUP BY DATE(`created_at`)
         ORDER BY activity_date ASC"
    );
    while ($trendRow = $trendResult->fetch_assoc()) {
        $trendByDate[(string)$trendRow['activity_date']] = (int)$trendRow['journal_count'];
    }

    $activityTrend = [];
    $databaseToday = new DateTimeImmutable((string)$journalRow['database_today']);
    $trendStart = $databaseToday->modify('-6 days');
    for ($offset = 0; $offset < 7; $offset++) {
        $date = $trendStart->modify('+' . $offset . ' days')->format('Y-m-d');
        $activityTrend[] = [
            'date' => $date,
            'count' => $trendByDate[$date] ?? 0,
        ];
    }

    return [
        'total_students' => (int)$studentRow['total_students'],
        'total_journals' => (int)$journalRow['total_journals'],
        'journals_this_week' => (int)$journalRow['journals_this_week'],
        'journals_this_month' => (int)$journalRow['journals_this_month'],
        'emotion_distribution' => $distribution,
        'dominant_emotion' => $dominantEmotion,
        'activity_trend' => $activityTrend,
    ];
}
