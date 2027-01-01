<?php
/**
 * Post-install smoke check for a School CRM installation.
 *
 * Usage: php tests/installed_check.php [admin-username]
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This check must be run from the command line.\n");
}

define('SCHOOL_SETUP_ENGINE', true);
require_once dirname(__DIR__) . '/includes/setup_engine.php';

$root = dirname(__DIR__);
$env = schoolSetupReadEnv($root);
$cliArgs = $_SERVER['argv'] ?? [];
$adminUsername = isset($cliArgs[1]) && is_string($cliArgs[1]) ? $cliArgs[1] : 'ciadmin';

$checks = [];
$checks['.env file exists'] = is_file($root . '/.env');
$checks['install lock exists'] = schoolSetupIsLocked($root);
$checks['APP_INSTALLED flag is set'] = (($env['APP_INSTALLED'] ?? '') === '1');

$db = [
    'db_host' => (string)($env['DB_HOST'] ?? ''),
    'db_port' => (string)($env['DB_PORT'] ?? '3306'),
    'db_name' => (string)($env['DB_NAME'] ?? ''),
    'db_user' => (string)($env['DB_USER'] ?? ''),
    'db_pass' => (string)($env['DB_PASS'] ?? ''),
];
$dbErrors = schoolSetupValidateDb($db);
$checks['database settings are present'] = $dbErrors === [];

if ($dbErrors === []) {
    try {
        $pdo = schoolSetupConnect($db);
        $checks['core schema is installed'] = schoolSetupSchemaInstalled($pdo);
        $adminStmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ? AND role_id = 1 AND active = 1');
        $adminStmt->execute([$adminUsername]);
        $checks['active administrator exists'] = ((int)$adminStmt->fetchColumn() === 1);
        $tableStmt = $pdo->query('SHOW TABLES');
        $tables = $tableStmt !== false ? $tableStmt->fetchAll(PDO::FETCH_COLUMN) : [];
        $checks['schema has at least 40 tables'] = is_array($tables) && count($tables) >= 40;
    } catch (Throwable $e) {
        $checks['database is reachable'] = false;
        fwrite(STDERR, 'Database check failed: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "\n");
    }
} else {
    $checks['database is reachable'] = false;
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
    fwrite(STDERR, $failed . " installed check(s) failed.\n");
    exit(1);
}
fwrite(STDOUT, "Installed smoke check passed.\n");
