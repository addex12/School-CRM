<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../vendor/autoload.php'; // Include Composer autoloader

// Load optional .env (server/hosting environment variables take precedence).
$dotenvFile = __DIR__ . '/../.env';
if (is_file($dotenvFile) && class_exists(\Dotenv\Dotenv::class)) {
    try {
        \Dotenv\Dotenv::createUnsafeImmutable(dirname($dotenvFile))->safeLoad();
    } catch (Throwable $e) {
        error_log('Unable to load .env: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
    }
}

$appDebug = getenv('APP_DEBUG') === '1';
error_reporting(E_ALL);
ini_set('display_errors', $appDebug ? '1' : '0');
ini_set('log_errors', '1');
require_once __DIR__ . '/db.php'; // Ensure the correct path to the db.php file
require_once __DIR__ . '/functions.php'; // Ensure the correct path to the functions.php file

// Base configuration. Set BASE_URL in .env for subfolder installs/proxies;
// otherwise derive it from the current host so subdomains work out of the box.
$configuredBaseUrl = getenv('BASE_URL');
if (!$configuredBaseUrl) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $requestHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $configuredBaseUrl = ($isHttps ? 'https' : 'http') . '://' . $requestHost . '/';
}
define('BASE_URL', rtrim($configuredBaseUrl, '/'));
define('UPLOAD_DIR', getenv('UPLOAD_DIR') ?: (__DIR__ . '/../uploads'));

// Database configuration (override with environment variables in deployments)
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('DB_NAME') ?: 'school_crm');
define('DB_USER', getenv('DB_USER') ?: 'flipperschool');
define('DB_PASS', getenv('DB_PASS') ?: '');
define('DB_PORT', getenv('DB_PORT') ?: '3306');

// Database connection
try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );
} catch (PDOException $e) {
    error_log('Database connection failed: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "School CRM database connection failed. Run install.php or php scripts/setup.php.\n");
        exit(1);
    }
    $installed = getenv('APP_INSTALLED') === '1';
    if (!headers_sent() && (!is_file($dotenvFile) || !$installed)) {
        header('Location: ' . BASE_URL . '/install.php');
        exit;
    }
    http_response_code(503);
    exit('School CRM could not connect to its database. Please check the .env credentials or contact the administrator.');
}

/**
 * Return the shared PDO connection created while loading configuration.
 */
function db(): PDO {
    global $pdo;
    return $pdo;
}

/**
 * Decode a JSON string into an associative array, returning [] on empty input.
 */
function safe_json_decode($json) {
    return $json ? json_decode($json, true) : [];
}

// Generate CSRF token
function generateCsrfToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Validate CSRF token
function validateCsrfToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}
