<?php
/**
 * Offline regression checks for the School CRM setup engine helpers.
 *
 * Run with: php tests/setup_engine_test.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This test must be run from the command line.\n");
}

define('SCHOOL_SETUP_ENGINE', true);
require_once dirname(__DIR__) . '/includes/setup_engine.php';

$root = dirname(__DIR__);
$checks = [];

$checks['setup helpers are available'] = function_exists('schoolSetupRequirements')
    && function_exists('schoolSetupConnect')
    && function_exists('schoolSetupWriteEnv')
    && function_exists('schoolSetupReadEnv')
    && function_exists('schoolSetupCreateAdmin');

$requirements = schoolSetupRequirements($root);
$checks['repository passes required hosting requirements'] = schoolSetupRequirementsPassed($requirements);

$checks['database validation accepts valid settings'] = schoolSetupValidateDb([
    'db_host' => 'localhost',
    'db_port' => '3306',
    'db_name' => 'school_crm',
    'db_user' => 'school_user',
]) === [];
$checks['database validation rejects an invalid port'] = count(schoolSetupValidateDb([
    'db_host' => 'localhost',
    'db_port' => 'not-a-port',
    'db_name' => 'school_crm',
    'db_user' => 'school_user',
])) > 0;
$checks['admin validation accepts strong credentials'] = schoolSetupValidateAdmin('admin', 'admin@example.com', 'StrongPass123') === [];
$checks['admin validation rejects short passwords and bad emails'] = count(schoolSetupValidateAdmin('admin', 'not-an-email', 'short')) >= 2;

$tempRoot = sys_get_temp_dir() . '/school-crm-setup-test-' . bin2hex(random_bytes(4));
mkdir($tempRoot, 0700, true);
$trickyPassword = "p@ss w\"o'rd\$#\\slash";
try {
    schoolSetupWriteEnv($tempRoot, [
        'APP_ENV' => 'production',
        'APP_DEBUG' => '0',
        'BASE_URL' => 'https://schoolcrm.example.com/',
        'DB_NAME' => 'school_crm',
        'DB_USER' => 'school_user',
        'DB_PASS' => $trickyPassword,
        'APP_INSTALLED' => '1',
    ]);
    $parsed = schoolSetupReadEnv($tempRoot);
    $checks['env writer round-trips special characters'] = ($parsed['DB_PASS'] ?? '') === $trickyPassword;
    $checks['env writer records the installed flag'] = ($parsed['APP_INSTALLED'] ?? '') === '1';
    schoolSetupCreateLock($tempRoot);
    $checks['install lock marks the site as installed'] = schoolSetupIsLocked($tempRoot);
} finally {
    foreach ([$tempRoot . '/.env', $tempRoot . '/.install.lock'] as $createdFile) {
        if (is_file($createdFile)) {
            unlink($createdFile);
        }
    }
    if (is_dir($tempRoot)) {
        rmdir($tempRoot);
    }
}

$failed = 0;
foreach ($checks as $label => $passed) {
    if ($passed) {
        fwrite(STDOUT, 'ok - ' . $label . "\n");
        continue;
    }
    fwrite(STDOUT, 'FAIL - ' . $label . "\n");
    $failed++;
}
if ($failed > 0) {
    fwrite(STDERR, $failed . " setup engine check(s) failed.\n");
    exit(1);
}
fwrite(STDOUT, "All setup engine checks passed.\n");
