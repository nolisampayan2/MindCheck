<?php

const REMEMBER_TOKEN_COOKIE = "remember_token";
const REMEMBER_TOKEN_LIFETIME = 30 * 24 * 60 * 60;

function rememberTokenCookieSecure(): bool
{
    $configuredValue = getenv("MINDCHECK_COOKIE_SECURE");

    if ($configuredValue === false) {
        return false;
    }

    return filter_var($configuredValue, FILTER_VALIDATE_BOOLEAN);
}

function rememberTokenCookieOptions(int $expires): array
{
    return [
        "expires" => $expires,
        "path" => "/",
        "secure" => rememberTokenCookieSecure(),
        "httponly" => true,
        "samesite" => "Lax"
    ];
}

function generateRememberToken(): string
{
    return bin2hex(random_bytes(32));
}

function hashRememberToken(string $token): string
{
    return hash("sha256", $token);
}

function isValidRememberToken(string $token): bool
{
    return preg_match('/\A[a-f0-9]{64}\z/D', $token) === 1;
}

function setRememberTokenCookie(string $token, int $expires): bool
{
    return setcookie(
        REMEMBER_TOKEN_COOKIE,
        $token,
        rememberTokenCookieOptions($expires)
    );
}

function clearRememberTokenCookie(): bool
{
    return setcookie(
        REMEMBER_TOKEN_COOKIE,
        "",
        rememberTokenCookieOptions(time() - 3600)
    );
}
