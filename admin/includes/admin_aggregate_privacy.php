<?php
declare(strict_types=1);

const ADMIN_AGGREGATE_PRIVACY_THRESHOLD = 5;

function adminAggregateGroupMeetsPrivacyThreshold(int $comparisonCount): bool
{
    return $comparisonCount >= ADMIN_AGGREGATE_PRIVACY_THRESHOLD;
}

/**
 * Emotion aggregates are safe to display only when the overall result has
 * enough distinct student contributors and every non-empty displayed emotion
 * category has enough distinct contributors of its own. The caller must pass
 * contributor counts from the same filtered journal dataset as the displayed
 * emotion counts.
 *
 * @param array<string,int> $bucketContributorCounts
 */
function adminEmotionAggregateMeetsPrivacyThreshold(
    int $distinctContributorCount,
    array $bucketContributorCounts
): bool {
    if (!adminAggregateGroupMeetsPrivacyThreshold($distinctContributorCount)) {
        return false;
    }

    foreach ($bucketContributorCounts as $contributorCount) {
        if ($contributorCount > 0
            && !adminAggregateGroupMeetsPrivacyThreshold($contributorCount)) {
            return false;
        }
    }

    return true;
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

function adminAggregateSuppressionMessage(): string
{
    return 'Not shown for groups smaller than ' . ADMIN_AGGREGATE_PRIVACY_THRESHOLD . '.';
}
