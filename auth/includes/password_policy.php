<?php
declare(strict_types=1);

const MINDCHECK_PASSWORD_MAX_BYTES = 72;

function passwordExceedsMaximumBytes(mixed $password): bool
{
    return is_string($password)
        && strlen($password) > MINDCHECK_PASSWORD_MAX_BYTES;
}
