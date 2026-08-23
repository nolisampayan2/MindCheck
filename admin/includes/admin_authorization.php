<?php
declare(strict_types=1);

const ADMIN_ROLE_SUPER_ADMIN = 'super_admin';
const ADMIN_ROLE_ADMIN = 'admin';

function normalizeAdminRole(mixed $role): string
{
    return is_string($role)
        && in_array($role, [ADMIN_ROLE_SUPER_ADMIN, ADMIN_ROLE_ADMIN], true)
        ? $role
        : ADMIN_ROLE_ADMIN;
}

/**
 * The supplied account must be the record freshly loaded by
 * admin_auth_bootstrap.php. Session role data is never consulted here.
 */
function adminIsSuperAdmin(array $admin): bool
{
    return ($admin['role'] ?? null) === ADMIN_ROLE_SUPER_ADMIN;
}

/**
 * Call only after admin_auth_bootstrap.php has authenticated and freshly loaded
 * the current active administrator from the database.
 */
function requireSuperAdmin(array $admin): void
{
    $sessionAdminId = $_SESSION['admin_id'] ?? null;
    $databaseAdminId = $admin['admin_id'] ?? null;

    if (!is_int($sessionAdminId)
        || $sessionAdminId < 1
        || (int)$databaseAdminId !== $sessionAdminId) {
        http_response_code(401);
        exit('Authentication required.');
    }

    if (!adminIsSuperAdmin($admin)) {
        http_response_code(403);
        exit('You are not authorized to access this resource.');
    }
}

