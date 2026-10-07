<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/admin/includes/admin_session.php';
require_once dirname(__DIR__) . '/admin/includes/admin_csrf.php';
require_once dirname(__DIR__) . '/admin/includes/admin_accounts.php';

function bootstrapQaAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$originalBootstrapToken = getenv('MINDCHECK_ADMIN_BOOTSTRAP_TOKEN');
$testToken = bin2hex(random_bytes(32));

try {
    putenv('MINDCHECK_ADMIN_BOOTSTRAP_TOKEN=');
    bootstrapQaAssert(configuredAdminBootstrapToken() === null, 'Absent/short bootstrap token did not fail closed.');
    bootstrapQaAssert(!adminBootstrapTokenIsValid($testToken), 'Bootstrap authorization passed without a configured token.');

    putenv('MINDCHECK_ADMIN_BOOTSTRAP_TOKEN=' . $testToken);
    bootstrapQaAssert(configuredAdminBootstrapToken() === $testToken, 'Valid bootstrap configuration was not recognized.');
    bootstrapQaAssert(!adminBootstrapTokenIsValid('invalid-token'), 'Invalid bootstrap token was accepted.');
    bootstrapQaAssert(adminBootstrapTokenIsValid($testToken), 'Valid bootstrap token was rejected.');

    $_SESSION = ['admin_csrf_token' => str_repeat('a', 64)];
    bootstrapQaAssert(adminCsrfIsValid(str_repeat('a', 64)), 'Valid Admin CSRF token was rejected.');
    bootstrapQaAssert(!adminCsrfIsValid(str_repeat('b', 64)), 'Invalid Admin CSRF token was accepted.');

    $routeSource = file_get_contents(dirname(__DIR__) . '/admin/initial_setup.php');
    $accountSource = file_get_contents(dirname(__DIR__) . '/admin/includes/admin_accounts.php');
    $loginSource = file_get_contents(dirname(__DIR__) . '/admin/login.php');
    bootstrapQaAssert(is_string($routeSource) && is_string($accountSource) && is_string($loginSource), 'Bootstrap source could not be inspected.');
    bootstrapQaAssert(str_contains($routeSource, "REQUEST_METHOD'] === 'POST'"), 'Setup route does not restrict creation to POST.');
    bootstrapQaAssert(str_contains($routeSource, 'requireValidAdminCsrf'), 'Setup route lacks Admin CSRF enforcement.');
    bootstrapQaAssert(str_contains($routeSource, "array_key_exists('role', \$_POST)"), 'Client role manipulation is not rejected.');
    bootstrapQaAssert(!str_contains($routeSource, 'name="role"'), 'Setup form exposes a role selector.');
    bootstrapQaAssert(str_contains($accountSource, 'ADMIN_ROLE_SUPER_ADMIN'), 'Bootstrap does not force the Super Admin role.');
    bootstrapQaAssert(str_contains($accountSource, 'GET_LOCK(?, ?)'), 'Bootstrap advisory lock is missing.');
    bootstrapQaAssert(str_contains($accountSource, 'RELEASE_LOCK(?)'), 'Bootstrap advisory lock cleanup is missing.');
    bootstrapQaAssert(str_contains($accountSource, 'adminAccountExists($conn)'), 'Bootstrap does not recheck account existence.');
    bootstrapQaAssert(str_contains($loginSource, 'adminBootstrapIsAvailable($conn)'), 'Login setup-link availability is not server controlled.');
    bootstrapQaAssert(!str_contains($routeSource, "\$_SESSION['admin_id'] ="), 'Setup route automatically authenticates the new account.');
    bootstrapQaAssert(!str_contains($routeSource, 'password_hash'), 'Setup route bypasses the shared account creation helper.');

    $transitionSource = substr($accountSource, strpos($accountSource, 'function transitionAdminAccount'));
    bootstrapQaAssert(str_contains($transitionSource, 'FOR UPDATE'), 'Admin transition row locking was removed.');
    bootstrapQaAssert(str_contains($transitionSource, 'SELF_MODIFICATION'), 'Admin self-modification protection was removed.');
    bootstrapQaAssert(str_contains($transitionSource, 'FINAL_ACTIVE_SUPER_ADMIN'), 'Final active Super Admin protection was removed.');

    echo "PASS: bootstrap configuration, token comparison, CSRF, route controls, forced role, lock lifecycle, and Super Admin regression guards.\n";
    echo "BLOCKED: database-backed creation, hashing, replay, disabled-account, lock-timeout, and concurrency tests require a separately configured disposable zero-admin database.\n";
} finally {
    if ($originalBootstrapToken === false) {
        putenv('MINDCHECK_ADMIN_BOOTSTRAP_TOKEN');
    } else {
        putenv('MINDCHECK_ADMIN_BOOTSTRAP_TOKEN=' . $originalBootstrapToken);
    }
}
