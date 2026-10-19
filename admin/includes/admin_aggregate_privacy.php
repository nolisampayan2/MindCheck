<?php
declare(strict_types=1);

/**
 * Builds aggregate emotion output without student identifiers or journal content.
 * Empty datasets have no percentages or dominant emotion.
 *
 * @param array<string,int> $rawBucketCounts
 */
function adminBuildEmotionPresentation(array $rawBucketCounts): array
{
    $total = array_sum($rawBucketCounts);
    $buckets = [];
    $dominantEmotion = null;
    $dominantCount = 0;
    if ($total > 0) {
        foreach ($rawBucketCounts as $emotion => $count) {
            $buckets[$emotion] = ['count' => $count, 'percentage' => ($count / $total) * 100];
            if ($count > $dominantCount) {
                $dominantEmotion = $emotion;
                $dominantCount = $count;
            }
        }
    }
    return [
        'displayable_buckets' => $buckets,
        'is_complete_distribution' => $total > 0,
        'comparable_emotion_total' => $total > 0 ? $total : null,
        'dominant_emotion' => $dominantEmotion,
    ];
}

/** Returns only dates and counts; contributor information stays internal. */
function adminBuildDailyActivityPresentation(array $rawDays): array
{
    $daily = [];
    foreach ($rawDays as $day) {
        $daily[] = ['date' => $day['date'], 'count' => max(0, (int)$day['count'])];
    }
    return ['daily' => $daily];
}
