<?php
declare(strict_types=1);

function adminCsrfToken(): string
{
    if (!isset($_SESSION['admin_csrf_token']) || !is_string($_SESSION['admin_csrf_token'])) {
        $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['admin_csrf_token'];
}

function adminCsrfIsValid(mixed $submittedToken): bool
{
    $sessionToken = $_SESSION['admin_csrf_token'] ?? null;

    return is_string($submittedToken)
        && is_string($sessionToken)
        && hash_equals($sessionToken, $submittedToken);
}

function requireValidAdminCsrf(mixed $submittedToken): void
{
    if (!adminCsrfIsValid($submittedToken)) {
        http_response_code(403);
        exit('The request could not be completed.');
    }
}
