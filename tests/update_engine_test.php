<?php
/**
 * Offline regression checks for the School CRM update engine helpers.
 *
 * Run with: php tests/update_engine_test.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This test must be run from the command line.\n");
}

define('SCHOOL_UPDATE_ENGINE', true);
require_once dirname(__DIR__) . '/includes/update_engine.php';

$checks = [];
$checks['safe path accepts a normal app path'] = appUpdateSafePath('admin/report_card.php') === 'admin/report_card.php';
$checks['safe path rejects parent traversal'] = appUpdateSafePath('../config.php') === null;
$checks['safe path rejects absolute paths'] = appUpdateSafePath('/etc/passwd') === null;
$checks['safe path rejects backslash traversal'] = appUpdateSafePath('admin\\..\\x.php') === null;
$checks['excluded path skips .env'] = appUpdateIsExcludedPath('.env') === true;
$checks['excluded path keeps .env.example'] = appUpdateIsExcludedPath('.env.example') === false;
$checks['excluded path skips demo files'] = appUpdateIsExcludedPath('demo/app.js') === true;
$checks['excluded path skips logs'] = appUpdateIsExcludedPath('logs/user_activity.log') === true;
$checks['excluded path skips build metadata'] = appUpdateIsExcludedPath('includes/build-manifest.txt') === true;
$checks['excluded path keeps application files'] = appUpdateIsExcludedPath('admin/updates.php') === false;

$tempRoot = sys_get_temp_dir() . '/school-crm-update-test-' . bin2hex(random_bytes(4));
mkdir($tempRoot . '/includes', 0755, true);
file_put_contents(
    $tempRoot . '/includes/build-info.txt',
    "abcdef1234567890abcdef1234567890abcdef12\n2026-01-01T00:00:00Z\nTest build\n2026-01-01T00:00:00Z\n"
);
$local = appUpdateLocalBuild($tempRoot);
$checks['local build reads build-info metadata'] = is_array($local)
    && ($local['commit'] ?? '') === 'abcdef1234567890abcdef1234567890abcdef12'
    && ($local['short'] ?? '') === 'abcdef1';

appUpdateWriteManifest($tempRoot, ['admin/updates.php', 'README.md', 'admin/updates.php', '../bad']);
$manifest = appUpdateReadManifest($tempRoot);
$checks['manifest round-trips and drops unsafe paths'] = $manifest === ['README.md', 'admin/updates.php'];

mkdir($tempRoot . '/admin', 0755, true);
file_put_contents($tempRoot . '/admin/old.php', 'old file');
file_put_contents($tempRoot . '/admin/updates.php', 'old code');
file_put_contents($tempRoot . '/README.md', 'same content');
$sourceRoot = $tempRoot . '/source';
mkdir($sourceRoot . '/admin', 0755, true);
file_put_contents($sourceRoot . '/admin/updates.php', 'new code');
file_put_contents($sourceRoot . '/admin/new.php', 'new file');
file_put_contents($sourceRoot . '/README.md', 'same content');
$entries = [
    'admin/updates.php' => $sourceRoot . '/admin/updates.php',
    'admin/new.php' => $sourceRoot . '/admin/new.php',
    'README.md' => $sourceRoot . '/README.md',
];
$plan = appUpdatePlanChanges($tempRoot, $entries, ['admin/old.php', 'admin/updates.php', 'README.md']);
$checks['plan detects new, overwritten and unchanged files'] = isset($plan['copy']['admin/new.php'])
    && ($plan['copy']['admin/new.php']['type'] ?? '') === 'new'
    && isset($plan['copy']['admin/updates.php'])
    && ($plan['copy']['admin/updates.php']['type'] ?? '') === 'overwrite'
    && !isset($plan['copy']['README.md']);
$checks['plan detects obsolete removed files'] = $plan['delete'] === ['admin/old.php'];
$checks['plan requires a backup'] = appUpdatePlanNeedsBackup($plan) === true;
$checks['empty plan needs no backup'] = appUpdatePlanNeedsBackup(['copy' => [], 'delete' => []]) === false;

$backupPath = $tempRoot . '/backup.zip';
appUpdateCreateBackup($tempRoot, $plan, $backupPath);
$zip = new ZipArchive();
$opened = $zip->open($backupPath) === true;
$hasReplaced = false;
$hasRemoved = false;
$hasUnchanged = false;
if ($opened) {
    $hasReplaced = $zip->locateName('admin/updates.php') !== false;
    $hasRemoved = $zip->locateName('admin/old.php') !== false;
    $hasUnchanged = $zip->locateName('README.md') !== false;
    $zip->close();
}
$checks['backup stores replaced and removed files only'] = $opened && $hasReplaced && $hasRemoved && !$hasUnchanged;

appUpdateRemoveDir($tempRoot);
$checks['temporary workspace is removed'] = !is_dir($tempRoot);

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
    fwrite(STDERR, $failed . " update engine check(s) failed.\n");
    exit(1);
}
fwrite(STDOUT, "All update engine checks passed.\n");
