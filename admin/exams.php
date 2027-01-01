<?php
require_once '../includes/auth.php';
requireAdmin();
require_once '../includes/config.php';
$pdo = db();
require_once '../includes/school_helpers.php';
$pageTitle = "Exams & Results";
$academicYear = schoolCurrentAcademicYear($pdo);

$classes = schoolClasses($pdo);
$sections = $pdo->query("SELECT s.id, s.class_id, CONCAT(c.class_name, ' — ', s.section_name) AS label FROM sections s JOIN classes c ON c.id = s.class_id ORDER BY c.class_name, s.section_name")->fetchAll(PDO::FETCH_ASSOC);
$subjects = schoolSubjects($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'add_exam') {
            $examName = trim($_POST['exam_name'] ?? '');
            $classId = (int)($_POST['class_id'] ?? 0);
            $sectionId = (int)($_POST['section_id'] ?? 0);
            $subjectId = (int)($_POST['subject_id'] ?? 0);
            $examType = trim($_POST['exam_type'] ?? 'Midterm');
            $term = trim($_POST['term'] ?? 'Term 1');
            $examDate = trim($_POST['exam_date'] ?? '');
            $maxMarks = max(1, (float)($_POST['max_marks'] ?? 100));
            $year = trim($_POST['academic_year'] ?? '') ?: $academicYear;
            if ($examName === '' || !$classId) throw new Exception('Exam name and class are required.');
            $stmt = $pdo->prepare("INSERT INTO exams (exam_name, exam_type, class_id, section_id, subject_id, academic_year, term, exam_date, max_marks, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$examName, $examType, $classId, $sectionId ?: null, $subjectId ?: null, $year, $term, $examDate ?: null, $maxMarks, $_SESSION['user_id'] ?? null]);
            schoolFlash($pdo, 'Exam created', "Created exam: $examName", 'Exam created successfully.');
            header('Location: exams.php?exam_id=' . $pdo->lastInsertId());
            exit;
        }
        if ($action === 'delete_exam') {
            $examId = (int)($_POST['exam_id'] ?? 0);
            $pdo->beginTransaction();
            $pdo->prepare("DELETE FROM exam_results WHERE exam_id = ?")->execute([$examId]);
            $pdo->prepare("DELETE FROM exams WHERE id = ?")->execute([$examId]);
            $pdo->commit();
            schoolFlash($pdo, 'Exam deleted', "Deleted exam #$examId", 'Exam deleted.');
            header('Location: exams.php');
            exit;
        }
        if ($action === 'save_marks') {
            $examId = (int)($_POST['exam_id'] ?? 0);
            $stmt = $pdo->prepare("SELECT * FROM exams WHERE id = ?");
            $stmt->execute([$examId]);
            $exam = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$exam) throw new Exception('Exam not found.');
            $maxMarks = max(1, (float)$exam['max_marks']);
            $students = schoolStudents($pdo, (int)$exam['class_id'], $exam['section_id'] ?: null);
            $saved = 0;
            $upsert = $pdo->prepare("INSERT INTO exam_results (exam_id, student_id, marks_obtained, grade, remarks)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE marks_obtained = VALUES(marks_obtained), grade = VALUES(grade), remarks = VALUES(remarks)");
            foreach ($students as $s) {
                $sid = (int)$s['student_id'];
                $raw = trim($_POST['marks'][$sid] ?? '');
                if ($raw === '') continue;
                $marks = max(0, min($maxMarks, (float)$raw));
                $percentage = $marks / $maxMarks * 100;
                $grade = schoolGrade($percentage);
                $remarks = trim($_POST['remarks'][$sid] ?? '');
                $upsert->execute([$examId, $sid, $marks, $grade, $remarks]);
                $saved++;
                schoolNotify($pdo, (int)$s['user_id'], "Result published for {$exam['exam_name']}: {$marks}/{$maxMarks} ({$grade}).", 'Exam result', '../user/results.php', 'info');
            }
            schoolFlash($pdo, 'Results saved', "Saved marks for $saved students on exam #$examId", "Results saved for $saved student(s).");
            header('Location: exams.php?exam_id=' . $examId);
            exit;
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION['error'] = $e->getMessage();
        header('Location: exams.php');
        exit;
    }
}

$exams = $pdo->query("SELECT e.*, c.class_name, s.section_name, sub.subject_name,
        (SELECT COUNT(*) FROM exam_results er WHERE er.exam_id = e.id) AS result_count,
        (SELECT AVG(er.marks_obtained) FROM exam_results er WHERE er.exam_id = e.id) AS avg_marks
    FROM exams e
    LEFT JOIN classes c ON c.id = e.class_id
    LEFT JOIN sections s ON s.id = e.section_id
    LEFT JOIN subjects sub ON sub.id = e.subject_id
    ORDER BY COALESCE(e.exam_date, '9999-12-31') DESC, e.id DESC")->fetchAll(PDO::FETCH_ASSOC);

$selectedExam = null;
$examStudents = [];
$results = [];
if (isset($_GET['exam_id'])) {
    $stmt = $pdo->prepare("SELECT e.*, c.class_name, s.section_name, sub.subject_name FROM exams e
        LEFT JOIN classes c ON c.id = e.class_id LEFT JOIN sections s ON s.id = e.section_id
        LEFT JOIN subjects sub ON sub.id = e.subject_id WHERE e.id = ?");
    $stmt->execute([(int)$_GET['exam_id']]);
    $selectedExam = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($selectedExam) {
        $examStudents = schoolStudents($pdo, (int)$selectedExam['class_id'], $selectedExam['section_id'] ?: null);
        $stmt = $pdo->prepare("SELECT student_id, marks_obtained, grade, remarks FROM exam_results WHERE exam_id = ?");
        $stmt->execute([(int)$selectedExam['id']]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $results[(int)$row['student_id']] = $row;
    }
}
$examTypes = ['Quiz', 'Assignment', 'Midterm', 'Final', 'Practical', 'Project'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= schoolEsc($pageTitle) ?> - Admin Panel</title>
<link rel="stylesheet" href="../assets/css/academic.css">
</head>
<body>
<?php include __DIR__ . '/includes/admin_sidebar.php'; ?>
<main class="adugna-admin-main school-main">
<?php include __DIR__ . '/includes/alerts.php'; ?>
<div class="school-page-head">
    <div><h1><i class="fas fa-pen-alt"></i> Exams &amp; Results</h1><p>Create exams, enter marks and publish grades to the student/parent portal.</p></div>
    <a class="school-btn secondary" href="subjects.php"><i class="fas fa-book"></i> Subjects</a>
</div>

<section class="school-card">
    <h2><i class="fas fa-plus"></i> Create Exam</h2>
    <form class="school-form" method="post">
        <input type="hidden" name="action" value="add_exam">
        <div class="field"><label>Exam name</label><input name="exam_name" required placeholder="e.g. Midterm Mathematics"></div>
        <div class="field"><label>Type</label><select name="exam_type"><?php foreach ($examTypes as $t): ?><option><?= schoolEsc($t) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label>Class</label><select name="class_id" required><?= schoolOptions($classes, 'id', 'class_name', null, 'Select class') ?></select></div>
        <div class="field"><label>Section (optional)</label><select name="section_id"><?= schoolOptions($sections, 'id', 'label', null, 'All sections') ?></select></div>
        <div class="field"><label>Subject</label><select name="subject_id"><?= schoolOptions($subjects, 'id', 'subject_name', null, 'Select subject') ?></select></div>
        <div class="field"><label>Academic year</label><input name="academic_year" value="<?= schoolEsc($academicYear) ?>"></div>
        <div class="field"><label>Term</label><input name="term" value="Term 1"></div>
        <div class="field"><label>Exam date</label><input type="date" name="exam_date"></div>
        <div class="field"><label>Max marks</label><input type="number" step="0.01" min="1" name="max_marks" value="100"></div>
        <div class="field"><button class="school-btn success" type="submit"><i class="fas fa-save"></i> Create Exam</button></div>
    </form>
</section>

<section class="school-card">
    <h2>Exams</h2>
    <div class="school-table-wrap">
        <table class="school-table">
            <thead><tr><th>Exam</th><th>Class</th><th>Subject</th><th>Date</th><th>Max</th><th>Results</th><th>Average</th><th>Actions</th></tr></thead>
            <tbody>
            <?php if (!$exams): ?><tr><td colspan="8" class="school-empty">No exams yet.</td></tr><?php endif; ?>
            <?php foreach ($exams as $e): ?>
                <tr>
                    <td><strong><?= schoolEsc($e['exam_name']) ?></strong><div class="school-muted"><?= schoolEsc($e['exam_type']) ?> · <?= schoolEsc($e['term']) ?> · <?= schoolEsc($e['academic_year']) ?></div></td>
                    <td><?= schoolEsc($e['class_name'] ?? '-') ?><?= $e['section_name'] ? ' — ' . schoolEsc($e['section_name']) : '' ?></td>
                    <td><?= schoolEsc($e['subject_name'] ?? '-') ?></td>
                    <td><?= schoolEsc($e['exam_date'] ?? '-') ?></td>
                    <td><?= schoolEsc(rtrim(rtrim(schoolMoney($e['max_marks']), '0'), '.')) ?></td>
                    <td><span class="school-badge blue"><?= (int)$e['result_count'] ?> entered</span></td>
                    <td><?= $e['avg_marks'] !== null ? schoolEsc(rtrim(rtrim(schoolMoney($e['avg_marks']), '0'), '.')) : '-' ?></td>
                    <td><div class="school-actions">
                        <a class="school-btn secondary small" href="exams.php?exam_id=<?= (int)$e['id'] ?>">Marks</a>
                        <form class="school-inline" method="post" onsubmit="return confirm('Delete this exam and all its results?');">
                            <input type="hidden" name="action" value="delete_exam"><input type="hidden" name="exam_id" value="<?= (int)$e['id'] ?>">
                            <button class="school-btn danger small" type="submit">Delete</button>
                        </form>
                    </div></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php if ($selectedExam): ?>
<section class="school-card">
    <h2><i class="fas fa-edit"></i> <?= schoolEsc($selectedExam['exam_name']) ?> — Enter Marks</h2>
    <div class="school-muted" style="margin-bottom:.7rem"><?= schoolEsc($selectedExam['class_name'] ?? '') ?><?= $selectedExam['section_name'] ? ' — ' . schoolEsc($selectedExam['section_name']) : '' ?> · <?= schoolEsc($selectedExam['subject_name'] ?? '') ?> · Max <?= schoolEsc(rtrim(rtrim(schoolMoney($selectedExam['max_marks']), '0'), '.')) ?></div>
    <?php if (!$examStudents): ?>
        <div class="school-empty">No students in this class/section.</div>
    <?php else: ?>
    <form method="post">
        <input type="hidden" name="action" value="save_marks">
        <input type="hidden" name="exam_id" value="<?= (int)$selectedExam['id'] ?>">
        <div class="school-table-wrap">
            <table class="school-table">
                <thead><tr><th>Student</th><th>Marks</th><th>Grade</th><th>Remarks</th></tr></thead>
                <tbody>
                <?php foreach ($examStudents as $s): $sid = (int)$s['student_id']; $r = $results[$sid] ?? null; ?>
                    <tr>
                        <td><strong><?= schoolEsc($s['username']) ?></strong></td>
                        <td><input type="number" step="0.01" min="0" max="<?= schoolEsc($selectedExam['max_marks']) ?>" name="marks[<?= $sid ?>]" value="<?= $r ? schoolEsc(rtrim(rtrim(schoolMoney($r['marks_obtained']), '0'), '.')) : '' ?>" placeholder="out of <?= schoolEsc($selectedExam['max_marks']) ?>"></td>
                        <td><span class="school-badge <?= ($r['grade'] ?? '') === 'F' ? 'red' : 'green' ?>"><?= schoolEsc($r['grade'] ?? '-') ?></span></td>
                        <td><input name="remarks[<?= $sid ?>]" value="<?= schoolEsc($r['remarks'] ?? '') ?>" placeholder="Optional remark"></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="school-actions" style="margin-top:.8rem"><button class="school-btn success" type="submit"><i class="fas fa-save"></i> Save &amp; Publish Results</button></div>
    </form>
    <?php endif; ?>
</section>
<?php endif; ?>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
</body></html>
