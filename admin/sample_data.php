<?php
/**
 * Admin → Settings → Sample Data.
 *
 * Loads a full showcase dataset (students, teachers, parents, subjects, marks,
 * attendance, fees and CRM content) through the shared demo-data engine.
 * Existing records are preserved and re-running is safe.
 */
require_once '../includes/auth.php';
requireAdmin();
require_once '../includes/config.php';
$pdo = db();
require_once '../includes/school_helpers.php';
require_once '../includes/demo_data_engine.php';

try {
    demoDataAssertDemoEnvironment($pdo);
} catch (Throwable $e) {
    http_response_code(404);
    exit('Sample data is unavailable outside the configured demo environment.');
}

$pageTitle = 'Sample Data';
$productionOverride = demoDataProductionOverrideEnabled();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'seed') {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $_SESSION['error'] = 'Your session expired. Please try again.';
        header('Location: sample_data.php');
        exit;
    }
    try {
        set_time_limit(300);
        $result = demoDataSeed($pdo, (int)($_SESSION['user_id'] ?? 0));
        $_SESSION['sample_data_result'] = [
            'academic_year' => $result['academic_year'],
            'inserted' => $result['inserted'],
            'notes' => $result['notes'],
        ];
        $_SESSION['success'] = 'Sample data loaded for ' . $result['academic_year'] . '.';
        schoolLogAction($pdo, 'Sample data loaded', 'Generated showcase demo dataset for ' . $result['academic_year']);
    } catch (Throwable $e) {
        $_SESSION['error'] = 'Sample data could not be loaded: ' . $e->getMessage();
    }
    header('Location: sample_data.php');
    exit;
}

$seedResult = null;
if (!empty($_SESSION['sample_data_result'])) {
    $seedResult = $_SESSION['sample_data_result'];
    unset($_SESSION['sample_data_result']);
}

$counts = demoDataCounts($pdo);
$credentials = demoDataCredentials($pdo);
$keyAccounts = demoDataKeyAccounts($pdo);
$plan = demoDataPlan();
$summaryLines = demoDataSummaryLines();
$demoAccountCount = count($credentials['students']) + count($credentials['teachers']) + count($credentials['parents']);
$csrfToken = generateCsrfToken();

$statCards = [
    ['label' => 'Students', 'value' => $counts['Students'], 'icon' => 'fa-user-graduate'],
    ['label' => 'Teachers', 'value' => $counts['Teachers'], 'icon' => 'fa-chalkboard-teacher'],
    ['label' => 'Parents', 'value' => $counts['Parents'], 'icon' => 'fa-user-friends'],
    ['label' => 'Classes', 'value' => $counts['Classes'], 'icon' => 'fa-columns'],
    ['label' => 'Subjects', 'value' => $counts['Subjects'], 'icon' => 'fa-book'],
    ['label' => 'Exams', 'value' => $counts['Exams'], 'icon' => 'fa-pen-alt'],
    ['label' => 'Exam results', 'value' => $counts['Exam results'], 'icon' => 'fa-award'],
    ['label' => 'Attendance records', 'value' => $counts['Attendance records'], 'icon' => 'fa-calendar-check'],
    ['label' => 'Fee payments', 'value' => $counts['Fee payments'], 'icon' => 'fa-money-bill-wave'],
    ['label' => 'Events', 'value' => $counts['Events'], 'icon' => 'fa-calendar-alt'],
    ['label' => 'Announcements', 'value' => $counts['Announcements'], 'icon' => 'fa-bullhorn'],
    ['label' => 'Messages', 'value' => $counts['Messages'], 'icon' => 'fa-envelope'],
    ['label' => 'Support tickets', 'value' => $counts['Support tickets'], 'icon' => 'fa-life-ring'],
    ['label' => 'Surveys', 'value' => $counts['Surveys'], 'icon' => 'fa-poll'],
    ['label' => 'Survey responses', 'value' => $counts['Survey responses'], 'icon' => 'fa-clipboard-check'],
    ['label' => 'Feedback entries', 'value' => $counts['Feedback entries'], 'icon' => 'fa-comment-dots'],
];

$insertedLabels = [
    'students' => 'Students',
    'teachers' => 'Teachers',
    'parents' => 'Parents',
    'parent_links' => 'Parent–student links',
    'class_subjects' => 'Class subject assignments',
    'exams' => 'Exams',
    'exam_results' => 'Exam results',
    'attendance' => 'Attendance records',
    'fee_structures' => 'Fee structures',
    'fee_payments' => 'Fee payments',
    'messages' => 'Messages',
    'announcements' => 'Announcements',
    'events' => 'Events',
    'notifications' => 'Notifications',
    'support_tickets' => 'Support tickets',
    'ticket_replies' => 'Ticket replies',
    'knowledge_base' => 'Knowledge base articles',
    'feedback' => 'Feedback entries',
    'templates' => 'Email templates',
    'surveys' => 'Surveys',
    'survey_fields' => 'Survey fields',
    'survey_responses' => 'Survey responses',
    'response_data' => 'Survey answer rows',
    'audit_logs' => 'Audit log rows',
    'system_logs' => 'System log rows',
    'activity_logs' => 'Activity log rows',
    'announcement_reads' => 'Announcement reads',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?> - Admin Panel</title>
<link rel="stylesheet" href="../assets/css/academic.css">
<style>
.sd-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: .65rem; }
.sd-stat { background: #fff; border: 1px solid #e5e7eb; border-radius: .6rem; padding: .7rem .8rem; box-shadow: 0 1px 4px rgba(15, 23, 42, .04); }
.sd-stat .sd-stat-label { color: #64748b; font-size: .78rem; display: flex; align-items: center; gap: .35rem; }
.sd-stat .sd-stat-value { font-size: 1.35rem; font-weight: 700; color: #0f172a; margin-top: .15rem; }
.sd-note { background: #fff8e6; border: 1px solid #f5d47a; color: #7a5200; border-radius: .55rem; padding: .75rem .9rem; font-size: .9rem; }
.sd-chip-row { display: flex; flex-wrap: wrap; gap: .4rem; }
.sd-chip { background: #eef2ff; color: #3730a3; border-radius: 999px; padding: .2rem .65rem; font-size: .82rem; font-weight: 600; }
.sd-account-scroll { max-height: 340px; overflow: auto; border: 1px solid #e5e7eb; border-radius: .5rem; }
.sd-account-scroll .school-table { margin: 0; }
.sd-filter { max-width: 320px; padding: .45rem .65rem; border: 1px solid #cbd5e1; border-radius: .45rem; font-size: .9rem; }
.sd-cred-card { border: 1px solid #e5e7eb; border-radius: .55rem; padding: .75rem .85rem; background: #f8fafc; }
.sd-cred-card .sd-cred-role { font-size: .72rem; text-transform: uppercase; letter-spacing: .04em; color: #64748b; }
.sd-cred-card .sd-cred-user { font-size: 1.05rem; font-weight: 700; color: #0f172a; margin: .1rem 0; }
.sd-cred-card .sd-cred-meta { font-size: .82rem; color: #475569; }
.sd-cred-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: .65rem; }
.sd-code { background: #0f172a; color: #e2e8f0; border-radius: .5rem; padding: .65rem .8rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .84rem; overflow-x: auto; }
details.sd-details { margin-top: .65rem; border: 1px solid #e5e7eb; border-radius: .5rem; padding: .55rem .7rem; background: #fff; }
details.sd-details summary { cursor: pointer; font-weight: 600; color: #1e293b; }
details.sd-details[open] summary { margin-bottom: .5rem; }
@media (max-width: 640px) { .sd-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
</head>
<body>
<?php include __DIR__ . '/includes/admin_sidebar.php'; ?>
<main class="adugna-admin-main school-main">
<?php include __DIR__ . '/includes/alerts.php'; ?>

<div class="school-page-head">
    <div>
        <h1><i class="fas fa-flask"></i> Sample Data</h1>
        <p>Load a complete demonstration school to showcase every module: students, teachers, parents, subjects, marks across terms, attendance, fees and CRM content.</p>
    </div>
    <form method="post" class="school-actions" onsubmit="return confirm('Add missing fictional records to the configured demo database or explicitly authorized production database?');">
        <input type="hidden" name="action" value="seed">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
        <button class="school-btn" type="submit"><i class="fas fa-bolt"></i> Add or complete sample data</button>
    </form>
</div>

<?php if ($seedResult !== null): ?>
<section class="school-card">
    <h2><i class="fas fa-circle-check"></i> Last load — <?= htmlspecialchars($seedResult['academic_year'], ENT_QUOTES, 'UTF-8') ?></h2>
    <?php
    $addedChips = [];
    foreach ($seedResult['inserted'] as $key => $value) {
        if ((int)$value <= 0) {
            continue;
        }
        $label = $insertedLabels[$key] ?? ucfirst(str_replace('_', ' ', $key));
        $addedChips[] = $label . ': ' . (int)$value;
    }
    ?>
    <?php if ($addedChips): ?>
        <p class="school-muted">Added this run:</p>
        <div class="sd-chip-row">
            <?php foreach ($addedChips as $chip): ?><span class="sd-chip"><?= htmlspecialchars($chip, ENT_QUOTES, 'UTF-8') ?></span><?php endforeach; ?>
        </div>
    <?php else: ?>
        <p class="school-muted">Nothing new was needed — the sample data is already present.</p>
    <?php endif; ?>
    <?php if (!empty($seedResult['notes'])): ?>
        <ul class="school-muted" style="margin:.7rem 0 0 1.1rem">
            <?php foreach ($seedResult['notes'] as $note): ?><li><?= htmlspecialchars($note, ENT_QUOTES, 'UTF-8') ?></li><?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
<?php endif; ?>

<section class="school-card">
    <h2><i class="fas fa-chart-simple"></i> Current data in the system</h2>
    <div class="sd-grid">
        <?php foreach ($statCards as $card): ?>
            <div class="sd-stat">
                <div class="sd-stat-label"><i class="fas <?= htmlspecialchars($card['icon'], ENT_QUOTES, 'UTF-8') ?>"></i> <?= htmlspecialchars($card['label'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="sd-stat-value"><?= (int)$card['value'] ?></div>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section class="school-split">
    <div class="school-card">
        <h2><i class="fas fa-list-check"></i> What gets loaded</h2>
        <ul style="margin:.2rem 0 .8rem 1.1rem; line-height: 1.65">
            <?php foreach ($summaryLines as $line): ?><li><?= htmlspecialchars($line, ENT_QUOTES, 'UTF-8') ?></li><?php endforeach; ?>
        </ul>
        <p class="school-muted">Dataset footprint: <?= (int)$plan['students'] ?> students (<?= (int)$plan['students_per_grade'] ?> per grade across <?= (int)$plan['grades'] ?> grades), <?= (int)$plan['teachers'] ?> teachers, <?= (int)$plan['parents'] ?> parents, <?= (int)$plan['subjects'] ?> subjects × <?= (int)$plan['terms'] ?> terms, <?= (int)$plan['exams'] ?> exams and <?= (int)$plan['exam_results'] ?> results.</p>
    </div>
    <div class="school-card">
        <h2><i class="fas fa-shield-halved"></i> Target safety</h2>
        <div class="sd-note">
            <strong>Use a separate demonstration database by default.</strong> Production loading also requires <code>DEMO_DATA_ALLOW_PRODUCTION=1</code> and the exact database-name match.
        </div>
        <?php if ($productionOverride): ?>
            <p class="school-muted" style="color:#b91c1c;font-weight:700">Production seeding override is enabled. Loading data will add fictional records to this configured database.</p>
        <?php endif; ?>
        <ul style="margin:.8rem 0 0 1.1rem; line-height: 1.65">
            <li>Demo accounts use emails ending in <code>@<?= htmlspecialchars(demoDataEmailDomain(), ENT_QUOTES, 'UTF-8') ?></code>.</li>
            <li>Demo accounts use the password configured only in the demo environment; this page never displays it.</li>
            <li>If a readable username (for example <code>abel</code>) is already taken, the loader automatically adds a <code>.demo</code> suffix.</li>
            <li>Existing teacher assignments and fee structures for the same academic year and term are kept; demo teachers fill only unassigned class/subject slots.</li>
            <li>The demo academic year is chosen to include today, so report cards and attendance line up immediately.</li>
            <li>The CLI reset removes only records registered in the demo manifest; untracked records are not targeted.</li>
        </ul>
    </div>
</section>

<section class="school-card">
    <h2><i class="fas fa-key"></i> Demo sign-in accounts</h2>
    <?php if ($demoAccountCount === 0): ?>
        <div class="school-empty">No demo accounts have been loaded yet. Click <strong>Load full sample data</strong> above to create them.</div>
    <?php else: ?>
        <p class="school-muted">Use these accounts to demonstrate each role. Demo account passwords come from the demo environment configuration and are never displayed here.</p>
        <div class="sd-cred-grid" style="margin-top:.7rem">
            <?php foreach ($keyAccounts as $account): ?>
                <div class="sd-cred-card">
                    <div class="sd-cred-role"><?= htmlspecialchars($account['role'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="sd-cred-user"><?= htmlspecialchars($account['username'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="sd-cred-meta"><?= htmlspecialchars($account['name'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($account['detail'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="sd-cred-meta"><i class="fas fa-lock"></i> Demo-only password configured</div>
                </div>
            <?php endforeach; ?>
        </div>

        <div style="margin-top:1rem">
            <label for="sdAccountFilter" class="school-muted" style="display:block;margin-bottom:.35rem">Search demo accounts (<?= (int)$demoAccountCount ?> total)</label>
            <input type="search" id="sdAccountFilter" class="sd-filter" placeholder="Type a name, username, email or role…" autocomplete="off">
        </div>

        <?php
        $groups = [
            'students' => ['label' => 'Students', 'count' => count($credentials['students'])],
            'teachers' => ['label' => 'Teachers', 'count' => count($credentials['teachers'])],
            'parents' => ['label' => 'Parents & guardians', 'count' => count($credentials['parents'])],
        ];
        ?>
        <?php foreach ($groups as $groupKey => $groupMeta): ?>
            <details class="sd-details"<?= $groupKey === 'teachers' ? ' open' : '' ?>>
                <summary><?= htmlspecialchars($groupMeta['label'], ENT_QUOTES, 'UTF-8') ?> (<?= (int)$groupMeta['count'] ?>)</summary>
                <?php if (!$credentials[$groupKey]): ?>
                    <div class="school-empty">No demo <?= htmlspecialchars(strtolower($groupMeta['label']), ENT_QUOTES, 'UTF-8') ?> yet.</div>
                <?php else: ?>
                    <div class="sd-account-scroll">
                        <table class="school-table">
                            <thead><tr><th>Username</th><th>Name</th><th>Email</th><th>Password</th></tr></thead>
                            <tbody>
                            <?php foreach ($credentials[$groupKey] as $account): ?>
                                <tr class="sd-account-row" data-search="<?= htmlspecialchars(strtolower($account['username'] . ' ' . $account['name'] . ' ' . $account['email'] . ' ' . $groupMeta['label']), ENT_QUOTES, 'UTF-8') ?>">
                                    <td><strong><?= htmlspecialchars($account['username'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><?= htmlspecialchars($account['name'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($account['email'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>Configured in demo environment</td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </details>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<section class="school-card">
    <h2><i class="fas fa-terminal"></i> Command-line alternative</h2>
    <p class="school-muted">Prefer SSH/terminal? Run the bundled CLI loader with the site's database credentials (or existing <code>.env</code>):</p>
    <div class="sd-code">php scripts/seed_demo_data.php seed</div>
    <p class="school-muted" style="margin-top:.6rem">Use <code>php scripts/seed_demo_data.php verify</code> to check counts and <code>php scripts/seed_demo_data.php reset</code> to remove tracked demo records. See <code>DEPLOYMENT.md</code> for the separate-database setup.</p>
</section>

</main>
<script>
(function () {
    var input = document.getElementById('sdAccountFilter');
    if (!input) { return; }
    input.addEventListener('input', function () {
        var term = input.value.trim().toLowerCase();
        var rows = document.querySelectorAll('.sd-account-row');
        rows.forEach(function (row) {
            var haystack = (row.getAttribute('data-search') || '').toLowerCase();
            row.style.display = term === '' || haystack.indexOf(term) !== -1 ? '' : 'none';
        });
    });
})();
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
