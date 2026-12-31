<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/config.php';
$pdo = db();
require_once __DIR__ . '/../includes/school_helpers.php';

if (schoolRoleId() !== 2) {
    $_SESSION['error'] = 'The teaching workspace is available to teacher accounts only.';
    header('Location: dashboard.php');
    exit;
}
$pageTitle = 'Teaching';
$userId = (int)$_SESSION['user_id'];

$stmt = $pdo->prepare("SELECT * FROM teachers WHERE user_id = ? LIMIT 1");
$stmt->execute([$userId]);
$teacher = $stmt->fetch(PDO::FETCH_ASSOC);

$assignments = [];
$allowedClassIds = [];
$allowedPairs = [];
if ($teacher) {
    $stmt = $pdo->prepare("SELECT cs.class_id, cs.subject_id, cs.academic_year, c.class_name, s.subject_name, s.subject_code
        FROM class_subjects cs
        JOIN classes c ON c.id = cs.class_id
        JOIN subjects s ON s.id = cs.subject_id
        WHERE cs.teacher_id = ?
        ORDER BY c.class_name, s.subject_name");
    $stmt->execute([(int)$teacher['id']]);
    $assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($assignments as $a) {
        $allowedClassIds[(int)$a['class_id']] = true;
        $allowedPairs[(int)$a['class_id'] . '|' . (int)$a['subject_id']] = true;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = $_POST['action'] ?? '';
        if ($action === 'save_attendance') {
            $classId = (int)($_POST['class_id'] ?? 0);
            $sectionId = (int)($_POST['section_id'] ?? 0);
            $date = $_POST['attendance_date'] ?? date('Y-m-d');
            if (!$teacher || !isset($allowedClassIds[$classId])) throw new Exception('That class is not assigned to you.');
            if ($sectionId) {
                $chk = $pdo->prepare("SELECT class_id FROM sections WHERE id = ?");
                $chk->execute([$sectionId]);
                if ((int)$chk->fetchColumn() !== $classId) throw new Exception('The section does not belong to that class.');
            }
            $students = schoolStudents($pdo, $classId, $sectionId ?: null);
            $statuses = array_keys(schoolAttendanceStatuses());
            $upsert = $pdo->prepare("INSERT INTO attendance (student_id, class_id, section_id, attendance_date, status, remarks, marked_by)
                VALUES (?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE class_id = VALUES(class_id), section_id = VALUES(section_id), status = VALUES(status), remarks = VALUES(remarks), marked_by = VALUES(marked_by)");
            $saved = 0;
            foreach ($students as $s) {
                $sid = (int)$s['student_id'];
                $status = $_POST['status'][$sid] ?? 'present';
                if (!in_array($status, $statuses, true)) $status = 'present';
                $upsert->execute([$sid, $classId, $sectionId ?: null, $date, $status, trim($_POST['remarks'][$sid] ?? ''), $userId]);
                $saved++;
            }
            schoolFlash($pdo, 'Teacher attendance saved', "Marked attendance for $saved students on $date", "Attendance saved for $saved student(s).");
            header('Location: teaching.php?class_id=' . $classId . '&section_id=' . $sectionId . '&date=' . urlencode($date));
            exit;
        }
        if ($action === 'save_marks') {
            $examId = (int)($_POST['exam_id'] ?? 0);
            $stmt = $pdo->prepare("SELECT * FROM exams WHERE id = ?");
            $stmt->execute([$examId]);
            $exam = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$exam || !isset($allowedPairs[(int)$exam['class_id'] . '|' . (int)$exam['subject_id']])) throw new Exception('That exam is not for your assigned classes/subjects.');
            $maxMarks = max(1, (float)$exam['max_marks']);
            $students = schoolStudents($pdo, (int)$exam['class_id'], $exam['section_id'] ?: null);
            $upsert = $pdo->prepare("INSERT INTO exam_results (exam_id, student_id, marks_obtained, grade, remarks)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE marks_obtained = VALUES(marks_obtained), grade = VALUES(grade), remarks = VALUES(remarks)");
            $saved = 0;
            foreach ($students as $s) {
                $sid = (int)$s['student_id'];
                $raw = trim($_POST['marks'][$sid] ?? '');
                if ($raw === '') continue;
                $marks = max(0, min($maxMarks, (float)$raw));
                $grade = schoolGrade($marks / $maxMarks * 100);
                $upsert->execute([$examId, $sid, $marks, $grade, trim($_POST['remarks'][$sid] ?? '')]);
                $saved++;
                schoolNotify($pdo, (int)$s['user_id'], "Result published for {$exam['exam_name']}: {$marks}/{$maxMarks} ({$grade}).", 'Exam result', 'results.php', 'info');
            }
            schoolFlash($pdo, 'Teacher marks saved', "Saved marks for $saved students on exam #$examId", "Results saved for $saved student(s).");
            header('Location: teaching.php?exam_id=' . $examId);
            exit;
        }
    } catch (Exception $e) {
        $_SESSION['error'] = $e->getMessage();
        header('Location: teaching.php');
        exit;
    }
}

$classes = [];
if ($allowedClassIds) {
    $ph = implode(',', array_fill(0, count($allowedClassIds), '?'));
    $stmt = $pdo->prepare("SELECT id, class_name FROM classes WHERE id IN ($ph) ORDER BY class_name");
    $stmt->execute(array_keys($allowedClassIds));
    $classes = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
$selectedClass = (int)($_GET['class_id'] ?? 0);
if (!isset($allowedClassIds[$selectedClass])) $selectedClass = $classes ? (int)$classes[0]['id'] : 0;
$sections = $selectedClass ? schoolSections($pdo, $selectedClass) : [];
$selectedSection = (int)($_GET['section_id'] ?? 0);
if (!$sections || !in_array($selectedSection, array_map(function ($s) { return (int)$s['id']; }, $sections), true)) {
    $selectedSection = $sections ? (int)$sections[0]['id'] : 0;
}
$date = $_GET['date'] ?? date('Y-m-d');
$students = $selectedClass ? schoolStudents($pdo, $selectedClass, $selectedSection ?: null) : [];
$existing = [];
if ($students) {
    $ids = array_map(function ($s) { return (int)$s['student_id']; }, $students);
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT student_id, status, remarks FROM attendance WHERE attendance_date = ? AND student_id IN ($ph)");
    $stmt->execute(array_merge([$date], $ids));
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $existing[(int)$row['student_id']] = $row;
}
$statusLabels = schoolAttendanceStatuses();

$allExams = $pdo->query("SELECT e.*, c.class_name, sec.section_name, sub.subject_name FROM exams e
    LEFT JOIN classes c ON c.id = e.class_id LEFT JOIN sections sec ON sec.id = e.section_id
    LEFT JOIN subjects sub ON sub.id = e.subject_id
    ORDER BY COALESCE(e.exam_date, '9999-12-31') DESC, e.id DESC")->fetchAll(PDO::FETCH_ASSOC);
$exams = array_values(array_filter($allExams, function ($e) use ($allowedPairs) {
    return isset($allowedPairs[(int)$e['class_id'] . '|' . (int)$e['subject_id']]);
}));
$selectedExam = null;
if (isset($_GET['exam_id'])) {
    $examId = (int)$_GET['exam_id'];
    foreach ($exams as $e) if ((int)$e['id'] === $examId) { $selectedExam = $e; break; }
}
$examStudents = [];
$examResults = [];
if ($selectedExam) {
    $examStudents = schoolStudents($pdo, (int)$selectedExam['class_id'], $selectedExam['section_id'] ?: null);
    $stmt = $pdo->prepare("SELECT student_id, marks_obtained, grade, remarks FROM exam_results WHERE exam_id = ?");
    $stmt->execute([(int)$selectedExam['id']]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $examResults[(int)$row['student_id']] = $row;
}
?>
<?php include_once __DIR__ . '/includes/header.php'; ?>
<main class="school-main" style="margin:0 auto">
<?php if (isset($_SESSION['success'])): ?><div class="school-alert success"><?= schoolEsc($_SESSION['success']); unset($_SESSION['success']); ?></div><?php endif; ?>
<?php if (isset($_SESSION['error'])): ?><div class="school-alert error"><?= schoolEsc($_SESSION['error']); unset($_SESSION['error']); ?></div><?php endif; ?>
<div class="school-page-head"><div><h1><i class="fas fa-chalkboard-teacher"></i> Teaching Workspace</h1><p><?php if ($teacher): ?>Welcome, <?= htmlspecialchars((string)($teacher['qualification'] ?: 'Teacher'), ENT_QUOTES, 'UTF-8') ?> — mark attendance and enter marks for your assigned classes.<?php else: ?>No teacher profile is linked to your account.<?php endif; ?></p></div><div class="school-actions"><a class="school-btn secondary" href="report_card.php"><i class="fas fa-file-alt"></i> Report Cards</a></div></div>
<?php if (!$teacher): ?>
    <section class="school-card"><div class="school-empty">No teacher profile is linked to your account. Please contact the school administrator.</div></section>
<?php else: ?>
<section class="school-card">
    <h2>My Assigned Classes &amp; Subjects</h2>
    <?php if (!$assignments): ?><div class="school-empty">No classes/subjects are assigned to you yet. Ask an administrator to assign them on the Subjects page.</div><?php endif; ?>
    <?php if ($assignments): ?>
    <div class="school-table-wrap"><table class="school-table"><thead><tr><th>Class</th><th>Subject</th><th>Code</th><th>Academic year</th><th>Actions</th></tr></thead><tbody>
    <?php foreach ($assignments as $a): ?><tr><td><?= htmlspecialchars((string)($a['class_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td><td><strong><?= htmlspecialchars((string)($a['subject_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong></td><td><?= htmlspecialchars((string)($a['subject_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars((string)($a['academic_year'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td><td><a class="school-btn secondary small" href="report_card.php?class_id=<?= (int)$a['class_id'] ?>"><i class="fas fa-file-alt"></i> Report Cards</a></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
</section>
<?php if ($assignments): ?>
<section class="school-card">
    <h2>Mark Attendance</h2>
    <form class="school-form" method="get">
        <div class="field"><label>Class</label><select name="class_id"><?= schoolOptions($classes, 'id', 'class_name', $selectedClass) ?></select></div>
        <div class="field"><label>Section</label><select name="section_id"><?= schoolOptions($sections, 'id', 'section_name', $selectedSection, 'All sections') ?></select></div>
        <div class="field"><label>Date</label><input type="date" name="date" value="<?= schoolEsc($date) ?>"></div>
        <div class="field"><button class="school-btn" type="submit">Load Students</button></div>
    </form>
    <?php if (!$students): ?><div class="school-empty">No students in this class/section.</div><?php endif; ?>
    <?php if ($students): ?>
    <form method="post" style="margin-top:.8rem">
        <input type="hidden" name="action" value="save_attendance">
        <input type="hidden" name="class_id" value="<?= (int)$selectedClass ?>"><input type="hidden" name="section_id" value="<?= (int)$selectedSection ?>"><input type="hidden" name="attendance_date" value="<?= schoolEsc($date) ?>">
        <div class="school-table-wrap"><table class="school-table"><thead><tr><th>Student</th><th>Status</th><th>Remarks</th></tr></thead><tbody>
        <?php foreach ($students as $s): $sid = (int)$s['student_id']; $cur = $existing[$sid]['status'] ?? 'present'; ?>
            <tr><td><strong><?= htmlspecialchars((string)($s['username'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong></td><td><select name="status[<?= $sid ?>]"><?php foreach ($statusLabels as $key => $label): ?><option value="<?= schoolEsc($key) ?>"<?= $cur === $key ? ' selected' : '' ?>><?= schoolEsc($label) ?></option><?php endforeach; ?></select></td><td><input name="remarks[<?= $sid ?>]" value="<?= schoolEsc($existing[$sid]['remarks'] ?? '') ?>"></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <div class="school-actions" style="margin-top:.7rem"><button class="school-btn success" type="submit">Save Attendance</button></div>
    </form>
    <?php endif; ?>
</section>
<section class="school-card">
    <h2>Enter Exam Marks</h2>
    <?php if (!$exams): ?><div class="school-empty">No exams exist for your assigned classes/subjects. Ask an administrator to create one on the Exams page.</div><?php endif; ?>
    <?php if ($exams): ?>
    <form class="school-form" method="get">
        <input type="hidden" name="class_id" value="<?= (int)$selectedClass ?>"><input type="hidden" name="section_id" value="<?= (int)$selectedSection ?>"><input type="hidden" name="date" value="<?= schoolEsc($date) ?>">
        <div class="field"><label>Exam</label><select name="exam_id" onchange="this.form.submit()"><?php foreach ($exams as $e): $examId = (int)$e['id']; $examLabel = (string)$e['exam_name'] . ' — ' . ($e['class_name'] ?? '') . ' · ' . ($e['subject_name'] ?? ''); $examSelected = ((int)($selectedExam['id'] ?? 0) === $examId) ? ' selected' : ''; ?><option value="<?= htmlspecialchars($examId, ENT_QUOTES, 'UTF-8') ?>"<?= htmlspecialchars($examSelected, ENT_QUOTES, 'UTF-8') ?>><?= htmlspecialchars($examLabel, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
        <div class="field"><button class="school-btn" type="submit">Open Marks</button></div>
    </form>
    <?php endif; ?>
    <?php if ($selectedExam): ?>
    <?php $examSectionName = trim((string)($selectedExam['section_name'] ?? '')); ?>
    <div class="school-muted" style="margin:.8rem 0"><?= htmlspecialchars((string)($selectedExam['class_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?><?= $examSectionName !== '' ? ' — ' . htmlspecialchars($examSectionName, ENT_QUOTES, 'UTF-8') : '' ?> · <?= htmlspecialchars((string)($selectedExam['subject_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?> · Max <?= htmlspecialchars((string)($selectedExam['max_marks'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
    <?php if (!$examStudents): ?><div class="school-empty">No students in this class/section.</div><?php endif; ?>
    <?php if ($examStudents): ?>
    <form method="post">
        <input type="hidden" name="action" value="save_marks"><input type="hidden" name="exam_id" value="<?= htmlspecialchars((string)(int)($selectedExam['id'] ?? 0), ENT_QUOTES, 'UTF-8') ?>">
        <div class="school-table-wrap"><table class="school-table"><thead><tr><th>Student</th><th>Marks</th><th>Grade</th><th>Remarks</th></tr></thead><tbody>
        <?php foreach ($examStudents as $s): $sid = (int)$s['student_id']; $r = $examResults[$sid] ?? null; ?>
            <tr><td><strong><?= htmlspecialchars((string)($s['username'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong></td><td><input type="number" step="0.01" min="0" max="<?= htmlspecialchars((string)($selectedExam['max_marks'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" name="marks[<?= $sid ?>]" value="<?= $r ? htmlspecialchars((string)$r['marks_obtained'], ENT_QUOTES, 'UTF-8') : '' ?>"></td><td><?= $r ? '<span class="school-badge ' . ($r['grade'] === 'F' ? 'red' : 'green') . '">' . schoolEsc($r['grade']) . '</span>' : '-' ?></td><td><input name="remarks[<?= $sid ?>]" value="<?= schoolEsc($r['remarks'] ?? '') ?>"></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <div class="school-actions" style="margin-top:.7rem"><button class="school-btn success" type="submit">Save &amp; Publish Marks</button></div>
    </form>
    <?php endif; ?>
    <?php endif; ?>
</section>
<?php endif; ?>
<?php endif; ?>
</main>
<?php include_once __DIR__ . '/includes/footer.php'; ?>
