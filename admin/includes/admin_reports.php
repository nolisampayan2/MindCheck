<?php
declare(strict_types=1);

require_once __DIR__ . '/admin_analytics.php';

const ADMIN_REPORT_CUSTOM_MAX_DAYS = 366;

/** @return array<string,string> */
function adminReportPeriods(): array
{
    return [
        '7_days' => 'Last 7 Days',
        '30_days' => 'Last 30 Days',
        'this_month' => 'This Month',
        'custom' => 'Custom Range',
    ];
}

function parseAdminReportDate(mixed $value): ?DateTimeImmutable
{
    if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
        return null;
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();

    if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
        return null;
    }

    return $date->format('Y-m-d') === $value ? $date : null;
}

/**
 * @return array{
 *   valid:bool,period:string,period_label:string,start_input:string,end_input:string,
 *   start:?DateTimeImmutable,end_inclusive:?DateTimeImmutable,end_exclusive:?DateTimeImmutable,
 *   days:int,errors:array<string,string>
 * }
 */
function normalizeAdminReportRange(mysqli $conn, array $input): array
{
    $todayStmt = $conn->prepare('SELECT CURDATE() AS database_today');
    $todayStmt->execute();
    $todayRow = $todayStmt->get_result()->fetch_assoc();
    $todayStmt->close();
    $today = new DateTimeImmutable((string)$todayRow['database_today']);

    $periodInput = $input['period'] ?? '30_days';
    $period = is_string($periodInput) ? $periodInput : '';
    $errors = [];

    if (!array_key_exists($period, adminReportPeriods())) {
        $errors['period'] = 'Select a valid reporting period.';
        $period = '30_days';
    }

    $startInput = is_string($input['start_date'] ?? null) ? $input['start_date'] : '';
    $endInput = is_string($input['end_date'] ?? null) ? $input['end_date'] : '';
    $start = null;
    $endInclusive = null;

    if ($period === 'custom') {
        $start = parseAdminReportDate($input['start_date'] ?? null);
        $endInclusive = parseAdminReportDate($input['end_date'] ?? null);

        if ($start === null) {
            $errors['start_date'] = 'Enter a valid start date in YYYY-MM-DD format.';
        }
        if ($endInclusive === null) {
            $errors['end_date'] = 'Enter a valid end date in YYYY-MM-DD format.';
        }

        if ($start !== null && $endInclusive !== null) {
            if ($start > $endInclusive) {
                $errors['date_range'] = 'The start date must be on or before the end date.';
            } elseif ($endInclusive > $today) {
                $errors['end_date'] = 'The end date cannot be in the future.';
            } elseif (((int)$start->diff($endInclusive)->days + 1) > ADMIN_REPORT_CUSTOM_MAX_DAYS) {
                $errors['date_range'] = 'Custom reports may cover no more than 366 calendar days.';
            }
        }
    } else {
        $endInclusive = $today;
        $start = match ($period) {
            '7_days' => $today->modify('-6 days'),
            'this_month' => $today->modify('first day of this month'),
            default => $today->modify('-29 days'),
        };
        $startInput = $start->format('Y-m-d');
        $endInput = $endInclusive->format('Y-m-d');
    }

    $valid = $errors === [] && $start !== null && $endInclusive !== null;
    $endExclusive = $valid ? $endInclusive->modify('+1 day') : null;
    $days = $valid ? (int)$start->diff($endInclusive)->days + 1 : 0;

    return [
        'valid' => $valid,
        'period' => $period,
        'period_label' => $period === 'custom' && $valid
            ? $start->format('M j, Y') . ' – ' . $endInclusive->format('M j, Y')
            : adminReportPeriods()[$period],
        'start_input' => $startInput,
        'end_input' => $endInput,
        'start' => $start,
        'end_inclusive' => $endInclusive,
        'end_exclusive' => $endExclusive,
        'days' => $days,
        'errors' => $errors,
    ];
}

/** @return array<string,mixed> */
function fetchAdminReport(mysqli $conn, array $range): array
{
    if (($range['valid'] ?? false) !== true
        || !$range['start'] instanceof DateTimeImmutable
        || !$range['end_exclusive'] instanceof DateTimeImmutable) {
        throw new InvalidArgumentException('A valid report range is required.');
    }

    $start = $range['start']->format('Y-m-d H:i:s');
    $endExclusive = $range['end_exclusive']->format('Y-m-d H:i:s');

    $studentStmt = $conn->prepare(
        'SELECT
            COALESCE(SUM(created_at < ?), 0) AS eligible_students,
            COALESCE(SUM(created_at >= ? AND created_at < ?), 0) AS new_registrations
         FROM users'
    );
    $studentStmt->bind_param('sss', $endExclusive, $start, $endExclusive);
    $studentStmt->execute();
    $studentRow = $studentStmt->get_result()->fetch_assoc();
    $studentStmt->close();

    $journalStmt = $conn->prepare(
        'SELECT COUNT(*) AS journal_count, COUNT(DISTINCT user_id) AS active_participants
         FROM journal_entries
         WHERE created_at >= ? AND created_at < ?'
    );
    $journalStmt->bind_param('ss', $start, $endExclusive);
    $journalStmt->execute();
    $journalRow = $journalStmt->get_result()->fetch_assoc();
    $journalStmt->close();

    $activityStmt = $conn->prepare(
        'SELECT DATE(created_at) AS activity_date,
                COUNT(*) AS journal_count,
                COUNT(DISTINCT user_id) AS participant_count
         FROM journal_entries
         WHERE created_at >= ? AND created_at < ?
         GROUP BY DATE(created_at)
         ORDER BY activity_date ASC'
    );
    $activityStmt->bind_param('ss', $start, $endExclusive);
    $activityStmt->execute();
    $activityResult = $activityStmt->get_result();
    $activityByDate = [];
    while ($row = $activityResult->fetch_assoc()) {
        $activityByDate[(string)$row['activity_date']] = [
            'count' => (int)$row['journal_count'],
            'participants' => (int)$row['participant_count'],
        ];
    }
    $activityStmt->close();

    $activity = [];
    $peakDate = null;
    $peakCount = 0;
    $activityHasSuppressedDays = false;
    for ($offset = 0; $offset < $range['days']; $offset++) {
        $date = $range['start']->modify('+' . $offset . ' days')->format('Y-m-d');
        $day = $activityByDate[$date] ?? ['count' => 0, 'participants' => 0];
        $count = adminAggregateSensitiveCount(
            $day['count'],
            $day['participants'],
            (int)$studentRow['eligible_students']
        );
        $activity[] = ['date' => $date, 'count' => $count];
        $activityHasSuppressedDays = $activityHasSuppressedDays || $count === null;
        if ($count !== null && $count > $peakCount) {
            $peakDate = $date;
            $peakCount = $count;
        }
    }

    $rawDistribution = array_fill_keys(adminCanonicalEmotions(), 0);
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
    while ($row = $emotionResult->fetch_assoc()) {
        $emotion = (string)$row['effective_emotion'];
        if (array_key_exists($emotion, $rawDistribution)) {
            $rawDistribution[$emotion] = (int)$row['emotion_count'];
            $bucketContributorCounts[$emotion] = (int)$row['contributor_count'];
        }
    }
    $emotionStmt->close();

    $emotionContributorStmt = $conn->prepare(
        "SELECT COUNT(DISTINCT user_id) AS contributor_count
         FROM (
            SELECT user_id, {$effectiveEmotion} AS effective_emotion
            FROM journal_entries
            WHERE BINARY entry_type = 'text'
              AND created_at >= ? AND created_at < ?
         ) AS aggregate_emotions
         WHERE BINARY effective_emotion IN ('Happy', 'Sad', 'Anxious', 'Angry', 'Calm', 'Neutral')"
    );
    $emotionContributorStmt->bind_param('ss', $start, $endExclusive);
    $emotionContributorStmt->execute();
    $emotionContributorRow = $emotionContributorStmt->get_result()->fetch_assoc();
    $emotionContributorStmt->close();

    $comparableEmotionCount = array_sum($rawDistribution);
    $emotionSuppressed = !adminEmotionAggregateMeetsPrivacyThreshold(
        (int)$emotionContributorRow['contributor_count'],
        $bucketContributorCounts
    );
    // Preserve a stable array<string,array{count:int,percentage:float}>
    // shape even when the report suppresses emotion details. The displayed
    // values remain zero, never the suppressed aggregate values.
    $emotionDistribution = array_fill_keys(
        adminCanonicalEmotions(),
        ['count' => 0, 'percentage' => 0.0]
    );
    $dominantEmotion = null;
    $dominantCount = 0;
    if (!$emotionSuppressed) {
        foreach ($rawDistribution as $emotion => $count) {
            $emotionDistribution[$emotion] = [
                'count' => $count,
                'percentage' => $comparableEmotionCount > 0 ? ($count / $comparableEmotionCount) * 100 : 0.0,
            ];
            if ($count > $dominantCount) {
                $dominantEmotion = $emotion;
                $dominantCount = $count;
            }
        }
    }

    $journalCount = (int)$journalRow['journal_count'];
    $rawActiveParticipants = (int)$journalRow['active_participants'];
    $eligibleStudents = (int)$studentRow['eligible_students'];
    $visibleActiveParticipants = adminAggregateSensitiveCount(
        $rawActiveParticipants,
        $rawActiveParticipants,
        $eligibleStudents
    );
    $participationSuppressed = $visibleActiveParticipants === null;
    $visibleJournalCount = adminAggregateSensitiveCount(
        $journalCount,
        $rawActiveParticipants,
        $eligibleStudents
    );
    $newRegistrations = (int)$studentRow['new_registrations'];
    $visibleNewRegistrations = adminAggregateSensitiveCount(
        $newRegistrations,
        $newRegistrations,
        $eligibleStudents
    );

    $generatedStmt = $conn->prepare('SELECT NOW() AS generated_at');
    $generatedStmt->execute();
    $generatedAt = (string)$generatedStmt->get_result()->fetch_assoc()['generated_at'];
    $generatedStmt->close();

    return [
        'period' => [
            'key' => $range['period'],
            'label' => $range['period_label'],
            'start' => $range['start']->format('Y-m-d'),
            'end' => $range['end_inclusive']->format('Y-m-d'),
            'days' => $range['days'],
        ],
        'generated_at' => $generatedAt,
        'overall' => [
            'eligible_students' => $eligibleStudents,
            'new_registrations' => $visibleNewRegistrations,
            'journal_count' => $visibleJournalCount,
            'average_per_day' => $visibleJournalCount === null
                ? null
                : $visibleJournalCount / $range['days'],
            'dominant_emotion' => $emotionSuppressed ? null : $dominantEmotion,
        ],
        'activity' => [
            'daily' => $activity,
            'peak_date' => $peakDate,
            'peak_count' => $peakDate === null && $activityHasSuppressedDays ? null : $peakCount,
        ],
        'emotions' => [
            'suppressed' => $emotionSuppressed,
            'comparable_total' => $emotionSuppressed ? null : $comparableEmotionCount,
            'dominant' => $emotionSuppressed ? null : $dominantEmotion,
            'distribution' => $emotionDistribution,
        ],
        'participation' => [
            'suppressed' => $participationSuppressed,
            'eligible_students' => $eligibleStudents,
            'new_registrations' => $visibleNewRegistrations,
            'active_participants' => $visibleActiveParticipants,
            'participation_rate' => $participationSuppressed || $eligibleStudents === 0
                ? null
                : ($rawActiveParticipants / $eligibleStudents) * 100,
            'journals_per_participant' => $participationSuppressed
                ? null
                : ($rawActiveParticipants === 0 ? 0.0 : $journalCount / $rawActiveParticipants),
        ],
        'privacy_threshold' => ADMIN_AGGREGATE_PRIVACY_THRESHOLD,
    ];
}
