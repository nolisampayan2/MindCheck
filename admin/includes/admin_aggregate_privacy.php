<?php
declare(strict_types=1);

const ADMIN_AGGREGATE_PRIVACY_THRESHOLD = 5;

function adminAggregateGroupMeetsPrivacyThreshold(int $comparisonCount): bool
{
    return $comparisonCount >= ADMIN_AGGREGATE_PRIVACY_THRESHOLD;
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
