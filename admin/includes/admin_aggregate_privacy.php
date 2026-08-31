<?php
declare(strict_types=1);

const ADMIN_AGGREGATE_PRIVACY_THRESHOLD = 5;

function adminAggregateGroupMeetsPrivacyThreshold(int $comparisonCount): bool
{
    return $comparisonCount >= ADMIN_AGGREGATE_PRIVACY_THRESHOLD;
}

/**
 * Converts raw emotion aggregates into the only structure presentation code
 * may receive. Buckets below the distinct-student threshold remain local to
 * this function: their labels, counts, and contributor counts are omitted.
 *
 * @param array<string,int> $rawBucketCounts
 * @param array<string,int> $bucketContributorCounts
 * @return array{
 *   displayable_buckets:array<string,array{count:int,percentage:?float}>,
 *   has_withheld_categories:bool,
 *   is_complete_distribution:bool,
 *   comparable_emotion_total:?int,
 *   dominant_emotion:?string,
 *   most_frequent_displayed_emotion:?string
 * }
 */
function adminBuildEmotionPresentation(
    array $rawBucketCounts,
    array $bucketContributorCounts
): array {
    $hasEmotionData = false;
    $hasWithheldCategories = false;
    $displayableBuckets = [];

    foreach ($rawBucketCounts as $emotion => $count) {
        if ($count <= 0) {
            continue;
        }

        $hasEmotionData = true;
        $contributors = $bucketContributorCounts[$emotion] ?? 0;
        if (adminAggregateGroupMeetsPrivacyThreshold($contributors)) {
            $displayableBuckets[$emotion] = ['count' => $count, 'percentage' => null];
            continue;
        }

        $hasWithheldCategories = true;
    }

    if (!$hasEmotionData) {
        return [
            'displayable_buckets' => [],
            'has_withheld_categories' => false,
            'is_complete_distribution' => false,
            'comparable_emotion_total' => null,
            'dominant_emotion' => null,
            'most_frequent_displayed_emotion' => null,
        ];
    }

    if ($hasWithheldCategories) {
        $mostFrequentDisplayedEmotion = null;
        $mostFrequentDisplayedCount = 0;
        $hasMostFrequentDisplayedTie = false;
        foreach ($displayableBuckets as $emotion => $values) {
            $count = $values['count'];
            if ($count > $mostFrequentDisplayedCount) {
                $mostFrequentDisplayedEmotion = $emotion;
                $mostFrequentDisplayedCount = $count;
                $hasMostFrequentDisplayedTie = false;
            } elseif ($count === $mostFrequentDisplayedCount) {
                $hasMostFrequentDisplayedTie = true;
            }
        }

        return [
            'displayable_buckets' => $displayableBuckets,
            'has_withheld_categories' => true,
            'is_complete_distribution' => false,
            'comparable_emotion_total' => null,
            'dominant_emotion' => null,
            'most_frequent_displayed_emotion' => $hasMostFrequentDisplayedTie
                ? null
                : $mostFrequentDisplayedEmotion,
        ];
    }

    $comparableEmotionTotal = array_sum($rawBucketCounts);
    $completeBuckets = [];
    $dominantEmotion = null;
    $dominantCount = 0;
    foreach ($rawBucketCounts as $emotion => $count) {
        $completeBuckets[$emotion] = [
            'count' => $count,
            'percentage' => ($count / $comparableEmotionTotal) * 100,
        ];
        if ($count > $dominantCount) {
            $dominantEmotion = $emotion;
            $dominantCount = $count;
        }
    }

    return [
        'displayable_buckets' => $completeBuckets,
        'has_withheld_categories' => false,
        'is_complete_distribution' => true,
        'comparable_emotion_total' => $comparableEmotionTotal,
        'dominant_emotion' => $dominantEmotion,
        'most_frequent_displayed_emotion' => null,
    ];
}

function adminEmotionWithholdingMessage(): string
{
    return 'Additional emotion categories are withheld to protect student privacy.';
}

function adminAggregateSensitiveCount(
    int $value,
    int $comparisonCount,
    ?int $zeroComparisonCount = null
): ?int
{
    if ($value === 0) {
        $zeroComparisonCount ??= $comparisonCount;

        return adminAggregateGroupMeetsPrivacyThreshold($zeroComparisonCount) ? 0 : null;
    }

    return adminAggregateGroupMeetsPrivacyThreshold($comparisonCount) ? $value : null;
}

/**
 * Applies daily activity suppression without using zero as a suppression
 * sentinel. A non-zero bucket below the contributor threshold makes every
 * period-wide activity aggregate non-displayable, because it could otherwise
 * be reconstructed from the visible daily values.
 *
 * @param list<array{date:string,count:int,participants:int}> $rawDays
 * @return array{daily:list<array{date:string,count:?int}>,has_withheld_nonzero_activity:bool}
 */
function adminBuildDailyActivityPresentation(array $rawDays, int $zeroComparisonCount): array
{
    $daily = [];
    $hasWithheldNonzeroActivity = false;

    foreach ($rawDays as $day) {
        $count = max(0, (int) $day['count']);
        $participants = max(0, (int) $day['participants']);
        $visibleCount = adminAggregateSensitiveCount($count, $participants, $zeroComparisonCount);

        if ($count > 0 && $visibleCount === null) {
            $hasWithheldNonzeroActivity = true;
        }

        $daily[] = [
            'date' => $day['date'],
            'count' => $visibleCount,
        ];
    }

    return [
        'daily' => $daily,
        'has_withheld_nonzero_activity' => $hasWithheldNonzeroActivity,
    ];
}

function adminAggregateSuppressionMessage(): string
{
    return 'Not shown for groups smaller than ' . ADMIN_AGGREGATE_PRIVACY_THRESHOLD . '.';
}

function adminReconstructionProtectionMessage(): string
{
    return 'Not shown to protect student privacy.';
}
