<?php
require_once '../includes/auth.php';
requireAdmin();
require_once '../includes/config.php';
$pdo = db();
require_once '../includes/school_helpers.php';
$pageTitle = "Attendance";

$classes = schoolClasses($pdo);
$sections = $pdo->query("SELECT s.id, s.class_id, s.section_name, CONCAT(c.class_name, ' — ', s.section_name) AS label
    FROM sections s JOIN classes c ON c.id = s.class_id ORDER BY c.class_name, s.section_name")->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_attendance') {
    try {
        $classId = (int)($_POST['class_id'] ?? 0);
        $sectionId = (int)($_POST['section_id'] ?? 0);
        $date = $_POST['attendance_date'] ?? date('Y-m-d');
        if (!$classId) throw new Exception('Choose a class first.');
        $students = schoolStudents($pdo, $classId, $sectionId ?: null);
        $statuses = array_keys(schoolAttendanceStatuses());
        $saved = 0;
        $stmt = $pdo->prepare("INSERT INTO attendance (student_id, class_id, section_id, attendance_date, status, remarks, marked_by)
            VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE class_id = VALUES(class_id), section_id = VALUES(section_id), status = VALUES(status), remarks = VALUES(remarks), marked_by = VALUES(marked_by)");
        foreach ($students as $s) {
            $sid = (int)$s['student_id'];
            $status = $_POST['status'][$sid] ?? 'present';
            if (!in_array($status, $statuses, true)) $status = 'present';
            $remarks = trim($_POST['remarks'][$sid] ?? '');
            $stmt->execute([$sid, $classId, $sectionId ?: null, $date, $status, $remarks, $_SESSION['user_id'] ?? null]);
            $saved++;
        }
        schoolFlash($pdo, 'Attendance saved', "Saved attendance for $saved students on $date", "Attendance saved for $saved student(s).");
        header('Location: attendance.php?class_id=' . $classId . '&section_id=' . $sectionId . '&date=' . urlencode($date));
        exit;
    } catch (Exception $e) {
        $_SESSION['error'] = $e->getMessage();
        header('Location: attendance.php');
        exit;
    }
}

$classId = (int)($_GET['class_id'] ?? 0);
$sectionId = (int)($_GET['section_id'] ?? 0);
$date = $_GET['date'] ?? date('Y-m-d');
$students = $classId ? schoolStudents($pdo, $classId, $sectionId ?: null) : [];
$existing = [];
if ($students) {
    $ids = array_map(function ($s) { return (int)$s['student_id']; }, $students);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT student_id, status, remarks FROM attendance WHERE attendance_date = ? AND student_id IN ($placeholders)");
    $stmt->execute(array_merge([$date], $ids));
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $existing[(int)$row['student_id']] = $row;
    }
}
$summary = [];
try {
    $sql = "SELECT status, COUNT(*) AS count FROM attendance WHERE attendance_date = ?";
    $params = [$date];
    if ($classId) { $sql .= " AND class_id = ?"; $params[] = $classId; }
    if ($sectionId) { $sql .= " AND section_id = ?"; $params[] = $sectionId; }
    $sql .= " GROUP BY status";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $summary[$row['status']] = (int)$row['count'];
} catch (Exception $e) {}
$totalMarked = array_sum($summary);
$statusLabels = schoolAttendanceStatuses();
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
    <div><h1><i class="fas fa-calendar-check"></i> Attendance</h1><p>Mark daily attendance by class and section; totals update immediately.</p></div>
    <a class="school-btn secondary" href="view_reports.php"><i class="fas fa-chart-bar"></i> Reports</a>
</div>

<section class="school-card">
    <h2>Select Class &amp; Date</h2>
    <form class="school-form" method="get">
        <div class="field"><label>Class</label><select name="class_id" required><?= schoolOptions($classes, 'id', 'class_name', $classId ?: null, 'Select class') ?></select></div>
        <div class="field"><label>Section (optional)</label><select name="section_id"><?= schoolOptions($sections, 'id', 'label', $sectionId ?: null, 'All sections') ?></select></div>
        <div class="field"><label>Date</label><input type="date" name="date" value="<?= schoolEsc($date) ?>"></div>
        <div class="field"><button class="school-btn" type="submit"><i class="fas fa-search"></i> Load Students</button></div>
    </form>
</section>

<?php if ($classId): ?>
<div class="school-grid" style="margin-bottom:1rem">
    <?php foreach ($statusLabels as $key => $label): ?>
        <div class="school-stat"><div class="label"><?= schoolEsc($label) ?></div><div class="value"><?= (int)($summary[$key] ?? 0) ?></div></div>
    <?php endforeach; ?>
    <div class="school-stat"><div class="label">Marked</div><div class="value"><?= $totalMarked ?></div><div class="hint"><?= schoolEsc($date) ?></div></div>
</div>
<section class="school-card">
    <h2>Mark Attendance — <?= schoolEsc($date) ?></h2>
    <?php if (!$students): ?>
        <div class="school-empty">No students are assigned to this class/section. Assign students from the <a href="students.php">Students</a> page.</div>
    <?php else: ?>
    <form method="post">
        <input type="hidden" name="action" value="save_attendance">
        <input type="hidden" name="class_id" value="<?= (int)$classId ?>">
        <input type="hidden" name="section_id" value="<?= (int)$sectionId ?>">
        <input type="hidden" name="attendance_date" value="<?= schoolEsc($date) ?>">
        <div class="school-actions" style="margin-bottom:.6rem">
            <button type="button" class="school-btn secondary small" id="markAllPresent"><i class="fas fa-check"></i> Mark all present</button>
        </div>
        <div class="school-table-wrap">
            <table class="school-table">
                <thead><tr><th>Student</th><th>Class</th><th>Status</th><th>Remarks</th></tr></thead>
                <tbody>
                <?php foreach ($students as $s): $sid = (int)$s['student_id']; $cur = $existing[$sid]['status'] ?? 'present'; ?>
                    <tr>
                        <td><strong><?= htmlspecialchars((string)($s['username'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong><div class="school-muted"><?= htmlspecialchars((string)($s['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div></td>
                        <td><?= htmlspecialchars(trim(($s['class_name'] ?? '') . ' ' . ($s['section_name'] ?? '')), ENT_QUOTES, 'UTF-8') ?></td>
                        <td><select name="status[<?= $sid ?>]" class="att-status">
                            <?php foreach ($statusLabels as $key => $label): ?>
                                <option value="<?= schoolEsc($key) ?>"<?= $cur === $key ? ' selected' : '' ?>><?= schoolEsc($label) ?></option>
                            <?php endforeach; ?>
                        </select></td>
                        <td><input name="remarks[<?= $sid ?>]" value="<?= schoolEsc($existing[$sid]['remarks'] ?? '') ?>" placeholder="Optional remark"></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="school-actions" style="margin-top:.8rem"><button class="school-btn success" type="submit"><i class="fas fa-save"></i> Save Attendance</button></div>
    </form>
    <?php endif; ?>
</section>
<?php else: ?>
<section class="school-card"><div class="school-empty">Choose a class and date to start marking attendance.</div></section>
<?php endif; ?>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
<script>
document.getElementById('markAllPresent')?.addEventListener('click', function () {
    document.querySelectorAll('.att-status').forEach(function (sel) { sel.value = 'present'; });
});
</script>
</body></html>
