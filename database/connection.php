<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';

$applicationEnvironment = mindcheckConfigValue('MINDCHECK_APP_ENV');
$applicationEnvironment = is_string($applicationEnvironment)
    ? strtolower(trim($applicationEnvironment))
    : '';
$isLocalDevelopment = $applicationEnvironment === 'development';

$databaseConfiguration = [
    'host' => mindcheckConfigValue('MINDCHECK_DB_HOST'),
    'name' => mindcheckConfigValue('MINDCHECK_DB_NAME'),
    'user' => mindcheckConfigValue('MINDCHECK_DB_USER'),
    'password' => mindcheckConfigValue('MINDCHECK_DB_PASSWORD'),
];

if ($isLocalDevelopment) {
    $databaseConfiguration['host'] = is_string($databaseConfiguration['host']) && $databaseConfiguration['host'] !== ''
        ? $databaseConfiguration['host']
        : 'localhost';
    $databaseConfiguration['name'] = is_string($databaseConfiguration['name']) && $databaseConfiguration['name'] !== ''
        ? $databaseConfiguration['name']
        : 'mindcheck_capstone2';
    $databaseConfiguration['user'] = is_string($databaseConfiguration['user']) && $databaseConfiguration['user'] !== ''
        ? $databaseConfiguration['user']
        : 'root';
    $databaseConfiguration['password'] = is_string($databaseConfiguration['password'])
        ? $databaseConfiguration['password']
        : '';
}

$databaseConfigurationIsValid = true;
foreach (['host', 'name', 'user', 'password'] as $configurationKey) {
    if (!is_string($databaseConfiguration[$configurationKey])) {
        $databaseConfigurationIsValid = false;
        break;
    }
}

if (
    $databaseConfigurationIsValid
    && (
        trim($databaseConfiguration['host']) === ''
        || trim($databaseConfiguration['name']) === ''
        || trim($databaseConfiguration['user']) === ''
        || (!$isLocalDevelopment && $databaseConfiguration['password'] === '')
    )
) {
    $databaseConfigurationIsValid = false;
}

if (!$databaseConfigurationIsValid) {
    error_log('MindCheck database configuration is missing or invalid.');
    http_response_code(503);
    exit('MindCheck is temporarily unavailable.');
}

mysqli_report(MYSQLI_REPORT_OFF);
$conn = new mysqli(
    $databaseConfiguration['host'],
    $databaseConfiguration['user'],
    $databaseConfiguration['password'],
    $databaseConfiguration['name']
);

if ($conn->connect_errno !== 0) {
    error_log('MindCheck database connection failed. MySQL error code: ' . $conn->connect_errno);
    http_response_code(503);
    exit('MindCheck is temporarily unavailable.');
}

if ($conn->query("SET time_zone = '+08:00'") !== true) {
    error_log('MindCheck could not configure the database session timezone.');
    $conn->close();
    http_response_code(503);
    exit('MindCheck is temporarily unavailable.');
}
