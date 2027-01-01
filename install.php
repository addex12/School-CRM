<?php
/**
 * One-time web installer for School CRM.
 *
 * Visit /install.php after uploading the app and creating an empty MySQL
 * database. The installer checks requirements, imports the schema, creates
 * the first administrator, writes a private .env file and then locks itself.
 */
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

define('SCHOOL_SETUP_ENGINE', true);
require_once __DIR__ . '/includes/setup_engine.php';

$root = __DIR__;
$existingEnv = schoolSetupReadEnv($root);
$alreadyInstalled = schoolSetupIsLocked($root) || (($existingEnv['APP_INSTALLED'] ?? '0') === '1');
$checks = schoolSetupRequirements($root);
$requirementsOk = schoolSetupRequirementsPassed($checks);
$errors = [];
$success = null;
$values = [
    'db_host' => (string)($existingEnv['DB_HOST'] ?? 'localhost'),
    'db_port' => (string)($existingEnv['DB_PORT'] ?? '3306'),
    'db_name' => (string)($existingEnv['DB_NAME'] ?? ''),
    'db_user' => (string)($existingEnv['DB_USER'] ?? ''),
    'db_pass' => '',
    'base_url' => (string)($existingEnv['BASE_URL'] ?? schoolSetupDetectBaseUrl()),
    'admin_username' => 'admin',
    'admin_email' => '',
];
$csrfToken = '';
$hasExistingEnv = is_file($root . '/.env');

if (!$alreadyInstalled) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['school_setup_csrf']) || !is_string($_SESSION['school_setup_csrf'])) {
        $_SESSION['school_setup_csrf'] = bin2hex(random_bytes(32));
    }
    $csrfToken = $_SESSION['school_setup_csrf'];
}

if (!$alreadyInstalled && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        $errors[] = 'Your setup session expired. Refresh the page and try again.';
    }

    $db = [
        'db_host' => trim((string)($_POST['db_host'] ?? '')),
        'db_port' => trim((string)($_POST['db_port'] ?? '3306')),
        'db_name' => trim((string)($_POST['db_name'] ?? '')),
        'db_user' => trim((string)($_POST['db_user'] ?? '')),
        'db_pass' => (string)($_POST['db_pass'] ?? ''),
    ];
    $adminUsername = trim((string)($_POST['admin_username'] ?? ''));
    $adminEmail = trim((string)($_POST['admin_email'] ?? ''));
    $adminPassword = (string)($_POST['admin_password'] ?? '');
    $adminPasswordConfirm = (string)($_POST['admin_password_confirm'] ?? '');
    $baseUrlInput = trim((string)($_POST['base_url'] ?? ''));

    $values = [
        'db_host' => $db['db_host'],
        'db_port' => $db['db_port'],
        'db_name' => $db['db_name'],
        'db_user' => $db['db_user'],
        'db_pass' => '',
        'base_url' => $baseUrlInput,
        'admin_username' => $adminUsername,
        'admin_email' => $adminEmail,
    ];

    if (!$requirementsOk) {
        $errors[] = 'Fix the failed requirements below before continuing.';
    }
    foreach (schoolSetupValidateDb($db) as $message) {
        $errors[] = $message;
    }
    foreach (schoolSetupValidateAdmin($adminUsername, $adminEmail, $adminPassword) as $message) {
        $errors[] = $message;
    }
    if ($adminPassword !== $adminPasswordConfirm) {
        $errors[] = 'The administrator passwords do not match.';
    }
    if ($baseUrlInput !== '' && (!filter_var($baseUrlInput, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $baseUrlInput))) {
        $errors[] = 'Site URL must be a valid address starting with http:// or https://.';
    }

    if ($errors === []) {
        try {
            $pdo = schoolSetupConnect($db);
            if (schoolSetupSchemaInstalled($pdo)) {
                throw new RuntimeException('This database already contains a School CRM installation. For security, web setup only runs on an empty database. Use the CLI setup script to reconfigure an existing site.');
            }
            $directoryErrors = schoolSetupEnsureDirectories($root);
            if ($directoryErrors !== []) {
                throw new RuntimeException(implode(' ', $directoryErrors));
            }
            $schemaInfo = schoolSetupInstallDatabase($pdo, $root);
            $adminInfo = schoolSetupCreateAdmin($pdo, $adminUsername, $adminEmail, $adminPassword);
            $baseUrl = $baseUrlInput !== '' ? rtrim($baseUrlInput, '/') : rtrim(schoolSetupDetectBaseUrl(), '/');
            $envPath = schoolSetupWriteEnv($root, [
                'APP_ENV' => 'production',
                'APP_DEBUG' => '0',
                'BASE_URL' => $baseUrl,
                'DB_HOST' => $db['db_host'],
                'DB_PORT' => $db['db_port'] !== '' ? $db['db_port'] : '3306',
                'DB_NAME' => $db['db_name'],
                'DB_USER' => $db['db_user'],
                'DB_PASS' => $db['db_pass'],
                'APP_INSTALLED' => '1',
            ]);
            schoolSetupCreateLock($root);
            $success = [
                'admin_username' => $adminUsername,
                'admin_action' => $adminInfo['action'],
                'schema' => $schemaInfo,
                'base_url' => $baseUrl,
                'env_path' => $envPath,
            ];
        } catch (Throwable $e) {
            error_log('School CRM setup failed: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
            $errors[] = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>School CRM — Setup</title>
    <style>
        :root { --ink:#0f172a; --muted:#64748b; --line:#e2e8f0; --brand:#0f766e; --brand-2:#1e3a8a; --ok:#16a34a; --bad:#dc2626; --warn:#b45309; }
        * { box-sizing: border-box; }
        body { margin:0; font-family: Inter, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color:var(--ink); background:#f1f5f9; }
        .top { background:linear-gradient(90deg, var(--brand-2), var(--brand)); color:#fff; padding:18px 24px; }
        .top h1 { margin:0; font-size:20px; letter-spacing:.2px; }
        .top p { margin:4px 0 0; opacity:.85; font-size:13px; }
        .wrap { max-width:920px; margin:28px auto 60px; padding:0 18px; }
        .card { background:#fff; border:1px solid var(--line); border-radius:14px; padding:22px; box-shadow:0 2px 14px rgba(15,23,42,.05); margin-bottom:18px; }
        .card h2 { margin:0 0 6px; font-size:17px; }
        .muted { color:var(--muted); font-size:13px; }
        .grid { display:grid; grid-template-columns:1fr 1fr; gap:14px; }
        .field { display:flex; flex-direction:column; gap:5px; }
        .field.full { grid-column:1 / -1; }
        label { font-size:13px; font-weight:600; }
        input { width:100%; padding:10px 11px; border:1px solid #cbd5e1; border-radius:8px; font-size:14px; background:#fff; }
        input:focus { outline:2px solid rgba(15,118,110,.25); border-color:var(--brand); }
        .hint { font-size:12px; color:var(--muted); }
        .btn { display:inline-block; border:0; border-radius:9px; padding:11px 18px; font-size:14px; font-weight:700; cursor:pointer; background:var(--brand); color:#fff; text-decoration:none; }
        .btn[disabled] { background:#94a3b8; cursor:not-allowed; }
        .btn.secondary { background:#fff; color:var(--ink); border:1px solid #cbd5e1; }
        .alert { border-radius:9px; padding:11px 13px; margin:0 0 12px; font-size:13px; }
        .alert.error { background:#fef2f2; border:1px solid #fecaca; color:#991b1b; }
        .alert.ok { background:#f0fdf4; border:1px solid #bbf7d0; color:#166534; }
        .alert.warn { background:#fffbeb; border:1px solid #fde68a; color:#92400e; }
        ul.checks { list-style:none; margin:0; padding:0; display:grid; gap:7px; }
        ul.checks li { display:flex; justify-content:space-between; gap:10px; padding:7px 9px; border:1px solid var(--line); border-radius:8px; font-size:13px; }
        .pill { font-size:11px; font-weight:700; border-radius:999px; padding:2px 8px; white-space:nowrap; }
        .pill.ok { background:#dcfce7; color:#166534; }
        .pill.bad { background:#fee2e2; color:#991b1b; }
        .pill.warn { background:#fef3c7; color:#92400e; }
        .step { font-size:12px; font-weight:700; color:var(--brand); text-transform:uppercase; letter-spacing:.07em; margin-bottom:4px; }
        code { background:#f1f5f9; border-radius:5px; padding:1px 5px; font-size:12.5px; }
        .actions { display:flex; gap:10px; flex-wrap:wrap; margin-top:14px; }
        @media (max-width:700px) { .grid { grid-template-columns:1fr; } }
    </style>
</head>
<body>
<header class="top">
    <h1>School CRM — Setup</h1>
    <p>One-page installer for subdomain hosting (PHP 8.2+ and MySQL/MariaDB).</p>
</header>
<main class="wrap">
<?php if ($alreadyInstalled): ?>
    <section class="card">
        <div class="step">Installer locked</div>
        <h2>School CRM is already installed</h2>
        <p class="muted">The one-time installer has been locked to protect your site. If you need to reconfigure the database or reset the administrator, use the CLI setup script from your hosting terminal or edit <code>.env</code> directly.</p>
        <div class="actions">
            <a class="btn" href="login.php">Go to login</a>
        </div>
    </section>
<?php elseif ($success !== null): ?>
    <section class="card">
        <div class="step">Setup complete</div>
        <h2>Your School CRM is ready</h2>
        <div class="alert ok">The database was prepared, the administrator account was saved, and the one-time installer is now locked.</div>
        <ul class="checks">
            <li><span>Administrator account</span><span class="pill ok"><?= htmlspecialchars($success['admin_action'], ENT_QUOTES, 'UTF-8') ?></span></li>
            <li><span>Admin username</span><span><?= htmlspecialchars($success['admin_username'], ENT_QUOTES, 'UTF-8') ?></span></li>
            <li><span>Database</span><span class="pill ok"><?php if ($success['schema']['imported_schema']): ?>Imported<?php else: ?>Upgraded<?php endif; ?></span></li>
            <li><span>Private configuration</span><span class="pill ok">.env written</span></li>
            <li><span>Public URL</span><span><?= htmlspecialchars($success['base_url'], ENT_QUOTES, 'UTF-8') ?></span></li>
        </ul>
        <div class="actions">
            <a class="btn" href="login.php">Sign in as administrator</a>
        </div>
        <p class="muted" style="margin-top:14px">Security checklist: keep <code>.env</code> private, confirm <code>https://your-subdomain/.env</code> returns 403, and optionally delete <code>install.php</code> after setup. The installer is already locked by <code>.install.lock</code>.</p>
    </section>
<?php else: ?>
    <section class="card">
        <div class="step">Step 1 — Server requirements</div>
        <h2>Check your hosting environment</h2>
        <?php if ($requirementsOk): ?>
            <div class="alert ok">Required checks passed. Optional warnings can be ignored for basic hosting but may limit PDF, backup or upload features.</div>
        <?php else: ?>
            <div class="alert error">One or more required checks failed. Fix them before running setup.</div>
        <?php endif; ?>
        <ul class="checks">
            <?php foreach ($checks as $check): ?>
                <li>
                    <span><?= htmlspecialchars($check['label'], ENT_QUOTES, 'UTF-8') ?> <span class="muted">— <?= htmlspecialchars($check['detail'], ENT_QUOTES, 'UTF-8') ?></span></span>
                    <?php if ($check['ok']): ?>
                        <span class="pill ok">Ready</span>
                    <?php elseif ($check['required']): ?>
                        <span class="pill bad">Required</span>
                    <?php else: ?>
                        <span class="pill warn">Optional</span>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>

    <section class="card">
        <div class="step">Step 2 — Database and administrator</div>
        <h2>Configure School CRM</h2>
        <p class="muted">Create an <strong>empty</strong> database and a database user in cPanel (or your hosting panel) first, then enter the same details here. The installer creates the tables, imports starter data and creates your admin login.</p>
        <?php if ($hasExistingEnv): ?>
            <div class="alert warn">An existing <code>.env</code> file was found. Values below were pre-filled where possible; submitting this form will replace that file.</div>
        <?php endif; ?>
        <?php if ($errors !== []): ?>
            <div class="alert error">
                <strong>Please fix the following:</strong>
                <ul style="margin:6px 0 0 18px; padding:0;">
                    <?php foreach ($errors as $error): ?>
                        <li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <form method="POST" action="install.php" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <div class="grid">
                <div class="field">
                    <label for="db_host">Database host</label>
                    <input id="db_host" name="db_host" value="<?= htmlspecialchars($values['db_host'], ENT_QUOTES, 'UTF-8') ?>" placeholder="localhost" required>
                </div>
                <div class="field">
                    <label for="db_port">Database port</label>
                    <input id="db_port" name="db_port" value="<?= htmlspecialchars($values['db_port'], ENT_QUOTES, 'UTF-8') ?>" placeholder="3306" inputmode="numeric">
                </div>
                <div class="field">
                    <label for="db_name">Database name</label>
                    <input id="db_name" name="db_name" value="<?= htmlspecialchars($values['db_name'], ENT_QUOTES, 'UTF-8') ?>" placeholder="cpaneluser_schoolcrm" required>
                    <span class="hint">Use the full database name shown in cPanel.</span>
                </div>
                <div class="field">
                    <label for="db_user">Database user</label>
                    <input id="db_user" name="db_user" value="<?= htmlspecialchars($values['db_user'], ENT_QUOTES, 'UTF-8') ?>" placeholder="cpaneluser_schoolcrm" required>
                </div>
                <div class="field full">
                    <label for="db_pass">Database password</label>
                    <input id="db_pass" name="db_pass" type="password" value="" placeholder="Database password" autocomplete="new-password">
                </div>
                <div class="field full">
                    <label for="base_url">Site URL (optional)</label>
                    <input id="base_url" name="base_url" value="<?= htmlspecialchars($values['base_url'], ENT_QUOTES, 'UTF-8') ?>" placeholder="https://schoolcrm.example.com/">
                    <span class="hint">Leave as shown for a subdomain at the document root. Set this explicitly if you host in a subfolder or behind a proxy.</span>
                </div>
                <div class="field">
                    <label for="admin_username">Admin username</label>
                    <input id="admin_username" name="admin_username" value="<?= htmlspecialchars($values['admin_username'], ENT_QUOTES, 'UTF-8') ?>" required>
                </div>
                <div class="field">
                    <label for="admin_email">Admin email</label>
                    <input id="admin_email" name="admin_email" type="email" value="<?= htmlspecialchars($values['admin_email'], ENT_QUOTES, 'UTF-8') ?>" placeholder="admin@yourschool.org" required>
                </div>
                <div class="field">
                    <label for="admin_password">Admin password</label>
                    <input id="admin_password" name="admin_password" type="password" minlength="8" required autocomplete="new-password">
                    <span class="hint">At least 8 characters; use a strong unique password.</span>
                </div>
                <div class="field">
                    <label for="admin_password_confirm">Confirm password</label>
                    <input id="admin_password_confirm" name="admin_password_confirm" type="password" minlength="8" required autocomplete="new-password">
                </div>
            </div>
            <div class="actions">
                <button class="btn" type="submit"<?php if (!$requirementsOk): ?> disabled<?php endif; ?>>Install School CRM</button>
                <a class="btn secondary" href="login.php">Cancel</a>
            </div>
            <p class="hint" style="margin-top:12px">The installer writes <code>.env</code> and <code>.install.lock</code> inside the application folder. After success, this page refuses to run again.</p>
        </form>
    </section>
<?php endif; ?>
</main>
</body>
</html>
