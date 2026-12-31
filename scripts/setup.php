<?php
/**
 * School CRM command-line setup helper.
 *
 * Interactive usage (recommended on shared hosting terminals):
 *   php scripts/setup.php
 *
 * Automated usage:
 *   DB_HOST=localhost DB_PORT=3306 DB_NAME=schoolcrm DB_USER=schoolcrm_user \
 *   DB_PASS='secret' ADMIN_USERNAME=admin ADMIN_EMAIL=admin@example.com \
 *   ADMIN_PASSWORD='StrongPassword123' BASE_URL=https://schoolcrm.example.com/ \
 *   php scripts/setup.php --no-interaction
 *
 * Options:
 *   --no-interaction  Read settings from environment variables / existing .env.
 *   --force           Allow re-running on an installed site or replacing .env.
 *   --upgrade-only    Apply database migrations + seed data only (keeps .env/admin).
 *   --help            Show this help.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script must be run from the command line.\n");
}

define('SCHOOL_SETUP_ENGINE', true);
require_once dirname(__DIR__) . '/includes/setup_engine.php';

/**
 * Print the command-line usage help.
 */
function schoolSetupCliUsage(): void
{
    fwrite(STDOUT, <<<TXT
School CRM setup helper

Usage:
  php scripts/setup.php [--no-interaction] [--force] [--upgrade-only]

Options:
  --no-interaction  Read settings from environment variables or an existing .env.
                    Required: DB_NAME, DB_USER, ADMIN_EMAIL, ADMIN_PASSWORD.
                    Optional: DB_HOST, DB_PORT, DB_PASS, BASE_URL, ADMIN_USERNAME.
  --force           Re-run on an installed site and replace the .env file.
  --upgrade-only    Apply bundled database migrations and seed data to an
                    existing installation. Uses database settings from .env or
                    environment variables; leaves .env and the admin unchanged.
  --help            Show this help.

Examples:
  php scripts/setup.php
  DB_NAME=schoolcrm DB_USER=schoolcrm_user DB_PASS='secret' \\
    ADMIN_EMAIL=admin@example.com ADMIN_PASSWORD='StrongPassword123' \\
    php scripts/setup.php --no-interaction

TXT);
}

/**
 * Prompt for a value on the terminal.
 */
function schoolSetupCliAsk(string $label, string $default = '', bool $showDefault = true): string
{
    $prompt = $label;
    if ($default !== '') {
        if ($showDefault) {
            $prompt .= ' [' . htmlspecialchars($default, ENT_QUOTES, 'UTF-8') . ']';
        } else {
            $prompt .= ' [leave blank to keep current]';
        }
    }
    fwrite(STDOUT, $prompt . ': ');
    $line = fgets(STDIN);
    if ($line === false) {
        return $default;
    }
    $value = trim($line);
    return $value !== '' ? $value : $default;
}

/**
 * Ask a yes/no question on the terminal.
 */
function schoolSetupCliConfirm(string $question, bool $defaultYes = false): bool
{
    $suffix = $defaultYes ? ' [Y/n]' : ' [y/N]';
    fwrite(STDOUT, $question . $suffix . ': ');
    $line = fgets(STDIN);
    if ($line === false) {
        return $defaultYes;
    }
    $value = strtolower(trim($line));
    if ($value === '') {
        return $defaultYes;
    }
    return in_array($value, ['y', 'yes'], true);
}

/**
 * Resolve a default from the process environment, existing .env or fallback.
 *
 * @param array<string, string> $existing
 */
function schoolSetupCliDefault(string $key, array $existing, string $fallback = ''): string
{
    $value = getenv($key);
    if (is_string($value) && $value !== '') {
        return $value;
    }
    if (isset($existing[$key]) && (string)$existing[$key] !== '') {
        return (string)$existing[$key];
    }
    return $fallback;
}

$root = dirname(__DIR__);
$rawArgs = $_SERVER['argv'] ?? [];
$args = is_array($rawArgs) ? array_slice($rawArgs, 1) : [];
if (in_array('--help', $args, true) || in_array('-h', $args, true)) {
    schoolSetupCliUsage();
    exit(0);
}
$nonInteractive = in_array('--no-interaction', $args, true) || in_array('--yes', $args, true);
$force = in_array('--force', $args, true);
$upgradeOnly = in_array('--upgrade-only', $args, true);

$existing = schoolSetupReadEnv($root);
$envExists = is_file($root . '/.env');
$installed = schoolSetupIsLocked($root);

if ($installed && !$force && !$upgradeOnly) {
    fwrite(STDERR, "School CRM is already installed (.install.lock exists).\nRe-run with --force if you really want to reconfigure the site, or --upgrade-only to apply database changes.\n");
    exit(1);
}

$checks = schoolSetupRequirements($root);
if (!schoolSetupRequirementsPassed($checks)) {
    fwrite(STDERR, "Required hosting checks failed:\n");
    foreach ($checks as $check) {
        if ($check['required'] && !$check['ok']) {
            fwrite(STDERR, ' - ' . htmlspecialchars($check['label'], ENT_QUOTES, 'UTF-8') . ' (' . htmlspecialchars($check['detail'], ENT_QUOTES, 'UTF-8') . ")\n");
        }
    }
    exit(1);
}

$defaults = [
    'db_host' => schoolSetupCliDefault('DB_HOST', $existing, 'localhost'),
    'db_port' => schoolSetupCliDefault('DB_PORT', $existing, '3306'),
    'db_name' => schoolSetupCliDefault('DB_NAME', $existing, ''),
    'db_user' => schoolSetupCliDefault('DB_USER', $existing, ''),
    'db_pass' => schoolSetupCliDefault('DB_PASS', $existing, ''),
    'base_url' => schoolSetupCliDefault('BASE_URL', $existing, ''),
    'admin_username' => schoolSetupCliDefault('ADMIN_USERNAME', $existing, 'admin'),
    'admin_email' => schoolSetupCliDefault('ADMIN_EMAIL', $existing, ''),
    'admin_password' => schoolSetupCliDefault('ADMIN_PASSWORD', $existing, ''),
];

if ($upgradeOnly) {
    $db = [
        'db_host' => $defaults['db_host'],
        'db_port' => $defaults['db_port'],
        'db_name' => $defaults['db_name'],
        'db_user' => $defaults['db_user'],
        'db_pass' => $defaults['db_pass'],
    ];
    $dbErrors = schoolSetupValidateDb($db);
    if ($dbErrors !== []) {
        foreach ($dbErrors as $message) {
            fwrite(STDERR, 'Error: ' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . "\n");
        }
        exit(1);
    }
    try {
        $pdo = schoolSetupConnect($db);
        if (!schoolSetupSchemaInstalled($pdo)) {
            throw new RuntimeException('No existing School CRM installation was found in this database. Run the full setup first.');
        }
        $directoryErrors = schoolSetupEnsureDirectories($root);
        if ($directoryErrors !== []) {
            throw new RuntimeException(implode(' ', $directoryErrors));
        }
        schoolSetupRunSqlFile($pdo, $root . '/database/migrations/20270101_academic_crm_modules.sql', 'academic migration');
        schoolSetupRunSqlFile($pdo, $root . '/database/seeds/insert_common_classes.sql', 'academic seed');
    } catch (Throwable $e) {
        fwrite(STDERR, 'Upgrade failed: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "\n");
        exit(1);
    }
    fwrite(STDOUT, "School CRM upgrade complete. Database migrations and seed data were applied; .env and the administrator account were left unchanged.\n");
    exit(0);
}

if ($nonInteractive) {
    $db = [
        'db_host' => $defaults['db_host'],
        'db_port' => $defaults['db_port'],
        'db_name' => $defaults['db_name'],
        'db_user' => $defaults['db_user'],
        'db_pass' => $defaults['db_pass'],
    ];
    $baseUrl = trim($defaults['base_url']);
    $adminUsername = $defaults['admin_username'];
    $adminEmail = $defaults['admin_email'];
    $adminPassword = $defaults['admin_password'];
} else {
    fwrite(STDOUT, "School CRM setup\nLeave a value blank to keep the default shown in brackets.\n\n");
    $dbHost = schoolSetupCliAsk('Database host', $defaults['db_host']);
    $dbPort = schoolSetupCliAsk('Database port', $defaults['db_port']);
    $dbName = schoolSetupCliAsk('Database name', $defaults['db_name']);
    $dbUser = schoolSetupCliAsk('Database user', $defaults['db_user']);
    $dbPass = schoolSetupCliAsk('Database password', $defaults['db_pass'], false);
    $db = ['db_host' => $dbHost, 'db_port' => $dbPort, 'db_name' => $dbName, 'db_user' => $dbUser, 'db_pass' => $dbPass];
    $baseUrl = trim(schoolSetupCliAsk('Site URL (blank to auto-detect from the request)', $defaults['base_url']));
    $adminUsername = schoolSetupCliAsk('Administrator username', $defaults['admin_username']);
    $adminEmail = schoolSetupCliAsk('Administrator email', $defaults['admin_email']);
    $adminPassword = $defaults['admin_password'];
    if ($adminPassword === '') {
        $adminPassword = schoolSetupCliAsk('Administrator password (min 8 characters)', '');
        $adminConfirm = schoolSetupCliAsk('Confirm administrator password', '');
        if ($adminPassword !== $adminConfirm) {
            fwrite(STDERR, "Administrator passwords do not match.\n");
            exit(1);
        }
    }
}

$errors = [];
foreach (schoolSetupValidateDb($db) as $message) {
    $errors[] = $message;
}
foreach (schoolSetupValidateAdmin($adminUsername, $adminEmail, $adminPassword) as $message) {
    $errors[] = $message;
}
if ($baseUrl !== '' && (!filter_var($baseUrl, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $baseUrl))) {
    $errors[] = 'Site URL must be a valid address starting with http:// or https://.';
}
if ($errors !== []) {
    foreach ($errors as $message) {
        fwrite(STDERR, 'Error: ' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . "\n");
    }
    exit(1);
}

if ($envExists && !$force && !$nonInteractive && !schoolSetupCliConfirm('An existing .env was found. Replace it?', false)) {
    fwrite(STDOUT, "Cancelled. No files were changed.\n");
    exit(0);
}

if (!$nonInteractive && !$force && !schoolSetupCliConfirm('Create the administrator and install now?', true)) {
    fwrite(STDOUT, "Cancelled. No files were changed.\n");
    exit(0);
}

try {
    $pdo = schoolSetupConnect($db);
    $schemaInstalled = schoolSetupSchemaInstalled($pdo);
    if ($schemaInstalled && !$force && !$nonInteractive && !schoolSetupCliConfirm('A School CRM database already exists. Keep existing data and update the admin?', true)) {
        fwrite(STDOUT, "Cancelled. No files were changed.\n");
        exit(0);
    }
    if ($schemaInstalled && !$force && $nonInteractive) {
        throw new RuntimeException('The database already contains School CRM. Re-run with --force to update the admin and .env.');
    }
    $directoryErrors = schoolSetupEnsureDirectories($root);
    if ($directoryErrors !== []) {
        throw new RuntimeException(implode(' ', $directoryErrors));
    }
    $schemaInfo = schoolSetupInstallDatabase($pdo, $root);
    $adminInfo = schoolSetupCreateAdmin($pdo, $adminUsername, $adminEmail, $adminPassword);
    $envValues = [
        'APP_ENV' => schoolSetupCliDefault('APP_ENV', $existing, 'production'),
        'APP_DEBUG' => schoolSetupCliDefault('APP_DEBUG', $existing, '0'),
        'BASE_URL' => $baseUrl !== '' ? rtrim($baseUrl, '/') : '',
        'DB_HOST' => $db['db_host'],
        'DB_PORT' => $db['db_port'] !== '' ? $db['db_port'] : '3306',
        'DB_NAME' => $db['db_name'],
        'DB_USER' => $db['db_user'],
        'DB_PASS' => $db['db_pass'],
        'UPLOAD_DIR' => schoolSetupCliDefault('UPLOAD_DIR', $existing, ''),
        'APP_INSTALLED' => '1',
    ];
    $envPath = schoolSetupWriteEnv($root, $envValues);
    schoolSetupCreateLock($root);
} catch (Throwable $e) {
    fwrite(STDERR, 'Setup failed: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "\n");
    exit(1);
}

fwrite(STDOUT, "\nSchool CRM setup complete.\n");
fwrite(STDOUT, '  Administrator: ' . htmlspecialchars($adminUsername, ENT_QUOTES, 'UTF-8') . ' (' . htmlspecialchars($adminInfo['action'], ENT_QUOTES, 'UTF-8') . ")\n");
fwrite(STDOUT, '  Schema: ' . ($schemaInfo['imported_schema'] ? 'imported' : 'existing/upgraded') . "\n");
fwrite(STDOUT, '  Environment file: ' . htmlspecialchars($envPath, ENT_QUOTES, 'UTF-8') . "\n");
fwrite(STDOUT, '  Installer lock: .install.lock' . "\n");
if ($baseUrl !== '') {
    fwrite(STDOUT, '  Site URL: ' . htmlspecialchars(rtrim($baseUrl, '/'), ENT_QUOTES, 'UTF-8') . "\n");
}
fwrite(STDOUT, "\nNext: open login.php on your subdomain and sign in with the administrator account.\n");
fwrite(STDOUT, "Keep .env private and do not commit it.\n");
