<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function configQaAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$mode = $argv[1] ?? 'parent';
if ($mode === 'value') {
    require dirname(__DIR__) . '/includes/config.php';
    echo (string)mindcheckConfigValue('MINDCHECK_QA_SENTINEL');
    exit;
}
if ($mode === 'development-connection') {
    require dirname(__DIR__) . '/database/connection.php';
    $result = $conn->query('SELECT DATABASE()');
    echo (string)$result->fetch_row()[0];
    $conn->close();
    exit;
}
if ($mode === 'production-connection') {
    require dirname(__DIR__) . '/database/connection.php';
    exit;
}

/** @return array{code:int,stdout:string,stderr:string} */
function configQaRun(string $mode): array
{
    $pipes = [];
    $process = proc_open(
        [PHP_BINARY, __FILE__, $mode],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        dirname(__DIR__),
        null,
        ['bypass_shell' => true]
    );
    configQaAssert(is_resource($process), 'Could not start configuration QA subprocess.');
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return ['code' => proc_close($process), 'stdout' => (string)$stdout, 'stderr' => (string)$stderr];
}

$temporaryDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mindcheck-config-qa-' . bin2hex(random_bytes(8));
configQaAssert(mkdir($temporaryDirectory, 0700), 'Could not create temporary QA directory.');
$validConfigPath = $temporaryDirectory . DIRECTORY_SEPARATOR . 'config.php';
$invalidConfigPath = $temporaryDirectory . DIRECTORY_SEPARATOR . 'missing.php';

try {
    $fixture = "<?php\nreturn ['MINDCHECK_QA_SENTINEL' => 'external-ok'];\n";
    configQaAssert(file_put_contents($validConfigPath, $fixture, LOCK_EX) !== false, 'Could not create QA config fixture.');

    putenv('MINDCHECK_QA_SENTINEL');
    putenv('MINDCHECK_PRIVATE_CONFIG_PATH=' . $validConfigPath);
    $valid = configQaRun('value');
    configQaAssert($valid['code'] === 0 && $valid['stdout'] === 'external-ok', 'Valid explicit config path failed.');

    putenv('MINDCHECK_PRIVATE_CONFIG_PATH=' . $invalidConfigPath);
    $invalid = configQaRun('value');
    configQaAssert($invalid['code'] !== 0, 'Invalid explicit config path did not fail closed.');
    configQaAssert(
        $invalid['stdout'] === 'MindCheck is temporarily unavailable.'
        && !str_contains($invalid['stdout'] . $invalid['stderr'], $temporaryDirectory),
        'Invalid-path failure leaked details or returned unsafe output.'
    );

    putenv('MINDCHECK_PRIVATE_CONFIG_PATH=relative/config.php');
    $relative = configQaRun('value');
    configQaAssert(
        $relative['code'] !== 0
        && $relative['stdout'] === 'MindCheck is temporarily unavailable.'
        && !str_contains($relative['stdout'] . $relative['stderr'], 'relative/config.php'),
        'Relative explicit config path was accepted or leaked.'
    );

    putenv('MINDCHECK_PRIVATE_CONFIG_PATH=' . dirname(__DIR__) . '/deployment/production-config.template.php');
    $inProject = configQaRun('value');
    configQaAssert(
        $inProject['code'] !== 0
        && $inProject['stdout'] === 'MindCheck is temporarily unavailable.'
        && !str_contains($inProject['stdout'] . $inProject['stderr'], 'production-config.template.php'),
        'In-project explicit config path was accepted or leaked.'
    );

    putenv('MINDCHECK_PRIVATE_CONFIG_PATH');
    putenv('MINDCHECK_QA_SENTINEL=environment-ok');
    $environment = configQaRun('value');
    configQaAssert($environment['code'] === 0 && $environment['stdout'] === 'environment-ok', 'Environment configuration compatibility failed.');
    putenv('MINDCHECK_QA_SENTINEL');

    putenv('MINDCHECK_APP_ENV=development');
    foreach (['MINDCHECK_DB_HOST', 'MINDCHECK_DB_NAME', 'MINDCHECK_DB_USER', 'MINDCHECK_DB_PASSWORD'] as $name) {
        putenv($name);
    }
    $development = configQaRun('development-connection');
    configQaAssert($development['code'] === 0 && $development['stdout'] === 'mindcheck_capstone2', 'Local-development DB defaults were not preserved.');

    putenv('MINDCHECK_APP_ENV=production');
    $production = configQaRun('production-connection');
    configQaAssert(
        $production['stdout'] === 'MindCheck is temporarily unavailable.'
        && !str_contains($production['stdout'] . $production['stderr'], 'mindcheck_capstone2'),
        'Missing production configuration did not fail safely.'
    );

    echo "valid_explicit_path=PASS\n";
    echo "invalid_explicit_path=PASS\n";
    echo "relative_explicit_path=PASS\n";
    echo "in_project_explicit_path=PASS\n";
    echo "environment_compatibility=PASS\n";
    echo "development_defaults=PASS\n";
    echo "production_missing_config=PASS\n";
} finally {
    putenv('MINDCHECK_PRIVATE_CONFIG_PATH');
    putenv('MINDCHECK_QA_SENTINEL');
    putenv('MINDCHECK_APP_ENV');
    if (is_file($validConfigPath)) {
        unlink($validConfigPath);
    }
    if (is_dir($temporaryDirectory)) {
        rmdir($temporaryDirectory);
    }
}
