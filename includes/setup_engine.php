<?php
/**
 * Shared setup engine for the School CRM web installer and CLI setup script.
 *
 * It validates hosting requirements, connects to MySQL/MariaDB, imports the
 * bundled schema, creates the first administrator, and writes a private .env
 * file. It is never loaded by the normal application runtime.
 */

if (!defined('SCHOOL_SETUP_ENGINE')) {
    http_response_code(403);
    exit('Forbidden');
}

require_once dirname(__DIR__) . '/vendor/autoload.php';

/**
 * Return the minimum PHP version and extensions required by the application.
 *
 * @return array<int, array{label: string, ok: bool, required: bool, detail: string}>
 */
function schoolSetupRequirements(string $root): array
{
    $checks = [];
    $checks[] = [
        'label' => 'PHP 8.2 or newer',
        'ok' => version_compare(PHP_VERSION, '8.2.0', '>='),
        'required' => true,
        'detail' => PHP_VERSION,
    ];

    $extensions = [
        ['label' => 'PDO extension', 'name' => 'pdo', 'required' => true],
        ['label' => 'PDO MySQL driver', 'name' => 'pdo_mysql', 'required' => true],
        ['label' => 'JSON extension', 'name' => 'json', 'required' => true],
        ['label' => 'Multibyte string extension', 'name' => 'mbstring', 'required' => false],
        ['label' => 'cURL extension (OAuth and remote mail)', 'name' => 'curl', 'required' => false],
        ['label' => 'OpenSSL extension', 'name' => 'openssl', 'required' => false],
        ['label' => 'Zip extension (backups and exports)', 'name' => 'zip', 'required' => false],
        ['label' => 'Fileinfo extension (uploads)', 'name' => 'fileinfo', 'required' => false],
    ];
    foreach ($extensions as $extension) {
        $loaded = extension_loaded($extension['name']);
        $checks[] = [
            'label' => $extension['label'],
            'ok' => $loaded,
            'required' => $extension['required'],
            'detail' => $loaded ? 'Enabled' : 'Missing',
        ];
    }

    $checks[] = [
        'label' => 'Composer dependencies (vendor/autoload.php)',
        'ok' => is_file($root . '/vendor/autoload.php'),
        'required' => true,
        'detail' => is_file($root . '/vendor/autoload.php') ? 'Found' : 'Upload the vendor folder',
    ];
    foreach (['db.sql', 'database/migrations/20270101_academic_crm_modules.sql', 'database/seeds/insert_common_classes.sql'] as $file) {
        $exists = is_file($root . '/' . $file);
        $checks[] = [
            'label' => $file,
            'ok' => $exists,
            'required' => true,
            'detail' => $exists ? 'Found' : 'Missing',
        ];
    }

    $checks[] = [
        'label' => 'Application root writable (for .env)',
        'ok' => is_writable($root),
        'required' => true,
        'detail' => is_writable($root) ? 'Writable' : 'Not writable',
    ];
    foreach (['logs', 'uploads', 'backups'] as $directory) {
        $path = $root . '/' . $directory;
        $exists = is_dir($path);
        $writable = $exists ? is_writable($path) : is_writable($root);
        $checks[] = [
            'label' => $directory . '/ directory',
            'ok' => $writable,
            'required' => true,
            'detail' => $exists ? ($writable ? 'Writable' : 'Not writable') : ($writable ? 'Will be created' : 'Cannot create'),
        ];
    }
    return $checks;
}

/**
 * Check that all required prerequisite checks passed.
 *
 * @param array<int, array{label: string, ok: bool, required: bool, detail: string}> $checks
 */
function schoolSetupRequirementsPassed(array $checks): bool
{
    foreach ($checks as $check) {
        if ($check['required'] && !$check['ok']) {
            return false;
        }
    }
    return true;
}

/**
 * Create the runtime directories required by the application.
 *
 * @return array<int, string> Human-readable errors, empty when successful.
 */
function schoolSetupEnsureDirectories(string $root): array
{
    $errors = [];
    foreach (['logs', 'uploads', 'backups'] as $directory) {
        $path = $root . '/' . $directory;
        if (!is_dir($path)) {
            $created = mkdir($path, 0755, true);
            if (!$created && !is_dir($path)) {
                $errors[] = 'Could not create the ' . $directory . ' directory.';
                continue;
            }
        }
        if (!is_writable($path)) {
            $errors[] = 'The ' . $directory . ' directory is not writable.';
        }
    }
    return $errors;
}

/**
 * Serialize a value for a double-quoted .env entry.
 */
function schoolSetupEnvValue(string $value): string
{
    $escaped = str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $value);
    return '"' . $escaped . '"';
}

/**
 * Read and parse an existing .env file, returning an empty array if absent.
 *
 * @return array<string, string>
 */
function schoolSetupReadEnv(string $root): array
{
    $path = $root . '/.env';
    if (!is_readable($path)) {
        return [];
    }
    $contents = file_get_contents($path);
    if ($contents === false || $contents === '') {
        return [];
    }
    if (class_exists(\Dotenv\Dotenv::class)) {
        try {
            return \Dotenv\Dotenv::parse($contents);
        } catch (Throwable $e) {
            error_log('School CRM setup: could not parse .env with Dotenv; using built-in parser.');
        }
    }
    return schoolSetupParseEnvFallback($contents);
}

/**
 * Parse a .env file without the Dotenv dependency.
 *
 * @return array<string, string>
 */
function schoolSetupParseEnvFallback(string $contents): array
{
    $parsed = [];
    $lines = preg_split('/\r\n|\r|\n/', $contents);
    if ($lines === false) {
        return [];
    }
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || $trimmed[0] === '#') {
            continue;
        }
        $separator = strpos($trimmed, '=');
        if ($separator === false) {
            continue;
        }
        $key = trim(substr($trimmed, 0, $separator));
        $value = trim(substr($trimmed, $separator + 1));
        if ($key === '') {
            continue;
        }
        if (strlen($value) >= 2 && $value[0] === '"' && substr($value, -1) === '"') {
            $value = stripcslashes(substr($value, 1, -1));
        } elseif (strlen($value) >= 2 && $value[0] === "'" && substr($value, -1) === "'") {
            $value = substr($value, 1, -1);
        }
        $parsed[$key] = $value;
    }
    return $parsed;
}

/**
 * Write a private .env file with the supplied settings.
 *
 * @param array<string, string> $values
 * @return string The absolute path to the written file.
 */
function schoolSetupWriteEnv(string $root, array $values): string
{
    $keys = ['APP_ENV', 'APP_DEBUG', 'BASE_URL', 'DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASS', 'UPLOAD_DIR', 'APP_INSTALLED'];
    $lines = [
        '# School CRM environment configuration, generated by the installer.',
        '# Keep this file private: never commit it or upload it to a public archive.',
        '',
    ];
    foreach ($keys as $key) {
        if (!array_key_exists($key, $values)) {
            continue;
        }
        $value = (string)$values[$key];
        if ($value === '') {
            continue;
        }
        if (preg_match('/[\r\n]/', $value)) {
            throw new RuntimeException('The value for ' . $key . ' contains a newline, which is not allowed.');
        }
        $lines[] = $key . '=' . schoolSetupEnvValue($value);
    }
    $path = $root . '/.env';
    $contents = implode("\n", $lines) . "\n";
    if (file_put_contents($path, $contents, LOCK_EX) === false) {
        throw new RuntimeException('Could not write the .env file. Check that the application root is writable.');
    }
    if (function_exists('chmod')) {
        set_error_handler(static function (): bool {
            return true;
        });
        chmod($path, 0600);
        restore_error_handler();
    }
    return $path;
}

/**
 * Mark the installation as complete so the web installer is locked.
 */
function schoolSetupCreateLock(string $root): void
{
    $contents = "installed_at=" . gmdate('c') . "\n";
    if (file_put_contents($root . '/.install.lock', $contents, LOCK_EX) === false) {
        throw new RuntimeException('Could not create .install.lock. Check that the application root is writable.');
    }
}

/**
 * Whether the one-time web installer has already completed.
 */
function schoolSetupIsLocked(string $root): bool
{
    return is_file($root . '/.install.lock');
}

/**
 * Validate database connection settings.
 *
 * @param array<string, string> $db
 * @return array<int, string>
 */
function schoolSetupValidateDb(array $db): array
{
    $errors = [];
    $host = trim((string)($db['db_host'] ?? ''));
    $port = trim((string)($db['db_port'] ?? '3306'));
    $name = trim((string)($db['db_name'] ?? ''));
    $user = trim((string)($db['db_user'] ?? ''));

    if ($host === '' || !preg_match('/^[A-Za-z0-9._:-]+$/', $host)) {
        $errors[] = 'Enter a valid database host (for example localhost or 127.0.0.1).';
    }
    if ($port !== '' && (!ctype_digit($port) || (int)$port < 1 || (int)$port > 65535)) {
        $errors[] = 'Database port must be a number between 1 and 65535.';
    }
    if ($name === '' || !preg_match('/^[A-Za-z0-9_$.-]+$/', $name)) {
        $errors[] = 'Enter a valid database name.';
    }
    if ($user === '' || !preg_match('/^[A-Za-z0-9_$.-]+$/', $user)) {
        $errors[] = 'Enter a valid database user.';
    }
    return $errors;
}

/**
 * Validate first administrator credentials.
 *
 * @return array<int, string>
 */
function schoolSetupValidateAdmin(string $username, string $email, string $password): array
{
    $errors = [];
    if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', trim($username))) {
        $errors[] = 'Admin username must be 3-50 characters using letters, numbers, dots, dashes or underscores.';
    }
    if (!filter_var(trim($email), FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid administrator email address.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Administrator password must be at least 8 characters long.';
    }
    return $errors;
}

/**
 * Connect to the configured MySQL/MariaDB database.
 *
 * @param array<string, string> $db
 */
function schoolSetupConnect(array $db): PDO
{
    $port = trim((string)($db['db_port'] ?? '3306'));
    if ($port === '') {
        $port = '3306';
    }
    $dsn = 'mysql:host=' . trim((string)($db['db_host'] ?? ''))
        . ';port=' . $port
        . ';dbname=' . trim((string)($db['db_name'] ?? ''))
        . ';charset=utf8mb4';
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    if (defined('PDO::MYSQL_ATTR_MULTI_STATEMENTS')) {
        $options[PDO::MYSQL_ATTR_MULTI_STATEMENTS] = true;
    }
    try {
        return new PDO($dsn, trim((string)($db['db_user'] ?? '')), (string)($db['db_pass'] ?? ''), $options);
    } catch (PDOException $e) {
        throw new RuntimeException('Could not connect to the database. Check the host, database name and credentials. ' . $e->getMessage());
    }
}

/**
 * List table names in the connected database.
 *
 * @return array<int, string>
 */
function schoolSetupTableNames(PDO $pdo): array
{
    $stmt = $pdo->query('SHOW TABLES');
    if ($stmt === false) {
        return [];
    }
    $names = $stmt->fetchAll(PDO::FETCH_COLUMN);
    return is_array($names) ? $names : [];
}

/**
 * Whether the core School CRM tables already exist.
 */
function schoolSetupSchemaInstalled(PDO $pdo): bool
{
    $tables = schoolSetupTableNames($pdo);
    $core = ['roles', 'users', 'students', 'teachers', 'parents'];
    return count(array_intersect($core, $tables)) === count($core);
}

/**
 * Execute a bundled SQL file against the database.
 *
 * @return int Number of statements executed.
 */
function schoolSetupRunSqlFile(PDO $pdo, string $path, string $label): int
{
    if (!is_readable($path)) {
        throw new RuntimeException('Cannot read the ' . $label . ' file: ' . $path);
    }
    $sql = file_get_contents($path);
    if ($sql === false || trim($sql) === '') {
        throw new RuntimeException('The ' . $label . ' file is empty or unreadable.');
    }

    if (defined('PDO::MYSQL_ATTR_MULTI_STATEMENTS')) {
        try {
            $pdo->exec($sql);
            return 1;
        } catch (PDOException $e) {
            throw new RuntimeException('The ' . $label . ' step failed. ' . $e->getMessage());
        }
    }

    // Fallback for hosts without multi-statement support. Bundled SQL files do
    // not contain semicolons inside string literals or comments.
    $executed = 0;
    $statements = explode(';', $sql);
    foreach ($statements as $index => $statement) {
        $trimmed = trim($statement);
        if ($trimmed === '') {
            continue;
        }
        try {
            $pdo->exec($trimmed);
            $executed++;
        } catch (PDOException $e) {
            $preview = substr(preg_replace('/\s+/', ' ', $trimmed) ?? '', 0, 120);
            throw new RuntimeException(sprintf('The %s step failed at statement %d (%s): %s', $label, $index + 1, $preview, $e->getMessage()));
        }
    }
    if ($executed === 0) {
        throw new RuntimeException('No SQL statements were found in the ' . $label . ' file.');
    }
    return $executed;
}

/**
 * Install the schema on an empty database, or upgrade an existing installation.
 *
 * @return array{imported_schema: bool, migration_ran: bool, seed_ran: bool}
 */
function schoolSetupInstallDatabase(PDO $pdo, string $root): array
{
    $tables = schoolSetupTableNames($pdo);
    $installed = schoolSetupSchemaInstalled($pdo);
    if ($tables !== [] && !$installed) {
        throw new RuntimeException('This database already contains tables, but the School CRM core schema is incomplete. Use an empty database or import db.sql manually and run the CLI setup with --force.');
    }

    $result = ['imported_schema' => false, 'migration_ran' => false, 'seed_ran' => false];
    if (!$installed) {
        schoolSetupRunSqlFile($pdo, $root . '/db.sql', 'schema import');
        $result['imported_schema'] = true;
    }
    schoolSetupRunSqlFile($pdo, $root . '/database/migrations/20270101_academic_crm_modules.sql', 'academic migration');
    $result['migration_ran'] = true;
    schoolSetupRunSqlFile($pdo, $root . '/database/seeds/insert_common_classes.sql', 'academic seed');
    $result['seed_ran'] = true;
    return $result;
}

/**
 * Create a new administrator or update an existing matching account.
 *
 * @return array{action: string, user_id: int}
 */
function schoolSetupCreateAdmin(PDO $pdo, string $username, string $email, string $password): array
{
    $username = trim($username);
    $email = trim($email);
    $roleStmt = $pdo->prepare('SELECT id FROM roles WHERE role_name = ? LIMIT 1');
    $roleStmt->execute(['admin']);
    $roleId = $roleStmt->fetchColumn();
    if ($roleId === false || $roleId === null) {
        $insertRole = $pdo->prepare('INSERT INTO roles (role_name, description) VALUES (?, ?)');
        $insertRole->execute(['admin', 'System Administrator']);
        $roleId = $pdo->lastInsertId();
    }
    $roleId = (int)$roleId;
    $hash = password_hash($password, PASSWORD_DEFAULT);

    $byUsername = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
    $byUsername->execute([$username]);
    $usernameId = $byUsername->fetchColumn();
    $byEmail = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $byEmail->execute([$email]);
    $emailId = $byEmail->fetchColumn();

    if ($usernameId !== false && $emailId !== false && (int)$usernameId !== (int)$emailId) {
        throw new RuntimeException('The supplied username and email already belong to two different accounts. Choose matching details or update the account manually.');
    }

    $existingId = $usernameId !== false ? (int)$usernameId : ($emailId !== false ? (int)$emailId : 0);
    if ($existingId > 0) {
        $update = $pdo->prepare('UPDATE users SET username = ?, email = ?, password = ?, role_id = ?, active = 1 WHERE id = ?');
        $update->execute([$username, $email, $hash, $roleId, $existingId]);
        return ['action' => 'updated', 'user_id' => $existingId];
    }

    $insert = $pdo->prepare('INSERT INTO users (username, email, password, role_id, active, first_name, last_name) VALUES (?, ?, ?, ?, 1, ?, ?)');
    $insert->execute([$username, $email, $hash, $roleId, 'System', 'Administrator']);
    return ['action' => 'created', 'user_id' => (int)$pdo->lastInsertId()];
}

/**
 * Best-effort public base URL derived from the current web request.
 */
function schoolSetupDetectBaseUrl(): string
{
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($host === '') {
        return '';
    }
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    return ($isHttps ? 'https' : 'http') . '://' . $host . '/';
}
