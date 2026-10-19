<?php
declare(strict_types=1);

/**
 * Normalizes an optional Philippine mobile number.
 *
 * A successful empty value is distinct from invalid input:
 * - ['valid' => true, 'value' => null] means "not provided".
 * - ['valid' => true, 'value' => '+639XXXXXXXXX'] is canonical.
 * - ['valid' => false, 'value' => null] means invalid input.
 *
 * @return array{valid:bool,value:?string}
 */
function normalizeStudentContactNumber(mixed $input): array
{
    if (!is_string($input)) {
        return ['valid' => false, 'value' => null];
    }

    $trimmed = trim($input);
    if ($trimmed === '') {
        return ['valid' => true, 'value' => null];
    }

    if (preg_match('/\A09[0-9]{9}\z/D', $trimmed) === 1) {
        return ['valid' => true, 'value' => '+63' . substr($trimmed, 1)];
    }

    if (preg_match('/\A\+639[0-9]{9}\z/D', $trimmed) === 1) {
        return ['valid' => true, 'value' => $trimmed];
    }

    return ['valid' => false, 'value' => null];
}
