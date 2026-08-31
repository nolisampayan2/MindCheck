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

    $rawActivityDays = [];
    $peakDate = null;
    $peakCount = 0;
    for ($offset = 0; $offset < $range['days']; $offset++) {
        $date = $range['start']->modify('+' . $offset . ' days')->format('Y-m-d');
        $day = $activityByDate[$date] ?? ['count' => 0, 'participants' => 0];
        $rawActivityDays[] = ['date' => $date, 'count' => $day['count'], 'participants' => $day['participants']];
    }
    $activityPresentation = adminBuildDailyActivityPresentation(
        $rawActivityDays,
        (int)$studentRow['eligible_students']
    );
    $activity = $activityPresentation['daily'];
    if (!$activityPresentation['has_withheld_nonzero_activity']) {
        foreach ($activity as $day) {
            if ($day['count'] !== null && $day['count'] > $peakCount) {
                $peakDate = $day['date'];
                $peakCount = $day['count'];
            }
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

    $emotions = adminBuildEmotionPresentation($rawDistribution, $bucketContributorCounts);

    $journalCount = (int)$journalRow['journal_count'];
    $rawActiveParticipants = (int)$journalRow['active_participants'];
    $eligibleStudents = (int)$studentRow['eligible_students'];
    $visibleActiveParticipants = adminAggregateSensitiveCount(
        $rawActiveParticipants,
        $rawActiveParticipants,
        $eligibleStudents
    );
    $participationSuppressed = $visibleActiveParticipants === null;
    $visibleJournalCount = $activityPresentation['has_withheld_nonzero_activity']
        ? null
        : adminAggregateSensitiveCount(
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
            // Historical cumulative enrollment enables adjacent-range
            // differencing, so presentation never receives this raw value.
            'eligible_students' => null,
            'new_registrations' => $visibleNewRegistrations,
            'journal_count' => $visibleJournalCount,
            'average_per_day' => $visibleJournalCount === null
                ? null
                : $visibleJournalCount / $range['days'],
            'dominant_emotion' => $emotions['dominant_emotion'],
        ],
        'activity' => [
            'daily' => $activity,
            'reconstruction_protected' => $activityPresentation['has_withheld_nonzero_activity'],
            'peak_date' => $peakDate,
            'peak_count' => $activityPresentation['has_withheld_nonzero_activity'] ? null : $peakCount,
        ],
        'emotions' => [
            'displayable_buckets' => $emotions['displayable_buckets'],
            'has_withheld_categories' => $emotions['has_withheld_categories'],
            'is_complete_distribution' => $emotions['is_complete_distribution'],
            'comparable_emotion_total' => $emotions['comparable_emotion_total'],
            'dominant_emotion' => $emotions['dominant_emotion'],
            'most_frequent_displayed_emotion' => $emotions['most_frequent_displayed_emotion'],
        ],
        'participation' => [
            'suppressed' => $participationSuppressed,
            'eligible_students' => null,
            'new_registrations' => $visibleNewRegistrations,
            'active_participants' => $visibleActiveParticipants,
            // This percentage would disclose the hidden historical enrollment
            // denominator when paired with the visible participant count.
            'participation_rate' => null,
            'journals_per_participant' => $participationSuppressed
                ? null
                : ($rawActiveParticipants === 0 ? 0.0 : $journalCount / $rawActiveParticipants),
        ],
        'privacy_threshold' => ADMIN_AGGREGATE_PRIVACY_THRESHOLD,
    ];
}
