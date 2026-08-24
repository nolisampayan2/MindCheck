<?php

declare(strict_types=1);

function mindfulGardenStages(): array
{
    return [
        ['name' => 'Seed', 'minimum_days' => 1],
        ['name' => 'Sprout', 'minimum_days' => 2],
        ['name' => 'Seedling', 'minimum_days' => 5],
        ['name' => 'Young Plant', 'minimum_days' => 9],
        ['name' => 'Growing Plant', 'minimum_days' => 22],
        ['name' => 'Flourishing Plant', 'minimum_days' => 51],
    ];
}

function mindfulGardenArtwork(array $garden): array
{
    if ((int) ($garden['lifetime_days'] ?? 0) === 0) {
        return [
            'file' => 'garden-empty.png',
            'alt' => 'An empty plant pot ready for your first reflection.',
            'is_empty' => true,
        ];
    }

    $artworkByStage = [
        'Seed' => 'garden-seed.png',
        'Sprout' => 'garden-sprout.png',
        'Seedling' => 'garden-seedling.png',
        'Young Plant' => 'garden-young-plant.png',
        'Growing Plant' => 'garden-growing-plant.png',
        'Flourishing Plant' => 'garden-flourishing-plant.png',
    ];
    $stage = is_string($garden['stage'] ?? null) ? $garden['stage'] : 'Seed';

    return [
        'file' => $artworkByStage[$stage] ?? $artworkByStage['Seed'],
        'alt' => 'Your ' . $stage . ' representing your journaling progress.',
        'is_empty' => false,
    ];
}

function deriveMindfulGarden(array $activityDates, DateTimeImmutable $today): array
{
    $timezone = new DateTimeZone('Asia/Manila');
    $today = $today->setTimezone($timezone)->setTime(0, 0);
    $validDates = [];

    foreach ($activityDates as $activityDate) {
        if (!is_string($activityDate)) {
            continue;
        }

        $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $activityDate, $timezone);
        $dateErrors = DateTimeImmutable::getLastErrors();
        if (
            $parsedDate === false
            || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
            || $parsedDate->format('Y-m-d') !== $activityDate
        ) {
            continue;
        }

        $validDates[$activityDate] = $parsedDate;
    }

    ksort($validDates);
    $lifetimeDays = count($validDates);
    $todayKey = $today->format('Y-m-d');
    $yesterday = $today->modify('-1 day');
    $yesterdayKey = $yesterday->format('Y-m-d');
    $streakCursor = null;

    if (isset($validDates[$todayKey])) {
        $streakCursor = $today;
    } elseif (isset($validDates[$yesterdayKey])) {
        $streakCursor = $yesterday;
    }

    $currentStreak = 0;
    while ($streakCursor !== null && isset($validDates[$streakCursor->format('Y-m-d')])) {
        $currentStreak++;
        $streakCursor = $streakCursor->modify('-1 day');
    }

    $stages = mindfulGardenStages();
    $stageIndex = null;
    foreach ($stages as $index => $stage) {
        if ($lifetimeDays < $stage['minimum_days']) {
            break;
        }
        $stageIndex = $index;
    }

    $stage = $stageIndex === null ? null : $stages[$stageIndex];
    $nextStage = $stageIndex === null
        ? $stages[0]
        : ($stages[$stageIndex + 1] ?? null);
    $stageProgression = [];
    foreach ($stages as $index => $progressionStage) {
        $stageProgression[] = [
            'name' => $progressionStage['name'],
            'status' => $stageIndex === null
                ? 'future'
                : ($index < $stageIndex
                ? 'completed'
                : ($index === $stageIndex ? 'current' : 'future')),
        ];
    }
    $progressPercent = 100;
    $daysToNextStage = 0;

    if ($stage === null) {
        $progressPercent = 0;
        $daysToNextStage = $nextStage['minimum_days'];
    } elseif ($nextStage !== null) {
        $stageSpan = $nextStage['minimum_days'] - $stage['minimum_days'];
        $stageProgress = $lifetimeDays - $stage['minimum_days'];
        $progressPercent = (int) round(($stageProgress / $stageSpan) * 100);
        $progressPercent = max(0, min(99, $progressPercent));
        $daysToNextStage = $nextStage['minimum_days'] - $lifetimeDays;
    }

    $condition = 'welcome';
    $conditionLabel = 'Ready to Grow';
    $statusText = 'Your seed is ready whenever you feel like reflecting.';
    $inactiveDays = null;

    if ($lifetimeDays > 0) {
        $pastDates = array_filter(
            $validDates,
            static fn (DateTimeImmutable $date): bool => $date <= $today
        );
        $lastActivity = $pastDates === [] ? null : end($pastDates);

        if ($lastActivity instanceof DateTimeImmutable) {
            $inactiveDays = (int) $lastActivity->diff($today)->format('%a');
        }

        $condition = $currentStreak > 0 ? 'growing-steadily' : 'ready-to-continue';
        $conditionLabel = $currentStreak > 0 ? 'Growing Steadily' : 'Ready to Continue';
        $statusText = $currentStreak > 0
            ? 'Your plant reflects your journaling progress.'
            : "Your progress is saved. Continue journaling whenever you're ready.";
    }

    return [
        'current_streak' => $currentStreak,
        'lifetime_days' => $lifetimeDays,
        'stage' => $stage['name'] ?? 'Pre-growth',
        'stage_progression' => $stageProgression,
        'condition' => $condition,
        'condition_label' => $conditionLabel,
        'status_text' => $statusText,
        'inactive_days' => $inactiveDays,
        'progress_percent' => $progressPercent,
        'next_stage' => $nextStage['name'] ?? null,
        'days_to_next_stage' => $daysToNextStage,
    ];
}
