<?php
/**
 * Authenticated download endpoint for backup archives.
 *
 * Backups live outside the public web path once .htaccess blocks /backups.
 * Only administrators can download them, and only files directly inside the
 * backups directory are served.
 */
require_once '../includes/auth.php';
requireAdmin();

$requested = basename((string)($_GET['file'] ?? ''));
if ($requested === '' || !preg_match('/^[A-Za-z0-9._-]+$/', $requested)) {
    http_response_code(400);
    exit('Invalid backup filename.');
}

$backupDir = realpath(__DIR__ . '/../backups');
$backupPath = $backupDir !== false ? realpath($backupDir . DIRECTORY_SEPARATOR . $requested) : false;
if ($backupDir === false || $backupPath === false || strpos($backupPath, $backupDir . DIRECTORY_SEPARATOR) !== 0 || !is_file($backupPath)) {
    http_response_code(404);
    exit('Backup file not found.');
}

header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $requested . '"');
header('Content-Length: ' . (string)filesize($backupPath));
header('X-Content-Type-Options: nosniff');
readfile($backupPath);
exit;
