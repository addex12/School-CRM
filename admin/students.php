<?php
require_once '../includes/auth.php';
requireAdmin();
require_once '../includes/config.php';
$pdo = db();
require_once '../includes/school_helpers.php';
$pageTitle = "Students";

// Ensure every student-role user has a students profile row.
try {
    $pdo->exec("INSERT INTO students (user_id, status)
        SELECT u.id, 'active' FROM users u
        JOIN roles r ON r.id = u.role_id
        LEFT JOIN students s ON s.user_id = u.id
        WHERE r.role_name = 'student' AND s.id IS NULL");
} catch (Exception $e) {}

$classes = schoolClasses($pdo);
$sections = $pdo->query("SELECT s.id, s.class_id, s.section_name, CONCAT(c.class_name, ' — ', s.section_name) AS label
    FROM sections s JOIN classes c ON c.id = s.class_id ORDER BY c.class_name, s.section_name")->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'bulk_assign') {
            $selected = array_map('intval', $_POST['selected_students'] ?? []);
            $classId = (int)($_POST['class_id'] ?? 0);
            $sectionId = (int)($_POST['section_id'] ?? 0);
            if (!$classId) throw new Exception('Choose a class to assign students to.');
            if ($sectionId) {
                $stmt = $pdo->prepare("SELECT class_id FROM sections WHERE id = ?");
                $stmt->execute([$sectionId]);
                if ((int)$stmt->fetchColumn() !== $classId) throw new Exception('The selected section does not belong to that class.');
            }
            $count = 0;
            $update = $pdo->prepare("UPDATE students SET class_id = ?, section_id = ? WHERE id = ?");
            foreach ($selected as $sid) {
                if ($sid > 0) { $update->execute([$classId, $sectionId ?: null, $sid]); $count++; }
            }
            schoolFlash($pdo, 'Students assigned', "Assigned $count students to class #$classId", "$count student(s) assigned to the selected class/section.");
        } elseif ($action === 'import_csv') {
            if (empty($_FILES['csv_file']['tmp_name'])) throw new Exception('Choose a CSV file to import.');
            $fh = fopen($_FILES['csv_file']['tmp_name'], 'r');
            $header = fgetcsv($fh);
            if (!$header) throw new Exception('The CSV file is empty.');
            $cols = array_map(function ($h) { return strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$h))); }, $header);
            $findCol = function (array $names) use ($cols) {
                foreach ($names as $n) { $i = array_search($n, $cols, true); if ($i !== false) return $i; }
                return false;
            };
            $uIdx = $findCol(['username', 'student']);
            $cIdIdx = $findCol(['class_id']);
            $cNameIdx = $findCol(['class_name', 'class']);
            $sIdIdx = $findCol(['section_id']);
            $sNameIdx = $findCol(['section_name', 'section']);
            if ($uIdx === false || ($cIdIdx === false && $cNameIdx === false)) throw new Exception('CSV needs username and class_id/class_name columns.');
            $studentsStmt = $pdo->prepare("SELECT s.id FROM students s JOIN users u ON u.id = s.user_id WHERE u.username = ? LIMIT 1");
            $classById = $pdo->prepare("SELECT id FROM classes WHERE id = ?");
            $classByName = $pdo->prepare("SELECT id FROM classes WHERE class_name = ? LIMIT 1");
            $sectionByRow = $pdo->prepare("SELECT id FROM sections WHERE class_id = ? AND (id = ? OR section_name = ?) LIMIT 1");
            $update = $pdo->prepare("UPDATE students SET class_id = ?, section_id = ? WHERE id = ?");
            $imported = 0; $errors = []; $line = 1;
            while (($data = fgetcsv($fh)) !== false) {
                $line++;
                $username = trim((string)($data[$uIdx] ?? ''));
                if ($username === '') continue;
                $studentsStmt->execute([$username]);
                $studentId = $studentsStmt->fetchColumn();
                if (!$studentId) { $errors[] = "Line $line: student '$username' not found"; continue; }
                $classId = 0;
                if ($cIdIdx !== false && trim((string)($data[$cIdIdx] ?? '')) !== '') {
                    $classById->execute([(int)$data[$cIdIdx]]);
                    $classId = (int)$classById->fetchColumn();
                } elseif ($cNameIdx !== false) {
                    $classByName->execute([trim((string)($data[$cNameIdx] ?? ''))]);
                    $classId = (int)$classByName->fetchColumn();
                }
                if (!$classId) { $errors[] = "Line $line: class not found"; continue; }
                $sectionId = 0;
                if ($sIdIdx !== false && trim((string)($data[$sIdIdx] ?? '')) !== '') {
                    $sectionByRow->execute([$classId, (int)$data[$sIdIdx], '']);
                    $sectionId = (int)$sectionByRow->fetchColumn();
                } elseif ($sNameIdx !== false && trim((string)($data[$sNameIdx] ?? '')) !== '') {
                    $sectionByRow->execute([$classId, 0, strtoupper(trim((string)$data[$sNameIdx]))]);
                    $sectionId = (int)$sectionByRow->fetchColumn();
                }
                $update->execute([$classId, $sectionId ?: null, $studentId]);
                $imported++;
            }
            fclose($fh);
            $_SESSION['success'] = "Imported $imported student assignment(s)." . ($errors ? ' Issues: ' . implode('; ', array_slice($errors, 0, 5)) : '');
            schoolLogAction($pdo, 'Students imported', "CSV import assigned $imported students");
        }
    } catch (Exception $e) {
        $_SESSION['error'] = $e->getMessage();
    }
    header('Location: students.php');
    exit;
}

if (isset($_GET['delete_student']) && is_numeric($_GET['delete_student'])) {
    $sid = (int)$_GET['delete_student'];
    try {
        $stmt = $pdo->prepare("SELECT user_id FROM students WHERE id = ?");
        $stmt->execute([$sid]);
        $userId = $stmt->fetchColumn();
        if (!$userId) throw new Exception('Student not found.');
        $pdo->beginTransaction();
        foreach (['student_parents', 'enrollments'] as $table) {
            try { $pdo->prepare("DELETE FROM $table WHERE student_id = ?")->execute([$sid]); } catch (Exception $e) {}
        }
        foreach (['attendance', 'exam_results', 'fee_payments'] as $table) {
            try { $pdo->prepare("DELETE FROM $table WHERE student_id = ?")->execute([$sid]); } catch (Exception $e) {}
        }
        $pdo->prepare("DELETE FROM students WHERE id = ?")->execute([$sid]);
        $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$userId]);
        $pdo->commit();
        schoolFlash($pdo, 'Student deleted', "Deleted student #$sid and user #$userId", 'Student account deleted.');
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION['error'] = $e->getMessage();
    }
    header('Location: students.php');
    exit;
}

$filterClass = (int)($_GET['class_id'] ?? 0);
$filterSection = (int)($_GET['section_id'] ?? 0);
$search = trim($_GET['search'] ?? '');
$students = schoolStudents($pdo, $filterClass ?: null, $filterSection ?: null, $search);
$allStudents = schoolStudents($pdo);
$assignedCount = 0;
foreach ($allStudents as $st) if (!empty($st['class_id'])) $assignedCount++;

if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="students_export.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['username', 'email', 'class_id', 'class_name', 'section_id', 'section_name', 'status', 'enrollment_no']);
    foreach ($students as $s) {
        fputcsv($out, [$s['username'], $s['email'], $s['class_id'], $s['class_name'], $s['section_id'], $s['section_name'], $s['status'], $s['enrollment_no']]);
    }
    fclose($out);
    exit;
}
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
    <div><h1><i class="fas fa-user-graduate"></i> Students</h1><p>Manage student accounts, class/section placement and imports.</p></div>
    <div class="school-actions">
        <a class="school-btn" href="add_users.php?role=student"><i class="fas fa-plus"></i> Add Student</a>
        <a class="school-btn secondary" href="report_card.php"><i class="fas fa-file-alt"></i> Report Cards</a>
        <a class="school-btn secondary" href="download_template.php?type=students_assign"><i class="fas fa-download"></i> CSV Template</a>
        <a class="school-btn secondary" href="students.php?export=1<?= $filterClass ? '&class_id=' . $filterClass : '' ?><?= $filterSection ? '&section_id=' . $filterSection : '' ?><?= $search !== '' ? '&search=' . urlencode($search) : '' ?>"><i class="fas fa-file-csv"></i> Export CSV</a>
    </div>
</div>

<div class="school-grid" style="margin-bottom:1rem">
    <div class="school-stat"><div class="label">Total students</div><div class="value"><?= count($allStudents) ?></div></div>
    <div class="school-stat"><div class="label">Assigned to a class</div><div class="value"><?= $assignedCount ?></div><div class="hint"><?= count($allStudents) - $assignedCount ?> unassigned</div></div>
    <div class="school-stat"><div class="label">Showing</div><div class="value"><?= count($students) ?></div><div class="hint">Current filters</div></div>
</div>

<section class="school-card">
    <h2><i class="fas fa-filter"></i> Filter</h2>
    <form class="school-form" method="get">
        <div class="field"><label>Class</label><select name="class_id"><?= schoolOptions($classes, 'id', 'class_name', $filterClass ?: null, 'All classes') ?></select></div>
        <div class="field"><label>Section</label><select name="section_id"><?= schoolOptions($sections, 'id', 'label', $filterSection ?: null, 'All sections') ?></select></div>
        <div class="field"><label>Search</label><input name="search" value="<?= schoolEsc($search) ?>" placeholder="Username or email"></div>
        <div class="field"><div class="school-actions"><button class="school-btn" type="submit">Apply</button><a class="school-btn secondary" href="students.php">Reset</a></div></div>
    </form>
</section>

<section class="school-card">
    <h2><i class="fas fa-users"></i> Students</h2>
    <form method="post" id="bulkForm">
        <input type="hidden" name="action" value="bulk_assign">
        <div class="school-form" style="margin-bottom:.8rem">
            <div class="field"><label>Assign selected to class</label><select name="class_id" required><?= schoolOptions($classes, 'id', 'class_name', null, 'Select class') ?></select></div>
            <div class="field"><label>Section</label><select name="section_id"><?= schoolOptions($sections, 'id', 'label', null, 'No section') ?></select></div>
            <div class="field"><button class="school-btn success" type="submit"><i class="fas fa-check"></i> Assign Selected</button></div>
        </div>
        <div class="school-table-wrap">
            <table class="school-table">
                <thead><tr><th><input type="checkbox" id="selectAll" aria-label="Select all"></th><th>Student</th><th>Class</th><th>Section</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                <?php if (!$students): ?><tr><td colspan="6" class="school-empty">No students found.</td></tr><?php endif; ?>
                <?php foreach ($students as $s): ?>
                    <tr>
                        <td><input type="checkbox" name="selected_students[]" value="<?= (int)$s['student_id'] ?>"></td>
                        <td><strong><?= schoolEsc($s['username']) ?></strong><div class="school-muted"><?= schoolEsc($s['email']) ?></div></td>
                        <td><?= schoolEsc($s['class_name'] ?? '—') ?></td>
                        <td><?= schoolEsc($s['section_name'] ?? '—') ?></td>
                        <td><span class="school-badge <?= strtolower((string)$s['status']) === 'active' ? 'green' : 'amber' ?>"><?= schoolEsc($s['status'] ?: 'active') ?></span></td>
                        <td><div class="school-actions">
                            <a class="school-btn secondary small" href="edit_student.php?id=<?= (int)$s['student_id'] ?>">Edit</a>
                            <a class="school-btn secondary small" href="report_card.php?student_id=<?= (int)$s['student_id'] ?>"><i class="fas fa-file-alt"></i> Report Card</a>
                            <a class="school-btn danger small" href="students.php?delete_student=<?= (int)$s['student_id'] ?>" onclick="return confirm('Delete this student and their user account?');">Delete</a>
                        </div></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </form>
</section>

<section class="school-card">
    <h2><i class="fas fa-file-import"></i> Import Class/Section Assignments (CSV)</h2>
    <p class="school-muted">Columns supported: <code>username</code>, and <code>class_name</code> or <code>class_id</code>, plus optional <code>section_name</code> or <code>section_id</code>.</p>
    <form class="school-form" method="post" enctype="multipart/form-data">
        <input type="hidden" name="action" value="import_csv">
        <div class="field"><label>CSV file</label><input type="file" name="csv_file" accept=".csv,text/csv" required></div>
        <div class="field"><button class="school-btn" type="submit"><i class="fas fa-upload"></i> Import</button></div>
    </form>
</section>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
<script>
document.getElementById('selectAll')?.addEventListener('change', function () {
    document.querySelectorAll('input[name="selected_students[]"]').forEach(cb => cb.checked = this.checked);
});
</script>
</body></html>
