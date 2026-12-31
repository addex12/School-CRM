<?php
/**
 * System Updates page: checks GitHub, applies one-click updates and shows history.
 */
require_once '../includes/auth.php';
requireAdmin();
require_once '../includes/config.php';
$pdo = db();
require_once '../includes/school_helpers.php';

define('SCHOOL_UPDATE_ENGINE', true);
require_once __DIR__ . '/../includes/update_engine.php';

$pageTitle = 'System Updates';
$root = dirname(__DIR__);
$csrfToken = generateCsrfToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        $_SESSION['error'] = 'Your session expired. Refresh the page and try again.';
        header('Location: updates.php');
        exit;
    }
    if ((string)($_POST['action'] ?? '') === 'apply_update') {
        set_time_limit(300);
        try {
            $result = appUpdateApply($root, (int)($_SESSION['user_id'] ?? 0));
            if (!empty($result['up_to_date'])) {
                $_SESSION['success'] = (string)$result['message'];
            } else {
                $summary = 'School CRM updated to ' . (string)($result['to']['short'] ?? 'latest') . '.';
                if (!empty($result['files_updated'])) {
                    $summary .= ' ' . (int)$result['files_updated'] . ' file(s) updated.';
                }
                if (!empty($result['files_deleted'])) {
                    $summary .= ' ' . (int)$result['files_deleted'] . ' obsolete file(s) removed.';
                }
                if (!empty($result['backup_path'])) {
                    $summary .= ' Rollback backup: ' . (string)$result['backup_path'] . '.';
                }
                $_SESSION['success'] = $summary;
            }
            schoolLogAction($pdo, 'System updated', 'Applied GitHub update to ' . (string)($result['to']['short'] ?? 'latest'));
        } catch (Throwable $e) {
            $_SESSION['error'] = 'Update failed: ' . $e->getMessage();
            schoolLogAction($pdo, 'System update failed', appUpdateTruncate($e->getMessage(), 300));
        }
        header('Location: updates.php');
        exit;
    }
}

if (isset($_GET['check'])) {
    try {
        $freshCheck = appUpdateCheck($root, true);
        if ((string)($freshCheck['error'] ?? '') !== '') {
            $_SESSION['error'] = 'Update check failed: ' . (string)$freshCheck['error'];
        } else {
            $_SESSION['success'] = 'GitHub was checked for updates.';
        }
    } catch (Throwable $e) {
        $_SESSION['error'] = 'Update check failed: ' . $e->getMessage();
    }
    header('Location: updates.php');
    exit;
}

$check = appUpdateCheck($root, false);
$history = appUpdateHistory($root);
$local = is_array($check['local'] ?? null) ? $check['local'] : null;
$latest = is_array($check['latest'] ?? null) ? $check['latest'] : null;
$updateAvailable = (bool)$check['update_available'];
$localUnknown = (bool)$check['local_unknown'];
$checkError = (string)($check['error'] ?? '');
$commitUrl = (string)($latest['url'] ?? '');
if ($commitUrl === '' || !preg_match('#^https://github\.com/#', $commitUrl)) {
    $commitUrl = 'https://github.com/' . (string)$check['repo'] . '/commit/' . (string)($latest['sha'] ?? '');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?> - Admin Panel</title>
<link rel="stylesheet" href="../assets/css/academic.css">
<style>
.update-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem; margin-bottom: 1rem; }
.update-version { display: flex; align-items: stretch; gap: .8rem; flex-wrap: wrap; }
.update-version-box { flex: 1 1 220px; border: 1px solid #e2e8f0; border-radius: 12px; padding: .9rem 1rem; background: #f8fafc; }
.update-version-box span { display: block; font-size: .75rem; text-transform: uppercase; letter-spacing: .06em; color: #64748b; font-weight: 700; margin-bottom: .25rem; }
.update-version-box strong { display: block; font-size: 1.15rem; color: #0f172a; }
.update-version-box .hint { margin-top: .35rem; font-size: .82rem; color: #64748b; }
.update-arrow { display: flex; align-items: center; font-size: 1.5rem; color: #94a3b8; }
.update-notes { list-style: none; margin: 0; padding: 0; display: grid; gap: .55rem; font-size: .9rem; }
.update-notes li { display: flex; gap: .5rem; align-items: flex-start; }
.update-notes i { color: #0f766e; margin-top: .15rem; }
.update-history-table td, .update-history-table th { font-size: .86rem; }
.update-log { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: .6rem .75rem; font-size: .82rem; color: #475569; }
</style>
</head>
<body>
<?php include __DIR__ . '/includes/admin_sidebar.php'; ?>
<main class="adugna-admin-main school-main">
<?php include __DIR__ . '/includes/alerts.php'; ?>
<div class="school-page-head">
    <div>
        <h1><i class="fas fa-cloud-download-alt"></i> System Updates</h1>
        <p>Check GitHub for new features and fixes, then update with one click. Your <code>.env</code>, uploads, backups and logs are preserved.</p>
    </div>
    <div class="school-actions">
        <a class="school-btn secondary" href="updates.php?check=1"><i class="fas fa-sync-alt"></i> Check now</a>
        <a class="school-btn secondary" href="https://github.com/<?= htmlspecialchars((string)$check['repo'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener"><i class="fab fa-github"></i> GitHub repo</a>
    </div>
</div>

<?php if ($checkError !== ''): ?>
<section class="school-card" style="border-left:4px solid #dc2626">
    <h2><i class="fas fa-exclamation-triangle"></i> Could not refresh from GitHub</h2>
    <p class="school-muted">The local version information is shown below, but the latest check did not complete. Try again shortly.</p>
    <div class="update-log" style="margin-top:.6rem"><?= htmlspecialchars($checkError, ENT_QUOTES, 'UTF-8') ?></div>
</section>
<?php endif; ?>

<section class="school-card">
    <h2><i class="fas fa-code-branch"></i> Version status</h2>
    <div class="update-version">
        <div class="update-version-box">
            <span>Installed version</span>
            <?php if ($local !== null): ?>
                <strong><?= htmlspecialchars((string)$local['short'], ENT_QUOTES, 'UTF-8') ?></strong>
                <?php if ((string)($local['message'] ?? '') !== ''): ?><div class="hint"><?= htmlspecialchars((string)$local['message'], ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
                <?php if ((string)($local['date'] ?? '') !== ''): ?><div class="hint">Commit date: <?= htmlspecialchars((string)$local['date'], ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
            <?php else: ?>
                <strong>Not tracked</strong>
                <div class="hint">Upload a release bundle or run the first update to record your installed version.</div>
            <?php endif; ?>
        </div>
        <div class="update-arrow"><i class="fas fa-arrow-right"></i></div>
        <div class="update-version-box">
            <span>Latest on GitHub (<?= htmlspecialchars((string)$check['branch'], ENT_QUOTES, 'UTF-8') ?>)</span>
            <?php if ($latest !== null): ?>
                <strong><?= htmlspecialchars((string)$latest['short'], ENT_QUOTES, 'UTF-8') ?></strong>
                <?php if ((string)($latest['message'] ?? '') !== ''): ?><div class="hint"><?= htmlspecialchars((string)$latest['message'], ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
                <?php if ((string)($latest['date'] ?? '') !== ''): ?><div class="hint">Commit date: <?= htmlspecialchars((string)$latest['date'], ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
            <?php else: ?>
                <strong>Unavailable</strong>
                <div class="hint">Check your internet connection or GitHub access and try again.</div>
            <?php endif; ?>
        </div>
    </div>
    <div style="margin-top:1rem; display:flex; gap:.6rem; flex-wrap:wrap; align-items:center;">
        <?php if ($updateAvailable): ?>
            <span class="school-badge amber"><i class="fas fa-arrow-circle-up"></i> Update available</span>
        <?php elseif ($latest !== null): ?>
            <span class="school-badge green"><i class="fas fa-check-circle"></i> Up to date</span>
        <?php else: ?>
            <span class="school-badge red">Status unknown</span>
        <?php endif; ?>
        <?php if ((string)$check['checked_at_iso'] !== ''): ?>
            <span class="school-muted">Last checked: <?= htmlspecialchars((string)$check['checked_at_iso'], ENT_QUOTES, 'UTF-8') ?></span>
        <?php endif; ?>
        <?php if ($updateAvailable): ?>
            <form method="post" action="updates.php" style="display:inline;">
                <input type="hidden" name="action" value="apply_update">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <button class="school-btn success" type="submit"><i class="fas fa-cloud-download-alt"></i> <?php if ($localUnknown): ?>Sync to latest version<?php else: ?>Update now<?php endif; ?></button>
            </form>
        <?php endif; ?>
        <?php if ($latest !== null): ?>
            <a class="school-btn secondary small" href="<?= htmlspecialchars($commitUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">View commit on GitHub</a>
        <?php endif; ?>
    </div>
    <?php if ($localUnknown && $updateAvailable): ?>
        <p class="school-muted" style="margin-top:.7rem">Version tracking is not initialized yet. Running this once will record the installed commit and start automatic update notifications.</p>
    <?php endif; ?>
</section>

<section class="school-card">
    <h2><i class="fas fa-shield-alt"></i> How updates are applied</h2>
    <ul class="update-notes">
        <li><i class="fas fa-download"></i><span>The updater downloads the exact latest commit from <strong><?= htmlspecialchars((string)$check['repo'], ENT_QUOTES, 'UTF-8') ?></strong> (<?= htmlspecialchars((string)$check['branch'], ENT_QUOTES, 'UTF-8') ?>) over HTTPS.</span></li>
        <li><i class="fas fa-archive"></i><span><code>.env</code>, uploads, backups, logs, uploads and local configuration are never overwritten.</span></li>
        <li><i class="fas fa-undo"></i><span>Changed files are backed up under <code>logs/updates/backups/</code> before they are replaced; a failure triggers an automatic file rollback.</span></li>
        <li><i class="fas fa-database"></i><span>Bundled idempotent migrations in <code>database/migrations/</code> and seed data are applied, then the installed version is recorded.</span></li>
        <li><i class="fas fa-bell"></i><span>Admins see an update popup on admin pages when GitHub has newer commits. Update checks are cached for <?= htmlspecialchars(number_format((int)round(((int)$check['cache_ttl']) / 60)), ENT_QUOTES, 'UTF-8') ?> minutes to stay within GitHub's rate limits.</span></li>
        <li><i class="fas fa-key"></i><span>For a private repository, add <code>GITHUB_TOKEN</code> to <code>.env</code>. Public repositories need no token.</span></li>
    </ul>
    <p class="school-muted" style="margin-top:.8rem">Before updating a production school site, you may also run a manual database backup from <a href="backup.php">Backup &amp; Restore</a>. Database migrations are idempotent, but a backup is always good practice.</p>
</section>

<section class="school-card">
    <h2><i class="fas fa-history"></i> Update history</h2>
    <?php if ($history === []): ?>
        <div class="school-empty">No updates have been applied yet.</div>
    <?php else: ?>
        <div class="school-table-wrap">
            <table class="school-table update-history-table">
                <thead><tr><th>When</th><th>Status</th><th>From → To</th><th>Files</th><th>Details</th></tr></thead>
                <tbody>
                <?php foreach ($history as $entry): ?>
                    <?php $isSuccess = ((string)($entry['status'] ?? '') === 'success'); ?>
                    <tr>
                        <td><?= htmlspecialchars((string)($entry['time'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                        <td>
                            <?php if ($isSuccess): ?><span class="school-badge green">Success</span><?php else: ?><span class="school-badge red">Failed</span><?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars((string)($entry['from_short'] ?? 'unknown'), ENT_QUOTES, 'UTF-8') ?> → <?= htmlspecialchars((string)($entry['to_short'] ?? 'unknown'), ENT_QUOTES, 'UTF-8') ?></td>
                        <td>
                            <?php if ($isSuccess): ?>
                                <?= htmlspecialchars(number_format((int)($entry['files_updated'] ?? 0)), ENT_QUOTES, 'UTF-8') ?> updated<?php if ((int)($entry['files_deleted'] ?? 0) > 0): ?>, <?= htmlspecialchars(number_format((int)($entry['files_deleted'] ?? 0)), ENT_QUOTES, 'UTF-8') ?> removed<?php endif; ?>
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($isSuccess): ?>
                                <?php if ((string)($entry['message'] ?? '') !== ''): ?><div><?= htmlspecialchars((string)$entry['message'], ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
                                <?php if ((string)($entry['backup_path'] ?? '') !== ''): ?><div class="school-muted">Backup: <code><?= htmlspecialchars((string)$entry['backup_path'], ENT_QUOTES, 'UTF-8') ?></code></div><?php endif; ?>
                            <?php else: ?>
                                <div style="color:#b91c1c;"><?= htmlspecialchars((string)($entry['error'] ?? 'Update failed'), ENT_QUOTES, 'UTF-8') ?></div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
