<?php
/**
 * JSON endpoint used by the admin update popup to check GitHub for new commits.
 */
require_once '../includes/auth.php';
requireAdmin();
require_once '../includes/config.php';

define('SCHOOL_UPDATE_ENGINE', true);
require_once __DIR__ . '/../includes/update_engine.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$force = isset($_GET['force']) && (string)$_GET['force'] === '1';
try {
    $check = appUpdateCheck(dirname(__DIR__), $force);
    echo json_encode([
        'ok' => true,
        'update_available' => (bool)$check['update_available'],
        'local_unknown' => (bool)$check['local_unknown'],
        'local' => $check['local'],
        'latest' => $check['latest'],
        'checked_at' => $check['checked_at_iso'],
        'error' => $check['error'],
        'repo' => $check['repo'],
        'branch' => $check['branch'],
    ], JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'update_available' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_SLASHES);
}
