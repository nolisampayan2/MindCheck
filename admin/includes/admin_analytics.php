<?php
declare(strict_types=1);

require_once __DIR__ . '/admin_aggregate_privacy.php';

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
 *   total_journals:?int,
 *   journals_this_week:?int,
 *   journals_this_month:?int,
 *   emotions:array{
 *     displayable_buckets:array<string,array{count:int,percentage:?float}>,
 *     has_withheld_categories:bool,
 *     is_complete_distribution:bool,
 *     comparable_emotion_total:?int,
 *     dominant_emotion:?string,
 *     most_frequent_displayed_emotion:?string
 *   },
 *   activity_trend:list<array{date:string,count:?int}>
 * }
 */
function fetchAdminDashboardAnalytics(mysqli $conn): array
{
    $studentResult = $conn->query('SELECT COUNT(*) AS total_students FROM users');
    $studentRow = $studentResult->fetch_assoc();

    $journalResult = $conn->query(
        "SELECT
            COUNT(*) AS total_journals,
            COUNT(DISTINCT `user_id`) AS total_participants,
            CURDATE() AS database_today,
            COALESCE(SUM(`created_at` >= DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY)), 0)
                AS journals_this_week,
            COALESCE(SUM(`created_at` >= DATE_FORMAT(CURDATE(), '%Y-%m-01')), 0)
                AS journals_this_month,
            COUNT(DISTINCT CASE
                WHEN `created_at` >= DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY)
                THEN `user_id` END) AS participants_this_week,
            COUNT(DISTINCT CASE
                WHEN `created_at` >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
                THEN `user_id` END) AS participants_this_month
         FROM journal_entries"
    );
    $journalRow = $journalResult->fetch_assoc();

    $distribution = array_fill_keys(adminCanonicalEmotions(), 0);
    $bucketContributorCounts = array_fill_keys(adminCanonicalEmotions(), 0);
    $effectiveEmotion = adminEffectiveEmotionSql('journal_entries');
    $emotionResult = $conn->query(
        "SELECT effective_emotion,
                COUNT(*) AS emotion_count,
                COUNT(DISTINCT user_id) AS contributor_count
         FROM (
            SELECT user_id, {$effectiveEmotion} AS effective_emotion
            FROM journal_entries
            WHERE BINARY entry_type = 'text'
         ) AS aggregate_emotions
         WHERE BINARY effective_emotion IN ('Happy', 'Sad', 'Anxious', 'Angry', 'Calm', 'Neutral')
         GROUP BY effective_emotion"
    );

    while ($emotionRow = $emotionResult->fetch_assoc()) {
        $label = (string)$emotionRow['effective_emotion'];
        if (array_key_exists($label, $distribution)) {
            $distribution[$label] = (int)$emotionRow['emotion_count'];
            $bucketContributorCounts[$label] = (int)$emotionRow['contributor_count'];
        }
    }

    $emotions = adminBuildEmotionPresentation($distribution, $bucketContributorCounts);

    $trendByDate = [];
    $trendResult = $conn->query(
        "SELECT DATE(`created_at`) AS activity_date,
                COUNT(*) AS journal_count,
                COUNT(DISTINCT `user_id`) AS participant_count
         FROM journal_entries
         WHERE `created_at` >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
           AND `created_at` < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
         GROUP BY DATE(`created_at`)
         ORDER BY activity_date ASC"
    );
    while ($trendRow = $trendResult->fetch_assoc()) {
        $trendByDate[(string)$trendRow['activity_date']] = [
            'count' => (int)$trendRow['journal_count'],
            'participants' => (int)$trendRow['participant_count'],
        ];
    }

    $rawActivityDays = [];
    $databaseToday = new DateTimeImmutable((string)$journalRow['database_today']);
    $trendStart = $databaseToday->modify('-6 days');
    for ($offset = 0; $offset < 7; $offset++) {
        $date = $trendStart->modify('+' . $offset . ' days')->format('Y-m-d');
        $day = $trendByDate[$date] ?? ['count' => 0, 'participants' => 0];
        $rawActivityDays[] = [
            'date' => $date,
            'count' => $day['count'],
            'participants' => $day['participants'],
        ];
    }
    $activityPresentation = adminBuildDailyActivityPresentation(
        $rawActivityDays,
        (int) $studentRow['total_students']
    );

    $monthActivityByDate = [];
    $monthTrendResult = $conn->query(
        "SELECT DATE(`created_at`) AS activity_date,
                COUNT(*) AS journal_count,
                COUNT(DISTINCT `user_id`) AS participant_count
         FROM journal_entries
         WHERE `created_at` >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
           AND `created_at` < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
         GROUP BY DATE(`created_at`)"
    );
    while ($monthTrendRow = $monthTrendResult->fetch_assoc()) {
        $monthActivityByDate[(string) $monthTrendRow['activity_date']] = [
            'count' => (int) $monthTrendRow['journal_count'],
            'participants' => (int) $monthTrendRow['participant_count'],
        ];
    }
    $monthRawActivityDays = [];
    $monthStart = $databaseToday->modify('first day of this month');
    $monthDays = (int) $monthStart->diff($databaseToday->modify('+1 day'))->days;
    for ($offset = 0; $offset < $monthDays; $offset++) {
        $date = $monthStart->modify('+' . $offset . ' days')->format('Y-m-d');
        $day = $monthActivityByDate[$date] ?? ['count' => 0, 'participants' => 0];
        $monthRawActivityDays[] = [
            'date' => $date,
            'count' => $day['count'],
            'participants' => $day['participants'],
        ];
    }
    $monthActivityPresentation = adminBuildDailyActivityPresentation(
        $monthRawActivityDays,
        (int) $studentRow['total_students']
    );

    return [
        'total_students' => (int)$studentRow['total_students'],
        'total_journals' => adminAggregateSensitiveCount(
            (int)$journalRow['total_journals'],
            (int)$journalRow['total_participants'],
            (int)$studentRow['total_students']
        ),
        'journals_this_week' => $activityPresentation['has_withheld_nonzero_activity']
            ? null
            : adminAggregateSensitiveCount(
            (int)$journalRow['journals_this_week'],
            (int)$journalRow['participants_this_week'],
            (int)$studentRow['total_students']
        ),
        'journals_this_week_reconstruction_protected' => $activityPresentation['has_withheld_nonzero_activity'],
        'journals_this_month' => $monthActivityPresentation['has_withheld_nonzero_activity']
            ? null
            : adminAggregateSensitiveCount(
            (int)$journalRow['journals_this_month'],
            (int)$journalRow['participants_this_month'],
            (int)$studentRow['total_students']
        ),
        'journals_this_month_reconstruction_protected' => $monthActivityPresentation['has_withheld_nonzero_activity'],
        'emotions' => $emotions,
        'activity_trend' => $activityPresentation['daily'],
    ];
}

/** @return array<string,string> */
function adminAnalyticsPeriods(): array
{
    return [
        '7_days' => 'Last 7 days',
        '30_days' => 'Last 30 days',
        'this_month' => 'This month',
    ];
}

function normalizeAdminAnalyticsPeriod(array $input): string
{
    $period = $input['period'] ?? null;

    return is_string($period) && array_key_exists($period, adminAnalyticsPeriods())
        ? $period
        : '30_days';
}

/**
 * The end boundary is exclusive and always represents the beginning of the
 * calendar day after $today.
 *
 * @return array{period:string,label:string,start:DateTimeImmutable,end_exclusive:DateTimeImmutable,days:int}
 */
function adminAnalyticsDateRange(string $period, DateTimeImmutable $today): array
{
    $periods = adminAnalyticsPeriods();
    if (!array_key_exists($period, $periods)) {
        throw new InvalidArgumentException('Invalid analytics period.');
    }

    $normalizedToday = $today->setTime(0, 0, 0);
    $start = match ($period) {
        '7_days' => $normalizedToday->modify('-6 days'),
        '30_days' => $normalizedToday->modify('-29 days'),
        'this_month' => $normalizedToday->modify('first day of this month'),
    };
    $endExclusive = $normalizedToday->modify('+1 day');
    $days = (int)$start->diff($endExclusive)->days;

    return [
        'period' => $period,
        'label' => $periods[$period],
        'start' => $start,
        'end_exclusive' => $endExclusive,
        'days' => $days,
    ];
}

/**
 * Returns aggregate institutional analytics only. It deliberately does not
 * select journal IDs, user IDs, journal content, prompts, AI-generated text,
 * provider metadata, demographics, credentials, recovery data, or tokens.
 *
 * When multiple emotions share the highest count, the first label in
 * adminCanonicalEmotions() wins, providing deterministic tie handling.
 *
 * @return array{
 *   period:string,
 *   period_label:string,
 *   period_start:string,
 *   period_end:string,
 *   calendar_days:int,
 *   total_students:int,
 *   total_journals:?int,
 *   journals_today:?int,
 *   journals_in_period:?int,
 *   average_journals_per_day:?float,
 *   activity_trend:list<array{date:string,count:?int}>,
 *   emotions:array{
 *     displayable_buckets:array<string,array{count:int,percentage:?float}>,
 *     has_withheld_categories:bool,
 *     is_complete_distribution:bool,
 *     comparable_emotion_total:?int,
 *     dominant_emotion:?string,
 *     most_frequent_displayed_emotion:?string
 *   }
 * }
 */
function fetchAdminAnalytics(mysqli $conn, string $period): array
{
    if (!array_key_exists($period, adminAnalyticsPeriods())) {
        throw new InvalidArgumentException('Invalid analytics period.');
    }

    $todayResult = $conn->query('SELECT CURDATE() AS database_today');
    $todayRow = $todayResult->fetch_assoc();
    $today = new DateTimeImmutable((string)$todayRow['database_today']);
    $range = adminAnalyticsDateRange($period, $today);
    $start = $range['start']->format('Y-m-d H:i:s');
    $endExclusive = $range['end_exclusive']->format('Y-m-d H:i:s');
    $todayStart = $today->setTime(0, 0)->format('Y-m-d H:i:s');

    $studentResult = $conn->query('SELECT COUNT(*) AS total_students FROM users');
    $totalStudents = (int)$studentResult->fetch_assoc()['total_students'];

    $journalStmt = $conn->prepare(
        'SELECT
            COUNT(*) AS total_journals,
            COUNT(DISTINCT user_id) AS total_participants,
            COALESCE(SUM(created_at >= ? AND created_at < ?), 0) AS journals_today,
            COALESCE(SUM(created_at >= ? AND created_at < ?), 0) AS journals_in_period,
            COUNT(DISTINCT CASE WHEN created_at >= ? AND created_at < ? THEN user_id END)
                AS participants_today,
            COUNT(DISTINCT CASE WHEN created_at >= ? AND created_at < ? THEN user_id END)
                AS participants_in_period
         FROM journal_entries'
    );
    $journalStmt->bind_param(
        'ssssssss',
        $todayStart,
        $endExclusive,
        $start,
        $endExclusive,
        $todayStart,
        $endExclusive,
        $start,
        $endExclusive
    );
    $journalStmt->execute();
    $journalRow = $journalStmt->get_result()->fetch_assoc();
    $journalStmt->close();

    $trendStmt = $conn->prepare(
        'SELECT DATE(created_at) AS activity_date,
                COUNT(*) AS journal_count,
                COUNT(DISTINCT user_id) AS participant_count
         FROM journal_entries
         WHERE created_at >= ? AND created_at < ?
         GROUP BY DATE(created_at)
         ORDER BY activity_date ASC'
    );
    $trendStmt->bind_param('ss', $start, $endExclusive);
    $trendStmt->execute();
    $trendResult = $trendStmt->get_result();
    $trendByDate = [];
    while ($trendRow = $trendResult->fetch_assoc()) {
        $trendByDate[(string)$trendRow['activity_date']] = [
            'count' => (int)$trendRow['journal_count'],
            'participants' => (int)$trendRow['participant_count'],
        ];
    }
    $trendStmt->close();

    $rawActivityDays = [];
    for ($offset = 0; $offset < $range['days']; $offset++) {
        $date = $range['start']->modify('+' . $offset . ' days')->format('Y-m-d');
        $day = $trendByDate[$date] ?? ['count' => 0, 'participants' => 0];
        $rawActivityDays[] = [
            'date' => $date,
            'count' => $day['count'],
            'participants' => $day['participants'],
        ];
    }
    $activityPresentation = adminBuildDailyActivityPresentation($rawActivityDays, $totalStudents);

    $distribution = array_fill_keys(adminCanonicalEmotions(), 0);
    $bucketContributorCounts = array_fill_keys(adminCanonicalEmotions(), 0);
    $effectiveEmotion = adminEffectiveEmotionSql('journal_entries');
    $emotionStmt = $conn->prepare(
        "SELECT effective_emotion,
                COUNT(*) AS emotion_count,
                COUNT(DISTINCT user_id) AS contributor_count
         FROM (
            SELECT user_id, {$effectiveEmotion} AS effective_emotion
            FROM journal_entries
            WHERE BINARY entry_type = 'text'
              AND created_at >= ? AND created_at < ?
         ) AS aggregate_emotions
         WHERE BINARY effective_emotion IN ('Happy', 'Sad', 'Anxious', 'Angry', 'Calm', 'Neutral')
         GROUP BY effective_emotion"
    );
    $emotionStmt->bind_param('ss', $start, $endExclusive);
    $emotionStmt->execute();
    $emotionResult = $emotionStmt->get_result();
    while ($emotionRow = $emotionResult->fetch_assoc()) {
        $label = (string)$emotionRow['effective_emotion'];
        if (array_key_exists($label, $distribution)) {
            $distribution[$label] = (int)$emotionRow['emotion_count'];
            $bucketContributorCounts[$label] = (int)$emotionRow['contributor_count'];
        }
    }
    $emotionStmt->close();

    $emotions = adminBuildEmotionPresentation($distribution, $bucketContributorCounts);

    $journalsInPeriod = (int)$journalRow['journals_in_period'];
    $periodJournalCount = $activityPresentation['has_withheld_nonzero_activity']
        ? null
        : adminAggregateSensitiveCount(
        $journalsInPeriod,
        (int)$journalRow['participants_in_period'],
        $totalStudents
    );

    return [
        'period' => $range['period'],
        'period_label' => $range['label'],
        'period_start' => $range['start']->format('Y-m-d'),
        'period_end' => $range['end_exclusive']->modify('-1 day')->format('Y-m-d'),
        'calendar_days' => $range['days'],
        'total_students' => $totalStudents,
        'total_journals' => adminAggregateSensitiveCount(
            (int)$journalRow['total_journals'],
            (int)$journalRow['total_participants'],
            $totalStudents
        ),
        'journals_today' => adminAggregateSensitiveCount(
            (int)$journalRow['journals_today'],
            (int)$journalRow['participants_today'],
            $totalStudents
        ),
        'journals_in_period' => $periodJournalCount,
        'average_journals_per_day' => $periodJournalCount === null
            ? null
            : $periodJournalCount / $range['days'],
        'activity_reconstruction_protected' => $activityPresentation['has_withheld_nonzero_activity'],
        'activity_trend' => $activityPresentation['daily'],
        'emotions' => $emotions,
    ];
}
