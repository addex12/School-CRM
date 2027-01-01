<?php
/**
 * Database integration checks for the full showcase sample-data loader.
 *
 * Requires a configured School CRM database (DB_* environment variables or
 * the site's .env) with an administrator account. Run with:
 *
 *   DEMO_DATA_ENABLED=1 DEMO_DATABASE_NAME=school_crm_demo \
 *   DEMO_DATA_PASSWORD='unique demo password at least 16 characters' \
 *   DB_HOST=127.0.0.1 DB_PORT=3306 DB_NAME=school_crm_demo DB_USER=... DB_PASS=... \
 *   php tests/demo_data_db_test.php
 *
 * The test seeds the demo dataset twice, verifies volumes/relationships and
 * report-card access, then proves reset removes tracked rows but leaves an
 * unrelated sentinel notification untouched. Use only a disposable demo DB.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This test must be run from the command line.\n");
}

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/school_helpers.php';
require_once dirname(__DIR__) . '/includes/report_card_helpers.php';
require_once dirname(__DIR__) . '/includes/demo_data_engine.php';

/**
 * Look up a user id by email address.
 *
 * @param PDO $pdo Shared database connection.
 * @param string $email Email address.
 * @return int User id, or 0 when missing.
 */
function demoDbTestUserId(PDO $pdo, string $email): int {
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    return (int)($stmt->fetchColumn() ?: 0);
}

/**
 * Look up a student id by the student account's email address.
 *
 * @param PDO $pdo Shared database connection.
 * @param string $email Email address.
 * @return int Student id, or 0 when missing.
 */
function demoDbTestStudentId(PDO $pdo, string $email): int {
    $stmt = $pdo->prepare('SELECT s.id FROM students s JOIN users u ON u.id = s.user_id WHERE u.email = ? LIMIT 1');
    $stmt->execute([$email]);
    return (int)($stmt->fetchColumn() ?: 0);
}

$pdo = db();
$adminId = demoDataAdminId($pdo);
if ($adminId === 0) {
    fwrite(STDERR, "No administrator account found. Run scripts/setup.php or scripts/create_admin.php first.\n");
    exit(1);
}

$previousCurrentYearIds = array_map(
    'intval',
    $pdo->query('SELECT id FROM academic_years WHERE is_current = 1 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)
);
$first = demoDataSeed($pdo, $adminId);
$second = demoDataSeed($pdo, $adminId);
$year = $first['academic_year'];
$domain = demoDataEmailDomain();
$pattern = demoDataDemoEmailPattern();
$checks = [];
$configuredSubjectCount = demoDataScalar($pdo, 'SELECT COUNT(*) FROM subjects', []);
$expectedExamCount = 12 * $configuredSubjectCount * 3;
$expectedResultCount = 60 * $configuredSubjectCount * 3;
$today = date('Y-m-d');
$yearRowStmt = $pdo->prepare('SELECT start_date, end_date FROM academic_years WHERE name = ? LIMIT 1');
$yearRowStmt->execute([$year]);
$yearRow = $yearRowStmt->fetch(PDO::FETCH_ASSOC) ?: ['start_date' => '', 'end_date' => ''];
$yearStart = $yearRow['start_date'] ?? '';
$yearEnd = $yearRow['end_date'] ?? '';
$attendanceDays = $yearStart !== '' && $yearEnd !== ''
    ? count(demoDataSchoolDays($yearStart, $today < $yearEnd ? $today : $yearEnd, (int)demoDataPlan()['attendance_days']))
    : 0;

$checks['first run seeds 60 students, a teacher per subject and 34 parents'] = $first['totals']['students'] === 60
    && $first['totals']['teachers'] === $configuredSubjectCount
    && $first['totals']['parents'] === 34;
$checks['first run creates 87 parent-student links'] = $first['totals']['parent_links'] === 87;
$checks['first run creates exams and results for every configured subject'] = $configuredSubjectCount >= 12
    && $first['totals']['exams'] >= $expectedExamCount
    && $first['totals']['exam_results'] >= $expectedResultCount;
$checks['first run creates attendance rows and fee payments'] = $first['totals']['attendance_planned'] === 60 * $attendanceDays
    && $attendanceDays >= 1
    && $first['totals']['fee_payments_planned'] > 50;
$checks['academic year matches the generated year'] = $year !== '' && $first['totals']['exams'] >= 432;

$gradeRows = $pdo->prepare('SELECT c.class_name, COUNT(*) AS total FROM students s JOIN users u ON u.id = s.user_id JOIN classes c ON c.id = s.class_id WHERE u.email LIKE ? GROUP BY c.id ORDER BY c.id');
$gradeRows->execute([$pattern]);
$gradeCounts = $gradeRows->fetchAll(PDO::FETCH_KEY_PAIR);
$checks['five students are placed in each grade 1-12'] = count($gradeCounts) === 12
    && count(array_filter($gradeCounts, function ($count) { return (int)$count === 5; })) === 12;
$checks['all 28 class sections are populated'] = demoDataScalar($pdo, 'SELECT COUNT(DISTINCT s.section_id) FROM students s JOIN users u ON u.id = s.user_id WHERE u.email LIKE ?', [$pattern]) === 28;

$checks['every student has results for every configured subject and term'] = true;
$studentIdsStmt = $pdo->prepare('SELECT s.id FROM students s JOIN users u ON u.id = s.user_id WHERE u.email LIKE ?');
$studentIdsStmt->execute([$pattern]);
$demoStudentIds = array_map('intval', $studentIdsStmt->fetchAll(PDO::FETCH_COLUMN));
$resultsPerStudent = [];
$subjectsPerStudent = [];
$attendancePerStudent = [];
$termsPerStudent = [];
$resultStmt = $pdo->prepare('SELECT COUNT(*) AS total, COUNT(DISTINCT e.subject_id) AS subjects, COUNT(DISTINCT e.term) AS terms FROM exam_results er JOIN exams e ON e.id = er.exam_id WHERE er.student_id = ? AND e.academic_year = ?');
$attStmt = $pdo->prepare('SELECT COUNT(*) FROM attendance WHERE student_id = ?');
foreach ($demoStudentIds as $studentId) {
    $resultStmt->execute([$studentId, $year]);
    $row = $resultStmt->fetch(PDO::FETCH_ASSOC);
    $resultsPerStudent[] = (int)$row['total'];
    $subjectsPerStudent[] = (int)$row['subjects'];
    $termsPerStudent[] = (int)$row['terms'];
    $attStmt->execute([$studentId]);
    $attendancePerStudent[] = (int)$attStmt->fetchColumn();
}
$checks['every student has results for every configured subject and term'] = count($demoStudentIds) === 60
    && count(array_filter($resultsPerStudent, function ($n) use ($configuredSubjectCount) { return $n === $configuredSubjectCount * 3; })) === 60
    && count(array_filter($subjectsPerStudent, function ($n) use ($configuredSubjectCount) { return $n === $configuredSubjectCount; })) === 60
    && count(array_filter($termsPerStudent, function ($n) { return $n === 3; })) === 60;
$checks['every student has attendance for each elapsed school day'] = count($attendancePerStudent) === 60
    && count(array_filter($attendancePerStudent, function ($n) use ($attendanceDays) { return $n === $attendanceDays; })) === 60;
$checks['attendance includes only valid statuses'] = demoDataScalar($pdo, "SELECT COUNT(*) FROM attendance WHERE status NOT IN ('present', 'late', 'excused', 'absent')", []) === 0;
if ($attendanceDays >= 20) {
    $checks['attendance includes all four statuses'] = demoDataScalar($pdo, 'SELECT COUNT(DISTINCT status) FROM attendance WHERE student_id IN (SELECT s.id FROM students s JOIN users u ON u.id = s.user_id WHERE u.email LIKE ?)', [$pattern]) === 4;
}
$checks['attendance dates fall inside the academic year and not in the future'] = $yearStart !== ''
    && $yearEnd !== ''
    && demoDataScalar($pdo, 'SELECT COUNT(*) FROM attendance a JOIN students s ON s.id = a.student_id JOIN users u ON u.id = s.user_id WHERE u.email LIKE ? AND (a.attendance_date < ? OR a.attendance_date > ?)', [$pattern, $yearStart, $yearEnd]) === 0;

$checks['every student has at least one linked parent'] = demoDataScalar($pdo, 'SELECT COUNT(*) FROM students s JOIN users u ON u.id = s.user_id WHERE u.email LIKE ? AND NOT EXISTS (SELECT 1 FROM student_parents sp WHERE sp.student_id = s.id)', [$pattern]) === 0;
$checks['27 students belong to two-parent households'] = demoDataScalar($pdo, 'SELECT COUNT(*) FROM (SELECT sp.student_id FROM student_parents sp JOIN students s ON s.id = sp.student_id JOIN users u ON u.id = s.user_id WHERE u.email LIKE ? GROUP BY sp.student_id HAVING COUNT(*) = 2) t', [$pattern]) === 27;
$checks['parent1 has three children'] = demoDataScalar($pdo, 'SELECT COUNT(*) FROM student_parents sp JOIN parents p ON p.id = sp.parent_id JOIN users u ON u.id = p.user_id WHERE u.email = ?', ['parent1@' . $domain]) === 3;

$checks['every subject is assigned to every class'] = demoDataScalar($pdo, 'SELECT COUNT(*) FROM class_subjects WHERE academic_year = ?', [$year]) === 12 * $configuredSubjectCount
    && demoDataScalar($pdo, 'SELECT COUNT(DISTINCT subject_id) FROM class_subjects WHERE academic_year = ?', [$year]) === $configuredSubjectCount;
$checks['every subject teacher is assigned across all grades'] = demoDataScalar($pdo, 'SELECT COUNT(*) FROM (SELECT teacher_id, COUNT(DISTINCT class_id) n FROM class_subjects WHERE academic_year = ? GROUP BY teacher_id HAVING n = 12) t', [$year]) === $configuredSubjectCount;

$checks['fee structures exist for every class'] = demoDataScalar($pdo, 'SELECT COUNT(*) FROM fee_structures WHERE academic_year = ?', [$year]) === 60
    && demoDataScalar($pdo, 'SELECT COUNT(DISTINCT class_id) FROM fee_structures WHERE academic_year = ?', [$year]) === 12;
$students = schoolStudents($pdo);
$zeroBalances = 0;
$positiveBalances = 0;
foreach ($students as $studentRow) {
    $summary = schoolFeeSummary($pdo, (int)$studentRow['student_id'], $year);
    if (abs((float)$summary['balance']) < 0.01) {
        $zeroBalances++;
    } else {
        $positiveBalances++;
    }
}
$checks['fee balances include outstanding students'] = $positiveBalances > 0;
$allFeesPayable = demoDataScalar($pdo, 'SELECT COUNT(*) FROM fee_structures WHERE academic_year = ? AND (due_date IS NULL OR due_date > ?)', [$year, demoDataDateAfter($today, 45)]) === 0;
if ($allFeesPayable) {
    $checks['fully paid students exist once all fees are due'] = $zeroBalances > 0;
}

$credentials = demoDataCredentials($pdo);
$checks['credential list contains all generated accounts'] = count($credentials['students']) === 60
    && count($credentials['teachers']) === $configuredSubjectCount
    && count($credentials['parents']) === 34;
$checks['quick sign-in accounts are available'] = count(demoDataKeyAccounts($pdo)) >= 5;
$expectedDemoAccounts = 94 + $configuredSubjectCount;
$checks['demo accounts all use the reserved email domain'] = demoDataScalar($pdo, 'SELECT COUNT(*) FROM users WHERE email LIKE ?', [$pattern]) === $expectedDemoAccounts;

$parentUserId = demoDbTestUserId($pdo, 'parent1@' . $domain);
$teacherUserId = demoDbTestUserId($pdo, 'teacher1@' . $domain);
$studentUserId = demoDbTestUserId($pdo, 'student1@' . $domain);
$student41Email = 'student41@' . $domain;
$student41Id = demoDbTestStudentId($pdo, $student41Email);
$student41UserId = demoDbTestUserId($pdo, $student41Email);
$parentChildren = reportCardAccessibleStudents($pdo, 3, $parentUserId);
$teacherStudents = reportCardAccessibleStudents($pdo, 2, $teacherUserId);
$studentSelf = reportCardAccessibleStudents($pdo, 4, $studentUserId);
$teacherClassIds = reportCardTeacherClassIds($pdo, $teacherUserId);
$checks['parent portal sees the three linked children'] = count($parentChildren) === 3;
$checks['teacher portal sees all 60 students in the 12 assigned classes'] = count($teacherStudents) === 60 && count($teacherClassIds) === 12;
$checks['student portal sees only their own profile'] = count($studentSelf) === 1
    && (int)($studentSelf[0]['student_id'] ?? 0) === demoDbTestStudentId($pdo, 'student1@' . $domain);

$report = $student41Id > 0 ? reportCardBuild($pdo, $student41Id, $year, '') : null;
$termReport = $student41Id > 0 ? reportCardBuild($pdo, $student41Id, $year, 'Term 2') : null;
$reportOk = is_array($report)
    && count($report['subjects']) === $configuredSubjectCount
    && count($report['results']) === $configuredSubjectCount * 3
    && (int)$report['ranking']['class_size'] === 5
    && (int)$report['ranking']['rank'] >= 1
    && (int)$report['ranking']['rank'] <= 5
    && (int)$report['attendance']['records'] === $attendanceDays
    && $report['trend']['direction'] !== ''
    && $report['overall_average'] !== null
    && $report['overall_average'] >= 28.0
    && $report['overall_average'] <= 99.0
    && count($report['charts']['subjects']['labels'] ?? []) === $configuredSubjectCount
    && count($report['charts']['progress']['labels'] ?? []) === $configuredSubjectCount * 3
    && !empty($report['analysis']['insights']);
$checks['report card for a demo student is rich and complete'] = $reportOk;
$checks['term-filtered report card has one result per configured subject'] = is_array($termReport) && count($termReport['subjects']) === $configuredSubjectCount
    && count($termReport['results']) === $configuredSubjectCount;
$parentCanSeeStudent41 = false;
foreach ($parentChildren as $child) {
    $parentCanSeeStudent41 = $parentCanSeeStudent41 || (int)$child['student_id'] === $student41Id;
}
$teacherCanSeeStudent41 = false;
foreach ($teacherStudents as $studentRow) {
    $teacherCanSeeStudent41 = $teacherCanSeeStudent41 || (int)$studentRow['student_id'] === $student41Id;
}
$checks['parent and teacher can access the Grade 9 demo child report card'] = $parentCanSeeStudent41 && $teacherCanSeeStudent41;
$checks['student can access their own report card data'] = $student41UserId > 0 && $student41Id > 0
    && reportCardResults($pdo, $student41Id, $year, '') !== [];

$feedbackCreated = false;
try {
    $feedbackInsert = $pdo->prepare('INSERT INTO feedback (user_id, subject, message, rating, created_at) VALUES (?, ?, ?, ?, NOW())');
    $feedbackInsert->execute([$parentUserId, 'Demo check', 'Auto-increment verification row', 5]);
    $feedbackCheckId = (int)$pdo->lastInsertId();
    if ($feedbackCheckId > 0) {
        $feedbackCreated = true;
        $pdo->prepare('DELETE FROM feedback WHERE id = ?')->execute([$feedbackCheckId]);
    }
} catch (Throwable $e) {
    $feedbackCreated = false;
}
$checks['feedback forms can create rows with an auto-increment id'] = $feedbackCreated;

$secondInserted = $second['inserted'];
$nonZeroSecond = array_filter($secondInserted, function ($value) { return (int)$value !== 0; });
$sameTotals = count($first['totals']) === count($second['totals']);
foreach ($first['totals'] as $key => $value) {
    $sameTotals = $sameTotals && isset($second['totals'][$key]) && $second['totals'][$key] === $value;
}
$checks['second run is idempotent and inserts nothing new'] = $nonZeroSecond === [];
$checks['dataset totals are unchanged after the second run'] = $sameTotals;
$checks['demo account count stays stable after the second run'] = demoDataScalar($pdo, 'SELECT COUNT(*) FROM users WHERE email LIKE ?', [$pattern]) === $expectedDemoAccounts;

$crmFile = dirname(__DIR__) . '/includes/demo_crm_engine.php';
if (is_file($crmFile)) {
    require_once $crmFile;
    $checks['CRM module was loaded'] = function_exists('demoCrmSeed');
    $checks['CRM content seeded messages, announcements, events and tickets'] = ($first['totals']['messages'] ?? 0) > 0
        && ($first['totals']['announcements'] ?? 0) > 0
        && ($first['totals']['events'] ?? 0) > 0
        && ($first['totals']['support_tickets'] ?? 0) > 0;
    $checks['surveys, fields and responses were seeded'] = ($first['totals']['surveys'] ?? 0) > 0
        && ($first['totals']['survey_fields'] ?? 0) > 0
        && ($first['totals']['survey_responses'] ?? 0) > 0;
    $checks['survey JSON payloads are valid'] = demoDataScalar($pdo, 'SELECT COUNT(*) FROM survey_responses WHERE JSON_VALID(answers) = 0', []) === 0
        && demoDataScalar($pdo, 'SELECT COUNT(*) FROM survey_fields WHERE field_options IS NOT NULL AND JSON_VALID(field_options) = 0', []) === 0;
    $checks['parents have an active demo survey to complete'] = demoDataScalar($pdo, "SELECT COUNT(*) FROM surveys s WHERE s.is_active = 1 AND s.starts_at <= NOW() AND s.ends_at >= NOW() AND (s.is_public = 1 OR EXISTS (SELECT 1 FROM survey_roles sr WHERE sr.survey_id = s.id AND sr.role_id = 3))", []) > 0;
    $checks['demo knowledge base articles and feedback exist'] = ($first['totals']['knowledge_base'] ?? 0) > 0
        && ($first['totals']['feedback'] ?? 0) > 0;
} else {
    fwrite(STDOUT, "note - includes/demo_crm_engine.php is not present; CRM content checks skipped.\n");
}

$sentinelId = 0;
try {
    $sentinel = $pdo->prepare(
        'INSERT INTO notifications (user_id, title, message, type, link, read_at, created_at)
         VALUES (?, ?, ?, ?, NULL, NULL, NOW())'
    );
    $sentinel->execute([$adminId, 'Demo reset safety check', 'Untracked record must survive reset.', 'info']);
    $sentinelId = (int)$pdo->lastInsertId();
    $removed = demoDataReset($pdo);
    $sentinelCheck = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE id = ?');
    $sentinelCheck->execute([$sentinelId]);
    $restoredCurrentYearIds = array_map(
        'intval',
        $pdo->query('SELECT id FROM academic_years WHERE is_current = 1 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)
    );
    $checks['reset removes tracked demo records and preserves unrelated rows'] = $removed > 0
        && (int)$sentinelCheck->fetchColumn() === 1
        && demoDataScalar($pdo, 'SELECT COUNT(*) FROM users WHERE email LIKE ?', [$pattern]) === 0;
    $checks['reset restores the pre-seed current academic year'] = $restoredCurrentYearIds === $previousCurrentYearIds;
    $checks['reset clears the generated-record manifest'] = demoDataScalar(
        $pdo,
        "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'demo_data_seed_records'",
        []
    ) === 1
        && demoDataScalar($pdo, 'SELECT COUNT(*) FROM demo_data_seed_records', []) === 0
        && demoDataScalar($pdo, 'SELECT COUNT(*) FROM demo_data_seed_state', []) === 0;
} catch (Throwable $exception) {
    $checks['reset removes tracked demo records and preserves unrelated rows'] = false;
    $checks['reset restores the pre-seed current academic year'] = false;
    fwrite(STDERR, 'reset verification failed: ' . $exception->getMessage() . "\n");
} finally {
    if ($sentinelId > 0) {
        $pdo->prepare('DELETE FROM notifications WHERE id = ?')->execute([$sentinelId]);
    }
}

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
    fwrite(STDERR, $failed . " sample data database check(s) failed.\n");
    exit(1);
}
fwrite(STDOUT, "All sample data database checks passed.\n");
