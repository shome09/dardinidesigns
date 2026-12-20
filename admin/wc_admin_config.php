<?php

require_once __DIR__ . '/includes/error-reporter.php';

$adminEnvFile = __DIR__ . '/.env';
$adminEnv = file_exists($adminEnvFile)
    ? parse_ini_file($adminEnvFile, false, INI_SCANNER_RAW)
    : false;

if (!is_array($adminEnv)) {
    die('Admin configuration is missing. Copy admin/.env.example to admin/.env.');
}

$adminEnvironment = strtolower(trim((string) ($adminEnv['ADMIN_ENV'] ?? '')));
$adminEnvironmentPrefixes = [
    'local' => 'LOCAL',
    'sandbox' => 'SBX',
    'production' => 'PROD',
];

if (!isset($adminEnvironmentPrefixes[$adminEnvironment])) {
    die('Invalid ADMIN_ENV in admin/.env. Use local, sandbox or production.');
}

$adminEnvironmentPrefix = $adminEnvironmentPrefixes[$adminEnvironment];
$requiredCommonSettings = ['SITE_NAME', 'WC_API_VERSION', 'TIMEZONE'];
$requiredEnvironmentSettings = [
    'BASE_URL',
    'WC_STORE_URL',
    'WC_CONSUMER_KEY',
    'WC_CONSUMER_SECRET',
    'BASE_DB_URL',
    'DB_HOST',
    'DB_PORT',
    'DB_NAME',
    'DB_USER',
    'DB_PASS',
];

foreach ($requiredCommonSettings as $setting) {
    if (!isset($adminEnv[$setting]) || trim((string) $adminEnv[$setting]) === '') {
        die('Missing ' . $setting . ' in admin/.env.');
    }
}

foreach ($requiredEnvironmentSettings as $setting) {
    $environmentSetting = $adminEnvironmentPrefix . '_' . $setting;
    if (!array_key_exists($environmentSetting, $adminEnv)) {
        die('Missing ' . $environmentSetting . ' in admin/.env.');
    }

    if ($setting !== 'DB_PASS' && trim((string) $adminEnv[$environmentSetting]) === '') {
        die('Empty ' . $environmentSetting . ' in admin/.env.');
    }
}

$databasePortSetting = $adminEnvironmentPrefix . '_DB_PORT';
$databasePort = filter_var($adminEnv[$databasePortSetting], FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => 65535],
]);
if ($databasePort === false) {
    die('Invalid ' . $databasePortSetting . ' in admin/.env.');
}

define('SITE_NAME', $adminEnv['SITE_NAME']);
define('BASE_URL', $adminEnv[$adminEnvironmentPrefix . '_BASE_URL']);
define('WC_STORE_URL', $adminEnv[$adminEnvironmentPrefix . '_WC_STORE_URL']);
define('WC_CONSUMER_KEY', $adminEnv[$adminEnvironmentPrefix . '_WC_CONSUMER_KEY']);
define('WC_CONSUMER_SECRET', $adminEnv[$adminEnvironmentPrefix . '_WC_CONSUMER_SECRET']);
define('WC_API_VERSION', $adminEnv['WC_API_VERSION']);
define('TIMEZONE', $adminEnv['TIMEZONE']);
define('BASE_DB_URL', $adminEnv[$adminEnvironmentPrefix . '_BASE_DB_URL']);
define('DB_ENVIRONMENT', $adminEnvironment);
define('DB_HOST', $adminEnv[$adminEnvironmentPrefix . '_DB_HOST']);
define('DB_PORT', $databasePort);
define('DB_NAME', $adminEnv[$adminEnvironmentPrefix . '_DB_NAME']);
define('DB_USER', $adminEnv[$adminEnvironmentPrefix . '_DB_USER']);
define('DB_PASS', $adminEnv[$adminEnvironmentPrefix . '_DB_PASS']);

date_default_timezone_set(TIMEZONE);

try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $exception) {
    if (function_exists('admin_report_exception')) admin_report_exception($exception);
    (function_exists('admin_error_log') ? 'admin_error_log' : 'error_log')('Admin ' . DB_ENVIRONMENT . ' database connection failed: ' . $exception->getMessage());
    die('Admin ' . DB_ENVIRONMENT . ' database connection failed. Check admin/.env.');
}

