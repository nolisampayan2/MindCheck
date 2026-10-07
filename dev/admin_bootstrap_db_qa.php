<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const BOOTSTRAP_QA_DATABASE = 'mindcheck_bootstrap_test';

function qaConnection(): mysqli
{
    $host = getenv('MINDCHECK_DB_HOST');
    $user = getenv('MINDCHECK_DB_USER');
    $password = getenv('MINDCHECK_DB_PASSWORD');
    $database = getenv('MINDCHECK_DB_NAME');

    if ($database !== BOOTSTRAP_QA_DATABASE) {
        throw new RuntimeException('Refusing to run outside the disposable bootstrap database.');
    }

    $connection = new mysqli(
        is_string($host) && $host !== '' ? $host : 'localhost',
        is_string($user) && $user !== '' ? $user : 'root',
        is_string($password) ? $password : '',
        $database
    );
    if ($connection->connect_errno !== 0) {
        throw new RuntimeException('Disposable database connection failed.');
    }

    return $connection;
}

function qaAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function qaScalar(mysqli $connection, string $sql): string
{
    $result = $connection->query($sql);
    if (!$result) {
        throw new RuntimeException('Disposable database query failed.');
    }
    $row = $result->fetch_row();
    $result->free();

    return (string)($row[0] ?? '');
}

function qaCleanAdmins(mysqli $connection): void
{
    qaAssert(qaScalar($connection, 'SELECT DATABASE()') === BOOTSTRAP_QA_DATABASE, 'Database safety guard failed.');
    qaAssert($connection->query('DELETE FROM admin_login_attempts') === true, 'Login-attempt cleanup failed.');
    qaAssert($connection->query('DELETE FROM admin_password_recovery_requests') === true, 'Recovery cleanup failed.');
    qaAssert($connection->query('DELETE FROM admin_accounts') === true, 'Admin cleanup failed.');
}

function qaRunWorkers(array $commands): array
{
    $processes = [];
    foreach ($commands as $command) {
        $pipes = [];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        qaAssert(is_resource($process), 'Concurrent QA worker could not start.');
        $processes[] = [$process, $pipes];
    }

    $outputs = [];
    foreach ($processes as [$process, $pipes]) {
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        qaAssert($exitCode === 0, 'Concurrent QA worker failed: ' . trim((string)$stderr));
        $outputs[] = trim((string)$stdout);
    }

    return $outputs;
}

$mode = $argv[1] ?? 'parent';
if ($mode === '--bootstrap-worker') {
    require_once dirname(__DIR__) . '/admin/includes/admin_accounts.php';
    $connection = qaConnection();
    $result = createInitialAdminAccount(
        $connection,
        (string)($argv[2] ?? ''),
        (string)($argv[3] ?? ''),
        (string)getenv('MINDCHECK_BOOTSTRAP_QA_PASSWORD'),
        getenv('MINDCHECK_ADMIN_BOOTSTRAP_TOKEN')
    );
    echo $result['code'];
    exit;
}

if ($mode === '--transition-worker') {
    require_once dirname(__DIR__) . '/admin/includes/admin_accounts.php';
    $connection = qaConnection();
    $result = transitionAdminAccount(
        $connection,
        (int)($argv[2] ?? 0),
        (int)($argv[3] ?? 0),
        'deactivate'
    );
    echo $result['code'];
    exit;
}

require_once dirname(__DIR__) . '/admin/includes/admin_accounts.php';

$connection = qaConnection();
$token = getenv('MINDCHECK_ADMIN_BOOTSTRAP_TOKEN');
qaAssert(is_string($token) && strlen($token) >= ADMIN_BOOTSTRAP_TOKEN_MIN_LENGTH, 'QA bootstrap token is unavailable.');
qaAssert(qaScalar($connection, 'SELECT DATABASE()') === BOOTSTRAP_QA_DATABASE, 'Disposable database was not selected.');
qaAssert((int)qaScalar($connection, 'SELECT COUNT(*) FROM users') === 0, 'Disposable database unexpectedly contains Students.');
qaAssert((int)qaScalar($connection, 'SELECT COUNT(*) FROM journal_entries') === 0, 'Disposable database unexpectedly contains journals.');

$php = PHP_BINARY;
$script = __FILE__;
$password = bin2hex(random_bytes(16)) . '!aA9';
putenv('MINDCHECK_BOOTSTRAP_QA_PASSWORD=' . $password);

try {
    qaCleanAdmins($connection);
    qaAssert(adminBootstrapIsAvailable($connection), 'Bootstrap should be available with zero Admins.');

    $invalid = createInitialAdminAccount($connection, 'Invalid Token', 'invalid-token@example.test', $password, 'wrong-token', 0);
    qaAssert($invalid['code'] === 'UNAUTHORIZED', 'Invalid bootstrap token was not rejected.');
    qaAssert((int)qaScalar($connection, 'SELECT COUNT(*) FROM admin_accounts') === 0, 'Invalid token created an Admin.');

    $lockConnection = qaConnection();
    $lockName = adminBootstrapLockName($lockConnection);
    $lockStatement = $lockConnection->prepare('SELECT GET_LOCK(?, 0)');
    $lockStatement->bind_param('s', $lockName);
    $lockStatement->execute();
    qaAssert((int)$lockStatement->get_result()->fetch_row()[0] === 1, 'QA could not acquire the advisory lock.');
    $lockStatement->close();
    $blocked = createInitialAdminAccount($connection, 'Lock Test', 'lock@example.test', $password, $token, 0);
    qaAssert($blocked['code'] === 'LOCK_UNAVAILABLE', 'Lock contention did not fail closed.');
    $lockConnection->query('SELECT RELEASE_LOCK(\'' . $lockConnection->real_escape_string($lockName) . '\')');
    $lockConnection->close();

    $bootstrapOutputs = qaRunWorkers([
        [$php, $script, '--bootstrap-worker', 'Bootstrap One', 'bootstrap-one@example.test'],
        [$php, $script, '--bootstrap-worker', 'Bootstrap Two', 'bootstrap-two@example.test'],
    ]);
    sort($bootstrapOutputs);
    qaAssert($bootstrapOutputs === ['ALREADY_INITIALIZED', 'CREATED'], 'Parallel bootstrap did not produce exactly one account.');
    qaAssert((int)qaScalar($connection, 'SELECT COUNT(*) FROM admin_accounts') === 1, 'Parallel bootstrap created the wrong account count.');

    $accountResult = $connection->query('SELECT admin_id, password, role, account_status FROM admin_accounts LIMIT 1');
    $account = $accountResult->fetch_assoc();
    $accountResult->free();
    qaAssert(is_array($account), 'Created bootstrap account is missing.');
    qaAssert($account['role'] === ADMIN_ROLE_SUPER_ADMIN, 'Bootstrap role was not forced to Super Admin.');
    qaAssert($account['account_status'] === 'active', 'Bootstrap account is not active.');
    qaAssert($account['password'] !== $password && password_verify($password, $account['password']), 'Bootstrap password was not securely hashed.');
    qaAssert(!adminBootstrapIsAvailable($connection), 'Existing Admin did not disable bootstrap availability.');

    $replay = createInitialAdminAccount($connection, 'Replay', 'replay@example.test', $password, $token, 0);
    qaAssert($replay['code'] === 'ALREADY_INITIALIZED', 'Bootstrap replay was not rejected.');
    $connection->query("UPDATE admin_accounts SET account_status = 'disabled'");
    qaAssert(!adminBootstrapIsAvailable($connection), 'Disabled Admin did not disable bootstrap availability.');

    qaCleanAdmins($connection);
    $first = createAdminAccount($connection, 'Invariant One', 'invariant-one@example.test', ADMIN_ROLE_SUPER_ADMIN, $password);
    $second = createAdminAccount($connection, 'Invariant Two', 'invariant-two@example.test', ADMIN_ROLE_SUPER_ADMIN, $password);
    qaAssert($first['success'] && $second['success'], 'Invariant accounts could not be created.');
    $selfDisable = transitionAdminAccount($connection, (int)$first['admin_id'], (int)$first['admin_id'], 'deactivate');
    $selfDemote = transitionAdminAccount($connection, (int)$first['admin_id'], (int)$first['admin_id'], 'demote');
    qaAssert($selfDisable['code'] === 'SELF_MODIFICATION', 'Self-disable was not rejected.');
    qaAssert($selfDemote['code'] === 'SELF_MODIFICATION', 'Self-demotion was not rejected.');

    $transitionOutputs = qaRunWorkers([
        [$php, $script, '--transition-worker', (string)$first['admin_id'], (string)$second['admin_id']],
        [$php, $script, '--transition-worker', (string)$second['admin_id'], (string)$first['admin_id']],
    ]);
    $activeSuperAdmins = (int)qaScalar($connection, "SELECT COUNT(*) FROM admin_accounts WHERE role = 'super_admin' AND account_status = 'active'");
    qaAssert($activeSuperAdmins === 1, 'Concurrent cross-disable did not preserve one active Super Admin.');
    qaAssert(in_array('DEACTIVATED', $transitionOutputs, true), 'Neither concurrent retirement action succeeded.');

    echo "PASS: isolated database bootstrap creation, forced role/status, password hashing, replay, disabled-account, advisory-lock, parallel creation, self-action, and cross-disable QA.\n";
} finally {
    qaCleanAdmins($connection);
    $connection->close();
    putenv('MINDCHECK_BOOTSTRAP_QA_PASSWORD');
}
