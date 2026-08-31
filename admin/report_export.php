<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth_bootstrap.php';
require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_reports.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}

requireValidAdminCsrf($_POST['csrf_token'] ?? null);

try {
    $range = normalizeAdminReportRange($conn, $_POST);

    if (!$range['valid']) {
        http_response_code(422);
        exit('The report date range is invalid. Return to Reports and correct the filters.');
    }

    $report = fetchAdminReport($conn, $range);
} catch (Throwable $exception) {
    http_response_code(500);
    exit('The aggregate report could not be exported.');
}
$filename = 'mindcheck-aggregate-report-'
    . $report['period']['start'] . '-to-' . $report['period']['end'] . '.csv';
$suppressedValue = adminAggregateSuppressionMessage();
$reconstructionProtectedValue = adminReconstructionProtectionMessage();
$emotionWithholdingMessage = adminEmotionWithholdingMessage();

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, private');

$output = fopen('php://output', 'wb');
if ($output === false) {
    http_response_code(500);
    exit('The report could not be exported.');
}

fwrite($output, "\xEF\xBB\xBF");
fputcsv($output, ['MindCheck Aggregate Institutional Report']);
fputcsv($output, ['Reporting period', $report['period']['label']]);
fputcsv($output, ['Generated at', $report['generated_at']]);
fputcsv($output, ['Privacy threshold', (string)$report['privacy_threshold']]);
fputcsv($output, []);

fputcsv($output, ['Overall System Summary']);
fputcsv($output, ['Metric', 'Value']);
fputcsv($output, ['Registered students by period end', $reconstructionProtectedValue]);
fputcsv($output, ['New registrations during period', $report['overall']['new_registrations'] === null ? $suppressedValue : (string)$report['overall']['new_registrations']]);
fputcsv($output, ['Journal entries during period', $report['overall']['journal_count'] === null ? ($report['activity']['reconstruction_protected'] ? $reconstructionProtectedValue : $suppressedValue) : (string)$report['overall']['journal_count']]);
fputcsv($output, ['Average journal entries per calendar day', $report['overall']['average_per_day'] === null ? ($report['activity']['reconstruction_protected'] ? $reconstructionProtectedValue : $suppressedValue) : number_format($report['overall']['average_per_day'], 2, '.', '')]);
fputcsv($output, ['Active student participants', $report['participation']['suppressed'] ? $suppressedValue : (string)$report['participation']['active_participants']]);
if ($report['emotions']['is_complete_distribution']) {
    fputcsv($output, ['Dominant recorded emotion', $report['emotions']['dominant_emotion'] ?? 'No data']);
}
fputcsv($output, []);

fputcsv($output, ['Journal Activity']);
fputcsv($output, ['Date', 'Aggregate journal entries']);
foreach ($report['activity']['daily'] as $day) {
    fputcsv($output, [$day['date'], $day['count'] === null ? $suppressedValue : (string)$day['count']]);
}
fputcsv($output, ['Peak visible activity date', $report['activity']['peak_count'] === null ? $reconstructionProtectedValue : ($report['activity']['peak_date'] ?? 'No activity')]);
fputcsv($output, ['Peak visible activity count', $report['activity']['peak_count'] === null ? $reconstructionProtectedValue : (string)$report['activity']['peak_count']]);
fputcsv($output, []);

fputcsv($output, ['Emotional Distribution']);
if ($report['emotions']['displayable_buckets'] === []) {
    if ($report['emotions']['has_withheld_categories']) {
        fputcsv($output, ['Privacy notice', $emotionWithholdingMessage]);
    } else {
        fputcsv($output, ['No recorded emotion data']);
    }
} else {
    if ($report['emotions']['is_complete_distribution']) {
        fputcsv($output, ['Canonical emotion', 'Aggregate count', 'Percentage']);
    } else {
        fputcsv($output, ['Canonical emotion', 'Aggregate count']);
    }
    foreach ($report['emotions']['displayable_buckets'] as $emotion => $values) {
        $row = [$emotion, (string)$values['count']];
        if ($report['emotions']['is_complete_distribution']) {
            $row[] = number_format((float)$values['percentage'], 1, '.', '') . '%';
        }
        fputcsv($output, $row);
    }
    if ($report['emotions']['is_complete_distribution']) {
        fputcsv($output, ['Comparable emotion total', (string)$report['emotions']['comparable_emotion_total']]);
        fputcsv($output, ['Dominant category', $report['emotions']['dominant_emotion'] ?? 'No data']);
    } elseif ($report['emotions']['has_withheld_categories']) {
        fputcsv($output, ['Privacy notice', $emotionWithholdingMessage]);
    }
}
fputcsv($output, []);

fputcsv($output, ['Student Participation']);
fputcsv($output, ['Eligible registered students', $reconstructionProtectedValue]);
fputcsv($output, ['New registrations', $report['participation']['new_registrations'] === null ? $suppressedValue : (string)$report['participation']['new_registrations']]);
if ($report['participation']['suppressed']) {
    fputcsv($output, ['Participation metrics', $suppressedValue]);
} else {
    fputcsv($output, ['Active participants', (string)$report['participation']['active_participants']]);
    fputcsv($output, ['Participation rate', $reconstructionProtectedValue]);
    fputcsv($output, ['Journal entries per active participant', number_format($report['participation']['journals_per_participant'], 2, '.', '')]);
}

fclose($output);
exit;
