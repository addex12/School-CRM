<?php
/**
 * School CRM — load the full showcase sample dataset from the command line.
 *
 * Usage:
 *   php scripts/seed_demo_data.php seed
 *   php scripts/seed_demo_data.php verify
 *   php scripts/seed_demo_data.php reset
 *   php scripts/seed_demo_data.php --help
 *
 * The loader is additive and idempotent: existing data is kept and re-running
 * only refreshes the generated demo rows. Set DB_HOST/DB_PORT/DB_NAME/DB_USER/
 * DB_PASS, DEMO_DATA_ENABLED, DEMO_DATABASE_NAME, and DEMO_DATA_PASSWORD
 * before running.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script must be run from the command line.\n");
}

$cliArgs = $_SERVER['argv'] ?? [];
$args = is_array($cliArgs) ? array_slice($cliArgs, 1) : [];

/**
 * Print command-line usage help for the sample-data loader.
 */
function demoSeedCliUsage(): void {
    fwrite(STDOUT, <<<TXT
School CRM sample-data loader

Usage:
  php scripts/seed_demo_data.php seed
  php scripts/seed_demo_data.php verify
  php scripts/seed_demo_data.php reset

Creates a full showcase school: 60 students (Grade 1–12), 12 teachers,
34 parents, 12 subjects with 3 terms of marks for every student, attendance,
fees, events, announcements, messages, tickets, surveys, feedback and logs.

Notes:
  - Seeding requires an explicit demo-only database opt-in and matching name.
  - Demo account passwords come from DEMO_DATA_PASSWORD and are never printed.
  - If a readable username (for example "abel") is already taken, a ".demo"
    suffix is used automatically; the Sample Data page lists actual usernames.
  - Set DB_* and DEMO_* environment variables or configure the demo site's .env.

TXT);
}

if (in_array('--help', $args, true) || in_array('-h', $args, true)) {
    demoSeedCliUsage();
    exit(0);
}
if (count($args) > 1 || !in_array($args[0] ?? 'seed', ['seed', 'verify', 'reset'], true)) {
    demoSeedCliUsage();
    fwrite(STDERR, "Unknown or invalid command.\n");
    exit(2);
}
$action = $args[0] ?? 'seed';

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/demo_data_engine.php';

try {
    demoDataAssertDemoEnvironment(db(), $action === 'seed');
} catch (Throwable $e) {
    fwrite(STDERR, 'Sample data operation refused: ' . $e->getMessage() . "\n");
    exit(1);
}

if ($action === 'verify') {
    foreach (demoDataCounts(db()) as $label => $count) {
        fwrite(STDOUT, str_pad($label . ':', 28) . (int)$count . "\n");
    }
    exit(0);
}
if ($action === 'reset') {
    try {
        $removed = demoDataReset(db());
        fwrite(STDOUT, "Removed {$removed} tracked demo records. Untracked data was left untouched.\n");
        exit(0);
    } catch (Throwable $e) {
        fwrite(STDERR, 'Sample data reset failed: ' . $e->getMessage() . "\n");
        exit(1);
    }
}

$startedAt = microtime(true);
try {
    $result = demoDataSeed(db());
} catch (Throwable $e) {
    fwrite(STDERR, 'Sample data could not be loaded: ' . $e->getMessage() . "\n");
    exit(1);
}
$elapsed = microtime(true) - $startedAt;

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

fwrite(STDOUT, "School CRM sample data loaded successfully.\n");
fwrite(STDOUT, 'Academic year: ' . $result['academic_year'] . "\n");
fwrite(STDOUT, 'Elapsed: ' . number_format($elapsed, 1) . "s\n\n");

fwrite(STDOUT, "Added this run:\n");
$anyCreated = false;
foreach ($result['inserted'] as $key => $value) {
    $label = $insertedLabels[$key] ?? ucfirst(str_replace('_', ' ', $key));
    if ((int)$value <= 0) {
        continue;
    }
    $anyCreated = true;
    fwrite(STDOUT, '  ' . str_pad($label . ':', 28) . (int)$value . "\n");
}
if (!$anyCreated) {
    fwrite(STDOUT, "  Nothing new — the demo data was already present.\n");
}

fwrite(STDOUT, "\nDataset totals:\n");
$totalLabels = [
    'students' => 'Demo students',
    'teachers' => 'Demo teachers',
    'parents' => 'Demo parents',
    'parent_links' => 'Parent–student links',
    'class_subjects' => 'Class subject assignments',
    'exams' => 'Exams',
    'exam_results' => 'Exam results',
    'attendance' => 'Attendance records',
    'fee_structures' => 'Fee structures',
    'fee_payments' => 'Fee payments',
];
foreach ($totalLabels as $key => $label) {
    if (isset($result['totals'][$key])) {
        fwrite(STDOUT, '  ' . str_pad($label . ':', 28) . (int)$result['totals'][$key] . "\n");
    }
}

$keyAccounts = demoDataKeyAccounts(db());
fwrite(STDOUT, "\nQuick sign-in accounts (password configured in the demo environment):\n");
$adminName = demoDataUserName(db(), (int)$result['admin_id']);
if ($adminName !== '') {
    fwrite(STDOUT, '  Admin:    ' . $adminName . ' (use your existing administrator account)' . "\n");
}
foreach ($keyAccounts as $account) {
    fwrite(STDOUT, '  ' . str_pad($account['role'] . ':', 9) . $account['username'] . ' — ' . $account['name'] . ' (' . $account['detail'] . ")\n");
}
fwrite(STDOUT, "\nPasswords are not printed or stored in plaintext.\n");
fwrite(STDOUT, "Full account list: Admin → Settings → Sample Data.\n");
